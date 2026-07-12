# Photolab Test Suite — Complete Guide

## Quick Reference

```bash
cd photolab

# All tests
composer run test

# Unit only (no WP/WC needed, runs anywhere)
composer run test -- --testsuite unit

# Integration (needs local setup: MySQL + WP + WC)
composer run test -- --testsuite integration

# Single test file
vendor/bin/phpunit tests/Unit/StateMachineTest.php

# Single test method
vendor/bin/phpunit --filter test_cas_update_fails tests/Unit/StateMachineTest.php

# With code coverage (needs Xdebug)
vendor/bin/phpunit --coverage-html coverage/
```

---

## Architecture

```
tests/
├── bootstrap.php                  # Unit: WP/WC stubs (no real WordPress)
├── bootstrap-integration.php      # Integration: loads real WP + WC + DB
├── Unit/
│   ├── ArchitectureTest.php       # Coverage guard (16 classes)
│   ├── ActivatorTest.php
│   ├── AdminNoticesTest.php
│   ├── AdminTest.php
│   ├── Album_ControllerTest.php
│   ├── CleanupSchedulerTest.php
│   ├── Download_GuardTest.php
│   ├── Heartbeat_ControllerTest.php
│   ├── LockTest.php
│   ├── LoggerTest.php
│   ├── MainPluginTest.php
│   ├── Photo_ControllerTest.php
│   ├── Recovery_SchedulerTest.php
│   ├── Settings_ControllerTest.php
│   ├── StateMachineTest.php
│   ├── Upload_ControllerTest.php
│   ├── Watermark_ControllerTest.php
│   ├── WatermarkJobTest.php
│   └── WatermarkProcessorTest.php
└── Integration/
    ├── AdminIntegrationTest.php
    ├── AlbumLifecycleTest.php
    ├── CleanupExpirationTest.php
    ├── DatabaseTest.php
    ├── DownloadGuardIntegrationTest.php
    ├── RecoveryScanTest.php
    ├── RestApiTest.php
    ├── StateMachineIntegrationTest.php
    ├── UploadResilienceTest.php
    ├── WatermarkProcessingTest.php
    └── WooCommerceIntegrationTest.php
```

---

## Unit Tests — Full Index

### Unit test bootstrap (`tests/bootstrap.php`)

Loads all source files and replaces every WP/WC function with a no-op or simple return. No real database, no filesystem. Tests run in <1 second.

Key stubs provided:
- **`$GLOBALS['wpdb']`** — anonymous class with `prepare()`, `update()`, `get_row()`, `insert()`, `delete()`, `query()` all returning success
- **WP option store** — `get_option()`/`update_option()`/`delete_option()` backed by `$GLOBALS['_photolab_test_options']` array
- **Transients** — same array, prefixed with `_transient_`
- **`WC_Product_Simple`** — full mock with fluent `set_*()` methods, `save()` returns 9999
- **`wc_get_logger()`** — returns object with logged messages in `->logs` array
- **Action Scheduler** — `as_schedule_single_action()` returns 9999
- **`WC()->queue()`** — returns object with `schedule_single()` that returns 8888
- **REST classes** — `WP_REST_Request`, `WP_REST_Response`, `WP_REST_Controller`, `WP_Error` all stubbed
- **`wp_delete_post()` / `wp_delete_attachment()`** — track deleted IDs in `$GLOBALS['_photolab_deleted_posts']` / `$GLOBALS['_photolab_deleted_attachments']`
- **`wp_mail()`** — logs to `$GLOBALS['_photolab_mail_log']`

### ActivatorTest (`tests/Unit/ActivatorTest.php`)

Tests `Activator::activate()`, `deactivate()`, `show_activation_errors()`.

Key assertions:
- Activation errors stored as transient on failure
- Deactivation clears image engine option
- Notice rendering checks for error presence

### AdminNoticesTest (`tests/Unit/AdminNoticesTest.php`)

Tests `Admin_Notices::add()`, `remove()`, `clear_all()`, `render()`, `handle_dismiss()`.

Mock `$_POST` for AJAX dismiss. Assert option store populated/cleared.

### AdminTest (`tests/Unit/AdminTest.php`)

