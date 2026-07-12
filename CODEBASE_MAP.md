I now have every file read completely. Here is the full inventory.

---

# Photolab Plugin — Complete Codebase Inventory

## 1. Constants (`photolab.php`)

| Constant | Value | File:Line |
|---|---|---|
| `PHOTOLAB_VERSION` | `'2.2.4'` | `photolab.php:26` |
| `PHOTOLAB_DB_VERSION` | `'1.4.0'` | `photolab.php:27` |
| `PHOTOLAB_PLUGIN_FILE` | `__FILE__` | `photolab.php:28` |
| `PHOTOLAB_PLUGIN_DIR` | `plugin_dir_path(__FILE__)` | `photolab.php:29` |
| `PHOTOLAB_PLUGIN_URL` | `plugin_dir_url(__FILE__)` | `photolab.php:30` |
| `PHOTOLAB_MIN_PHP` | `'8.1'` | `photolab.php:31` |
| `PHOTOLAB_MIN_WP` | `'6.5'` | `photolab.php:32` |
| `PHOTOLAB_MIN_WC` | `'8.0'` | `photolab.php:33` |

---

## 2. Public Functions in `photolab.php`

| Function | Signature | File:Line |
|---|---|---|
| `photolab_plugins_loaded()` | `(): void` | `photolab.php:89` |
| `photolab_register_rest_routes()` | `(): void` | `photolab.php:167` |
| `photolab_log_security_audit()` | `(): void` | `photolab.php:189` |
| `photolab_notice_wc_missing()` | `(): void` | `photolab.php:248` |

---

## 3. WordPress Hooks (add_action / add_filter / register_*)

### In `photolab.php`

| Hook type | Hook name | Callback | Priority/Args | File:Line |
|---|---|---|---|---|
| `register_activation_hook` | `__FILE__` | `['Photolab\Activator', 'activate']` | -- | `photolab.php:56` |
| `register_deactivation_hook` | `__FILE__` | `['Photolab\Activator', 'deactivate']` | -- | `photolab.php:57` |
| `register_deactivation_hook` | `__FILE__` | `['Photolab\Cleanup_Scheduler', 'unschedule']` | -- | `photolab.php:58` |
| `register_deactivation_hook` | `__FILE__` | `['Photolab\Cleanup_Scheduler', 'unschedule_daily']` | -- | `photolab.php:59` |
| `register_deactivation_hook` | `__FILE__` | `['Photolab\Recovery_Scheduler', 'unschedule']` | -- | `photolab.php:60` |
| `add_filter` | `action_scheduler_retention_period` | `static fn(){ return 7 * DAY_IN_SECONDS; }` | -- | `photolab.php:65-70` |
| `add_filter` | `action_scheduler_timeout_period` | `static fn(){ return 120; }` | -- | `photolab.php:71-76` |
| `add_action` | `action_scheduler_init` | `static fn(){ migrate + ensure_first_action(); ... }` | -- | `photolab.php:138-157` |
| `add_action` | `plugins_loaded` | `Photolab\\photolab_plugins_loaded` | -- | `photolab.php:159` |
| `add_action` | `rest_api_init` | `Photolab\\photolab_register_rest_routes` | -- | `photolab.php:151` |
| `add_action` | `admin_notices` | `Photolab\\photolab_notice_wc_missing` | -- | `photolab.php:97` |

### In `class-watermark-job.php`

| Hook type | Hook name | Callback | Priority/Args | File:Line |
|---|---|---|---|---|
| `add_action` | `photolab_watermark_batch` | `[Watermark_Job::class, 'process_batch']` | 10, 2 | `class-watermark-job.php:661` |

### In `class-admin-notices.php`

| Hook type | Hook name | Callback | Priority/Args | File:Line |
|---|---|---|---|---|
| `add_action` | `admin_notices` | `[static::class, 'render']` | -- | `class-admin-notices.php:48` |
| `add_action` | `wp_ajax_photolab_dismiss_notice` | `[static::class, 'handle_dismiss']` | -- | `class-admin-notices.php:49` |

### In `class-admin.php`

| Hook type | Hook name | Callback | Priority/Args | File:Line |
|---|---|---|---|---|
| `add_action` | `admin_menu` | `[$this, 'register_menu']` | -- | `class-admin.php:32` |
| `add_action` | `admin_enqueue_scripts` | `[$this, 'enqueue_assets']` | -- | `class-admin.php:33` |
| `add_action` | `admin_notices` | `[$this, 'notice_pretty_permalinks']` | -- | `class-admin.php:34` |
| `add_action` | `admin_notices` | `[$this, 'notice_image_engine']` | -- | `class-admin.php:35` |

### In `class-download-guard.php`

| Hook type | Hook name | Callback | Priority/Args | File:Line |
|---|---|---|---|---|
| `add_filter` | `woocommerce_product_file_download_path` | `[__CLASS__, 'filter_download_path']` | 10, 3 | `class-download-guard.php:61-67` |

### In `class-cleanup-scheduler.php`

| Hook type | Hook name | Callback | Priority/Args | File:Line |
|---|---|---|---|---|
| `add_action` | `photolab_cleanup_expired_photos` | `[$this, 'cleanup_expired_photos']` | -- | `class-cleanup-scheduler.php:91` |
| `add_action` | `photolab_daily_cleanup` | `[$this, 'run_daily_cleanup']` | -- | `class-cleanup-scheduler.php:92` |

### In `class-recovery-scheduler.php`

| Hook type | Hook name | Callback | Priority/Args | File:Line |
|---|---|---|---|---|
| `add_action` | `photolab_recovery_scan` | `[$this, 'scan_and_recover']` | -- | `class-recovery-scheduler.php:77` |

### In `class-activator.php` (runtime only)

| Hook type | Hook name | Callback | File:Line |
|---|---|---|---|
| `add_action` | `admin_notices` | `[static::class, 'show_activation_errors']` | `class-activator.php:47` |

### Custom actions fired (outgoing)

| Action | Where | File:Line |
|---|---|---|
| `do_action('photolab_log_error', $message, $resolved)` | `Logger::log()` when level is `error` | `class-logger.php:126` |

### Custom filters applied (outgoing)

| Filter | Where | File:Line |
|---|---|---|
| `apply_filters('photolab_use_distributed_lock', true)` | `Lock::detect_backend()` | `class-lock.php:236` |
| `apply_filters('photolab_log_retention_days', 30)` | `Logger::cleanup_old_logs()` | `class-logger.php:276` |
| `apply_filters('photolab_log_sensitive_keys', [...])` | `Logger::sanitize_context()` | `class-logger.php:380` |
| `apply_filters('photolab_watermark_max_retries', 5)` | `Watermark_Job::process_batch_inner()` | `class-watermark-job.php:127` |
| `apply_filters('photolab_watermark_batch_size', 2)` | `Cleanup_Scheduler::enqueue_watermark_retry()` | `class-cleanup-scheduler.php:1481` |
| `apply_filters('photolab_chunk_size', 5)` | `Admin::enqueue_assets()` | `class-admin.php:108` |

---

## 4. REST Routes (`photolab/v1` namespace)

