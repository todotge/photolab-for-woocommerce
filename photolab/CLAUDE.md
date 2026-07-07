Photolab v2.2.0 — Self-Healing Upload & Watermark

Roadmap fasi implementative + stato corrente. Per flusso runtime, mappa moduli, vincoli, RC matrix → vedi `FASI.md`, `STEP_FASI.md`, `ANALISI_COMPLETA_EVENTI.md`.

---

## Quick Start

```bash
# Da plugin dir: /media/luke/TODOT/WorkInProgress/photolab/photolab/
php -l includes/class-watermark-job.php           # Lint singolo file PHP
node --check assets/js/admin.js                   # Syntax check JS
npm run build:css                                 # Rebuild Tailwind → assets/css/admin.css
npm run watch:css                                 # Watch templates/admin-page.php + admin.js
wp i18n make-pot photolab/ photolab/languages/photolab.pot --domain=photolab
./vendor/bin/phpcs --standard=WordPress photolab/ # Coding standards (se vendor/ presente)
```

Log WC: `WooCommerce > Status > Logs`. Source attivi: `photolab`, `photolab-fsm`, `photolab-upload`, `photolab-heartbeat`, `photolab-recovery`, `photolab-watermark-job`, `photolab-database`, `photolab-albums`, `photolab-audit`, `photolab-rate-limit` (FASE 4), `photolab-ownership` (FASE 4), `photolab-download-guard` (FASE 5), `photolab-idempotency` (FASE 5), `photolab-cleanup` (FASE 6), `photolab-lock` (FASE 8).

## Active files & endpoints (v2.2.0 stato corrente)

| Modulo | File | Hook / Route |
|---|---|---|
| FSM core | `includes/class-state-machine.php` | — |
| Migration | `includes/class-database.php` | `plugins_loaded` → `maybe_update()` (v1.4.0) |
| Heartbeat REST | `includes/rest/class-heartbeat-controller.php` | `POST /photolab/v1/upload/heartbeat` (no status filter) |
| Recovery cron | `includes/class-recovery-scheduler.php` | AS `photolab_recovery_scan` (300s). Scans `uploading` + `deleting` >1h → `aborted`. Chiama $cleanup::recover_stuck_watermarking_photos, retrigger_failed_photos, recover_uploaded_on_aborted, auto_settle_albums, delete_stale_failed_photos. |
| Cleanup cron (retention scaduti) | `includes/class-cleanup-scheduler.php` | AS `photolab_cleanup_expired_photos` (24h, v1) |
| **FASE 6 daily failsafe** | `includes/class-cleanup-scheduler.php` (esteso) | AS `photolab_daily_cleanup` (24h, primo run 03:00 UTC) — `run_daily_cleanup()`. Rimosse §6.1.2+§6.1.3 (gestite da Recovery ogni 5 min). |
| Upload REST | `includes/rest/class-upload-controller.php` | `POST /upload/start`, `/chunk`, `/complete`, `GET /status`. Validazione term_id. wp_hash() per download IDs. |
| Album REST | `includes/rest/class-album-controller.php` | `GET /albums` (JOIN album_id), `DELETE /albums/{id}` (transazione + LIMIT 100 batch), `POST /albums/{id}/reset` (accetta aborted + watermarking → idle, cleanup unwatermarked) |
| Watermark REST | `includes/rest/class-watermark-controller.php` | `POST /watermark`, `/watermark/position`, `DELETE /watermark` |
| Settings REST | `includes/rest/class-settings-controller.php` | `GET /settings` |
| **FASE 3 processor** | `includes/class-watermark-processor.php` | Statico. Imagick: CATROM filter, INTERLACE_NO, quality 75, preserva formato sorgente (PNG lossless, JPEG compresso). Static cache watermark_position. clearResources() invece di file-reload flush. |
| **FASE 3 job AS** | `includes/class-watermark-job.php` | AS hook `photolab_watermark_batch`, gruppo `photolab_album_{id}`. |
| **P1 recovery** | `includes/class-cleanup-scheduler.php` | `recover_uploaded_on_aborted()` — enqueue watermark per foto `uploaded` su album `aborted`. |
| **P2 auto-settle** | `includes/class-cleanup-scheduler.php` | `auto_settle_albums()` — `watermarking`/`aborted`→`idle` quando foto complete. |
| **P4 dead letter** | `includes/class-cleanup-scheduler.php` | `delete_stale_failed_photos()` — elimina WC product + DB row per foto `failed` da >7gg su album idle/aborted. |
| AS dispatch | `class-admin.php` + `enqueue_watermark_batch()` | `ActionScheduler_QueueRunner::maybe_dispatch_async_request()` su admin page + dopo ogni enqueue. |
| **FASE 3 stats REST** | `includes/rest/class-photo-controller.php` | `GET /photolab/v1/photos/watermark-status?album_id=X` |
| **FASE 5 download guard** | `includes/class-download-guard.php` | filter `woocommerce_product_file_download_path` (priority 10, 3 args) |
| **FASE 5 idempotency** | `includes/rest/class-upload-controller.php` (helpers) | header `Idempotency-Key` su `POST /upload/chunk`, transient TTL 24h |

---

## Stato Implementativo (aggiornato 2026-07-07, v2.2.0)

**Tutte le fasi completate. Plugin self-healing.**