Tests `Admin::init()`, `register_menu()`, `enqueue_assets()`, `render_page()`, `notice_pretty_permalinks()`, `notice_image_engine()`.

Checks hooks registered, menu page added, asset enqueue with correct parameters.

### Album_ControllerTest (`tests/Unit/Album_ControllerTest.php`)

Tests REST controller: `register_routes()`, `admin_permissions_check()`, `get_items()`, `delete_item()`, `reset_item()`.

Sends `WP_REST_Request` to each endpoint, asserts response structure and status codes. Permissions check verifies `manage_options` capability.

### ArchitectureTest (`tests/Unit/ArchitectureTest.php`)

**Coverage guard.** Asserts every public method across all 16 production classes has at least one test method whose name contains the method name. Fails on PR if a new method was added without a test.

**Mechanism:** The guard validates method name existence via regex — it scans test files for `function test_*<method_name>*` patterns. It does **not** verify runtime execution or coverage. This means a `markTestSkipped()` inside a correctly-named test method passes the guard while providing zero actual coverage.

**Method categories and testability:**

| Category | Testable in unit? | Reason |
|---|---|---|
| `admin_permissions_check` | Yes | Use `$GLOBALS['_photolab_current_user_can_override']` pattern (see `Upload_ControllerTest`) |
| `register_routes` | No | Requires real WP REST server (`register_rest_route` is a stub) — test in integration |
| `render_page`, `render`, notice methods | Partially | HTML output testable for structure, but WP filters may need integration |
| `process_batch`, `apply` | Yes | With real GD/ImageMagick + file fixtures |
| `get_items`, `start`, `chunk`, `status`, `complete` | Yes | With mock `$wpdb` and REST request stubs |

**Rule:** Methods that are genuinely unit-untestable should keep `markTestSkipped('Requires real WordPress REST server (run via integration test).')`. Methods testable via the existing override patterns (`current_user_can`, `wpdb` mocks, option store globals) must have real assertions — a skipped test is a coverage gap.

**Future:** A guard enhancement will detect `markTestSkipped` tests and flag them separately from missing tests.

```php
// Expected methods per class (example):
'State_Machine' => ['transition_album', 'transition_photo', 'is_valid_transition', 'get_album', 'get_photo'],
'Lock'          => ['acquire', 'release', 'is_available'],
// ...
```

Test search strategy:
1. Try `tests/Unit/{ClassName}Test.php`
2. Try `tests/Unit/{ClassNameClean}Test.php` (underscores removed)
3. Try `tests/Integration/{ClassName}IntegrationTest.php`
4. Try `tests/Integration/{ClassName}Test.php`

### CleanupSchedulerTest (`tests/Unit/CleanupSchedulerTest.php`)

Tests `Cleanup_Scheduler::init()`, `cleanup_expired_photos()`, `run_daily_cleanup()`, `unschedule()`, `unschedule_daily()`, `ensure_first_action()`, `ensure_first_daily_action()`, `schedule_next()`, `recover_stuck_watermarking_photos()`, `retrigger_failed_photos()`, `recover_uploaded_on_aborted()`, `auto_settle_albums()`, `delete_stale_failed_photos()`.

Added +7 tests: init, run_daily_cleanup, unschedule, retrigger failure detection, ensure_first_action twice idempotent, schedule_next, ensure_first_daily_action.

### Download_GuardTest (`tests/Unit/Download_GuardTest.php`)

Tests `Download_Guard::init()` and `filter_download_path()`.

Asserts the `woocommerce_product_file_download_path` filter is registered. Tests download filtering when photo is watermarked vs not.

### Heartbeat_ControllerTest (`tests/Unit/Heartbeat_ControllerTest.php`)

Tests `register_routes()`, `admin_permissions_check()`, `handle_heartbeat()`.

Sends REST request with album_id, checks `last_heartbeat` updated in `$wpdb`.

### LockTest (`tests/Unit/LockTest.php`)

Tests distributed lock: `Lock::acquire()`, `release()`, `is_available()`.

Acquire returns true first time, false second time (already held). Release allows re-acquire. Uses transients as backend (WP option store in unit tests).