| Method | Route | Callback | Controller | File:Line |
|---|---|---|---|---|
| `POST` | `/upload/start` | `Upload_Controller::start` | `Upload_Controller` | `class-upload-controller.php:49-60` |
| `POST` | `/upload/chunk` | `Upload_Controller::chunk` | `Upload_Controller` | `class-upload-controller.php:62-73` |
| `GET` | `/upload/status` | `Upload_Controller::status` | `Upload_Controller` | `class-upload-controller.php:75-86` |
| `POST` | `/upload/complete` | `Upload_Controller::complete` | `Upload_Controller` | `class-upload-controller.php:88-99` |
| `POST` | `/upload/heartbeat` | `Heartbeat_Controller::handle_heartbeat` | `Heartbeat_Controller` | `class-heartbeat-controller.php:53-66` |
| `GET` | `/albums` | `Album_Controller::get_items` | `Album_Controller` | `class-album-controller.php:49-60` |
| `DELETE` | `/albums/{id}` | `Album_Controller::delete_item` | `Album_Controller` | `class-album-controller.php:62-74` |
| `POST` | `/albums/{id}/reset` | `Album_Controller::reset_item` | `Album_Controller` | `class-album-controller.php:76-89` |
| `GET` | `/photos/watermark-status` | `Photo_Controller::get_watermark_status` | `Photo_Controller` | `class-photo-controller.php:55-66` |
| `POST` | `/watermark` | `Watermark_Controller::upload` | `Watermark_Controller` | `class-watermark-controller.php:45-71` |
| `DELETE` | `/watermark` | `Watermark_Controller::delete` | `Watermark_Controller` | `class-watermark-controller.php:45-71` |
| `POST` | `/watermark/position` | `Watermark_Controller::update_position` | `Watermark_Controller` | `class-watermark-controller.php:74-93` |
| `GET` | `/settings` | `Settings_Controller::get_settings` | `Settings_Controller` | `class-settings-controller.php:46-57` |

All REST routes share the same permission callback: `admin_permissions_check()` which checks `current_user_can('manage_options')`, returning 403 on failure.

---

## 5. DB Tables Created

### `wp_Photolab_photos`

| Column | Type | Notes |
|---|---|---|
| id | mediumint(9) AUTO_INCREMENT | PRIMARY KEY |
| album_id | mediumint(9) DEFAULT NULL | KEY |
| album_name | varchar(255) NOT NULL | |
| photo_name | varchar(255) NOT NULL | |
| photo_price | decimal(10,2) NOT NULL | |
| file_url | varchar(500) NOT NULL | |
| watermark_url | varchar(500) DEFAULT NULL | |
| file_hash | varchar(64) NOT NULL | UNIQUE KEY with album_name |
| expiration_date | datetime DEFAULT NULL | |
| published | tinyint(1) DEFAULT 1 | KEY |
| photo_status | varchar(20) NOT NULL DEFAULT 'uploaded' | KEY |
| retry_count | tinyint(3) unsigned NOT NULL DEFAULT 0 | |
| updated_at | timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP | |
| wc_product_id | bigint(20) DEFAULT NULL | |
| attachment_id | bigint(20) DEFAULT NULL | |

**Indexes on `wp_Photolab_photos`:**
- `PRIMARY KEY` (id)
- `UNIQUE KEY file_hash_album` (file_hash, album_name)
- `KEY album_name` (album_name)
- `KEY album_id` (album_id)
- `KEY photo_status` (photo_status)
- `KEY published` (published)
- `KEY album_id_photo_status` (album_id, photo_status) [1.4.0]
- `KEY published_expiration` (published, expiration_date) [1.4.0]

### `wp_Photolab_albums`

| Column | Type | Notes |
|---|---|---|
| id | mediumint(9) AUTO_INCREMENT | PRIMARY KEY |
| album_name | varchar(255) NOT NULL | UNIQUE KEY |
| user_id | bigint(20) unsigned DEFAULT NULL | KEY |
| term_id | bigint(20) DEFAULT NULL | |
| status | varchar(20) NOT NULL DEFAULT 'idle' | KEY |
| watermark_snapshot | varchar(500) DEFAULT NULL | |
| expiration_date | datetime DEFAULT NULL | |
| upload_started_at | datetime DEFAULT NULL | |
| last_heartbeat | datetime DEFAULT NULL | KEY (composite with status) |
| aborted_at | datetime DEFAULT NULL | |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP | |

**Indexes on `wp_Photolab_albums`:**
- `PRIMARY KEY` (id)
- `UNIQUE KEY album_name` (album_name)
- `KEY status` (status)
- `KEY user_id` (user_id)
- `KEY status_heartbeat` (status, last_heartbeat)

---

## 6. DB Queries (all via `$wpdb`)

### Direct `$wpdb->get_var()` queries

| Query | File:Line | Purpose |
|---|---|---|
| `SELECT COUNT(*) FROM information_schema.STATISTICS WHERE ... index_name = 'file_hash'` | `class-database.php:208` | Migration 1.1.0: check old index |
| `SELECT COUNT(*) FROM information_schema.STATISTICS WHERE ... index_name = 'file_hash_album'` | `class-database.php:234` | Migration 1.1.0: check new index |
| `SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE ... column_name = 'status'` | `class-database.php:284` | Migration 1.2.0: check ENUM type |
| `SELECT COUNT(*) FROM information_schema.COLUMNS WHERE ... column_name = %s` | `class-database.php:448` | `add_column_if_missing()` |
| `SELECT COUNT(*) FROM information_schema.STATISTICS WHERE ... index_name = %s` | `class-database.php:495` | `add_index_if_missing()` |
| `SHOW TABLES LIKE %s` | `class-database.php:537` | `verify_table()` |
| `SELECT COUNT(*) FROM ... WHERE album_id = %d AND photo_status IN (%s, %s)` | `class-watermark-job.php:424` | `maybe_finalise_album()` |
| `SHOW TABLES LIKE %s` | `class-cleanup-scheduler.php:815` | `find_stuck_watermark_jobs()` |
| `SELECT COUNT(*) FROM albums WHERE user_id = %d AND status IN ('uploading','watermarking')` | `class-admin.php:158` | `user_can_upload()` |
| `SELECT COUNT(*) FROM albums WHERE user_id = %d AND status IN ('uploading','watermarking')` | `class-upload-controller.php:185` | Rate limit in `start()` |
| `SELECT id FROM albums WHERE album_name = %s AND user_id = %d AND status IN ('uploading','watermarking') LIMIT 1` | `class-upload-controller.php:213` | Duplicate check in `start()` |
| `SELECT COUNT(*) FROM photos WHERE album_name = %s` | `class-upload-controller.php:979` | Upload `status()` |
| `SELECT photo_status FROM photos WHERE wc_product_id = %d LIMIT 1` | `class-download-guard.php:182` | `lookup_photo_status()` |
| `SELECT COUNT(*) FROM albums` | `class-album-controller.php:167` | Pagination count |

### Direct `$wpdb->get_row()` / `$wpdb->get_results()` queries

