# Spec: Fix expired photos cleanup silently failing

- **Issue**: [#25](https://github.com/todotge/Photolab/issues/25)
- **Type**: bug
- **Area**: cleanup/scheduling
- **Status**: draft

## Problem

`photolab_cleanup_expired_photos` runs complete in 1-2 seconds without processing any photos. The SQL query returns 596 expired rows, but when executed via Action Scheduler, the callback is never called — AS marks the action complete and schedules the next one silently.

### Root Cause

`Cleanup_Scheduler::schedule()` and `Cleanup_Scheduler::schedule_daily()` use `as_schedule_recurring_action()`. With recurring actions, AS creates the *next* action when the current one completes, **before** executing the callback. If the AS runner cannot find the registered callback hook (timing issue, `plugins_loaded` order, WC not yet loaded), it:

1. Marks the action as **complete** (no error thrown)
2. Schedules the next recurrence

This creates a silent loop: actions are marked done, no work happens, the schedule continues forever.

The callbacks (`cleanup_expired_photos`, `run_daily_cleanup`) are registered in `Cleanup_Scheduler::init()` at `photolab.php:122-124`, which runs on `plugins_loaded`. The scheduling itself is deferred to `action_scheduler_init` (`photolab.php:130-145`) because AS rejects schedules created too early. But the fundamental issue is that `as_schedule_recurring_action()` decouples schedule creation from callback execution.

### Scope

The same pattern exists in three places:

| Class | Hook | Method |
|-------|------|--------|
| `Cleanup_Scheduler` | `photolab_cleanup_expired_photos` | `schedule()` |
| `Cleanup_Scheduler` | `photolab_daily_cleanup` | `schedule_daily()` |
| `Recovery_Scheduler` | `photolab_recovery_scan` | `schedule()` |

All three are affected. All three need the same fix.

## Goals

1. Guarantee that a scheduled callback **has executed** before the follow-up action is created
2. Make silent failures visible: if the callback hook is absent, the schedule stops (no more phantom completions)
3. Maintain resilience: if the callback runs but encounters errors, the next action is still scheduled
4. Minimal diff, no behavioral changes to the callback logic itself

## Approach

Convert from `as_schedule_recurring_action()` to self-rescheduling `as_schedule_single_action()`.

**Pattern**: Each callback schedules the next single action at the end of its execution. The boot sequence (`action_scheduler_init`) schedules the *first* single action if none exists.

### Before

```
action_scheduler_init
  → schedule()             # creates recurring action (next run pre-scheduled)
  → schedule_daily()       # creates recurring action (next run pre-scheduled)

AS runs hook → callback not found → AS marks complete → next run already queued → loop
```

### After

```
action_scheduler_init
  → ensure_first_action(HOOK)        # schedules single action only if none pending
  → ensure_first_action(DAILY_HOOK)  # same

AS runs hook → callback found → executes → schedules next single action at end →
             → callback NOT found → action fails → no next action scheduled → visible gap
```

### Files to modify

| File | Changes |
|------|---------|
| `photolab/includes/class-cleanup-scheduler.php` | Replace `schedule()` with `ensure_first_action($hook, $interval, $first_run)` and `schedule_daily()` with `ensure_first_daily_action()` (wrapper preserving 3am first run). Add `schedule_next($hook, $interval)` helper. Add `schedule_next()` calls in both callback `finally` blocks. Remove `BATCH_SIZE` constant — no LIMIT on expired photos query. |
| `photolab/includes/class-recovery-scheduler.php` | Replace `schedule()` with `ensure_first_action()` (includes per-hook migration option `photolab_scheduler_migrated_photolab_recovery_scan`). Add `Cleanup_Scheduler::schedule_next()` at end of `scan_and_recover()` in `finally`. |
| `photolab/photolab.php` | Update `action_scheduler_init` closure: one-time migration via `photolab_scheduler_migrated_v1` + calls to `ensure_first_action()`, `ensure_first_daily_action()`, `Recovery_Scheduler::ensure_first_action()`. |

### Key design decisions

1. **Next action in `finally` block**: The `cleanup_expired_photos()` already wraps `_inner()` in try/finally. The `schedule_next()` call goes in the `finally` block so that even if the inner method throws, the next run is still scheduled (resilience).

2. **Boot methods**: `ensure_first_action(string $hook, int $interval, ?int $first_run)` checks `as_has_scheduled_action()` and seeds the first single action. `ensure_first_daily_action()` calls `ensure_first_action(DAILY_HOOK, DAY_IN_SECONDS, $tomorrow_3am)`, preserving the 3am wall-clock for the first run.  

3. **`unschedule()` unchanged**: `as_unschedule_all_actions()` works on single actions too. No changes needed.

4. **Interval preserved**: `schedule_next()` for `DAILY_HOOK` schedules `time() + DAY_IN_SECONDS`, preserving the daily cadence. Note: this changes from fixed 3am wall-clock to relative 24h-from-last-run. Drift accumulates slowly (~seconds per run) and is acceptable because cleanup runs daily regardless.

5. **`as_has_scheduled_action()` guard**: The boot method still checks before scheduling, preventing duplicate first actions across multiple `plugins_loaded` fires.

### `cleanup_expired_photos()` — after

```php
public function cleanup_expired_photos(): void {
    Logger::set_context( 'is_cron', true );
    Logger::set_context( 'cron_hook', self::HOOK );
    try {
        $this->cleanup_expired_photos_inner();
    } finally {
        self::schedule_next( self::HOOK, DAY_IN_SECONDS );
        Logger::clear_context();
    }
}
```

### `ensure_first_action()` — new static helper

```php
public static function ensure_first_action( string $hook, int $interval, ?int $first_run = null ): void {
    if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_single_action' ) ) {
        return;
    }
    if ( as_has_scheduled_action( $hook, array(), 'photolab' ) ) {
        return;
    }
    $when = $first_run ?? time();
    $action_id = as_schedule_single_action( $when, $hook, array(), 'photolab' );
    if ( ! $action_id ) {
        Logger::error(
            sprintf( 'ensure_first_action(%s) — as_schedule_single_action ha restituito 0.', $hook ),
            array( 'source' => 'photolab-cleanup' )
        );
    }
}
```

### `schedule_next()` — new static helper

```php
public static function schedule_next( string $hook, int $interval ): void {
    if ( ! function_exists( 'as_schedule_single_action' ) ) {
        return;
    }
    $action_id = as_schedule_single_action( time() + $interval, $hook, array(), 'photolab' );
    if ( ! $action_id ) {
        Logger::error(
            sprintf( 'schedule_next(%s) — as_schedule_single_action ha restituito 0.', $hook ),
            array( 'source' => 'photolab-cleanup' )
        );
    }
}
```

## Risks

| Risk | Mitigation |
|------|------------|
| AS runner processes the single action and `schedule_next()` fails → schedule dies | Log error. Next `action_scheduler_init` (next request) calls `ensure_first_action()` which re-schedules if nothing is pending. The schedule self-heals. |
| Race: two requests both run `ensure_first_action()` before AS persists the first one | `as_has_scheduled_action()` prevents duplicates. AS group locking prevents concurrent execution. |
| `Recovery_Scheduler::scan_and_recover()` takes >5min → multiple actions stack | AS concurrency control (default AS runner processes one action at a time). Same behavior as current recurring approach. |

## Validation

1. **Unit test**: Verify `schedule_next()` calls `as_schedule_single_action()` with correct params
2. **Unit test**: Verify `ensure_first_action()` skips when `as_has_scheduled_action()` returns true
3. **Integration test**: Schedule a single action, verify callback executes and schedules next
4. **Manual**: Deploy, wait for expired photo to pass its expiration, verify it's deleted within 24h
5. **Manual**: Check `wp_actionscheduler_actions` shows `photolab_cleanup_expired_photos` as single actions (not recurring)
6. **PHPCS + PHPStan**: Run `composer run phpcs && composer run phpstan`

## Migration

On deploy, old recurring actions must be explicitly removed. Action Scheduler recurring actions create the next instance on every completion, so they **never** self-drain — the old chain and new single-action chain would run in parallel permanently.

### Global migration (all hooks)

In `photolab.php`, the `action_scheduler_init` closure runs a one-time migration guarded by `photolab_scheduler_migrated_v1`:

```php
$migrated = get_option( 'photolab_scheduler_migrated_v1' );
if ( ! $migrated ) {
    foreach ( array(
        Cleanup_Scheduler::HOOK,
        Cleanup_Scheduler::DAILY_HOOK,
        Recovery_Scheduler::HOOK,
    ) as $hook ) {
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( $hook, array(), 'photolab' );
        }
    }
    update_option( 'photolab_scheduler_migrated_v1', true, false );
}
```

This runs exactly once on the first `action_scheduler_init` after deploy. After the migration flag is set, `ensure_first_action()` seeds the first single action.

### Per-hook migration (Recovery_Scheduler)

`Recovery_Scheduler::ensure_first_action()` has an additional per-hook migration (`photolab_scheduler_migrated_photolab_recovery_scan`) as belt-and-suspenders — if Recovery_Scheduler's schedule was ever created independently (e.g. manual tools bypassing the global migration), the per-hook guard ensures its old recurring action is still removed.

### Recovery from failed migration

If `as_unschedule_all_actions()` fails (AS not available), the option flag is NOT set. On the next page load, `action_scheduler_init` fires again and retries the migration. This ensures eventual cleanup even under transient failures.

### No BATCH_SIZE limit

The expired photos query has no `LIMIT` clause. All expired photos are processed in a single job run — each operation is fast (`wp_delete_post`, `wp_delete_attachment`, `unlink`, DB delete), and even hundreds of photos complete well within the 300s Action Scheduler timeout.
