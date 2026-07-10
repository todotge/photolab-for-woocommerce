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
| `photolab/includes/class-cleanup-scheduler.php` | Replace `schedule()` and `schedule_daily()` with `ensure_first_action()` helpers. Add `schedule_next()` calls at the end of both callback inners. Both callbacks schedule the next run in `finally` to guarantee follow-up even on error. |
| `photolab/includes/class-recovery-scheduler.php` | Replace `schedule()` with same pattern. Add `schedule_next()` at end of `scan_and_recover()`. |
| `photolab/photolab.php` | Update `action_scheduler_init` closure to call the new boot methods. |

### Key design decisions

1. **Next action in `finally` block**: The `cleanup_expired_photos()` already wraps `_inner()` in try/finally. The `schedule_next()` call goes in the `finally` block so that even if the inner method throws, the next run is still scheduled (resilience).

2. **Boot method name**: `ensure_first_action(string $hook, int $interval, ?int $first_run)` — checks `as_has_scheduled_action()` for the hook, and if nothing is pending, schedules the first `as_schedule_single_action()`.

3. **`unschedule()` unchanged**: `as_unschedule_all_actions()` works on single actions too. No changes needed.

4. **Interval preserved**: `schedule_next()` for `DAILY_HOOK` schedules `time() + DAY_IN_SECONDS`, preserving the daily cadence.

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
    if ( as_has_scheduled_action( $hook ) ) {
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

On deploy, `as_unschedule_all_actions()` is NOT called for existing recurring actions — the old recurring action will fire one more time (creating a next run via its recurring logic), but after that it's a dead schedule. `ensure_first_action()` on the next `action_scheduler_init` will seed the first single action.

If we want a clean cut, `ensure_first_action()` could call `as_unschedule_all_actions()` before scheduling, but this risks deleting a pending action that's about to fire. The no-unschedule approach is safer.

A one-time migration check could be added: if `as_next_scheduled_action($hook)` returns a recurring action ID, log a notice and let it expire naturally. But this is optional — the old recurring schedule will drain on its own within one interval.
