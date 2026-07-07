# STEP_FASI — Dettaglio Correzioni

## F1 — Transazione DELETE album (🔴 ✅)

**File:** `includes/rest/class-album-controller.php`

**Problema:** Crash tra DELETE photos e DELETE albums lascia album in `deleting` permanentemente.

**Step:**
1. ✅ Aggiungere `$wpdb->query('START TRANSACTION')` prima della DELETE photos
2. ✅ `$wpdb->query('COMMIT')` dopo DELETE albums
3. ✅ In caso di errore intermedio: `$wpdb->query('ROLLBACK')`
4. ✅ Controllo `false === $result` su entrambe le DELETE prima di COMMIT

**Dettaglio:** Wrapped le due DELETE in `START TRANSACTION`/`COMMIT`. Se photos DELETE fallisce → ROLLBACK + return WP_Error(500). Se albums DELETE fallisce → ROLLBACK + return WP_Error(500). Entrambi i path loggano l'errore e restituiscono 500. L'album resta nello stato `deleting` in cui era già entrato tramite CAS.

**Subordinate secondarie scoperte:**
- **F1a** `Cleanup_Scheduler::process_single_photo()` (line 436) + `maybe_delete_album()` (line 599): stesso pattern — DELETE photo row poi conditional DELETE album. Rischio minore (cron background, single-row delete). Non implementata in questa fase.

---

## F2 — JOIN su album_id in GET /albums (🟡 ✅)

**File:** `includes/rest/class-album-controller.php:193`

**Problema:** LEFT JOIN su `p.album_name = a.album_name` (string/varchar) invece di `p.album_id = a.id` (int indexed).

**Step:**
1. ✅ Cambiare JOIN da `ON p.album_name = a.album_name` a `ON p.album_id = a.id OR (p.album_id IS NULL AND p.album_name = a.album_name)`
2. Fallback per legacy rows già presente come OR

**Analisi subordinate:** Cleanup_Scheduler::cleanup_expired_photos() (line 297) usa già `album_id` con fallback album_name — corretto. Altri usi di album_name JOIN sono migration (class-database.php:336) non user-facing. Nessuna subordinata.

---

## F3 — Heartbeat in watermarking phase (🟡 ✅)

**File:** `includes/rest/class-upload-controller.php:676`

**Problema:** `chunk_locked()` aggiorna heartbeat solo per status `uploading`. Dopo il primo chunk che passa a `watermarking`, i chunk successivi non refreshano heartbeat.

**Step:**
1. ✅ Rimosso filtro `status => ALBUM_UPLOADING` dalla WHERE. `chunk_locked()` già valida che status sia uploading|watermarking. Basta `id = job_id`.
2. ✅ Stesso fix su `Heartbeat_Controller::handle_heartbeat_inner()` — rimosso status filter (basta `id + user_id` per matchare il record corretto).

**Verifica sicurezza:** Recovery_Scheduler scansiona solo album con status `uploading`, quindi heartbeat refresh su watermarking non causa falsi aborted. Il fix è conservativo.

**Subordinate scoperte e fixate inline:**
- **F3a** `Heartbeat_Controller::handle_heartbeat_inner()` (line 144-155) aveva lo stesso problema — rimosso status filter.
- **F3b** `Recovery_Scheduler::INTERVAL` 900→300 (5 min) con aggiornamento log/docblock.
- **F3c** `Cleanup_Scheduler::run_daily_cleanup_inner()` — rimosse chiamate duplicate a `recover_stuck_watermarking_photos()` (§6.1.2) e `retrigger_failed_photos()` (§6.1.3). Già gestite da Recovery_Scheduler ogni 5 min. Rimosse anche le voci `stuck_photos_reset`, `failed_retriggered`, `failed_exhausted` dal summary/log.

---

## F6 — Recovery foto `uploaded` su album `watermarking` (🟡 ✅)

**File:** `includes/class-cleanup-scheduler.php` (metodo `recover_stuck_watermarking_photos()`)

**Problema:** Foto in stato `uploaded` su album in stato `watermarking` non sono recuperate da nessuna recovery:
- `recover_stuck_watermarking_photos()` (§6.1.2) cerca solo foto in `watermarking` >1h
- `retrigger_failed_photos()` (§6.1.3) cerca solo foto in `failed`
- `cleanup_expired_photos()` cerca solo foto scadute

Se il batch AS non è mai partito o è fallito senza lasciare foto in `watermarking`, i prodotti WC pubblicati restano senza watermark per sempre.

**Step:**
1. ✅ Aggiungere query §6.1.2b per foto `uploaded` su album `watermarking`
2. ✅ Raggruppare per album e chiamare `enqueue_watermark_retry()` (esistente)
3. Watermark_Job fa il CAS `uploaded→watermarking` da sé — idempotente

**Subordinate:** Nessuna. La logica è auto-contenuta nel metodo esistente, chiamato ogni 5 min da Recovery_Scheduler.

---

## F4 — Stringe WP.org in inglese (🟢)

**Problema:** Stringhe italiane miste a inglesi nei REST controller.

**Step:**
1. Cercare `__(` in `includes/rest/class-upload-controller.php` e `class-album-controller.php`
2. Tradurre in inglese le stringhe italiane
3. Rigenerare .pot: `wp i18n make-pot photolab/ photolab/languages/photolab.pot --domain=photolab`

---

## F5 — wp_hash() per download IDs (🟢)

**File:** `includes/rest/class-upload-controller.php:1371`

**Step:**
1. Sostituire `'id' => md5($original_url)` con `'id' => 'pl_' . wp_hash($original_url)`
2. Prefisso `pl_` evita collisioni con altri plugin che usano wp_hash
