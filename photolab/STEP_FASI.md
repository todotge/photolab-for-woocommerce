# STEP_FASI — Dettaglio Correzioni v2.2.0

## F1 — Transazione DELETE album (🔴 ✅)

**File:** `includes/rest/class-album-controller.php`

**Problema:** Crash tra DELETE photos e DELETE albums lascia album in `deleting` permanentemente.

**Step:**
1. ✅ Aggiungere `$wpdb->query('START TRANSACTION')` prima della DELETE photos
2. ✅ `$wpdb->query('COMMIT')` dopo DELETE albums
3. ✅ In caso di errore intermedio: `$wpdb->query('ROLLBACK')`
4. ✅ Controllo `false === $result` su entrambe le DELETE prima di COMMIT

**Dettaglio:** Wrapped le due DELETE in `START TRANSACTION`/`COMMIT`. Se photos DELETE fallisce → ROLLBACK + return WP_Error(500). Se albums DELETE fallisce → ROLLBACK + return WP_Error(500). Entrambi i path loggano l'errore e restituiscono 500.

**Subordinate secondarie:**
- **F1a** `Cleanup_Scheduler::process_single_photo()` (line 436) + `maybe_delete_album()` (line 599): stesso pattern — DELETE photo row poi conditional DELETE album. Rischio minore (cron background, single-row delete). Non implementata.

---

## F2 — JOIN su album_id in GET /albums (🟡 ✅)

**File:** `includes/rest/class-album-controller.php:193`

**Problema:** LEFT JOIN su `p.album_name = a.album_name` (varchar) invece di `p.album_id = a.id` (int indexed).

**Step:**
1. ✅ Cambiare JOIN in `ON p.album_id = a.id OR (p.album_id IS NULL AND p.album_name = a.album_name)`
2. Fallback per legacy rows già presente come OR

**Subordinate:** Cleanup_Scheduler::cleanup_expired_photos() già usa album_id con fallback.

---

## F3 — Heartbeat in watermarking phase (🟡 ✅)

**File:** `includes/rest/class-upload-controller.php:676`, `class-heartbeat-controller.php:144`

**Problema:** `chunk_locked()` aggiorna heartbeat solo per status `uploading`. Dopo il primo chunk che passa a `watermarking`, i chunk successivi non refreshano heartbeat.

**Step:**
1. ✅ Rimosso filtro `status => ALBUM_UPLOADING` dalla WHERE in `chunk_locked()`. Già validato dal chiamante.
2. ✅ Stesso fix su `Heartbeat_Controller::handle_heartbeat_inner()` — rimosso `AND status = %s`.

**Subordinate fixate inline:**
- **F3a** Heartbeat_Controller: status filter rimosso
- **F3b** Recovery_Scheduler INTERVAL 900→300 (5 min)
- **F3c** Daily cleanup: rimosse chiamate duplicate §6.1.2 + §6.1.3

---

## F6 — Recovery foto `uploaded` su album `watermarking` (🟡 ✅)

**File:** `includes/class-cleanup-scheduler.php:923`

**Problema:** Foto in `uploaded` su album `watermarking` mai recuperate da nessuna recovery.

**Step:**
1. ✅ Aggiunta query §6.1.2b per foto `uploaded` su album `watermarking` in `recover_stuck_watermarking_photos()`
2. ✅ Raggruppate per album e chiamata `enqueue_watermark_retry()` (esistente)
3. Watermark_Job fa il CAS `uploaded→watermarking` da sé — idempotente

---

## F4 — Stringhe WP.org in inglese (🟢 ✅)

**Problema:** 27 stringhe italiane in 8 file PHP miste a inglese.

**Step:**
1. ✅ Tradotte tutte le stringhe italiane in inglese nei REST controller, admin, activator, main plugin
2. "Accesso non autorizzato" → "Access denied" (7 file)
3. "Album non trovato" → "Album not found" (3 file)
4. Altre stringhe italiane uniche tradotte singolarmente
5. `.pot` da rigenerare con `wp i18n make-pot` quando disponibile