| Query | File:Line | Purpose |
|---|---|---|
| `SELECT * FROM albums WHERE id = %d` | `class-state-machine.php:378` | `get_album()` |
| `SELECT * FROM photos WHERE id = %d` | `class-state-machine.php:410` | `get_photo()` |
| `SELECT id, photo_name, photo_status, file_url, wc_product_id, attachment_id FROM photos WHERE id = %d AND photo_status <> %s` | `class-watermark-job.php:221` | Load photo for watermarking |
| `SELECT p.id, p.album_id, p.album_name, ... FROM photos p ... WHERE p.expiration_date < %s AND p.published = 1 ... LIMIT 50` | `class-cleanup-scheduler.php:290` | `cleanup_expired_photos()` |
| `SELECT action_id, args, attempts, ... FROM actionscheduler_actions WHERE hook = %s AND status = 'in-progress' ...` | `class-cleanup-scheduler.php:831` | `find_stuck_watermark_jobs()` |
| `SELECT id, album_id, wc_product_id FROM photos WHERE photo_status = 'watermarking' AND updated_at < threshold LIMIT 500` | `class-cleanup-scheduler.php:925` | `recover_stuck_watermarking_photos()` |
| `SELECT p.id, p.album_id FROM photos p INNER JOIN albums a ... WHERE p.photo_status = 'uploaded' AND a.status = 'watermarking' LIMIT 500` | `class-cleanup-scheduler.php:1009` | §6.1.2b |
| `SELECT p.id, p.album_id, p.wc_product_id FROM photos p INNER JOIN albums a ... WHERE p.photo_status = 'failed' AND a.status = 'watermarking' LIMIT 500` | `class-cleanup-scheduler.php:1062` | `retrigger_failed_photos()` |
| `SELECT option_name, option_value FROM wp_options WHERE option_name LIKE '_transient_timeout_photolab_idempotent_%' LIMIT 5000` | `class-cleanup-scheduler.php:1194` | `cleanup_idempotency_transients()` |
| `SELECT id, album_name FROM albums WHERE status = 'aborted' LIMIT 500` | `class-cleanup-scheduler.php:1280` | `scan_orphans()` |
| `SELECT attachment_id, watermark_url FROM photos WHERE album_id = %d AND watermark_url IS NOT NULL` | `class-cleanup-scheduler.php:1308` | `scan_orphans()` |
| `SELECT p.id, p.wc_product_id, ... FROM photos p LEFT JOIN albums a ... WHERE p.album_id IS NOT NULL AND a.id IS NULL LIMIT 500` | `class-cleanup-scheduler.php:1356` | `scan_orphans()` |
| `SELECT p.id, p.album_id FROM photos p INNER JOIN albums a ... WHERE p.photo_status = 'uploaded' AND a.status = 'aborted' LIMIT 500` | `class-cleanup-scheduler.php:1567` | `recover_uploaded_on_aborted()` |
| `SELECT a.id, a.status, a.watermark_snapshot FROM albums a WHERE a.status IN ('watermarking','aborted') AND 0 = (SELECT COUNT(*) ...) LIMIT 100` | `class-cleanup-scheduler.php:1633` | `auto_settle_albums()` |
| `SELECT p.id, p.wc_product_id FROM photos p INNER JOIN albums a ... WHERE p.photo_status = 'failed' AND a.status IN ('idle','aborted') AND p.updated_at < (UTC_TIMESTAMP() - 7 DAY) LIMIT 500` | `class-cleanup-scheduler.php:1729` | `delete_stale_failed_photos()` |
| `SELECT id, album_name, watermark_snapshot FROM albums WHERE status = 'uploading' AND (...heartbeat stale...) LIMIT 100` | `class-recovery-scheduler.php:193` | `scan_and_recover()` |
| `SELECT id, album_name, watermark_snapshot FROM albums WHERE status = 'deleting' AND created_at < (UTC_TIMESTAMP() - 1 HOUR) LIMIT 100` | `class-recovery-scheduler.php:213` | G1 recovering stuck deleting |
| `SELECT id, status, user_id FROM albums WHERE album_name = %s` | `class-upload-controller.php:260` | Existing check in `start()` |
| `SELECT id, attachment_id, wc_product_id FROM photos WHERE (album_id = %d) OR (album_id IS NULL AND album_name = %s) LIMIT %d OFFSET %d` | `class-album-controller.php:386` | `delete_item()` batch |
| `SELECT id, wc_product_id FROM photos WHERE album_id = %d AND photo_status != 'watermarked'` | `class-album-controller.php:770` | `cleanup_unwatermarked_photos()` |
| `SELECT COUNT(...) AS pending, COUNT(...) AS completed, COUNT(...) AS failed FROM photos WHERE album_id = %d` | `class-photo-controller.php:176` | `get_watermark_status()` |
| `SELECT id FROM photos WHERE file_hash = %s AND album_name = %s` | `class-upload-controller.php:1224` | SHA256 dedup in `process_single_file()` |

### Direct `$wpdb->insert()` / `$wpdb->update()` / `$wpdb->delete()` / `$wpdb->query()`

| Query | File:Line | Purpose |
|---|---|---|
| `ALTER TABLE ... DROP INDEX file_hash` | `class-database.php:218` | Migration 1.1.0 |
| `ALTER TABLE ... ADD UNIQUE KEY file_hash_album (...)` | `class-database.php:245` | Migration 1.1.0 |
| `ALTER TABLE ... MODIFY COLUMN status VARCHAR(20)...` | `class-database.php:295` | Migration 1.2.0 |
| `ALTER TABLE ... ADD COLUMN ...` (various) | `class-database.php:463` | `add_column_if_missing()` |
| `ALTER TABLE ... ADD KEY ...` (various) | `class-database.php:510` | `add_index_if_missing()` |
| `UPDATE photos p INNER JOIN albums a ... SET p.album_id = a.id WHERE p.album_id IS NULL` | `class-database.php:341` | Migration 1.2.0 backfill |
| `UPDATE photos SET photo_status = 'watermarked' WHERE photo_status = 'uploaded' AND watermark_url IS NOT NULL` | `class-database.php:362` | Migration 1.2.0 status backfill |
| `$wpdb->update(photos, ['photo_status'=>'failed'], ['id'=>$photo_id,'photo_status'=>'watermarking'])` | `class-watermark-job.php:199` | Shutdown handler CAS |
| `$wpdb->update(photos, ['retry_count' => $next], ['id' => $photo_id])` | `class-watermark-job.php:531` | `bump_photo_retry_counter()` |
| CAS `UPDATE ... SET status = $to ... WHERE id = $album_id AND status = $from` | `class-state-machine.php:162` | `transition_album()` |
| CAS `UPDATE ... SET photo_status = $to ... WHERE id = $photo_id AND photo_status = $from` | `class-state-machine.php:279` | `transition_photo()` |
| `$wpdb->insert(albums, [...])` | `class-upload-controller.php:320` | New album creation |
| `$wpdb->update(albums, ['term_id'=>...], ['id'=>...])` | `class-upload-controller.php:376` | Persist term_id |
| `$wpdb->update(albums, [watermark_snapshot=>...], ['id'=>...])` | `class-upload-controller.php:399` | Persist snapshot |
| `$wpdb->update(albums, ['last_heartbeat'=>...], ['id'=>...])` | `class-upload-controller.php:698` | Refresh heartbeat in chunk |
| `$wpdb->insert(photos, [...])` | `class-upload-controller.php:1298` | Insert photo row |
| `$wpdb->delete(albums, ['id'=>...])` | `class-upload-controller.php:466` | `rollback_album()` |
| `UPDATE albums SET last_heartbeat = %s WHERE id = %d AND user_id = %d` | `class-heartbeat-controller.php:153` | Heartbeat refresh |
| `$wpdb->delete(photos, ['id'=>...])` | `class-cleanup-scheduler.php:438` | Delete expired photo row |
| `$wpdb->delete(albums, ['id'=>...])` | `class-cleanup-scheduler.php:601` | Delete empty album |
| `$wpdb->delete(albums, ['id'=>...])` | `class-album-controller.php:506` | Album delete |
| `DELETE FROM photos WHERE (album_id = %d) OR (...)` | `class-album-controller.php:484` | Bulk photo delete |
| `$wpdb->delete(photos, ['id'=>...])` | `class-album-controller.php:795` | `cleanup_unwatermarked_photos()` |
| `START TRANSACTION` / `COMMIT` / `ROLLBACK` | `class-album-controller.php:480-523` | Atomic delete |
| `$wpdb->delete(photos, ['id'=>...])` | `class-cleanup-scheduler.php:1759` | Delete stale failed photo |

---

## 7. Action Scheduler Hooks Used

### Scheduled hooks (outgoing via Action Scheduler)