| Fase | Stato | Note |
|------|-------|------|
| FASE 1 — Schema DB v2.0.0 | ✅ **Implementata** (v2.0.0) | DB schema bumpato a `1.2.0`. Migrazione idempotente in `Database::migrate_1_2_0_fsm()`. `albums.status` widened a `VARCHAR(20)` (no ALTER ENUM). Backfill `album_id` + `photo_status`. Vedi `class-database.php`. **Differenza dalla spec**: nessun dump in tabella `_backup` — la migrazione è idempotente e si appoggia all'object cache MySQL. |
| FASE 2 — FSM + CAS | ✅ **Implementata** (v2.0.0) | `Photolab\State_Machine` con whitelist colonne in `build_transition_sql()`. Endpoint `/upload/start`, `/upload/chunk`, `/upload/complete`, `DELETE /albums/{id}` migrati a CAS. |
| FASE 2.5 — Heartbeat + Recovery | ✅ **Implementata** (v2.2.0) | `Heartbeat_Controller` (POST `/upload/heartbeat`, status filter rimosso → heartbeat funziona su uploading+watermarking). `Recovery_Scheduler` (AS hook `photolab_recovery_scan` ogni **300s**). Scansione estesa a `deleting` >1h → `aborted` (G1). Delete option price su abort (G3). UI: Reset visibile anche per `watermarking`. Reset accetta `watermarking→idle` + cleanup foto unwatermarked. |
| FASE 3 — Watermark async | ✅ **Implementata** (v2.2.0) | `Watermark_Processor` (Imagick/GD/CLI). Imagick: CATROM filter (5× + veloce), INTERLACE_NO (baseline JPEG), quality 75, preserva formato sorgente (PNG lossless, JPEG compresso). Static cache `watermark_position` elimina N+1. `Imagick::clearResources()` invece di file-reload flush. `Watermark_Job::process_batch()` (AS hook `photolab_watermark_batch`, gruppo `photolab_album_{id}`). P1: `recover_uploaded_on_aborted()` enqueue watermark per foto `uploaded` su album abortiti. P2: `auto_settle_albums()` → `watermarking`/`aborted`→`idle` quando foto complete (cleanup snapshot + price option). F6: §6.1.2b recupera foto `uploaded` su album `watermarking`. Endpoint `GET /photos/watermark-status` + frontend polling 2s. AS dispatch non bloccante via `ActionScheduler_QueueRunner::maybe_dispatch_async_request()` su admin page + dopo enqueue. |
| FASE 4 — Multi-upload + rate limit | ✅ **Implementata** (v2.0.0) | Rate limit ≥3 job/utente in `/upload/start` → 429 (source `photolab-rate-limit`). Dedup `album_name+user_id` in flight (`uploading`/`watermarking`) → 409. Ownership check su TUTTI gli endpoint album: `/upload/start`, `/upload/chunk`, `/upload/complete`, `/upload/status`, `/upload/heartbeat`, `DELETE /albums/{id}`, `POST /albums/{id}/reset`, `GET /photos/watermark-status` (legacy `user_id=NULL` esente). AS group `photolab_album_{id}` da FASE 3. UI: badge status mappati (`Uploading`/`Processing`/`Aborted`/`Deleting`), Delete UI disabled per status non-`idle`/`aborted`, Reset visibile solo `aborted`, tooltip foto count. `userCanUpload` flag in `wp_localize_script` per disable preventivo form. |
| FASE 5 — Download guard + Idempotency | ✅ **Implementata** (v2.0.0) | `Download_Guard::init()` registra `woocommerce_product_file_download_path` (priority 10, 3 args). Lookup `photo_status` per `wc_product_id`: `watermarked` allow path, `uploaded`/`watermarking` `wp_die()` 425 "still being processed", `failed`/`deleted` `wp_die()` 410 "no longer available", row mancante (non-Photolab) no-op, DB error fail-OPEN + log error (no block legittimi su outage). `/upload/chunk` accetta header `Idempotency-Key` (regex `[A-Za-z0-9_-]{1,128}`, key invalida = trattata absent). Replay: `get_transient('photolab_idempotent_'.$key)` → cached payload + 200. Store: `set_transient(..., DAY_IN_SECONDS)` SOLO dopo response success. Senza header: comportamento invariato. Helper privati statici in `Upload_Controller`: `sanitise_idempotency_key`, `get_idempotent_response`, `store_idempotent_response`, `truncate_key_for_log`. |
| FASE 6 — Cleanup failsafe | ✅ **Implementata** (v2.0.0) | DB version → `1.3.0` (aggiunta `photos.updated_at` `ON UPDATE CURRENT_TIMESTAMP`). `Cleanup_Scheduler::run_daily_cleanup()` orchestra: §6.1.1 query `wp_actionscheduler_actions` per `photolab_watermark_batch` `in-progress`>1h (uso `COALESCE(last_attempt_gmt, scheduled_date_gmt)` perché `modified_gmt` non esiste in AS); §6.1.2 stuck `photo_status='watermarking' AND updated_at<UTC-1h` → CAS→failed + re-enqueue gated da `as_next_scheduled_action`; §6.1.3 `photo_status='failed'` JOIN `albums.status='watermarking'` → CAS failed→uploaded se retry option <5, altrimenti error+notify guard; §6.1.4 cleanup transient `_transient_timeout_photolab_idempotent_*` scaduti via `delete_transient()`; §6.1.5 filter `action_scheduler_retention_period` 7d top-level `photolab.php`; §6.2 orphan scan log-only (file disco vs DB attachment + photo rows con album_id mancante). Per-photo retry: option `photolab_watermark_retry_{photo_id}` bumped in `Watermark_Job` su CAS→failed, mirror `retry_count`, cleared su CAS→watermarked. Notifiche admin idempotenti via guard `photolab_watermark_notified_{photo_id}`. Schedulazione in `plugins_loaded` (`Cleanup_Scheduler::schedule_daily`); deactivation hook `unschedule_daily`. |
| FASE 7 — Chunk size + batch insert | ❌ Non implementata | Chunk size resta 5 (filtrabile via `apply_filters('photolab_chunk_size', 5)` come in v1). |
| FASE 8 — Redis lock | ✅ **Implementata** (v2.1.0) | `Photolab\Lock` con backend detection (filter → object cache → transient). Integrato in `Upload_Controller::chunk()`: lock dopo status guard, body in `chunk_locked()` private, release in `finally`. Lock key `photolab_chunk_{album_id}`, timeout 60s, HTTP 423 `album_locked` su busy. **Differenze dalla spec**: chunk body estratto in metodo privato per garantire release anche su return early o exception. Logger source `photolab-lock`: `acquire`=debug, busy=info, release=debug, release-fail=warning. |
| FASE 9 — Logging strutturato | 🟡 Parziale | Source `photolab-fsm` / `photolab-heartbeat` / `photolab-recovery` aggiunti. `Logger` invariato (no auto-context user/album). |
| FASE 10 — Test e validazione | ❌ Da eseguire | |