---

## F5 — wp_hash() per download IDs (🟢 ✅)

**File:** `includes/rest/class-upload-controller.php:1371`

**Step:**
1. ✅ `md5($original_url)` → `'pl_' . wp_hash($original_url)`
2. Prefisso `pl_` evita collisioni con altri plugin

---

## S1 — Orphan WC product cleanup (🔴 ✅)

**File:** `includes/rest/class-upload-controller.php:1409-1415`

**Problema:** `WC_Product::save()` prima di `$wpdb->insert(photos)`. Se insert fallisce, WC product orfano.

**Step:**
1. ✅ Aggiunto `wp_delete_post($product_id, true)` nel ramo di errore dell'INSERT

---

## S2 — Validare term_id da client (🟠 ✅)

**File:** `includes/rest/class-upload-controller.php:672-683`

**Problema:** `$term_id` dal client non validato contro `album.term_id` salvato.

**Step:**
1. ✅ Guard `(int)$album->term_id !== $term_id → WP_Error 400` in `chunk_locked()`

---

## S3 — Save/restore WC hook filters (🟠 ✅)

**File:** `includes/rest/class-upload-controller.php:726-729,783-786`

**Problema:** `remove_all_filters('woocommerce_after_product_object_save')` permanente per tutta la richiesta.

**Step:**
1. ✅ `global $wp_filter` salvato prima di `remove_all_filters()`
2. ✅ Ripristinato dopo il loop dei file

---

## S4 — Cache watermark_position (🟠 ✅)

**File:** `includes/class-watermark-processor.php:64,172,303,382-393`

**Problema:** `get_option('photolab_watermark_position')` chiamato 3x per foto (2000 query per 2000 foto).

**Step:**
1. ✅ Aggiunto metodo `get_watermark_position()` con `static $position` cache
2. ✅ Sostituite tutte e 3 le chiamate dirette con `self::get_watermark_position()`

---

## S5 — Composite indexes DB (🟠 ✅)

**File:** `includes/class-database.php`

**Problema:** Missing composite indexes su query frequenti.

**Step:**
1. ✅ DATABASE_VERSION 1.3.0 → 1.4.0
2. ✅ Migration 1.4.0: `album_id_photo_status (album_id, photo_status)`
3. ✅ Migration 1.4.0: `published_expiration (published, expiration_date)`

---

## S6 — Chunked album DELETE (🟠 ✅)

**File:** `includes/rest/class-album-controller.php:380-438`

**Problema:** SELECT senza LIMIT carica 2000+ foto in memoria.

**Step:**
1. ✅ SELECT con `LIMIT 100 OFFSET %d`
2. ✅ `do { ... } while (count($photos) === $limit)` per processare in batch
3. ✅ `$offset += $limit` dopo ogni batch
4. ✅ `set_time_limit(120)` per foto (già presente)

---

## P1 — Recovery uploaded su aborted (🟢 ✅)

**File:** `includes/class-cleanup-scheduler.php:1569-1618`, `class-recovery-scheduler.php:270`

**Problema:** Quando Recovery_Scheduler abortisce un album, le foto già caricate (uploaded) non vengono processate.

**Step:**
1. ✅ Nuovo metodo `recover_uploaded_on_aborted()` in Cleanup_Scheduler
2. ✅ Query foto `uploaded` su album `aborted`, raggruppa per album, chiama `enqueue_watermark_retry()`
3. ✅ Chiamato da Recovery_Scheduler ogni 5 min (line 270)

---

## P2 — Auto-settle album (🟢 ✅)

**File:** `includes/class-cleanup-scheduler.php:1635-1695`, `class-recovery-scheduler.php:273`

**Problema:** Album in `watermarking` o `aborted` con tutte foto terminali non vengono mai settati a `idle`.