| Function | Hook Name | File:Line | Purpose |
|---|---|---|---|
| `as_schedule_single_action(time() + DAY_IN_SECONDS, ...)` | `photolab_cleanup_expired_photos` | `class-cleanup-scheduler.php:154` | Self-scheduled next run in finally |
| `as_schedule_single_action(time() + DAY_IN_SECONDS, ...)` | `photolab_daily_cleanup` | `class-cleanup-scheduler.php:154` | Self-scheduled next run in finally |
| `as_schedule_single_action(time() + 300, ...)` | `photolab_recovery_scan` | `class-cleanup-scheduler.php:154` | Self-scheduled next run in finally |
| `as_schedule_single_action(time(), ...)` | `photolab_watermark_batch` | `class-cleanup-scheduler.php:1483` | Watermark retry enqueue |
| `as_unschedule_all_actions()` | `photolab_cleanup_expired_photos` | `class-cleanup-scheduler.php:172` | Deactivation cleanup |
| `as_unschedule_all_actions()` | `photolab_daily_cleanup` | `class-cleanup-scheduler.php:211` | Deactivation cleanup |
| `as_unschedule_all_actions()` | `photolab_recovery_scan` | `class-recovery-scheduler.php:119` | Deactivation cleanup |
| `as_has_scheduled_action()` | `any hook` | `class-cleanup-scheduler.php:118` | Idempotent guard in ensure_first_action |
| `as_next_scheduled_action()` | `photolab_watermark_batch` | `class-cleanup-scheduler.php:1445` | `is_album_job_pending()` |

### Registered AS callback hooks (incoming)

| Hook | Callback | Registered at |
|---|---|---|
| `photolab_watermark_batch` | `Watermark_Job::process_batch(int $album_id, array $photo_ids)` | `class-watermark-job.php:661` |
| `photolab_cleanup_expired_photos` | `Cleanup_Scheduler::cleanup_expired_photos()` | `class-cleanup-scheduler.php:91` |
| `photolab_daily_cleanup` | `Cleanup_Scheduler::run_daily_cleanup()` | `class-cleanup-scheduler.php:92` |
| `photolab_recovery_scan` | `Recovery_Scheduler::scan_and_recover()` | `class-recovery-scheduler.php:77` |

---

## 8. Every Class with Public/Static Methods

### `Photolab\Logger` (`includes/class-logger.php`)
*Constants:* `SOURCE = 'photolab'`, `DEFAULT_RETENTION_DAYS = 30`, `MIN_RETENTION_DAYS = 7`

| Method | Signature | Visibility |
|---|---|---|
| `log` | `(string $level, string $message, array $context = []): void` | public static |
| `debug` | `(string $message, array $context = []): void` | public static |
| `info` | `(string $message, array $context = []): void` | public static |
| `warning` | `(string $message, array $context = []): void` | public static |
| `error` | `(string $message, array $context = []): void` | public static |
| `critical` | `(string $message, array $context = []): void` | public static |
| `set_context` | `(string $key, mixed $value): void` | public static |
| `clear_context` | `(): void` | public static |
| `cleanup_old_logs` | `(): int` | public static |

---

### `Photolab\Admin_Notices` (`includes/class-admin-notices.php`)
*Constants:* `OPTION_KEY = 'photolab_critical_errors'`, `AJAX_ACTION = 'photolab_dismiss_notice'`

| Method | Signature | Visibility |
|---|---|---|
| `init` | `(): void` | public static |
| `add` | `(string $slug, string $message, string $type = 'error'): void` | public static |
| `remove` | `(string $slug): void` | public static |
| `clear_all` | `(): void` | public static |
| `render` | `(): void` | public static |
| `handle_dismiss` | `(): void` | public static |

---

### `Photolab\Database` (`includes/class-database.php`)
*Constants:* `DATABASE_VERSION = '1.4.0'`, `VERSION_OPTION = 'photolab_db_version'`

| Method | Signature | Visibility |
|---|---|---|
| `install` | `(): void` | public |
| `get_version` | `(): string` | public |
| `update_version` | `(string $version): void` | public |
| `maybe_update` | `(): void` | public |

---

### `Photolab\State_Machine` (`includes/class-state-machine.php`)
*Constants:* `ALBUM_IDLE = 'idle'`, `ALBUM_UPLOADING = 'uploading'`, `ALBUM_WATERMARKING = 'watermarking'`, `ALBUM_DELETING = 'deleting'`, `ALBUM_ABORTED = 'aborted'`, `PHOTO_UPLOADED = 'uploaded'`, `PHOTO_WATERMARKING = 'watermarking'`, `PHOTO_WATERMARKED = 'watermarked'`, `PHOTO_FAILED = 'failed'`, `PHOTO_DELETED = 'deleted'`

| Method | Signature | Visibility |
|---|---|---|
| `transition_album` | `(int $album_id, string $from, string $to, array $extra_data = []): bool` | public |
| `transition_photo` | `(int $photo_id, string $from, string $to, array $extra_data = []): bool` | public |
| `is_valid_transition` | `(string $entity, string $from, string $to): bool` | public static |
| `get_album` | `(int $album_id): ?object` | public |
| `get_photo` | `(int $photo_id): ?object` | public |

---

### `Photolab\Activator` (`includes/class-activator.php`)
*Constant:* `HTACCESS_CONTENT`

| Method | Signature | Visibility |
|---|---|---|
| `activate` | `(): void` | public static |
| `deactivate` | `(): void` | public static |
| `show_activation_errors` | `(): void` | public static |

---

### `Photolab\Admin` (`includes/class-admin.php`)

| Method | Signature | Visibility |
|---|---|---|
| `init` | `(): void` | public |
| `register_menu` | `(): void` | public |
| `enqueue_assets` | `(string $hook_suffix): void` | public |
| `render_page` | `(): void` | public |
| `notice_pretty_permalinks` | `(): void` | public |
| `notice_image_engine` | `(): void` | public |

---

### `Photolab\Lock` (`includes/class-lock.php`)

| Method | Signature | Visibility |
|---|---|---|
| `acquire` | `(string $key, int $timeout = 30): bool` | public static |
| `release` | `(string $key): void` | public static |
| `is_available` | `(): bool` | public static |

---

### `Photolab\Watermark_Processor` (`includes/class-watermark-processor.php`)

| Method | Signature | Visibility |
|---|---|---|
| `apply` | `(string $source_path, string $watermark_path, string $dest_path, array $context = []): bool\|string` | public static |

---

### `Photolab\Watermark_Job` (`includes/class-watermark-job.php`)
*Constant:* `DEFAULT_MAX_RETRIES = 5`

| Method | Signature | Visibility |
|---|---|---|
| `process_batch` | `(int $album_id, array $photo_ids): void` | public static |
| `generate_thumbnail_meta` | `(int $attachment_id, string $file_path): array` | public static |

---

### `Photolab\Cleanup_Scheduler` (`includes/class-cleanup-scheduler.php`)
*Constants:* `HOOK = 'photolab_cleanup_expired_photos'`, `DAILY_HOOK = 'photolab_daily_cleanup'`, `WATERMARK_HOOK = 'photolab_watermark_batch'`, `BATCH_SIZE = 50`, `PHOTO_RETRY_LIMIT = 5`, `STUCK_THRESHOLD_SECONDS = HOUR_IN_SECONDS`