### LoggerTest (`tests/Unit/LoggerTest.php`)

Tests `Logger::log()`, `error()`, `set_context()`, `clear_context()`, `cleanup_old_logs()`.

Asserts log levels routed to `wc_get_logger()`. Context appended to messages. Cleanup applies retention filter.

### MainPluginTest (`tests/Unit/MainPluginTest.php`)

Tests functions in `photolab.php`: `photolab_plugins_loaded()`, `photolab_register_rest_routes()`, `photolab_log_security_audit()`, `photolab_notice_wc_missing()`.

Checks hooks registered, REST routes registered, WC missing notice when WC not active.

### Photo_ControllerTest (`tests/Unit/Photo_ControllerTest.php`)

Tests `register_routes()`, `admin_permissions_check()`, `get_watermark_status()`.

Sends REST request with album_id, asserts pending/completed/failed counts in response. Cache hit from 2-second transient.

### Recovery_SchedulerTest (`tests/Unit/Recovery_SchedulerTest.php`)

Tests `Recovery_Scheduler::init()`, `scan_and_recover()`, `ensure_first_action()`, `unschedule()`.

Asserts recovery scan detects stale heartbeat albums, aborts them, releases stuck deleting.

### Settings_ControllerTest (`tests/Unit/Settings_ControllerTest.php`)

Tests `register_routes()`, `admin_permissions_check()`, `get_settings()`.

Asserts response contains watermark settings, options, WordPress limits.

### StateMachineTest (`tests/Unit/StateMachineTest.php`)

Tests `State_Machine` CAS transitions: `transition_album()`, `transition_photo()`, `is_valid_transition()`, `get_album()`, `get_photo()`.

Added +8 tests:
- CAS update returns 0 (concurrent modification) — returns false
- `get_album()` with null row — returns null
- `get_photo()` with null row — returns null
- Invalid album transition (idle→deleting) — returns false
- Invalid photo transition (watermarked→uploaded) — returns false
- `is_valid_transition` for valid/invalid album states
- `is_valid_transition` for valid/invalid photo states

### Upload_ControllerTest (`tests/Unit/Upload_ControllerTest.php`)

Tests `register_routes()`, `admin_permissions_check()`, `start()`, `chunk()`, `status()`, `complete()`.

Sends REST requests simulating upload pipeline. Checks album creation, chunk reception, status aggregation, completion state transition.

### Watermark_ControllerTest (`tests/Unit/Watermark_ControllerTest.php`)

Tests `register_routes()`, `admin_permissions_check()`, `upload()`, `update_position()`, `delete()`.

Checks watermark file upload via REST, position update, deletion, option storage.

### WatermarkJobTest (`tests/Unit/WatermarkJobTest.php`)

Tests `Watermark_Job::process_batch()` and `generate_thumbnail_meta()`.

Added +8 tests:
- Batch processing with multiple photos
- Retry counter bumped on failure
- `generate_thumbnail_meta()` produces valid array with `woocommerce_thumbnail`
- Album finalise when all photos processed
- Batch size respects filter `photolab_watermark_batch_size`
- `process_batch` handles empty photo_ids gracefully

### WatermarkProcessorTest (`tests/Unit/WatermarkProcessorTest.php`)

Tests `Watermark_Processor::apply()`.

Uses test fixture images (JPEG + PNG watermark) to verify GD compositing. Checks output file exists, has correct dimensions, watermark visible at specified position.

---

## Integration Tests — Full Index

Integration tests use `tests/bootstrap-integration.php` which:
1. Loads `.env.testing` variables
2. Requires `wp-tests-lib/includes/functions.php`
3. Registers `_manually_load_plugin()` to load WC + Photolab on `muplugins_loaded`
4. Runs `Database::install()` to create tables
5. Boots WordPress via `wp-tests-lib/includes/bootstrap.php`

### Prerequisites

```bash
# One-time setup
cd photolab
bash bin/install-wp-locale.sh

# Requires:
# - MySQL running locally (root, no password)
# - PHP with GD extension
# - composer install already run
```