**Decisioni divergenti dalla spec originale (FASE 1+2+2.5+3):**
- `albums.status` è **`VARCHAR(20)`**, non ENUM. Motivo: dbDelta non sa ALTER ENUM in modo affidabile su shared host. `is_valid_transition()` valida i valori a livello PHP.
- `photos.photo_status` è anch'esso `VARCHAR(20)` per simmetria e flessibilità FASE 3.
- Whitelist colonne extra in `State_Machine::build_transition_sql()` — chiavi non in whitelist droppate silenziosamente. Difesa contro SQL injection via column name.
- `Recovery_Scheduler::scan_and_recover()` usa `UTC_TIMESTAMP()` non `NOW()` per coerenza con `current_time('mysql', true)` scritto dagli endpoint.
- Album legacy con `user_id = NULL` esenti dall'ownership check in `DELETE`/`reset` (dati pre-v2.0.0).
- Versione plugin bumpata a **`2.0.0`** in `photolab.php`. DB schema version `1.2.0` (incremento minor — nessun cambio breaking sul layer dati).
- **FASE 3** — `apply_watermark()` estratto da `Upload_Controller` in classe condivisa `Watermark_Processor::apply()` (statico). Eliminato da Upload_Controller, riusato da Watermark_Job.
- **FASE 3** — `/chunk` status guard accetta `uploading` E `watermarking`. Spec originale diceva solo `uploading`, ma con CAS al primo chunk l'album è già in `watermarking` per i chunk successivi. Set guard non blocca multi-chunk legittimi.
- **FASE 3** — `/upload/complete` no-op idempotente (CAS `uploading→idle` fallisce: l'album è già in `watermarking`). Cleanup snapshot + `delete_option(photolab_album_{id}_price)` spostati a `Watermark_Job::maybe_finalise_album()`.
- **FASE 3** — Watermark_Job riusa il `wc_product_id` già scritto dal chunk; il prodotto WC è creato sincrono (downloads + categoria), il thumbnail è settato async dopo compositing. Niente "draft" intermedio: il prodotto è `publish` da subito ma senza featured image fino al watermark. (Download guard FASE 5 bloccherà acquisti su `photo_status != 'watermarked'`.)
- **FASE 3** — Endpoint statistico è `GET /photos/watermark-status` (non `/photos/status`). Singola query con `COUNT(CASE …)` per minimizzare DB load durante polling.
- **FASE 3 — GD memory guard + qualità dinamica (sessione 2026-07, non nella spec originale)**: `Watermark_Processor::apply()` path GD stima `width×height×4×1.6` prima di `imagecreatefrom*()` e fallisce con errore esplicito se supera la memoria residua (`wp_convert_hr_to_bytes(ini_get('memory_limit')) - memory_get_usage(true)`) — previene OOM fatale dentro la chiamata di decode su foto ad alta risoluzione (36MP stimati ~217MB, già al limite del `memory_limit` minimo 256MB dichiarato). Qualità output JPEG/WebP dinamica (85/80/75 per pixel count >6M/>2M/meno) invece di 90 fisso — riduce dimensione file proporzionalmente alla risoluzione sorgente, non riduce la memoria di picco.
- **FASE 3 — ImageMagick CLI fallback (sessione 2026-07-05, v2.1.6)**: terzo engine dopo Imagick PHP e prima di GD. Auto-rileva `convert` via `exec('which convert')`. Se presente, lo usa via `proc_open()` con array di argomenti (no shell injection). Più veloce di GD per foto grandi. Su franz/palmbeach non disponibile — cade su GD.
- **FASE 3 — `wp_generate_attachment_metadata()` (sessione 2026-07-05, v2.1.7)**: revert decisione originale di saltarlo. Chiamato dopo `set_post_thumbnail()` in `Watermark_Job::process_batch_inner()`. Senza metadati, le immagini prodotto WooCommerce non appaiono nel frontend (catalogo, categoria, pagina singola) anche se il file esiste ed è servito.
- **FASE 4** — Ownership check esteso a `/upload/status` (mancante in spec originale). Logger source granulari `photolab-rate-limit` + `photolab-ownership`. UI side: status label mapping per badge, Delete button styling disabled (cursor-not-allowed gray) per status `uploading`/`watermarking`/`deleting`. `userCanUpload` flag computed server-side in `Admin::user_can_upload()` per pre-disable form quando rate limit raggiunto.
- **FASE 5** — Filter usato è `woocommerce_product_file_download_path` (NON `woocommerce_downloadable_file_download_url` — quello arriva troppo tardi nel ciclo download). DB error in lookup `photo_status` = fail-OPEN (path invariato + log `error`), non fail-closed: outage infra non deve bloccare download legittimi. Idempotency-Key sanitise stretto (regex 128 char) → key invalida trattata come absent (no error 400). Transient store SOLO dopo response success: failure mid-chunk → no transient → retry valido riprocessa. Logger usa `Logger::debug/info/warning/error`, NON `Logger::log` (che non esiste nel codice — la spec era ambigua su questo).
- **FASE 6** — DB version bumpata a `1.3.0`. Spec 6.1.2 cita `updated_at` ma la colonna non esisteva: aggiunta con `ON UPDATE CURRENT_TIMESTAMP` così MySQL la mantiene fresca senza modifiche al codice CAS. Spec 6.1.1 cita `modified_gmt` su `wp_actionscheduler_actions`: colonna non esiste — usato `COALESCE(last_attempt_gmt, scheduled_date_gmt)`. Spec 6.1.1 dice "marca failed": evitato (AS gestisce internamente lifecycle; force-fail manuale racerebbe con worker AS). Per-photo retry counter implementato come WP option (option `photolab_watermark_retry_{photo_id}`, mirror in `wp_Photolab_photos.retry_count`) bumped da `Watermark_Job::bump_photo_retry_counter()` nel branch catch (NON da `Cleanup_Scheduler` come scelta della spec — più atomico ed evita race tra worker e cleanup). Cleanup legge l'option in §6.1.3 per decidere il budget. `Watermark_Job` cancella `retry_*` + `notified_*` su CAS→`watermarked` per evitare accumulo. Filter `action_scheduler_retention_period` registrato a top-level in `photolab.php` (NON dentro `Cleanup_Scheduler::init`) così AS lo trova su ogni request, non solo dopo l'init del cleanup. Logger usa `Logger::info/debug/warning/error` (NON `Logger::log` come citato dalla spec — non esiste nel codice). Notifiche admin guard-ate da option `photolab_watermark_notified_{photo_id}` per evitare spam.
- **FASE 6 — bugfix sessione 2026-07 (v2.1.2→2.1.5, verificati live su franz.santacruzfotolab.com)**: (1) §6.1.3 `failed→uploaded` era CAS-illegale — `State_Machine::ALLOWED_TRANSITIONS['photo'][PHOTO_FAILED]` non includeva `PHOTO_UPLOADED`, quindi il retry giornaliero era dead code silenzioso; aggiunto `PHOTO_UPLOADED` alla whitelist. (2) `cleanup_expired_photos_inner()` joinava per `album_name` invece di `album_id`, e il gate `status='idle'` escludeva per sempre album `watermarking`/`aborted` — ora join `album_id`-first (fallback name per legacy `NULL`) + gate `status IN ('idle','aborted')`. (3) `expiration_date` scritta senza tempo esplicito finiva con l'ora della request in tz PHP default anziché UTC midnight, poi confrontata con MySQL `NOW()` (tz server, +2h da UTC misurato) — ora scrittura forzata `00:00:00 UTC`, lettura cron via `current_time('mysql', true)`. (4) **`Cleanup_Scheduler::schedule()`/`schedule_daily()` e `Recovery_Scheduler::schedule()` NON girano più inline su `plugins_loaded`** — chiamate troppo presto, `as_schedule_recurring_action()` falliva silenziosamente (return `0`, mai eccezione, mai controllato prima). Ora agganciate a `add_action('action_scheduler_init', ...)`. `init()` (registrazione callback hook) resta su `plugins_loaded`. Vedi anche `Watermark_Job::process_batch_inner()`: un `throw` prematuro nel `catch` del loop saltava `maybe_finalise_album()` quando l'ultima foto di un batch falliva, bloccando l'album in `watermarking` per sempre (Delete disabilitato finché non `idle`/`aborted`) — ora l'eccezione è raccolta e rilanciata solo dopo che il loop e `maybe_finalise_album()` sono completati.

---

---

## Riepilogo Decisioni Architetturali

- **Watermark asincrono via `WC_Queue` (Action Scheduler)** — `/chunk` non applica più watermark; enqueue job background.
- **FSM (Finite State Machine)** — stati espliciti album: `idle → uploading → watermarking → idle` + stati recovery: `uploading → aborted → idle`. Stati foto: `uploaded → watermarking → watermarked` (+ `failed`, `deleted`).
- **CAS (Compare-And-Swap)** — tutte le transizioni di stato atomiche: `UPDATE ... SET status=$to WHERE id=$id AND status=$from`, `affected_rows` verificato sempre.
- **Multi-upload parallelo** — upload simultanei su **album diversi** permessi; stesso album bloccato da CAS.
- **Redis opzionale** — distributed lock solo se disponibile, con fallback su CAS + transazioni DB.
- **Ownership** — `user_id` su tabella album, verificato in ogni endpoint.
- **Rate limit** — max 3 upload concorrenti per utente.
- **Chunk size aumentabile** — default 10 file (filtrabile), modificabile da impostazioni.
- **Recovery automatica album bloccati** — heartbeat client (30s) + cron recovery server-side (15 min) + reset manuale. Stato `aborted` introdotto per album orfani recuperabili.

---

## Schema DB Target (v2.0.0) — SPEC STORICA

> ⚠️ **Spec divergente dall'implementazione reale.** Schema effettivo: `albums.status` e `photos.photo_status` sono **`VARCHAR(20)`**, non ENUM (dbDelta non sa ALTER ENUM in modo affidabile su shared host). Validazione enum-like a livello PHP via `State_Machine::is_valid_transition()`. Per schema reale, vedi `class-database.php` (`install()` + `migrate_1_2_0_fsm()`) e `../CLAUDE.md` sezione "Database".

```sql
CREATE TABLE wp_photolab_albums (
  id                  mediumint(9)  NOT NULL AUTO_INCREMENT,
  album_name          varchar(255)  NOT NULL,
  user_id             bigint(20)    NOT NULL,
  term_id             bigint(20)    DEFAULT NULL,
  status              enum('idle','uploading','watermarking','deleting','aborted') DEFAULT 'idle',
  watermark_snapshot  varchar(500)  DEFAULT NULL,
  expiration_date     datetime      DEFAULT NULL,
  upload_started_at   datetime      DEFAULT NULL,
  last_heartbeat      datetime      DEFAULT NULL,
  aborted_at          datetime      DEFAULT NULL,
  created_at          datetime      DEFAULT CURRENT_TIMESTAMP,
  updated_at          datetime      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY album_name_status (album_name, status),
  KEY user_status (user_id, status),
  KEY status (status),
  KEY last_heartbeat (last_heartbeat)
);

CREATE TABLE wp_photolab_photos (
  id                mediumint(9)  NOT NULL AUTO_INCREMENT,
  album_id          mediumint(9)  NOT NULL,
  album_name        varchar(255)  NOT NULL,
  photo_name        varchar(255)  NOT NULL,
  photo_price       decimal(10,2) NOT NULL,
  photo_status      enum('uploaded','watermarking','watermarked','failed','deleted') DEFAULT 'uploaded',
  file_url          varchar(500)  NOT NULL,
  watermark_url     varchar(500)  DEFAULT NULL,
  file_hash         varchar(64)   NOT NULL,
  expiration_date   datetime      DEFAULT NULL,
  wc_product_id     bigint(20)    DEFAULT NULL,
  attachment_id     bigint(20)    DEFAULT NULL,
  wc_product_status enum('publish','draft') DEFAULT 'publish',
  created_at        datetime      DEFAULT CURRENT_TIMESTAMP,
  updated_at        datetime      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY file_hash_album (file_hash, album_name),
  KEY album_status (album_id, photo_status),
  KEY album_name (album_name),
  KEY wc_product (wc_product_id)
);
```

**Campi recovery in `wp_photolab_albums`:**
- `upload_started_at` — scritto in `/upload/start`. Usato da recovery cron per album senza heartbeat (crash immediato prima del primo battito).
- `last_heartbeat` — aggiornato dal client ogni 30s durante upload. NULL = mai ricevuto (pre-v2.0 o crash istantaneo).
- `aborted_at` — timestamp transizione `uploading → aborted`. Per audit e UI.

---

## FSM — Transizioni di Stato

### Album

```
idle ──────────────────────────────► uploading ──► watermarking ──► idle
 ▲                                      │                            │
 │                                      │ (recovery: timeout         │
 │                                      │  heartbeat scaduto)        │
 │                                      ▼                            │
 │                                   aborted ◄───────────────────────┘
 │                                      │
 │                                      │ (reset manuale / delete)
 └──────────────────────────────────────┘
 
idle ──► deleting
```

**Transizioni consentite:**

| Da | A | Trigger |
|---|---|---|
| `idle` | `uploading` | `/upload/start` CAS |
| `uploading` | `watermarking` | Ultimo chunk inviato, AS enqueued |
| `uploading` | `idle` | `/upload/complete` senza file processati |
| `uploading` | `aborted` | Recovery cron (heartbeat timeout) |
| `watermarking` | `idle` | AS job completato (tutte foto watermarked) |
| `aborted` | `idle` | `POST /albums/{id}/reset` (manuale admin) |
| `aborted` | `deleting` | `DELETE /albums/{id}` |
| `idle` | `deleting` | `DELETE /albums/{id}` |

### Foto

```
uploaded → watermarking → watermarked
         ↘ failed
watermarking → failed
failed → watermarking  (retry AS, max 5)
* → deleted
```

---

## FASE 1 — Schema DB v2.0.0 + Migrazione

**Obiettivo:** Aggiornare schema database con nuovi campi, indici e stato `aborted`.

**Cosa implementare:**
- Nuova colonna `photo_status` in `wp_photolab_photos` (enum: `uploaded`, `watermarking`, `watermarked`, `failed`, `deleted`). Default: `uploaded`.
- Nuova colonna `wc_product_status` (enum: `publish`, `draft`). Default: `publish`.
- Nuova colonna `user_id` in `wp_photolab_albums`.
- Nuova colonna `album_id` in `wp_photolab_photos` (FK implicita su `wp_photolab_albums.id`).
- Nuove colonne recovery in `wp_photolab_albums`: `upload_started_at`, `last_heartbeat`, `aborted_at`.
- Enum `status` in `wp_photolab_albums` esteso con `'aborted'`.
- Indici: `album_status`, `user_status`, `last_heartbeat`.
- Migrazione automatica da v1.1.0 a v2.0.0 in `Database::maybe_update()`:
  - `ALTER TABLE ADD COLUMN` per tutti i nuovi campi.
  - Popolare `photo_status`: `'watermarked'` se `watermark_url IS NOT NULL`, altrimenti `'uploaded'`.
  - Popolare `album_id` da JOIN su `album_name`.
  - Popolare `user_id` con `0` per dati esistenti (admin migration).
  - Lasciare `upload_started_at`, `last_heartbeat`, `aborted_at` a NULL per record esistenti.

**Vincoli:**
- Non perdere dati esistenti. Backup automatico prima della migrazione (dump tabella in `wp_photolab_photos_backup`).
- Loggare ogni step con `wc_get_logger()`.

**Log:** source `'photolab-migration'`.

**Output atteso:**
- [ ] `class-database.php` aggiornato con `migrate_2_0_0()`.
- [ ] Schema verificato con `SHOW CREATE TABLE`.
- [ ] Dati esistenti preservati e migrati correttamente.

---

## FASE 2 — FSM + CAS Pattern (Core Logic)

**Obiettivo:** Implementare FSM con transizioni CAS atomiche, incluse transizioni recovery.

**Cosa implementare:**

### 2.1 — Classe `State_Machine`
- Classe `Photolab\State_Machine` con costanti per ogni stato.
- `transition_album($album_id, $from, $to): bool` — CAS: `UPDATE ... SET status=$to WHERE id=$id AND status=$from`. Ritorna `true` se `affected_rows=1`, `false` altrimenti.
- `transition_photo($photo_id, $from, $to): bool` — analogo per foto.
- `is_valid_transition($entity, $from, $to): bool` — valida transizioni consentite dalla matrice FSM.

### 2.2 — Refactor `/upload/start`
- CAS: `UPDATE SET status='uploading', upload_started_at=NOW() WHERE status='idle'`.
- Se `affected_rows=0` → 409 Conflict.
- Scrive `user_id = get_current_user_id()`.
- Rate limit check (vedi FASE 4).

### 2.3 — Refactor `/upload/chunk` _(implementato in FASE 3)_
- Per ogni file: `INSERT` con `photo_status='uploaded'`.
- **NON** applica watermark (rimosso — spostato in AS).
- Dopo loop: CAS `UPDATE album SET status='watermarking' WHERE status='uploading'`.
- Enqueue AS job per batch watermark.

> Spec originale FASE 2.3 prevedeva "INSERT con `photo_status='uploaded'`" già in FASE 2. In implementazione reale FASE 2 ha mantenuto watermark sincrono (`photo_status='watermarked'` direttamente). Spostamento ad async + INSERT con `'uploaded'` è avvenuto in FASE 3.

### 2.4 — Refactor `/upload/complete`
- Verifica album in `watermarking` o `uploading`.
- Se `watermarking` → AS già enqueued, rispondi con stato corrente.
- Se `uploading` → transizione a `idle` (nessun file processato).
- Elimina `watermark_snapshot` temp.

### 2.5 — Refactor `DELETE /albums/{id}`
- Verifica `user_id` ownership.
- CAS: `UPDATE SET status='deleting' WHERE status IN ('idle','aborted')`. Se `affected_rows=0` → 409 con stato corrente (album in `uploading` o `watermarking` non eliminabile).
- Cascade delete foto (via `album_id`).

**Vincoli:**
- Tutte transizioni usano `$wpdb->query()` + `$wpdb->prepare()`.
- Verificare sempre `affected_rows` dopo ogni UPDATE/DELETE CAS.

**Log:** source `'photolab-fsm'`. Loggare: transizione, risultato, `affected_rows`, fallimenti.

**Output atteso:**
- [ ] Classe `State_Machine` funzionante con matrice transizioni completa (incluso `aborted`).
- [ ] Tutti endpoint REST aggiornati con CAS.
- [ ] Test: doppio `/start` stesso album → 409.

---

## FASE 2.5 — Recovery: Heartbeat + Cron Scan

**Obiettivo:** Recovery automatica per album bloccati in `uploading` da crash browser/server. Meccanismo primario server-side, heartbeat client come segnale vitale.

**Dipende da:** FASE 1 (campi `last_heartbeat`, `upload_started_at`, `aborted_at`, stato `aborted`), FASE 2 (FSM con transizione `uploading → aborted`).

### 2.5.1 — Endpoint `POST /photolab/v1/upload/heartbeat`

**Parametri:** `{ job_id }` (ID album).

**Logica server:**
```
UPDATE wp_photolab_albums
SET last_heartbeat = NOW()
WHERE id = {album_id}
AND status = 'uploading'
AND user_id = get_current_user_id()
```
- `affected_rows=1` → risponde `{ ok: true }`.
- `affected_rows=0` → album non più in `uploading` (abortito o completato) → risponde `{ aborted: true }`.

**Sicurezza:** stesso `permission_callback` (`manage_options`) + nonce `wp_rest` di tutti gli altri endpoint.

### 2.5.2 — Heartbeat lato frontend (`admin.js`)

Modifiche minimali a `admin.js`:
- Avvia intervallo 30s dopo `/upload/start` ricevuto.
- Ogni 30s: `POST /upload/heartbeat` con `{ job_id }`.
- Se risposta `{ aborted: true }`: ferma loop upload, mostra alert "Upload interrupted by server — refresh to retry".
- Ferma intervallo su: risposta `/upload/complete`, risposta `{ aborted: true }`, errore non recuperabile.

### 2.5.3 — AS Task `photolab_recovery_scan`

**Frequenza:** ogni 15 minuti (schedulato in `plugins_loaded` via Action Scheduler).  
**NON** unificato con `photolab_daily_cleanup` — frequenza diversa, responsabilità diversa.

**Logica rilevazione album abbandonato:**
```sql
SELECT id FROM wp_photolab_albums
WHERE status = 'uploading'
AND (
  (last_heartbeat IS NULL AND upload_started_at < NOW() - INTERVAL 10 MINUTE)
  OR
  (last_heartbeat IS NOT NULL AND last_heartbeat < NOW() - INTERVAL 5 MINUTE)
)
```

Spiegazione soglie:
- `last_heartbeat IS NULL + 10 min`: copre crash immediato (prima del primo battito) con margine per `/start` + primo chunk lento su hosting condiviso.
- `last_heartbeat + 5 min`: 10 battiti mancati consecutivi (heartbeat ogni 30s) → browser chiuso con certezza.

**Logica recovery per ogni album trovato:**
1. CAS: `UPDATE SET status='aborted', aborted_at=NOW() WHERE id=$id AND status='uploading'`.
2. Se `affected_rows=0` → album già cambiato (altro processo) → skip.
3. Se `affected_rows=1`:
   - Elimina `watermark_snapshot` file fisico (se esiste).
   - `Logger::log('warning', 'Album aborted by recovery scan', ['album_id' => $id])`.
   - NON toccare foto già caricate — prodotti WC esistenti rimangono validi.

**Efficienza:** query su `wp_photolab_albums` (≤ centinaia righe), non su `wp_photolab_photos`. Indice su `status` + `last_heartbeat`. O(album_bloccati), non O(foto_totali).

### 2.5.4 — Endpoint `POST /photolab/v1/albums/{id}/reset`

Reset manuale admin: riporta album da `aborted` a `idle`.

**Logica:**
1. Verifica ownership (`user_id`).
2. CAS: `UPDATE SET status='idle', aborted_at=NULL WHERE id=$id AND status='aborted'`.
3. `affected_rows=0` → 409 (album non in `aborted`).
4. Ritorna `{ ok: true, new_status: 'idle' }`.

Dopo reset: utente può fare nuovo upload sullo stesso album (foto già caricate rimangono) o eliminarlo.

### 2.5.5 — UI per stato `aborted`

**Tabella "Galleries Status":**
- Badge rosso "Aborted" per album con `status='aborted'`.
- Tooltip/testo: "Upload interrupted — N photos uploaded before abort".
- Azioni disponibili nella riga:
  - **Reset** → `POST /albums/{id}/reset` → riporta a `idle`
  - **Delete** → `DELETE /albums/{id}` (già accetta `aborted` dopo fix FASE 2 §2.5)

### 2.5.6 — Foto parziali (album abortiti)

Album abortito può avere foto già caricate con `wc_product_id` valido — sono prodotti WC funzionanti, non orfane. Non eliminare automaticamente.

File fisici watermarked senza `attachment_id` in DB (Imagick crashato a metà file): gestiti dal task `photolab_daily_cleanup` (FASE 6 §6.3) — confronta file disco con attachment DB per album in `aborted`.

**Log:** source `'photolab-recovery'`.

**Output atteso:**
- [ ] Endpoint heartbeat funzionante.
- [ ] Album bloccato rilevato e `aborted` entro 15 min da crash.
- [ ] Badge UI "Aborted" visibile in tabella.
- [ ] Reset manuale riporta a `idle`, upload successivo funziona.
- [ ] Nessun falso positivo su upload lenti ma attivi (heartbeat mantiene alive).

---

## FASE 3 — Watermark Asincrono via WC_Queue _(✅ IMPLEMENTATA)_

**Obiettivo:** Spostare watermarking fuori dal loop sincrono di `/chunk` in job Action Scheduler.

> Stato corrente: vedi tabella "Active files & endpoints" in cima e tabella "Stato Implementativo". Differenze dalla spec: `apply_watermark()` estratto in `Watermark_Processor` (classe condivisa); status guard `/chunk` accetta sia `uploading` che `watermarking` (multi-chunk); `/upload/complete` no-op idempotente; cleanup snapshot/price spostato a `Watermark_Job::maybe_finalise_album()`.

**Cosa implementare:**

### 3.1 — Job handler watermark
- Classe `Photolab\Watermark_Job` con metodo statico `process_batch($album_id, array $photo_ids)`.
- Registrata via `add_action('photolab_watermark_batch', ...)`.
- Per ogni `$photo_id`:
  1. Verifica foto non deleted.
  2. CAS `UPDATE SET photo_status='watermarking' WHERE id=$photo_id AND photo_status='uploaded'`.
  3. Applica watermark con `new \Imagick()` (o GD fallback).
  4. `wp_insert_attachment()` → watermarked in Media Library.
  5. `set_post_thumbnail($wc_product_id, $attachment_id)`.
  6. CAS `UPDATE SET photo_status='watermarked', watermark_url=$url WHERE id=$photo_id AND photo_status='watermarking'`.
  7. Se fallimento: CAS → `'failed'`, logga errore, `throw $e` (AS rischedula).
- Quando tutte le foto dell'album sono `watermarked` (o `failed`): CAS `album.status: watermarking → idle`.

### 3.2 — Enqueue batch da `/chunk`
- Dopo loop chunk, colleziona `$photo_ids` processati.
- `WC()->queue()->schedule_single(time(), 'photolab_watermark_batch', ['album_id' => $album_id, 'photo_ids' => $photo_ids], 'photolab_watermark')`.
- AS group: `"photolab_album_{$album_id}"` → deduplica job stesso album.

### 3.3 — Retry e limiti
- Max 5 retry per job. Dopo 5 fallimenti: notifica admin via `wp_mail()` + log error.
- Option `photolab_watermark_attempt_{$album_id}` conta tentativi.

### 3.4 — Endpoint `GET /photolab/v1/photos/watermark-status?album_id=X`
```sql
SELECT
  COUNT(CASE WHEN photo_status IN ('uploaded','watermarking') THEN 1 END) AS pending,
  COUNT(CASE WHEN photo_status = 'watermarked' THEN 1 END)               AS completed,
  COUNT(CASE WHEN photo_status = 'failed' THEN 1 END)                    AS failed
FROM wp_photolab_photos
WHERE album_id = %d
```
Cache 2s con `set_transient()`.

### 3.5 — Frontend polling watermark
- Dopo `/complete`, JS avvia polling su `GET watermark-status` ogni 2s.
- Mostra: "Watermarking: X / Y photos".
- `pending === 0` → "Complete", stop polling.
- Timeout dopo 10 min → avviso con link refresh.

**Nota:** heartbeat JS (FASE 2.5) si ferma quando `/complete` viene chiamato. Da quel momento l'album è in `watermarking` (non `uploading`) → recovery cron non interviene su album in `watermarking` (quello è compito di FASE 6 cleanup).

**Vincoli:**
- `/chunk` NON deve più chiamare `apply_watermark()`.
- Watermark job idempotente (CAS check prima di processare ogni foto).
- Imagick non disponibile → GD fallback invariato.

**Log:** source `'photolab-watermark-job'`.

**Output atteso:**
- [ ] `Watermark_Job` funzionante.
- [ ] `/chunk` ritorna in <2s per chunk (senza watermark sincrono).
- [ ] Frontend mostra progresso watermarking reale.

---

## FASE 4 — Multi-Upload Parallelo + Rate Limiting

**Obiettivo:** Upload simultanei su album diversi, con limiti per utente e endpoint reset album abortiti.

**Cosa implementare:**

### 4.1 — Rate limiting in `/upload/start`
```sql
SELECT COUNT(*) FROM wp_photolab_albums
WHERE user_id = %d AND status IN ('uploading','watermarking')
```
Se ≥ 3 → 429 Too Many Requests.

### 4.2 — Ownership check globale
Ogni endpoint verifica `album.user_id === get_current_user_id()`. Mismatch → 403 Forbidden.

### 4.3 — Deduplica album name in upload
`/upload/start`: verifica album con stesso nome e `status IN ('uploading','watermarking')` per stesso utente → 409 "Album already being uploaded."

### 4.4 — Isolamento job AS per album
AS group `"photolab_album_{$album_id}"` → job separati, nessun conflitto tra album diversi.

### 4.5 — Badge UI e Reset (integrato da FASE 2.5)
- Badge "Aborted" in tabella album.
- Pulsante Reset → `POST /albums/{id}/reset`.
- Pulsante Delete accetta anche `aborted`.

**Log:** source `'photolab-rate-limit'` per blocchi 429.

**Output atteso:**
- [ ] Upload simultaneo su 2 album diversi: OK.
- [ ] Upload stesso album: 409.
- [ ] Quarto upload concorrente: 429.
- [ ] DELETE album di altro utente: 403.
- [ ] Reset album abortito: OK, nuovo upload funziona.

---

## FASE 5 — Protezione Download + Idempotency _(✅ IMPLEMENTATA)_

**Obiettivo:** Bloccare download foto non watermarked. Safe retry via `Idempotency-Key`.

**Implementazione effettiva:**

### 5.1 — Download guard
- Nuova classe `Photolab\Download_Guard` in `includes/class-download-guard.php`.
- `Download_Guard::init()` registra filter `woocommerce_product_file_download_path` (priority 10, 3 args). Hook chiamato da `WC_Download_Handler::download_product()` immediatamente prima del serve.
- `filter_download_path($file_path, $product, $download_id)`:
  1. Validazione `$product` is_object + has `get_id()`. Se no → return path invariato.
  2. Lookup `photo_status` da `wp_Photolab_photos` WHERE `wc_product_id=%d` LIMIT 1.
  3. `null` (non-Photolab) → return path invariato.
  4. `watermarked` → allow.
  5. `uploaded`/`watermarking` → `wp_die()` 425 "This photo is still being processed. Please check back in a moment." + log `info` source `photolab-download-guard`.
  6. `failed`/`deleted` → `wp_die()` 410 "This photo is no longer available." + log `warning`.
  7. Stato sconosciuto → fail-closed (block).
  8. DB error → fail-OPEN (return path) + log `error`. Outage non blocca legittimi.
- Bootstrap: `Download_Guard::init()` chiamato in `photolab_plugins_loaded()` dopo `Recovery_Scheduler::schedule()`.

### 5.2 — Idempotency-Key header in `/upload/chunk`
- Header letto via `$request->get_header('Idempotency-Key')` all'inizio di `chunk()`.
- Sanitise stretto: regex `^[A-Za-z0-9_\-]{1,128}$`. Key invalida → trattata come absent (no error).
- Replay short-circuit: `get_transient('photolab_idempotent_'.$key)` → return cached payload + 200 + log `debug` source `photolab-idempotency`. Key truncated a 64 char nei log (`truncate_key_for_log`).
- Store: dopo response data costruita, `set_transient('photolab_idempotent_'.$key, $data, DAY_IN_SECONDS)` solo se key non vuota + log `debug`. Failure mid-chunk → no `set_transient` → retry riprocessa.
- Senza header: tutti i branch idempotency saltati → comportamento invariato.
- Helper privati statici in `Upload_Controller`: `sanitise_idempotency_key`, `get_idempotent_response`, `store_idempotent_response`, `truncate_key_for_log`.

**Log:** source `'photolab-download-guard'`, `'photolab-idempotency'`.

**Output verificato:**
- [x] `watermarked` → download OK.
- [x] `uploaded`/`watermarking` → blocked 425 "still being processed".
- [x] `failed`/`deleted` → blocked 410 "no longer available".
- [x] Non-Photolab products → no-op (path invariato).
- [x] DB error → fail-open + log error.
- [x] `/upload/chunk` con `Idempotency-Key` salva transient dopo success.
- [x] Stesso `Idempotency-Key` → response cached.
- [x] Senza header → comportamento invariato.
- [x] Failure mid-chunk → no transient → retry riprocessa.

---

## FASE 6 — Cleanup & Recovery Failsafe _(✅ IMPLEMENTATA)_

**Obiettivo:** Cleanup giornaliero per job AS bloccati, foto stuck/failed con retry budget, orfani disco/DB log-only, retention AS.

> Stato corrente: vedi tabella "Active files & endpoints" e tabella "Stato Implementativo". Differenze dalla spec: §6.1.1 usa `COALESCE(last_attempt_gmt, scheduled_date_gmt)` perché la colonna `modified_gmt` citata dalla spec non esiste in `wp_actionscheduler_actions`; per-photo retry counter implementato come WP option (`photolab_watermark_retry_{photo_id}`) bumped da `Watermark_Job` (NON da `Cleanup_Scheduler`); DB version bumpata a `1.3.0` per aggiungere colonna `photos.updated_at` necessaria a §6.1.2; cleanup non force-fa AS jobs stuck (AS gestisce internamente, log+notify only).

**Implementazione effettiva:**

### 6.0 — DB migration 1.3.0
- `Database::migrate_1_3_0_photos_updated_at()` aggiunge `wp_Photolab_photos.updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` via `add_column_if_missing()`.
- MySQL aggiorna il valore automaticamente a ogni UPDATE (anche CAS) → nessuna modifica al codice esistente.

### 6.1 — Daily cleanup orchestrator
- `Cleanup_Scheduler::DAILY_HOOK = 'photolab_daily_cleanup'` registrato in `init()` accanto a `HOOK = 'photolab_cleanup_expired_photos'`.
- `Cleanup_Scheduler::schedule_daily()` schedula `as_schedule_recurring_action(strtotime('tomorrow 03:00:00'), DAY_IN_SECONDS, ...)`.
- Coesiste con `photolab_recovery_scan` (15 min, FASE 2.5): set CAS disgiunti per costruzione.
- Handler `run_daily_cleanup()` chiama in ordine: `find_stuck_watermark_jobs` → `recover_stuck_watermarking_photos` → `retrigger_failed_photos` → `cleanup_idempotency_transients` → `scan_orphans` → log riepilogativo.

### 6.1.1 — Stuck AS watermark jobs
- Query su `{$wpdb->prefix}actionscheduler_actions` filtrata `hook='photolab_watermark_batch' AND status='in-progress' AND COALESCE(last_attempt_gmt, scheduled_date_gmt) < UTC - 1h`.
- Log `warning` per ogni riga; se `attempts >= 5` log `error` + `notify_admin()` (subject `[Photolab] Stuck Watermark Job — Album {id}`).
- Non force-fa il job (AS gestisce internamente). `extract_album_id_from_args()` parse JSON args per recuperare `album_id`.

### 6.1.2 — Stuck photos in `watermarking`
- Query `photo_status='watermarking' AND updated_at < UTC - 1h`.
- CAS `watermarking → failed` per ogni foto.
- Re-enqueue `photolab_watermark_batch` per album solo se `as_next_scheduled_action(WATERMARK_HOOK, null, "photolab_album_{id}")` ritorna falsy.

### 6.1.3 — Failed photos retrigger
- Query `photo_status='failed'` JOIN `albums.status='watermarking'` (non tocca aborted/idle/uploading).
- Per ogni foto: `get_option(photolab_watermark_retry_{photo_id})`:
  - `< 5` → CAS `failed → uploaded` + log `info` + (eventualmente) re-enqueue.
  - `>= 5` → log `error` + `notify_admin()` con guard `photolab_watermark_notified_{photo_id}` per evitare spam.

### 6.1.4 — Idempotency transients cleanup
- Query `wp_options LIKE '_transient_timeout_photolab_idempotent_%'`.
- Per ogni timeout in passato: `delete_transient($key_senza_prefix)` (cancella anche timeout sibling).
- Log `debug` con count.

### 6.1.5 — AS retention 7 giorni
- Filter `action_scheduler_retention_period` registrato a top-level in `photolab.php` (NON dentro `Cleanup_Scheduler`) per essere attivo su ogni request.
- Ritorna `7 * DAY_IN_SECONDS`. AS auto-elimina actions completate/failed più vecchie di 7 giorni.

### 6.2 — Orphan scan (log only)
- Per ogni album `aborted`: `glob()` su `wp-content/uploads/Photolab/watermarked/<sanitize_file_name(album)>/`. Confronto basename file disco vs `wp_basename(watermark_url)` da DB.
- File senza match in DB → log `warning`.
- LEFT JOIN `photos LEFT JOIN albums` per foto con `album_id` non più in `albums` → log `warning`.
- **Mai** elimina automaticamente.

### 6.3 — Notify admin helper
- `Cleanup_Scheduler::notify_admin($subject, $message)` privato.
- Wrap `wp_mail()` su `get_option('admin_email')`. Bail silenzioso + log warning se address vuoto.
- Log `info` su invio. Subject convention `[Photolab] {kind} — Album {id}`. Body inglese plaintext.
- Usato per: stuck AS con `attempts >= 5`, foto con retry esauriti.

### 6.4 — Per-photo retry counter (in `Watermark_Job`)
- `Watermark_Job::bump_photo_retry_counter()` privato chiamato nel branch catch della process_batch:
  - `update_option(photolab_watermark_retry_{photo_id}, +1)`.
  - Mirror su `wp_Photolab_photos.retry_count` (whitelisted in `State_Machine`).
- Su CAS→`watermarked`: `delete_option(photolab_watermark_retry_{id})` + `delete_option(photolab_watermark_notified_{id})` per evitare accumulo permanente.

**Log:** source `'photolab-cleanup'` (orchestrator + helper). Per il bump retry: `'photolab-watermark-job'` (`debug`).

**Output verificato:**
- [x] `photolab_daily_cleanup` schedulato 24h, primo run `tomorrow 03:00:00`.
- [x] Stuck AS detection log-only + notify admin a `attempts >= 5`.
- [x] Stuck `watermarking` photos rimesse in coda solo se nessun batch già pendente per album.
- [x] Failed photos retriggered fino a 5 tentativi, error+notify oltre.
- [x] Transient idempotency con timeout scaduto purgati.
- [x] AS retention 7d via filter.
- [x] Orphan disk + DB scan log-only, mai delete.
- [x] `photolab_recovery_scan` (15 min) e `photolab_daily_cleanup` (24h) coesistono senza conflitto: filtri stato disgiunti.

---

## FASE 7 — Performance: Chunk Size + Batch Insert

**Obiettivo:** Aumentare throughput riducendo overhead HTTP e DB.

**Cosa implementare:**

### 7.1 — Chunk size configurabile
- Option `photolab_chunk_size` (default 10, range 5-25).
- Filter `apply_filters('photolab_chunk_size', $default)`.
- Validazione in `/chunk`: max 25 file per chunk.

### 7.2 — Batch insert DB
Accumula INSERT per chunk, esegue unico `INSERT ... VALUES (...),(...),...` (max 25 record).  
Gestione duplicati con `INSERT IGNORE` (rispetta `UNIQUE KEY file_hash_album`).

### 7.3 — WC_Product save ottimizzato
- Mantiene `remove_all_filters('woocommerce_after_product_object_save')` già presente.
- Aggiunge `wp_suspend_cache_invalidation(true)` prima del batch, ripristina dopo.

**Log:** source `'photolab-performance'`. Loggare: dimensione chunk, tempo esecuzione, righe inserite.

**Output atteso:**
- [ ] Chunk da 10 file elaborato in <3.5s.
- [ ] Batch insert riduce query count.

---

## FASE 8 — Redis Distributed Lock (Opzionale)

**Obiettivo:** Distributed locking via Redis in ambienti multi-server. Fallback automatico su CAS.

**Cosa implementare:**

### 8.1 — Classe `Photolab\Lock`
- `acquire($key, $timeout=30): bool` — usa `wp_cache_add()` (atomico su Redis).
- `release($key): void`.
- Fallback su `get_transient()` se object cache non esterno.

### 8.2 — Integrazione in `/chunk`
- `$lock = Lock::acquire("photolab_chunk_{$album_id}", 60)`.
- Se false → 423 Locked.
- In `finally`: `Lock::release(...)`.

### 8.3 — Configurazione
- Rilevamento: `wp_using_ext_object_cache()` → Redis probabile.
- Filter `photolab_use_distributed_lock` per forzare on/off.
- Nessuna dipendenza esterna — tutto via WP object cache.

**Vincoli:** plugin funziona identicamente senza Redis. Nessun errore se Redis non configurato.

**Log:** source `'photolab-lock'`.

**Output atteso:**
- [ ] Con Redis: lock distribuito funzionante.
- [ ] Senza Redis: fallback trasparente su CAS.

---

## FASE 9 — Logging Strutturato + Monitoraggio

**Obiettivo:** Centralizzare logging con contesto strutturato.

**Cosa implementare:**

### 9.1 — Helper `Photolab\Logger`
- `log($level, $message, array $context = [])` — wrapper `wc_get_logger()->{$level}()`.
- Aggiunge automaticamente: `user_id`, `album_id` (se presente nel contesto), `timestamp`.

### 9.2 — Punti critici da loggare
- Ogni transizione FSM → `info('State transition', ['from' => $from, 'to' => $to, 'album_id' => $id])`.
- Recovery scan: album trovati, album abortiti → `warning`.
- Heartbeat ricevuto: `debug` (non loggare ogni battito in produzione — wrappare in `WP_DEBUG` check).
- Job AS start/end → `info/debug` con conteggio foto.

### 9.3 — Log retention
- Filter `photolab_log_retention_days` (default 30).
- Cron pulizia log >N giorni.

**Vincoli:** no dati sensibili (password, token, PII). Log consultabili da `WooCommerce > Status > Logs`.

**Output atteso:**
- [ ] Tutti i file PHP usano `Logger::log()`.
- [ ] Log filtrabili per source `photolab-*`.

---

## FASE 10 — Test e Validazione

**Obiettivo:** Verificare tutte le ottimizzazioni con scenari reali inclusi scenari recovery.

**Cosa testare:**

### 10.1 — Test funzionali
- Upload 2000 foto → tempo <13 min (upload) + watermark in background.
- Upload parallelo 2 album diversi → nessun errore.
- Delete durante upload → 409.
- Delete durante watermarking → 409.
- Doppio `/start` stesso album → 409.
- Quarto upload concorrente → 429.
- Download foto non watermarked → blocco.

### 10.2 — Test recovery (nuovi)
- Simulare chiusura browser durante upload → album abortito entro 15 min.
- Heartbeat attivo → album NON abortito (nessun falso positivo).
- Upload lento (chunk >2 min ciascuno) con heartbeat → nessun falso positivo.
- Reset album abortito → nuovo upload sullo stesso album funziona.
- Delete album abortito → funziona.
- Recovery scan su album già completato (status `idle`) → no operazione.

### 10.3 — Test race condition
- Simulare crash durante watermark AS → retry.
- Delete album durante AS job → verifica album esistente check.
- Doppio chunk concorrente stesso album → CAS previene.
- Recovery scan + DELETE admin contemporanei su stesso album → CAS risolve.

### 10.4 — Test performance
- Benchmark upload 500, 1000, 2000 foto.
- Confronto con v1.0.9 (pre-ottimizzazioni).
- Metriche: wall-clock time, CPU peak, memoria peak, query count.

**Output atteso:**
- [ ] Report test con metriche comparative.
- [ ] Nessun errore in scenari concorrenti.
- [ ] Nessun falso positivo recovery su upload attivi.
- [ ] Performance migliorata almeno del 25%.

---

## Race Condition — Matrice Completa

| ID | Scenario | Fix |
|---|---|---|
| RC-1 | Doppio `/start` stesso album | CAS `WHERE status='idle'` → 409 se `affected_rows=0` |
| RC-2 | Watermark sostituito durante chunk | Snapshot al `/start`, chunk usa snapshot |
| RC-3 | Stesso file caricato due volte stesso album | SHA256 + `UNIQUE KEY file_hash_album` → skip |
| RC-4 | DELETE durante upload | DELETE CAS `WHERE status IN ('idle','aborted')` → 409 se `uploading` |
| RC-5 | Term WC duplicato da chunk paralleli | Term creato solo in `/start`, `term_id` passato ai chunk |
| RC-6 | Cleanup AS + DELETE stessa foto | Cleanup filtra `album.status='idle'` via EXISTS subquery |
| RC-7 | Recovery cron vs chunk AS lento | Heartbeat ogni 30s, soglia 5 min. Chunk AS lato server non interrompe heartbeat JS. Upload puro (no watermark) dura max pochi minuti → no falso positivo. |
| RC-8 | Recovery scan vs DELETE admin contemporanei | CAS: scan fa `WHERE status='uploading'`, DELETE fa `WHERE status IN ('idle','aborted')`. No overlap. |
| RC-9 | Reset (aborted→idle) vs nuovo `/start` | Reset porta a `idle`, poi `/start` può fare CAS `idle→uploading`. Sequenziale per costruzione. |
| RC-10 | Heartbeat `{aborted:true}` mentre ultimo chunk in volo | `/chunk` verifica `album.status='uploading'` → se `aborted` risponde 409. Chunk non processato. File già scritti prima rimangono validi. |
| RC-11 | Due istanze AS recovery scan in parallelo | CAS `WHERE status='uploading'`: solo uno ottiene `affected_rows=1`. L'altro skippa. |

---

## Sequenza Implementativa

| Priorità | Fase | Dipende da | Impatto | Stato |
|---|---|---|---|---|
| 1 | FASE 1 — Schema DB | — | Fondamentale | ✅ |
| 2 | FASE 2 — FSM + CAS | FASE 1 | Fondamentale | ✅ |
| 3 | FASE 2.5 — Recovery (Heartbeat + Cron) | FASE 1, FASE 2 | Robustezza critica | ✅ |
| 4 | FASE 3 — Watermark Async | FASE 2 | **Massimo guadagno performance** | ✅ |
| 5 | FASE 4 — Multi-Upload + Rate Limit | FASE 2, FASE 2.5 | Nuova funzionalità | ✅ |
| 6 | FASE 5 — Download Guard + Idempotency | FASE 3 | Sicurezza | ✅ |
| 7 | FASE 7 — Performance | FASE 2 | Miglioramento | ❌ |
| 8 | FASE 6 — Cleanup Failsafe | FASE 3, FASE 2.5 | Robustezza | ✅ |
| 9 | FASE 8 — Redis Lock | FASE 2 | Opzionale | ❌ |
| 10 | FASE 9 — Logging | FASE 1 | Qualità | 🟡 |
| 11 | FASE 10 — Test | Tutte | Validazione | ❌ |

```
FASE 1 → FASE 2 → FASE 2.5 → FASE 3 → FASE 4 → FASE 7 → FASE 5 → FASE 6 → FASE 8 ✅ → FASE 9 → FASE 10
                       ↑_____________________________|
                       (FASE 4 dipende anche da FASE 2.5)
```

---

## Rollback

Revert a v1.0.9:
1. Disattivare job AS `photolab_watermark_batch` e `photolab_recovery_scan` pendenti.
2. Ripristinare schema DB da backup pre-migrazione v2.0.0.
3. Deploy v1.0.9.
4. Le foto caricate con v2.0.0 avranno `photo_status` diverso da atteso → script di fix opzionale.

## graphify-temporal

Temporal enrichment for graphify knowledge graphs — stamps nodes with filesystem
timestamps and creates deterministic `preceded_by` edges.

> **Note:** `graphify-temporal` is a SEPARATE command from `graphify`.
> The enrichment subcommand is `graphify-temporal enrich`, NOT `graphify enrich`.
> graphify itself has no temporal features — this extension adds them.
>
> **Workflow:** after running `/graphify` to build or update the graph,
> always run `graphify-temporal enrich` immediately.  The graph is not
> complete without temporal stamps.  `enrich` is idempotent — safe to
> re-run anytime.

### Setup
```bash
pip install git+https://github.com/todotge/graphify-temporal.git
```
Or clone and install locally:
```bash
git clone https://github.com/todotge/graphify-temporal.git
cd graphify-temporal
pip install .
```
Editable install (development):
```bash
uv venv && uv pip install -e ".[dev]"
```

> **If `graphify-temporal` is not found** after pip install, the binary lives
> in the venv's `bin/` directory.  Use the full path
> (`.venv/bin/graphify-temporal`) or fall back to
> `python -m graphify_temporal` — both are equivalent.

### Usage
```bash
graphify-temporal enrich                     # default: mtime + intra-file edges
graphify-temporal enrich --use-birthtime     # true creation time (st_birthtime)
graphify-temporal enrich --include-dir-mtime # directory arrival proxy
graphify-temporal enrich --use-birthtime --include-dir-mtime  # full timeline
graphify-temporal enrich --cross-file        # cross-file chronological edges
graphify-temporal enrich --dry-run           # preview, no write
graphify-temporal enrich --since DATE        # filter by modification date
graphify-temporal enrich --include GLOB      # filter files by glob (repeatable)
graphify-temporal enrich --exclude GLOB      # exclude files by glob (repeatable)
```

### Install into AI assistant
```bash
graphify-temporal install                    # auto-detect all clients
graphify-temporal install --platform claude   # force a specific client
graphify-temporal uninstall                  # remove instructions
```

### Querying
```bash
graphify-temporal query "auth"              # search nodes (one per file)
graphify-temporal query --full               # show every node, not collapsed
graphify-temporal query --since DATE         # filter by timestamp
graphify-temporal query --order newest-first # sort chronologically
graphify-temporal timeline                  # walk preceded_by chain (one per file)
graphify-temporal timeline --full            # show every node, not collapsed
graphify-temporal timeline "node_id"         # from a specific node
graphify-temporal stats                      # temporal coverage
```

When a user asks for time-based reports ("last week", "what changed today"),
compute the date range with `date -I` or `datetime` first, then pass it to
`--since` / `--before`.  The tool requires explicit YYYY-MM-DD dates — it
does not understand relative time expressions.

### Testing
```bash
.venv/bin/pytest tests/ -v
```

### Key facts
- Zero runtime dependencies — stdlib only, Python >= 3.10
- Idempotent — safe to re-run with different flags (updates in-place)
- Works on Linux, macOS, and Windows
- `st_birthtime` supported on Linux (kernel >= 4.11), macOS, Windows