| Method | Signature | Visibility |
|---|---|---|
| `init` | `(): void` | public |
| `ensure_first_action` | `(string $hook, int $interval, ?int $first_run = null): void` | public static |
| `ensure_first_daily_action` | `(): void` | public static |
| `schedule_next` | `(string $hook, int $interval): void` | public static |
| `unschedule` | `(): void` | public static |
| `unschedule_daily` | `(): void` | public static |
| `cleanup_expired_photos` | `(): void` | public |
| `run_daily_cleanup` | `(): void` | public |
| `recover_stuck_watermarking_photos` | `(array $context): int` | public |
| `retrigger_failed_photos` | `(array $context): array` | public |
| `recover_uploaded_on_aborted` | `(array $context): int` | public |
| `auto_settle_albums` | `(array $context): int` | public |
| `delete_stale_failed_photos` | `(array $context): int` | public |

---

### `Photolab\Download_Guard` (`includes/class-download-guard.php`)
*Constant:* `SOURCE = 'photolab-download-guard'`

| Method | Signature | Visibility |
|---|---|---|
| `init` | `(): void` | public static |
| `filter_download_path` | `(string $file_path, $product, string $download_id): string` | public static |

---

### `Photolab\Recovery_Scheduler` (`includes/class-recovery-scheduler.php`)
*Constants:* `HOOK = 'photolab_recovery_scan'`, `INTERVAL = 300`, `BATCH_SIZE = 100`, `HEARTBEAT_STALE_MIN = 5`, `NO_HEARTBEAT_GRACE_MIN = 10`

| Method | Signature | Visibility |
|---|---|---|
| `init` | `(): void` | public |
| `ensure_first_action` | `(): void` | public static |
| `unschedule` | `(): void` | public static |
| `scan_and_recover` | `(): void` | public |

---

### `Photolab\Upload_Controller` (`includes/rest/class-upload-controller.php`)
*Properties:* `$namespace = 'photolab/v1'`, `$rest_base = 'upload'`

| Method | Signature | Visibility |
|---|---|---|
| `register_routes` | `(): void` | public |
| `admin_permissions_check` | `(\WP_REST_Request $request): bool\|\WP_Error` | public |
| `start` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |
| `chunk` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |
| `status` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |
| `complete` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |

---

### `Photolab\Heartbeat_Controller` (`includes/rest/class-heartbeat-controller.php`)
*Properties:* `$namespace = 'photolab/v1'`, `$rest_base = 'upload'`

| Method | Signature | Visibility |
|---|---|---|
| `register_routes` | `(): void` | public |
| `admin_permissions_check` | `(\WP_REST_Request $request): bool\|\WP_Error` | public |
| `handle_heartbeat` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |

---

### `Photolab\Album_Controller` (`includes/rest/class-album-controller.php`)
*Properties:* `$namespace = 'photolab/v1'`, `$rest_base = 'albums'`

| Method | Signature | Visibility |
|---|---|---|
| `register_routes` | `(): void` | public |
| `admin_permissions_check` | `(\WP_REST_Request $request): bool\|\WP_Error` | public |
| `get_items` | `($request): \WP_REST_Response\|\WP_Error` | public |
| `delete_item` | `($request): \WP_REST_Response\|\WP_Error` | public |
| `reset_item` | `($request): \WP_REST_Response\|\WP_Error` | public |

---

### `Photolab\Photo_Controller` (`includes/rest/class-photo-controller.php`)
*Properties:* `$namespace = 'photolab/v1'`, `$rest_base = 'photos'`

| Method | Signature | Visibility |
|---|---|---|
| `register_routes` | `(): void` | public |
| `admin_permissions_check` | `(\WP_REST_Request $request): bool\|\WP_Error` | public |
| `get_watermark_status` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |

---

### `Photolab\Watermark_Controller` (`includes/rest/class-watermark-controller.php`)
*Properties:* `$namespace = 'photolab/v1'`, `$rest_base = 'watermark'`

| Method | Signature | Visibility |
|---|---|---|
| `register_routes` | `(): void` | public |
| `admin_permissions_check` | `(\WP_REST_Request $request): bool\|\WP_Error` | public |
| `upload` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |
| `update_position` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |
| `delete` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |

---

### `Photolab\Settings_Controller` (`includes/rest/class-settings-controller.php`)
*Properties:* `$namespace = 'photolab/v1'`, `$rest_base = 'settings'`

| Method | Signature | Visibility |
|---|---|---|
| `register_routes` | `(): void` | public |
| `admin_permissions_check` | `(\WP_REST_Request $request): bool\|\WP_Error` | public |
| `get_settings` | `(\WP_REST_Request $request): \WP_REST_Response\|\WP_Error` | public |

---

## 9. WP Options Used

| Option key | Type | Set/Get Location |
|---|---|---|
| `photolab_db_version` | string | `Database::VERSION_OPTION` |
| `photolab_critical_errors` | array | `Admin_Notices::OPTION_KEY` |
| `photolab_image_engine` | string | `Admin::notice_image_engine()`, `Activator::deactivate()` |
| `photolab_watermark_active` | bool | `Watermark_Controller`, `Admin::enqueue_assets()` |
| `photolab_watermark_url` | string | `Watermark_Controller`, `Settings_Controller` |
| `photolab_watermark_path` | string | `Watermark_Controller` |
| `photolab_watermark_position` | string | `Watermark_Controller`, `Watermark_Processor` |
| `photolab_watermark_max_retries` | int | (via filter `photolab_watermark_max_retries`) |
| `photolab_album_{$album_id}_price` | float | `Upload_Controller`, `Watermark_Job`, `Cleanup_Scheduler` |
| `photolab_watermark_attempt_{$album_id}` | int | `Watermark_Job` |
| `photolab_watermark_retry_{$photo_id}` | int | `Watermark_Job`, `Cleanup_Scheduler` |
| `photolab_watermark_notified_{$photo_id}` | int | `Watermark_Job`, `Cleanup_Scheduler` |
| `photolab_scheduler_migrated_v1` | bool | `photolab.php:144-151` (migration flag, set once) |
| `photolab_scheduler_migrated_photolab_recovery_scan` | bool | `class-recovery-scheduler.php:100-106` (per-hook migration, set once) |

### Transients used

| Transient key | TTL | Used where |
|---|---|---|
| `photolab_activation_errors` | 60s | `Activator` |
| `photolab_gd_only_warning` | 0 (no expiry) | `Activator`, `photolab_plugins_loaded()` |
| `photolab_audit_logged_{version}` | WEEK_IN_SECONDS | `photolab_plugins_loaded()` |
| `photolab_idempotent_{$key}` | DAY_IN_SECONDS | `Upload_Controller::chunk()` |
| `photolab_wm_status_{$album_id}` | 2s | `Photo_Controller::get_watermark_status()` |

---

## 10. File Inventory Summary

**20 PHP files total** (including tests):

| File | Lines | Classes | Public methods |
|---|---|---|---|
| `photolab.php` | 268 | 0 | 4 functions |
| `includes/class-logger.php` | 421 | Logger | 9 static |
| `includes/class-admin-notices.php` | 189 | Admin_Notices | 6 static |
| `includes/class-database.php` | 564 | Database | 4 instance |
| `includes/class-activator.php` | 326 | Activator | 3 static |
| `includes/class-admin.php` | 262 | Admin | 6 instance |
| `includes/class-state-machine.php` | 493 | State_Machine | 4 instance + 1 static |
| `includes/class-watermark-processor.php` | 428 | Watermark_Processor | 1 static |
| `includes/class-watermark-job.php` | 664 | Watermark_Job | 2 static |
| `includes/class-cleanup-scheduler.php` | 1768 | Cleanup_Scheduler | 14 (6 static + 8 instance) |
| `includes/class-recovery-scheduler.php` | 338 | Recovery_Scheduler | 4 (2 static + 2 instance) |
| `includes/class-download-guard.php` | 213 | Download_Guard | 2 static |
| `includes/class-lock.php` | 248 | Lock | 3 static |
| `includes/rest/class-upload-controller.php` | 1537 | Upload_Controller | 6 instance |
| `includes/rest/class-heartbeat-controller.php` | 265 | Heartbeat_Controller | 3 instance |
| `includes/rest/class-album-controller.php` | 855 | Album_Controller | 5 instance |
| `includes/rest/class-photo-controller.php` | 245 | Photo_Controller | 3 instance |
| `includes/rest/class-watermark-controller.php` | 329 | Watermark_Controller | 5 instance |
| `includes/rest/class-settings-controller.php` | 139 | Settings_Controller | 3 instance |
| `templates/admin-page.php` | 296 | (template) | -- |
| `tests/bootstrap.php` | 220 | (stubs + constants) | -- |
**Totals:** 16 custom classes, 1 template, 1 main plugin file (4 functions).