**Step:**
1. ✅ Nuovo metodo `auto_settle_albums()`: album con 0 foto in `uploaded`/`watermarking` → CAS a `idle`
2. ✅ Include cleanup snapshot watermark + delete price option
3. ✅ Chiamato da Recovery_Scheduler ogni 5 min (line 273)

---

## P3 — Preservare formato immagini PNG in Imagick (🟢 ✅)

**File:** `includes/class-watermark-processor.php:88-97`

**Problema:** `setImageFormat('jpeg')` forzato perdeva trasparenza PNG.

**Step:**
1. ✅ `$source_format = strtolower($imagick->getImageFormat())`
2. ✅ Compressione lossy solo se formato è JPEG/JPG/WebP
3. ✅ PNG/GIF preservati senza compressione

---

## P4 — Dead letter failed >7gg (🟢 ✅)

**File:** `includes/class-cleanup-scheduler.php:1730-1779`, `class-recovery-scheduler.php:276`

**Problema:** Foto in `failed` restano in DB per sempre su album idle/aborted.

**Step:**
1. ✅ Nuovo metodo `delete_stale_failed_photos()`: foto `failed` da >7gg su album idle/aborted
2. ✅ wp_delete_post + $wpdb->delete per ognuna
3. ✅ delete_option per retry + notified counters (G2)
4. ✅ Chiamato da Recovery_Scheduler ogni 5 min (line 276)

---

## G1 — Stuck in deleting (🔴 ✅)

**File:** `class-recovery-scheduler.php`

**Problema:** Album in `deleting` da >1h senza recovery.

**Step:**
1. ✅ Seconda query per `status = 'deleting' AND created_at < 1h ago`
2. ✅ Merge di `stuck_deleting` in `$stuck` per processing unificato
3. ✅ CAS secondario: `deleting→aborted` se `uploading→aborted` fallisce

---

## G2 — Orphan option counters (🟢 ✅)

**File:** `class-cleanup-scheduler.php:1771-1772` (in P4 loop)

**Problema:** `photolab_watermark_retry_{id}` e `photolab_watermark_notified_{id}` non puliti su dead letter.

**Step:**
1. ✅ `delete_option("photolab_watermark_retry_{$row->id}")`
2. ✅ `delete_option("photolab_watermark_notified_{$row->id}")`

---

## G3 — Orphan price option su abort (🟢 ✅)

**File:** `class-recovery-scheduler.php` (nel loop abort)

**Problema:** `photolab_album_{id}_price` non pulito quando album abortito.

**Step:**
1. ✅ `delete_option("photolab_album_{$album_id}_price")` dopo il log di abort

---

## AS — AS dispatch immediato (🟢 ✅)

**File:** `class-admin.php:125` + `class-upload-controller.php:1006`

**Problema:** I batch di watermark non partono finché WP-Cron non gira.

**Step:**
1. ✅ `ActionScheduler_QueueRunner::instance()->maybe_dispatch_async_request()` chiamato:
   - Su admin page load (class-admin.php) — copre ogni visita admin
   - Subito dopo enqueue di un watermark batch (class-upload-controller.php) — copre REST API

---

## IM — Performance Imagick (🟠 ✅)

**File:** `class-watermark-processor.php`

**Problema:** Imagick 2-5× più lento di GD nella codifica JPEG (usava FILTER_LANCZOS, progressive JPEG, qualità 85).

**Step:**
1. ✅ `FILTER_LANCZOS` → `FILTER_CATROM` (5× più veloce, qualità visiva comparabile)
2. ✅ `setInterlaceScheme(INTERLACE_NO)` → baseline JPEG (progressive era ~30% più lento)
3. ✅ Qualità 85 → 75 (Ok per watermark, matcha GD medium)
4. ✅ `setImageFormat('jpeg')` esplicito + `setImageCompression(COMPRESSION_JPEG)`
5. ✅ Preserva formato originale con `getImageFormat()` (PNG lossless)
6. ✅ Flush hack (load file→clear→destroy) → `Imagick::clearResources()` (0 I/O)