Environment (`.env.testing`):
```
WP_TESTS_DIR=/tmp/wordpress-tests-lib
WP_CORE_DIR=/tmp/wordpress
DB_NAME=wordpress_test
DB_USER=root
DB_PASS=
DB_HOST=localhost
WC_DIR=/tmp/woocommerce
WP_TABLE_PREFIX=wptests_
```

### AdminIntegrationTest

Tests real WordPress admin hooks:
- Menu page registered under `Photolab` top-level
- Assets enqueued on plugin page (not other pages)
- Admin notices display when conditions met
- Pretty permalink check warns when plain permalinks active

### AlbumLifecycleTest

Full end-to-end: upload start → chunk → complete → watermark processed → album idle.
Uses real filesystem (`/tmp/Photolab/`), real GD/ImageMagick for watermark, real WooCommerce product creation.

### CleanupExpirationTest

Tests `Cleanup_Scheduler::cleanup_expired_photos()`:
- Creates photos with past expiration date
- Runs cleanup, asserts rows deleted
- Verifies WC products deleted via `wp_delete_post`
- Verifies attachments deleted via `wp_delete_attachment`
- Empty albums deleted after last photo removed

### DatabaseTest

Tests schema management:
- `Database::install()` creates both tables (`wp_Photolab_photos`, `wp_Photolab_albums`)
- All columns exist with correct types
- All indexes present (including composite `album_id_photo_status`, `published_expiration`)
- Migration 1.1.0: `file_hash` → `file_hash_album` unique key
- Migration 1.2.0: `status` column changed from ENUM to VARCHAR(20), `album_id` backfilled
- Migration 1.4.0: new composite indexes added, `retry_count` column present
- `maybe_update()` skips when version matches
- `get_version()` / `update_version()` roundtrip

### DownloadGuardIntegrationTest

Tests `Download_Guard` against real WooCommerce:
- `woocommerce_product_file_download_path` filter registered
- Download path replaced for watermarked photos
- Download blocked for non-watermarked/in-progress photos
- Download still works for non-Photolab products (passthrough)

### RecoveryScanTest

Tests `Recovery_Scheduler::scan_and_recover()`:
- Albums stuck in `uploading` with stale heartbeat → aborted
- Albums stuck in `deleting` for >1 hour → released
- Albums in `watermarking` with no pending photos → settled to idle
- Aborted albums cascade: uploaded photos recovered, in-progress photos reset

### RestApiTest

Tests all REST endpoints against real WordPress REST API:
- `POST /photolab/v1/upload/start` — creates album, returns album_id
- `POST /photolab/v1/upload/chunk` — accepts chunk, returns progress
- `GET /photolab/v1/upload/status` — returns photo count, status
- `POST /photolab/v1/upload/complete` — triggers watermark pipeline
- `POST /photolab/v1/upload/heartbeat` — updates timestamp
- `GET /photolab/v1/albums` — paginated list
- `DELETE /photolab/v1/albums/{id}` — deletes album + products + photos
- `POST /photolab/v1/albums/{id}/reset` — resets album status
- `GET /photolab/v1/photos/watermark-status` — pending/completed/failed counts
- `POST /photolab/v1/watermark` — uploads watermark image
- `DELETE /photolab/v1/watermark` — removes watermark
- `POST /photolab/v1/watermark/position` — updates position
- `GET /photolab/v1/settings` — returns all settings

All endpoints checked for 403 when not authenticated.

### StateMachineIntegrationTest

Tests CAS transitions on real MySQL:
- `transition_album()` with valid from→to pair succeeds, returns true
- `transition_album()` with wrong `from` state (concurrent modification) returns false
- `transition_photo()` same semantics
- Concurrent modifications: two processes try same transition, only one succeeds
- Album row after transition has correct `status` column value

### UploadResilienceTest

Tests crash recovery scenarios:
- Chunk received but client disconnects → heartbeat times out → recovery aborts
- File partially written → `wp_handle_upload()` retries on next chunk
- Race: two `start()` calls for same album name → second rejected
- Consecutive uploads to same album → `idle` → `uploading` transition valid
- Rate limit: user with >1 active album (uploading/watermarking) blocked

### WatermarkProcessingTest