---

## 11. Test Suite Inventory

### 11.1 Test Configuration

| File | Purpose |
|---|---|
| `phpunit.xml.dist` | PHPUnit config: 2 suites (unit + integration), bootstrap per suite, cache in `.phpunit.cache/` |
| `tests/bootstrap.php` | Unit test bootstrap: loads all source files, defines WP/WC stubs (no real WP) |
| `tests/bootstrap-integration.php` | Integration bootstrap: loads WP+WC from `/tmp`, installs DB schema |
| `.env.testing` | Integration env vars: `WP_TESTS_DIR`, `WP_CORE_DIR`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_HOST`, `WC_DIR`, `WP_TABLE_PREFIX` |
| `phpstan.neon` | Level 6, scan path `includes/` + `templates/` + `photolab.php`, stubs from vendor |
| `bin/patches/abstract-testcase-patched.php` | Patched `WP_UnitTestCase_Base` (1889 lines) for PHPUnit 10 compatibility |

### 11.2 Unit Tests (19 test files, ~130 tests)

| Test File | Class Tested | Key Tests |
|---|---|---|
| `tests/Unit/ActivatorTest.php` | `Activator` | activate, deactivate, show_activation_errors |
| `tests/Unit/AdminNoticesTest.php` | `Admin_Notices` | add, remove, clear_all, render, handle_dismiss |
| `tests/Unit/AdminTest.php` | `Admin` | init, register_menu, enqueue_assets, render_page, notices |
| `tests/Unit/Album_ControllerTest.php` | `Album_Controller` | register_routes, permissions, get_items, delete_item, reset_item |
| `tests/Unit/ArchitectureTest.php` | All classes | Coverage guard: asserts every public method has >= 1 test |
| `tests/Unit/CleanupSchedulerTest.php` | `Cleanup_Scheduler` | init, cleanup_expired_photos, run_daily_cleanup, unschedule, retrigger, schedule_next, ensure_first_action (added +7 tests) |
| `tests/Unit/Download_GuardTest.php` | `Download_Guard` | init, filter_download_path |
| `tests/Unit/Heartbeat_ControllerTest.php` | `Heartbeat_Controller` | register_routes, permissions, handle_heartbeat |
| `tests/Unit/LockTest.php` | `Lock` | acquire, release, is_available |
| `tests/Unit/LoggerTest.php` | `Logger` | log levels, error, set_context, clear_context, cleanup_old_logs |
| `tests/Unit/MainPluginTest.php` | Functions in `photolab.php` | plugins_loaded, register_rest_routes, log_security_audit, notice_wc_missing |
| `tests/Unit/Photo_ControllerTest.php` | `Photo_Controller` | register_routes, permissions, get_watermark_status |
| `tests/Unit/Recovery_SchedulerTest.php` | `Recovery_Scheduler` | init, scan_and_recover, ensure_first_action, unschedule |
| `tests/Unit/Settings_ControllerTest.php` | `Settings_Controller` | register_routes, permissions, get_settings |
| `tests/Unit/StateMachineTest.php` | `State_Machine` | transition_album, transition_photo, is_valid_transition, get_album, get_photo (added +8: CAS, null check, invalid transitions) |
| `tests/Unit/Upload_ControllerTest.php` | `Upload_Controller` | register_routes, permissions, start, chunk, status, complete |
| `tests/Unit/WatermarkProcessorTest.php` | `Watermark_Processor` | apply |
| `tests/Unit/Watermark_ControllerTest.php` | `Watermark_Controller` | register_routes, permissions, upload, update_position, delete |
| `tests/Unit/WatermarkJobTest.php` | `Watermark_Job` | process_batch, generate_thumbnail_meta (added +8: batch, retry, thumbnail, finalise) |

### 11.3 Unit Test Bootstrap Stubs (`tests/bootstrap.php`, 815 lines)

| Category | What's Stubbed |
|---|---|
| **WordPress constants** | `ABSPATH`, `PHOTOLAB_*`, `KB_IN_BYTES`, `KB_IN_BYTES`, `MB_IN_BYTES`, `GB_IN_BYTES`, `MINUTE_IN_SECONDS`, `HOUR_IN_SECONDS`, `DAY_IN_SECONDS`, `WEEK_IN_SECONDS`, `OBJECT`, `OBJECT_K`, `ARRAY_A`, `ARRAY_N` |
| **$wpdb mock** | `prepare()`, `update()`, `get_row()`, `get_var()`, `get_results()`, `insert()`, `delete()`, `query()` — all no-op stubs |
| **WP core functions** | `apply_filters`, `add_action`, `add_filter`, `do_action`, `__`, `_e`, `_n`, `trailingslashit`, `untrailingslashit`, `get_option`, `update_option`, `delete_option`, `set_transient`, `get_transient`, `delete_transient`, `wp_upload_dir`, `wp_mkdir_p`, `get_bloginfo`, `sanitize_file_name`, `wp_basename`, `wp_unique_filename`, `wp_check_filetype`, `wp_insert_attachment`, `wp_delete_attachment`, `wp_delete_post`, `wp_insert_post`, `wp_update_post`, `get_post`, `set_post_thumbnail`, `get_attached_file`, `wp_get_image_editor`, `wp_generate_attachment_metadata`, `wp_update_attachment_metadata`, `current_time`, `wp_insert_term`, `wp_delete_term`, `term_exists`, `wp_set_object_terms`, `wp_get_post_terms`, `has_term`, `wp_mail`, `wp_image_editor_supports`, `wp_max_upload_size`, `rest_url`, `get_current_user_id`, `current_user_can`, `check_ajax_referer`, `wp_create_nonce`, `admin_url`, `wp_hash`, `wp_check_filetype_and_ext`, `wp_handle_upload`, `get_current_screen`, `get_admin_page_parent`, `register_setting`, `settings_fields`, `do_settings_sections`, `esc_js`, `esc_html`, `esc_html__`, `esc_html_e`, `esc_url`, `esc_attr`, `sanitize_text_field`, `sanitize_key`, `plugin_dir_path`, `plugin_dir_url`, `plugin_basename`, `register_activation_hook`, `register_deactivation_hook`, `deactivate_plugins`, `is_plugin_active`, `flush_rewrite_rules`, `wp_remote_get`, `wp_remote_post`, `wp_remote_retrieve_body`, `is_wp_error`, `wp_die`, `add_menu_page`, `wp_enqueue_style`, `wp_enqueue_script`, `wp_localize_script`, `wp_using_ext_object_cache`, `wp_cache_add`, `wp_cache_delete`, `wp_convert_hr_to_bytes`, `size_format`, `remove_all_filters`, `_doing_it_wrong` |
| **WP REST classes** | `WP_REST_Request`, `WP_REST_Response`, `WP_REST_Controller`, `WP_Error`, `register_rest_route`, `rest_ensure_response`, `rest_do_request` |
| **WooCommerce stubs** | `WC_Product_Simple` (set_name, set_virtual, set_downloadable, set_downloads, set_regular_price, set_status, set_category_ids, save, get_id), `wc_get_logger()`, `wc_get_image_size()`, `WC()->queue()` |
| **Action Scheduler stubs** | `as_schedule_single_action()`, `as_has_scheduled_action()`, `as_unschedule_all_actions()`, `as_next_scheduled_action()` |
| **Option store** | `$GLOBALS['_photolab_test_options']` array — get_option/update_option/delete_option read/write this |

### 11.4 Integration Tests (11 test files)

| Test File | What It Tests | Requires |
|---|---|---|
| `tests/Integration/AdminIntegrationTest.php` | Real WP hooks: menu registration, enqueue, admin notices, permalink check | WP + WC |
| `tests/Integration/AlbumLifecycleTest.php` | Full flow: upload -> watermark -> idle end-to-end | WP + WC + ImageMagick/GD |
| `tests/Integration/CleanupExpirationTest.php` | Expired photo cleanup via `Cleanup_Scheduler` | WP + WC + DB |
| `tests/Integration/DatabaseTest.php` | Schema creation, migrations, index verification | WP + DB |
| `tests/Integration/DownloadGuardIntegrationTest.php` | `woocommerce_product_file_download_path` filter on real WC | WP + WC |
| `tests/Integration/RecoveryScanTest.php` | Abort stale albums, release stuck deleting albums | WP + WC + DB |
| `tests/Integration/RestApiTest.php` | All REST endpoints (`photolab/v1`) against real WP REST | WP + WC |
| `tests/Integration/StateMachineIntegrationTest.php` | CAS transitions on real DB ($wpdb + MySQL) | WP + DB |
| `tests/Integration/UploadResilienceTest.php` | Crash recovery, retry, race condition during upload | WP + WC + DB |
| `tests/Integration/WatermarkProcessingTest.php` | `Watermark_Processor` with real GD library | WP + GD |
| `tests/Integration/WooCommerceIntegrationTest.php` | WC product creation, categories, downloadable files | WP + WC |

### 11.5 Running Tests

```bash
cd photolab

# Unit tests (no WP/WC needed)
composer run test -- --testsuite unit
# OR: vendor/bin/phpunit --testsuite unit

# Integration tests (needs local MySQL + WP + WC setup)
composer run test -- --testsuite integration
# OR: vendor/bin/phpunit --testsuite integration --bootstrap tests/bootstrap-integration.php

# All suites
composer run test

# All CI checks
composer run phpcs      # WordPress coding standards
composer run phpstan    # Static analysis level 6
```

### 11.6 Test Dependencies (composer.json require-dev)

| Package | Version | Purpose |
|---|---|---|
| `phpunit/phpunit` | ^10.5 | Test framework |
| `yoast/phpunit-polyfills` | ^2.0 | PHPUnit 10 compatibility for WP test suite |
| `wp-coding-standards/wpcs` | ^3.1 | PHPCS WordPress standards |
| `phpstan/phpstan` | ^2.2 | Static analysis |
| `php-stubs/wordpress-stubs` | ^7.0 | WP type stubs for PHPStan |
| `php-stubs/woocommerce-stubs` | ^3.8 | WC type stubs for PHPStan |

---

## 12. CI/CD Infrastructure

### 12.1 GitHub Actions Workflow (`.github/workflows/ci.yml`)

| Job | Runner | Triggers | What it does |
|---|---|---|---|
| `php` (matrix: 8.1, 8.2, 8.3) | `ubuntu-latest` | push to main, PR | composer install → phpcs → phpstan → unit tests |
| `integration` | `self-hosted` | PR only (non-draft) | install deps → setup DB → install WP test suite → patch abstract-testcase → run integration suite → publish JUnit results |
| `phpstan-review` | `ubuntu-latest` | PR only | Run PHPStan → pipe to reviewdog for inline PR comments |
| `phpcs-review` | `ubuntu-latest` | PR only | Run PHPCS → pipe to reviewdog for inline PR comments |
| `css` | `ubuntu-latest` | push to main, PR | npm ci → build Tailwind → verify output non-empty |

### 12.2 Integration Test Environment (self-hosted)

| Component | Path/Value | Notes |
|---|---|---|
| Runner | `/media/luke/TODOT/actions-runner/` | v2.335.1, systemd service |
| Service | `actions.runner.todotge-Photolab.photolab-runner.service` | auto-starts on boot |
| Agent name | `photolab-runner` | Registered to `todotge/Photolab` |
| MySQL | localhost, root, no password | DB: `wordpress_test`, prefix: `wptests_` |
| WP test suite | `/tmp/wordpress-tests-lib/` | Installed via `bin/install-wp-tests.sh`, trunk |
| WordPress core | `/tmp/wordpress/` | Latest, for integration boot |
| WooCommerce | `/tmp/woocommerce/` | Stable release from wordpress.org via svn |
| PHPUnit polyfills | `vendor/yoast/phpunit-polyfills` | v2.0, patches `WP_UnitTestCase_Base` |
| PHP | system PHP 8.x | Composer installed globally |
| Composer | `/usr/local/bin/composer` or `php composer.phar` | CI uses `php composer.phar` |

### 12.3 Helper Scripts

| Script | Purpose |
|---|---|
| `bin/install-wp-tests.sh` | Downloads WP core + test suite to `/tmp` (template from wp-cli) |
| `bin/install-wc-tests.sh` | svn export WooCommerce to `/tmp/woocommerce`, copies test helpers |
| `bin/install-wp-locale.sh` | One-shot: runs install-wp-tests + install-wc-tests |
| `bin/setup-runner.sh` | Downloads + configures self-hosted GitHub Actions runner |
| `bin/patches/abstract-testcase-patched.php` | Patched `WP_UnitTestCase_Base` — adapts PHPUnit 10 (`PHPUnit_Adapter_TestCase`) to WP test suite |

### 12.4 CI Gates (must pass on every push/PR)

1. **PHPCS** (`composer run phpcs`) — WordPress coding standards, `--warning-severity=0`
2. **PHPStan level 6** (`composer run phpstan`) — static type analysis
3. **Unit tests** (`composer run test -- --testsuite unit`) — PHP 8.1/8.2/8.3 matrix, pure PHP, no WP
4. **Integration tests** (self-hosted only, PR) — WP + WC + real DB
5. **CSS build** — Tailwind `npm run build:css`, output must be non-empty
6. **reviewdog** — PHPStan + PHPCS violations posted as inline comments on PR

### 12.5 Looper Integration

| Config file | `/home/luke/.looper/config.toml` |
|---|---|
| Project | `photolab` (`todotge/Photolab`) |
| Reviewer CI instructions | PHPCS, PHPStan, PHPUnit checks referenced in review rules |
| Auto-discovery | Reviewer auto-discovers PRs when `photosync-team` is requested |
| Fixer | Disabled by default |
| Planner | Enabled, triggered by `looper:plan` label |
| Worktree cleanup | Every 24h, max 10, 7-day retention |

Here is the complete compilation of every **actual WooCommerce API call** (not comments or string literals) in the Photolab plugin, organized by your 7 categories.

---

## 1. `WC_` Classes

| File | Line | Code |
|------|------|------|
| `.../includes/rest/class-upload-controller.php` | **1268** | `$product = new \WC_Product_Simple();` |
| `.../includes/rest/class-upload-controller.php` | **1288** | `$msg = is_wp_error( $product_id ) ? $product_id->get_error_message() : 'WC_Product::save() ha restituito un ID non valido.';` |
| `.../includes/class-download-guard.php` | **72** | `* Signature matches WooCommerce: ( string $file_path, WC_Product $product,` |
| `.../includes/class-download-guard.php` | **79** | `* @param mixed  $product     Product instance (WC_Product) or null in edge cases.` |

Only **`\WC_Product_Simple()`** is instantiated (line 1268). `WC_Product` appears only in docblocks/strings, never instantiated directly.

---

## 2. `wc_` Functions (actual PHP calls)

| File | Line | Code |
|------|------|------|
| `.../includes/class-logger.php` | **110** | `$logger = wc_get_logger();` |
| `.../includes/class-logger.php` | **217** | `$logger = wc_get_logger();` |
| `.../includes/class-logger.php` | **246** | `$logger = wc_get_logger();` |
| `.../includes/class-watermark-job.php` | **625** | `$size = wc_get_image_size( 'woocommerce_thumbnail' );` |
| `.../tests/bootstrap.php` | **163** | `if ( ! function_exists( 'wc_get_image_size' ) ) {` |
| `.../tests/bootstrap.php` | **164** | `function wc_get_image_size( $name ) {` |

Only **`wc_get_logger()`** (3 calls) and **`wc_get_image_size()`** (1 call in production, 1 mock in test bootstrap) are called.

Note: `wc_get_product()` is mentioned in a comment at `photolab.php` line 222 but never actually called.

---

## 3. `woocommerce_` Filters/Hooks

| File | Line | Code |
|------|------|------|
| `.../includes/class-download-guard.php` | **62** | `'woocommerce_product_file_download_path',` |
| `.../includes/rest/class-upload-controller.php` | **736** | `$saved_wc_hook = $wp_filter['woocommerce_after_product_object_save'] ?? null;` |
| `.../includes/rest/class-upload-controller.php` | **737** | `remove_all_filters( 'woocommerce_after_product_object_save' );` |
| `.../includes/rest/class-upload-controller.php` | **784** | `$wp_filter['woocommerce_after_product_object_save'] = $saved_wc_hook;` |

**`woocommerce_product_file_download_path`** -- registered via `add_filter()` in `Download_Guard::init()`, line 61-66. Callback is `Download_Guard::filter_download_path()`.

**`woocommerce_after_product_object_save`** -- saved/removed/restored as a performance optimization during chunk uploads. Not registered or fired by the plugin, but its removal affects third-party code.

---

## 4. `WC()` Singleton Calls

| File | Line | Code |
|------|------|------|
| `.../includes/class-cleanup-scheduler.php` | **1472** | `if ( ! function_exists( 'WC' ) || ! WC()->queue() ) {` |

Only **one** production guard call. The `photolab.php` line 137 comment (`WC()->queue() during a REST request`) is just documentation.

---

## 5. Product Post Type Operations (`wp_delete_post`)

No `wp_insert_post` calls exist in the plugin. Products are created via `WC_Product_Simple` OOP API + `$product->save()` (line 1285).

`wp_delete_post` appears **4 times** (all with `true` for force-delete):

| File | Line | Code |
|------|------|------|
| `.../includes/class-cleanup-scheduler.php` | **401** | `$result = wp_delete_post( $product_id, true );` |
| `.../includes/class-cleanup-scheduler.php` | **1756** | `wp_delete_post( $product_id, true );` |
| `.../includes/rest/class-upload-controller.php` | **1321** | `wp_delete_post( $product_id, true );` |
| `.../includes/rest/class-album-controller.php` | **427** | `$result = wp_delete_post( $product_id, true );` |
| `.../includes/rest/class-album-controller.php` | **792** | `wp_delete_post( $product_id, true );` |

Additionally, `wp_delete_attachment` is called alongside products in two places:

| File | Line | Code |
|------|------|------|
| `.../includes/class-cleanup-scheduler.php` | **417** | `$result = wp_delete_attachment( $attachment_id, true );` |
| `.../includes/rest/class-album-controller.php` | **417** | `$result = wp_delete_attachment( $attachment_id, true );` |

---

## 6. `product_cat` Taxonomy Operations

### `wp_insert_term` with `product_cat`

| File | Line | Code |
|------|------|------|
| `.../includes/rest/class-upload-controller.php` | **355** | `$term_result = wp_insert_term( $album_name, 'product_cat' );` |

### `wp_delete_term` with `product_cat`

| File | Line | Code |
|------|------|------|
| `.../includes/rest/class-upload-controller.php` | **470** | `$result = wp_delete_term( $term_id, 'product_cat' );` |
| `.../includes/rest/class-album-controller.php` | **460** | `$term_result = wp_delete_term( $term_id, 'product_cat' );` |
| `.../includes/class-cleanup-scheduler.php` | **538** | `$term_result = wp_delete_term( $term_id, 'product_cat' );` |

### `term_exists` with `product_cat`

| File | Line | Code |
|------|------|------|
| `.../includes/rest/class-upload-controller.php` | **351** | `$term_exists = term_exists( $album_name, 'product_cat' );` |

---

## 7. `wp_set_object_terms` Calls

**None found.** Zero calls to `wp_set_object_terms` exist anywhere in the Photolab plugin.

---

## Summary: What Needs Mocking in Tests

### Must-mock WooCommerce functions/classes (direct PHP calls):

| Dependency | Where called | Count |
|-----------|-------------|-------|
| `\WC_Product_Simple` | `class-upload-controller.php:1268` | 1 |
| `WC_Product::set_name()` / `set_virtual()` / `set_downloadable()` / `set_downloads()` / `set_regular_price()` / `set_status()` / `set_category_ids()` / `save()` | `class-upload-controller.php:1269-1285` | 8 methods on 1 instance |
| `wc_get_logger()` | `class-logger.php:110,217,246` | 3 |
| `wc_get_image_size()` | `class-watermark-job.php:625` | 1 |
| `WC()->queue()` | `class-cleanup-scheduler.php:1472` | 1 |
| `wp_delete_post($id, true)` | 4 files, 5 calls | 5 |
| `wp_delete_attachment($id, true)` | 2 files, 2 calls | 2 |
| `wp_insert_term(..., 'product_cat')` | `class-upload-controller.php:355` | 1 |
| `wp_delete_term($id, 'product_cat')` | 3 files, 3 calls | 3 |
| `term_exists(..., 'product_cat')` | `class-upload-controller.php:351` | 1 |
| `add_filter('woocommerce_product_file_download_path', ...)` | `class-download-guard.php:61-66` | 1 |
| `$wp_filter['woocommerce_after_product_object_save']` manipulation | `class-upload-controller.php:736,737,784` | 3 |

### No-mock-needed (already mocked in `tests/bootstrap.php`):

| Dependency | Bootstrap mock |
|-----------|---------------|
| `wc_get_image_size()` | Lines 163-167 |
| `wp_generate_attachment_metadata()` | Lines 138-157 |
| `wp_update_attachment_metadata()` | Lines 159-161 |

### Production `WC_Product` method chain (single-file sequence at `class-upload-controller.php:1268-1285`):

```php
$product = new \WC_Product_Simple();
$product->set_name( $photo_name );
$product->set_virtual( true );
$product->set_downloadable( true );
$product->set_downloads( array( array( 'name', 'file', 'id' ) ) );
$product->set_regular_price( (string) $price );
$product->set_status( 'publish' );
$product->set_category_ids( array( $term_id ) );
$product_id = $product->save();
```

This means tests need a `WC_Product_Simple` mock that supports these 8 `set_*` methods and returns an integer from `save()`.