Tests `Watermark_Processor::apply()` with real GD:
- Valid JPEG + PNG watermark → output file created
- Output dimensions ≤ 1200px longest side
- Watermark visible at specified position (center)
- Invalid source file → returns error string
- Missing watermark file → returns error string
- Apply with different positions (top-left, center, bottom-right)

### WooCommerceIntegrationTest

Tests WooCommerce integration:
- Product created via `WC_Product_Simple` → has correct name, price, category
- Product is virtual + downloadable
- Downloads array has file URL + name
- `wp_delete_post()` called with `true` (force delete) during cleanup
- Category (`product_cat`) created for album → assigned to products
- Category deleted when album deleted (if empty)

---

## Creating a New Test

### Unit test

```php
<?php
// tests/Unit/MyNewTest.php

namespace Photolab;

use PHPUnit\Framework\TestCase;

class MyNewTest extends TestCase {
    public function test_something(): void {
        // Setup: manipulate $GLOBALS['wpdb'], options, etc.
        // Execute: call the method
        // Assert: $this->assertSame(...)
    }
}
```

Notes:
- Extend `PHPUnit\Framework\TestCase` (not `WP_UnitTestCase`)
- No WordPress functions available — all stubbed in `bootstrap.php`
- Use `$GLOBALS['_photolab_test_options']` for option testing
- Use `$GLOBALS['wpdb']->update_return = 0` to simulate CAS failure
- Add expected methods to `ArchitectureTest::expected_methods()` if adding a new public method

### Integration test

```php
<?php
// tests/Integration/MyNewIntegrationTest.php

class MyNewIntegrationTest extends WP_UnitTestCase {
    public function test_something(): void {
        // Full WP + WC available
        // $this->factory->post->create();
        // $wpdb is real MySQL
        // Photolab classes are loaded
    }
}
```

Notes:
- Extend `WP_UnitTestCase` (from WP test suite)
- Each test runs in a transaction that's rolled back
- Tables are created with `wptests_` prefix
- Use `WP_UnitTestCase` factory methods for test data

---

## CI/CD Integration

### GitHub Actions

All jobs run on push to `main` and PRs (skippable with the `ci:skip` label). Markdown-only changes are ignored via `paths-ignore`. Duplicate runs on the same ref are cancelled via `concurrency`.

| Job | Runner | Triggers | Validates |
|---|---|---|---|
| `php` (matrix 8.1, 8.2, 8.3) | `ubuntu-latest` | push + PR | PHPCS (WordPress), PHPStan (level 6), unit tests |
| `integration` | `self-hosted` | PR only (non-draft) | WP_UnitTestCase with real MySQL + WooCommerce |
| `css` | `ubuntu-latest` | push + PR | `npm run build:css` output non-empty |

On PRs — and only on PHP 8.2 to avoid duplicates — PHPCS and PHPStan results are posted as inline review comments via reviewdog.

### Self-hosted runner

The integration test runner is a GitHub Actions self-hosted runner on `/media/luke/TODOT/actions-runner/` running as a systemd service (`actions.runner.todotge-Photolab.photolab-runner.service`).

Setup script: `bin/setup-runner.sh`

Dependencies (pre-installed on runner host):
- MySQL (root, no password)
- PHP 8.x with `gd`, `mysqli`, `curl`, `mbstring` extensions
- `svn` (for WooCommerce checkout)
- `mysql` client
- `git`

---

## Test Quality Gates

| Gate | Command | Enforced |
|---|---|---|
| Architecture coverage | Automatic via `ArchitectureTest` | Every public method must have test |
| Unit tests pass | `composer run test -- --testsuite unit` | PHP 8.1, 8.2, 8.3 matrix |
| Integration tests pass | `composer run test -- --testsuite integration` | PR only, self-hosted |
| PHPStan level 6 | `composer run phpstan` | Zero errors |
| PHPCS WordPress | `composer run phpcs` | Zero warnings |

---

## Test Count Summary

| Category | Files | Approximate Tests |
|---|---|---|
| Unit tests | 19 | ~150 |
| Integration tests | 11 | ~60 |
| Coverage guard | 1 (ArchitectureTest) | 1 (dynamic) |
| **Total** | **31** | **~210** |
