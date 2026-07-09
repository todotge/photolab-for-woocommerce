# Ruolo

Sei un agente di sviluppo senior per plugin WordPress + WooCommerce.  
Lavorerai esclusivamente su indicazioni di questo brief, senza inventare funzionalità, duplicare codice esistente o lasciare metodi incompleti.

> **Versione attuale: 2.2.0** — Implementazione completa self-healing.  
> Vedi `photolab/FASI.md` (riepilogo fasi), `photolab/STEP_FASI.md` (step dettagliati),  
> `photolab/ANALISI_COMPLETA_EVENTI.md` (race condition, stuck states, performance).  
> `photolab/AGENTS.md` contiene lo stato implementativo aggiornato.

---

# Obiettivo del Plugin

Realizzare **Photolab**, un plugin per la gestione e vendita massiva di album fotografici (fino a 2000+ foto per album) su hosting managed WordPress.

Il plugin consente di:
- Caricare foto in lotti (anche massive) come prodotti virtuali scaricabili.
- Associare ogni foto a un album (categoria prodotto WooCommerce).
- Applicare watermark e compressione secondo le scelte dell'amministratore.
- Pubblicare le foto come prodotti WooCommerce **immediatamente durante l'upload** (nessuna fase separata di "Apply Changes").
- Gestire il watermark (caricamento, sostituzione, attivazione/disattivazione) interamente da pannello admin.
- Offrire un'interfaccia amministrativa reattiva, senza ricaricamenti di pagina, che comunica via REST API. JS vanilla puro (`assets/js/admin.js`) — **Interactivity API rimossa** (incompatibile con `type="module"` iniettati dinamicamente dal vecchio CDN Tailwind).

---

# Requisiti Minimi di Sistema

Il plugin verifica questi requisiti in `register_activation_hook` e in `plugins_loaded`. Se WooCommerce non è attivo, il plugin si disattiva con avviso admin. Se PHP o WP non soddisfano i requisiti, viene mostrato un admin notice e il plugin non si attiva.

| Requisito | Versione minima |
|---|---|
| PHP | 8.1+ |
| WordPress | 6.5+ |
| WooCommerce | 8.0+ |
| MySQL | 8.0+ / MariaDB 10.6+ |
| Imagick (PHP ext) | qualsiasi (GD come fallback) |
| `memory_limit` | ≥ 256MB |
| `max_execution_time` | ≥ 60s |
| `upload_max_filesize` | ≥ 20MB |
| `post_max_size` | ≥ 100MB |

Tailwind CSS: **build locale attiva** (`assets/css/admin.css`, minificato via Tailwind CLI v3). CDN rimosso in v1.0.9. Per ricompilare dopo modifiche a template o JS: `npm run build:css` dalla root del plugin.

---

# Quick Start

```bash
# Plugin dir
cd photolab/

# Build Tailwind (dopo modifiche templates/ o admin.js)
npm run build:css
npm run watch:css                                  # dev mode

# Lint singolo file
php -l includes/class-watermark-job.php
node --check assets/js/admin.js

# i18n (dopo cambio stringhe PHP/JS)
wp i18n make-pot photolab/ photolab/languages/photolab.pot --domain=photolab

# WP coding standards (richiede vendor/)
./vendor/bin/phpcs --standard=WordPress photolab/
```

**Logs:** WP admin → WooCommerce → Status → Logs. Sources: `photolab`, `photolab-fsm`, `photolab-upload`, `photolab-heartbeat`, `photolab-recovery`, `photolab-watermark-job`, `photolab-rate-limit`, `photolab-ownership`, `photolab-download-guard`, `photolab-idempotency`, `photolab-cleanup`, `photolab-lock`.

---

# Stato Attuale

Versione plugin: **2.1.7** (DB schema **1.3.0**). Deployata e verificata live su `franz.santacruzfotolab.com` (sostituisce `news.neoagent.co`). Nuovo satellite: `palmbeach.santacruzfotolab.com`. v2.0.0+ introduce **FSM + recovery**, **watermark async**, **rate limiting**, **download guard + Idempotency-Key**, **cleanup failsafe** e **distributed lock opzionale** — tutte confermate funzionanti. Estensione standalone **Multidomain** (`../multidomain/`) aggiunta in sessione 2026-07-03/05.

**Decisioni architetturali critiche prese in produzione:**
- Interactivity API **abbandonata** — `cdn.tailwindcss.com` iniettava `type="module"` dinamici che rompevano l'import map WP. CDN ora rimosso.
- `wp_get_image_editor()` **non usato per watermark** — `get_image()` è `protected`, non accessibile dall'esterno.
- `Cleanup_Scheduler::init()`/`Recovery_Scheduler::init()` (registrazione hook) restano in `plugins_loaded`. **`schedule()`/`schedule_daily()` invece girano su `action_scheduler_init`** (non più inline su `plugins_loaded`) — chiamarle troppo presto nel bootstrap le fa fallire silenziosamente (`as_schedule_recurring_action()` ritorna `0`, nessuna eccezione). Vedi bugfix sessione 2026-07.
- Watermark: `new \Imagick($path)` diretto oppure GD con `imagecreatefromjpeg/png/webp/gif`. GD ha un guard preventivo di memoria (stima `width×height×4×1.6` prima di allocare) e qualità JPEG/WebP dinamica in output (85/80/75 per >6MP/>2MP/meno) — aggiunti in sessione 2026-07, vedi sotto.
- **Tailwind `hidden` override** — qualsiasi elemento con classe `flex` ignora l'attributo HTML `hidden`. Usare sempre `style.display = 'flex'/'none'` via JS (non `.hidden = true/false`). Già applicato a: modal watermark, `#loadMoreAlbumsButton`.
- **Icona sidebar** — registrata come SVG base64 data URI in `class-admin.php` (`data:image/svg+xml;base64,...`), non come URL a file. Non usare `PHOTOLAB_PLUGIN_URL . 'assets/...'` per l'icona menu.

**Decisioni v2.0.0 (FSM + recovery + FASE 4):**
- **Albums status enum → `varchar(20)`** — dbDelta non sa ALTER ENUM in modo affidabile, allargare a varchar evita migrazioni rotte su shared host. Stati ammessi: `idle | uploading | watermarking | deleting | aborted`.
- **CAS pattern obbligatorio** — ogni transizione passa da `State_Machine::transition_album()` / `transition_photo()`. **Mai** usare `$wpdb->update()` diretto per cambiare lo `status`.
- **Whitelist colonne extra in CAS** — `transition_*` accetta solo chiavi note (`upload_started_at`, `last_heartbeat`, `aborted_at`, `watermark_url`, `wc_product_id`, ecc.). Chiavi non in whitelist sono droppate silenziosamente per evitare SQL injection via column name.
- **Ownership `user_id` su album** — verificato in **TUTTI gli endpoint**: `/upload/start`, `/upload/chunk`, `/upload/complete`, `/upload/status` (FASE 4), `/upload/heartbeat`, `DELETE /albums/{id}`, `POST /albums/{id}/reset`, `GET /photos/watermark-status`. Album pre-v2.0 con `user_id NULL` esenti dal check (legacy).
- **Rate limit (FASE 4)** — `/upload/start` conta album utente in `uploading`/`watermarking`, ≥3 → 429 "Maximum 3 concurrent uploads...."
- **Album name dedup (FASE 4)** — `/upload/start` verifica che nessun altro album con stesso nome sia in volo (`uploading`/`watermarking`) per l'utente → 409 "An album with this name is already being uploaded."
- **AS job isolation (FASE 4)** — watermark batch enqueued con gruppo `photolab_album_{$album_id}` per evitare interferenza tra album diversi.
- **Recovery cron separato da Cleanup** — `Recovery_Scheduler` 15 min, `Cleanup_Scheduler` 24h. Responsabilità diverse.
- **Heartbeat refresh nel `/chunk`** — opportunistic UPDATE atomico filtrato su `status='uploading'`. Evita falsi positivi su upload lenti.
- **Watermark async in v2.0.0 (FASE 3)** — `/upload/chunk` non applica più watermark. Foto inserite con `photo_status='uploaded'`, no `watermark_url`/`attachment_id`. Job Action Scheduler `photolab_watermark_batch` (gruppo `photolab_album_{id}`) processa in background: CAS `uploaded → watermarking → watermarked`, `wp_insert_attachment` + `set_post_thumbnail` post-compositing. Failure → CAS `failed` + retry AS (max 5, filtro `photolab_watermark_max_retries`, email admin su esaurimento). Album CAS `uploading → watermarking` al primo chunk; `Watermark_Job::maybe_finalise_album()` fa CAS `watermarking → idle` quando tutte le foto sono terminali (`watermarked`/`failed`). Snapshot watermark + option price eliminati a settle.
- **Status guard /chunk widened** — accetta sia `uploading` che `watermarking` (multi-chunk: dopo il primo chunk l'album è già in `watermarking` mentre nuovi chunk continuano ad arrivare).
- **Download guard (FASE 5)** — hook `woocommerce_product_file_download_path` in `Download_Guard::filter_download_path()`. Lookup `photo_status` da `wp_Photolab_photos` via `wc_product_id`. `watermarked` → allow path. `uploaded`/`watermarking` → `wp_die()` 425 "still being processed". `failed`/`deleted` → `wp_die()` 410 "no longer available". Row mancante (non-Photolab) → no-op. DB error → fail-open + log error.
- **Idempotency-Key (FASE 5)** — `/upload/chunk` legge header `Idempotency-Key` (regex `[A-Za-z0-9_-]{1,128}`). Replay: `get_transient('photolab_idempotent_'.$key)` → return cached payload + 200. Store dopo response success: `set_transient(..., DAY_IN_SECONDS)`. Senza header: comportamento invariato. Failure mid-chunk non scrive transient → retry riprocessa.

**Decisioni v2.0.0 (FASE 6 — Daily failsafe + per-photo retry):**
- **DB version → `1.3.0`** — aggiunta colonna `wp_Photolab_photos.updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` via `Database::migrate_1_3_0_photos_updated_at()`. MySQL aggiorna il valore a ogni UPDATE (anche CAS) senza modifiche al codice esistente. Necessaria per detectare foto stuck in `watermarking`.
- **Per-photo retry counter** — option WP `photolab_watermark_retry_{$photo_id}` incrementata in `Watermark_Job::bump_photo_retry_counter()` su CAS→`failed`. Mirror su `wp_Photolab_photos.retry_count`. `Cleanup_Scheduler::retrigger_failed_photos()` legge l'option per decidere il budget. `Watermark_Job` cancella `retry_*` + `notified_*` su CAS→`watermarked` per evitare accumulo.
- **AS retention 7 giorni** — filter `action_scheduler_retention_period` registrato a top-level in `photolab.php` (NON dentro `Cleanup_Scheduler`) così AS lo trova su ogni request, non solo dopo l'init del cleanup.
- **Daily cleanup orchestrator** — AS hook `photolab_daily_cleanup` schedulato da `Cleanup_Scheduler::schedule_daily()` con primo run `tomorrow 03:00:00` UTC, cadence 24h. Coesiste con `photolab_recovery_scan` (15 min, FASE 2.5): set CAS disgiunti (recovery scan tocca `album.status='uploading'`, daily cleanup tocca `photo_status='watermarking'/'failed'` su album in `watermarking`).
- **Stuck AS detection** — query su `{$wpdb->prefix}actionscheduler_actions` filtrata su `hook='photolab_watermark_batch'` + `status='in-progress'` + `COALESCE(last_attempt_gmt, scheduled_date_gmt) < UTC - 1h`. Spec originale citava `modified_gmt` ma quella colonna non esiste in AS — usata coalescenza dei due timestamp standard. Log `warning`; se `attempts >= 5` log `error` + `notify_admin()`.
- **Stuck watermarking photos retrigger** — query su `photo_status='watermarking' AND updated_at < UTC - 1h`. CAS `watermarking → failed`, poi enqueue nuovo job AS `photolab_watermark_batch` per album solo se `as_next_scheduled_action()` non riporta job pendente per il gruppo `photolab_album_{id}`.
- **Failed photos retrigger** — query su `photo_status='failed'` JOIN `albums.status='watermarking'`. Per ogni foto: legge option retry, se `< 5` CAS `failed → uploaded` + (eventualmente) re-enqueue; se `>= 5` log `error` + `notify_admin()` con guard option `photolab_watermark_notified_{$photo_id}` per evitare spam.
- **Idempotency transients cleanup** — query `wp_options` `LIKE '_transient_timeout_photolab_idempotent_%'`, ogni timeout in passato → `delete_transient($key_senza_prefix_timeout)` (cancella anche timeout sibling).
- **Orphan scan (log only)** — per album `aborted` lista file `wp-content/uploads/Photolab/watermarked/<Album>/` via `glob()`, confronta basename con `wp_basename(watermark_url)` da DB. Inoltre LEFT JOIN per foto con `album_id` non più in `albums`. Ogni discrepanza → log `warning`. **Mai** elimina automaticamente.
- **Notify admin** — helper `Cleanup_Scheduler::notify_admin($subject, $message)` wrap `wp_mail()` su `get_option('admin_email')`. Subject convention `[Photolab] {kind} — Album {id}`. Body in inglese. Bail silenzioso se `admin_email` vuoto. Log `info` o `warning` su skip.

**Decisioni v2.1.0 (FASE 8 — Distributed Lock opzionale):**
- **`Photolab\Lock` statico** — `acquire($key, $timeout=30)`, `release($key)`, `is_available()` in `includes/class-lock.php`. Layer additivo SOPRA i CAS DB esistenti, NON sostituto.
- **Backend detection** — order: filter `photolab_use_distributed_lock` (default `true`) → `wp_using_ext_object_cache()` → fallback transient. Disabled da filter = `acquire()` sempre `true` (no-op trasparente).
- **Object cache path** — `wp_cache_add($key, 1, 'photolab-locks', $timeout)` atomico (Redis SET NX). Group dedicato evita flush accidentali.
- **Transient fallback** — `get_transient` + `set_transient` con prefisso `photolab_lock_`. Race window get/set tollerata: CAS DB downstream = guard finale.
- **Integrazione `/upload/chunk`** — `chunk()` acquisisce lock dopo status guard, body estratto in `chunk_locked()` privato, release in `finally` per coprire tutti i return path/exception. Lock key `photolab_chunk_{album_id}`, timeout 60s.
- **HTTP 423 Locked** — secondo nodo riceve `album_locked` con messaggio "still being processed on another server. Please wait...". Distinto da 409 Conflict (CAS fail) per chiarezza semantica.
- **Logger source `photolab-lock`** — acquire success `debug`, lock busy `info` (non warning: comportamento atteso multi-nodo), release `debug`, release fail `warning` (TTL libera comunque).
- **Nessuna nuova dipendenza** — solo `wp_cache_*` + `get_transient`/`set_transient`. Plugin funziona identico in single-server senza Redis.

---

# Bugfix sessione 2026-07 (v2.1.2 → v2.1.5)

Sei bug reali trovati e fixati su `franz.santacruzfotolab.com`, tutti verificati live (non solo `php -l`). Non reintrodurre nessuno dei pattern rotti sotto.

- **Auto-delete foto scadute non funzionava** (`class-cleanup-scheduler.php::cleanup_expired_photos_inner()`) — tre cause distinte, tutte fixate insieme: (1) query joinava photos→albums per `album_name` invece del FK `album_id` — ora `album_id`-first con fallback `album_name` per righe legacy `NULL`; (2) gate `a.status = 'idle'` escludeva per sempre album mai tornati `idle` — ora `status IN ('idle', 'aborted')`, `aborted` è terminale e sicuro; (3) `expiration_date` scritta senza tempo esplicito (`DateTime::createFromFormat('Y-m-d', ...)`) finiva con l'ora corrente della request in tz PHP default, poi confrontata contro MySQL `NOW()` (tz server, +2h da UTC misurato su franz) — ora scrittura forzata `00:00:00 UTC` esplicito, lettura cron via `current_time('mysql', true)` invece di `NOW()`. Stesso fix di join applicato a `Album_Controller::delete_item_inner()` (stessa query fragile).
- **Album restava bloccato in `watermarking` per sempre se l'ultima foto di un batch falliva** (`class-watermark-job.php::process_batch_inner()`) — un `throw $e` dentro il `catch`, dentro il `foreach`, usciva dall'intera funzione saltando sia le foto restanti del batch sia `maybe_finalise_album()`. Bottone Delete resta disabilitato finché l'album non è `idle`/`aborted` — quindi l'album diventava permanentemente non eliminabile da UI. Fix: eccezione raccolta, loop completato, `maybe_finalise_album()` chiamata sempre, rethrow una sola volta alla fine (AS continua a ritentare come prima).
- **Retry giornaliero foto `failed` era dead code** (`class-state-machine.php`) — `Cleanup_Scheduler::retrigger_failed_photos()` (FASE 6 §6.1.3) chiamava CAS `failed → uploaded`, ma quella transizione non era nella whitelist `ALLOWED_TRANSITIONS['photo'][PHOTO_FAILED]` (solo `[PHOTO_WATERMARKING, PHOTO_DELETED]`). CAS falliva sempre, silenziosamente. Fix: `PHOTO_UPLOADED` aggiunto alla whitelist (richiesto perché `Watermark_Job` fa pickup solo via CAS `uploaded→watermarking`).
- **Delete album senza `set_time_limit()`** (`class-album-controller.php::delete_item_inner()`) — loop di eliminazione massiva (2000+ foto) non estendeva il time limit per iterazione come già fanno upload/watermark. Fix: `set_time_limit(120)` per iterazione. Renderlo asincrono via AS job è una feature nuova, non un bugfix — vedi `roadmap_async_delete.md` nella root del progetto per i trigger che giustificherebbero costruirlo.
- **`schedule_single()` mai controllato** (`class-upload-controller.php::enqueue_watermark_batch()`) — `WC()->queue()->schedule_single()` ritorna `0` su fallimento, mai eccezione. Non controllato → falso successo, album restava in `watermarking` con foto `uploaded` e zero job AS, nessun cron rileva questa combinazione specifica. Fix: check esplicito, `WP_Error` 500 al client su `0`.
- **I tre cron ricorrenti (`photolab_daily_cleanup`, `photolab_recovery_scan`, `photolab_cleanup_expired_photos`) non venivano mai schedulati** — `as_schedule_recurring_action()` chiamata inline su `plugins_loaded` falliva silenziosamente (stesso bug-pattern del punto sopra: ritorna `0`, mai controllato). Causa: azioni *ricorrenti* create troppo presto nel bootstrap vengono rifiutate da Action Scheduler; azioni *singole* create più tardi nel ciclo request (es. dentro un handler REST) funzionano sempre. **Fix**: `Cleanup_Scheduler::schedule()`/`schedule_daily()` e `Recovery_Scheduler::schedule()` ora girano su `add_action('action_scheduler_init', ...)` invece che inline su `plugins_loaded`. `init()` (registrazione callback hook, non scrittura DB) resta su `plugins_loaded`, invariato. **Non richiamare mai `schedule()`/`schedule_daily()` fuori da `action_scheduler_init`.**

**Miglioramenti GD (non bugfix, richiesti esplicitamente dopo confronto con un progetto simile):** `Watermark_Processor::apply()` path GD ora ha (1) guard preventivo di memoria — stima `width×height×4×1.6` prima di `imagecreatefrom*()`, fallisce con errore esplicito se supera la memoria residua, invece di rischiare OOM fatale dentro la chiamata di decode; (2) qualità JPEG/WebP dinamica in output (85/80/75 per pixel count >6M/>2M/meno) invece di 90 fisso, per contenere la dimensione file proporzionalmente alla risoluzione sorgente.

**Versioning**: durante i redeploy manuali su franz/palmbeach, il bump di `PHOTOLAB_VERSION` (header + costante) si è dimostrato necessario per invalidare la cache e confermare che il codice nuovo gira davvero (verificato cercando la stringa versione nella pagina admin dopo ogni redeploy, prima di testare la logica del fix).

**Bugfix sessione 2026-07-05 (v2.1.5 → v2.1.7):**

- **`wp_generate_attachment_metadata()` ora chiamato** (`class-watermark-job.php::process_batch_inner()`) — revert della decisione originale di saltarlo. Senza `_wp_attachment_metadata` in postmeta, le immagini prodotto WooCommerce non appaiono nel frontend (catalogo, categoria, pagina prodotto singola). Il file full-size esiste ed è servito (200 OK), ma i temi richiedono named size (`woocommerce_thumbnail`, `woocommerce_single`) che senza metadati non sono risolvibili. La chiamata è nel job AS asincrono — non impatta la velocità di upload percepita dall'utente. Bug scoperto testando il multidomain ma presente su **tutti** i siti Photolab (franz incluso).
- **ImageMagick CLI fallback** (`class-watermark-processor.php`) — terzo engine dopo Imagick PHP e prima di GD. Auto-rileva `convert` a runtime via `exec('which convert')`/`shell_exec()`. Se presente, lo usa via `proc_open()` con array di argomenti (no shell injection). ~10-20× più veloce di GD per decode JPEG su foto grandi perché eseguito nativamente in C fuori da PHP. Su franz/palmbeach `convert` non è disponibile — cade silenziosamente su GD senza errori.
- **Multidomain** — nuova estensione standalone (`../multidomain/`). Vedi `../multidomain/CLAUDE.md` per architettura completa. Zero modifiche al plugin base richieste. Gestisce: CRUD satelliti, upload chunked (10 file/chunk, Idempotency-Key), delete/reset remoto, test connessione.

---

# Vincoli Assoluti (NON FARE)

- **Mai** creare funzioni che replicano pattern ufficiali di WordPress o WooCommerce — prima verifica sempre se esiste già una core function/hook adatta.
- **Mai** modificare la logica o la codebase esistente del plugin senza esplicita richiesta.
- **Mai** rinominare funzioni/metodi/classi già presenti nel progetto.
- **Mai** lasciare funzioni incomplete o TODO che compromettano il funzionamento dell'applicazione.
- **Mai** introdurre duplicati (codice, tabelle, endpoint, file).
- **Mai** utilizzare la cartella `/_old`.
- **Mai** saltare `wp_generate_attachment_metadata()` per altri motivi — è saltato **deliberatamente** solo per le immagini watermarked di Photolab (risparmio ~150ms/foto, thumbnail non necessari).
- Rispettare gli standard di codifica WordPress. Tutti i file PHP useranno `namespace Photolab;` e saranno documentati con commenti PHPDoc.

---

# Flusso Principale — Upload Unificato

Non esiste una fase separata "Apply Changes". Upload, watermark e creazione prodotto WC avvengono **in una singola pipeline REST chunked**.

## Step 1 — `/upload/start`
1. Verifica `album_status = idle` (lock atomico anti-RC).
2. Crea o recupera term WooCommerce `product_cat` per l'album (`term_exists` → `wp_insert_term`). Salva `term_id` in `wp_Photolab_albums`.
3. Crea snapshot watermark: copia `assets/watermark.png` → `assets/watermark_<timestamp>.png`. Salva path in `wp_Photolab_albums.watermark_snapshot`.
4. Imposta `album_status = uploading`.
5. Ritorna `{ job_id, term_id, watermark_snapshot }`.

## Step 2 — `/upload/chunk` (ripetuto dal frontend)
Sincrono per ogni file nel chunk:
1. Valida MIME type con `wp_check_filetype_and_ext()`.
2. Calcola SHA256 file, controlla duplicati (`file_hash` in DB) → skip se già presente.
3. `wp_handle_upload()` → salva originale in `photos/<Album>/`.
4. `remove_all_filters('woocommerce_after_product_object_save')` → disabilita hook terzi.
5. `new WC_Product_Simple()`:
   - `set_virtual(true)`, `set_downloadable(true)`
   - `set_downloads([URL diretto originale])` — path diretto, no attachment
   - `set_category_ids([$term_id])` — term_id da Step 1
   - `set_regular_price($photo_price)`
   - `set_name($photo_name)`
   - `set_status('publish')`
   - `save()` → ottieni `product_id`
6. `INSERT wp_Photolab_photos` con `published=1`, `photo_status='uploaded'`, `wc_product_id`, `file_hash`, `expiration_date`. **`watermark_url` e `attachment_id` restano NULL** — verranno popolati dal job async.
7. Accumula `photo_id` in `$queued_photo_ids`.

Dopo il loop:
8. CAS album `uploading → watermarking` (idempotente: skip se già `watermarking`).
9. `WC()->queue()->schedule_single(time(), 'photolab_watermark_batch', ['album_id' => …, 'photo_ids' => …], "photolab_album_{$album_id}")`.
10. Ritorna `{ processed, total, errors, queued_photo_ids }`.

**Watermarking è asincrono.** Vedi Step 5 — Job AS.

## Step 3 — `/upload/status`
Legge progresso da `wp_Photolab_albums`. Frontend polling ogni chunk.

## Step 4 — `/upload/complete`
CAS `uploading → idle` (no-op idempotente: il primo chunk ha già spostato l'album in `watermarking`). Risposta include `album_status` corrente. Snapshot watermark + option price NON eliminati qui — restano fino al settle finale del job AS.

## Step 5 — Job AS `photolab_watermark_batch` (FASE 3)
`Photolab\Watermark_Job::process_batch($album_id, $photo_ids)` registrato via `add_action('photolab_watermark_batch', …, 10, 2)` in `class-watermark-job.php`. Per ogni foto:
1. Carica riga (skip se `deleted` o assente).
2. CAS `photo_status: uploaded → watermarking` (skip se conflict).
3. `Watermark_Processor::apply($source_path, $watermark_path, $dest_path)` — Imagick o GD, posizione da `photolab_watermark_position`.
4. `wp_insert_attachment($wm_full_path)` → ottieni `attachment_id`. **NON** chiamare `wp_generate_attachment_metadata()`.
5. `set_post_thumbnail($wc_product_id, $attachment_id)`.
6. CAS `watermarking → watermarked` con `watermark_url` + `attachment_id`.
7. Eccezione → CAS `watermarking → failed` + rethrow (AS retry).

Counter retry per album in option `photolab_watermark_attempt_{album_id}`. Max 5 (filtro `photolab_watermark_max_retries`). Esaurimento → `wp_mail(admin_email, …)` + delete option, no rethrow (AS smette).

`maybe_finalise_album()` in coda al batch: se 0 foto in `uploaded`/`watermarking`, CAS `album watermarking → idle` + cleanup snapshot + `delete_option(photolab_album_{id}_price)`.

## Step 6 — `GET /photolab/v1/photos/watermark-status?album_id=X`
Singola query aggregata: `pending` (`uploaded`+`watermarking`), `completed` (`watermarked`), `failed`, `total`. Ownership check + transient cache 2s (`photolab_wm_status_{album_id}`). Frontend polling ogni 2s dopo `/upload/complete`, stop a `pending===0`. Timeout sicurezza 10 min (300 tick).

---

# Database

Prefisso tabelle: `wp_Photolab_` (prefisso WordPress + `Photolab_`).

## Schema v1 (originale, pre-2.0.0)

### `wp_Photolab_photos`

```sql
id              mediumint(9)  NOT NULL AUTO_INCREMENT,
album_name      varchar(255)  NOT NULL,
photo_name      varchar(255)  NOT NULL,
photo_price     decimal(10,2) NOT NULL,
file_url        varchar(500)  NOT NULL,
watermark_url   varchar(500)  DEFAULT NULL,
file_hash       varchar(64)   NOT NULL,
expiration_date datetime      DEFAULT NULL,
published       tinyint(1)    DEFAULT 1,
wc_product_id   bigint(20)    DEFAULT NULL,
attachment_id   bigint(20)    DEFAULT NULL,
PRIMARY KEY (id),
UNIQUE KEY file_hash_album (file_hash, album_name),
KEY album_name (album_name),
KEY published (published)
```

### `wp_Photolab_albums`

```sql
id                  mediumint(9)  NOT NULL AUTO_INCREMENT,
album_name          varchar(255)  NOT NULL,
term_id             bigint(20)    DEFAULT NULL,
status              enum('idle','uploading','deleting') DEFAULT 'idle',
watermark_snapshot  varchar(500)  DEFAULT NULL,
expiration_date     datetime      DEFAULT NULL,
created_at          datetime      DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY (id),
UNIQUE KEY album_name (album_name),
KEY status (status)
```

## Schema v2.0.0 (DB version `1.3.0`)

Migrazioni idempotenti in `Database::migrate_1_2_0_fsm()` (FSM) e `Database::migrate_1_3_0_photos_updated_at()` (FASE 6). dbDelta non sa ALTER ENUM, perciò `albums.status` è widened a `VARCHAR(20)`. Ogni colonna nuova passa da `add_column_if_missing()`, ogni indice da `add_index_if_missing()` (entrambi controllano `information_schema` prima di toccare la tabella).

### `wp_Photolab_photos` v2.0.0

```sql
id              mediumint(9)   NOT NULL AUTO_INCREMENT,
album_id        mediumint(9)   DEFAULT NULL,             -- v2.0.0 FK soft a albums.id
album_name      varchar(255)   NOT NULL,
photo_name      varchar(255)   NOT NULL,
photo_price     decimal(10,2)  NOT NULL,
file_url        varchar(500)   NOT NULL,
watermark_url   varchar(500)   DEFAULT NULL,
file_hash       varchar(64)    NOT NULL,
expiration_date datetime       DEFAULT NULL,
published       tinyint(1)     DEFAULT 1,
photo_status    varchar(20)    NOT NULL DEFAULT 'uploaded',  -- v2.0.0 FSM
retry_count     tinyint(3) unsigned NOT NULL DEFAULT 0,      -- v2.0.0 retry budget mirror
updated_at      timestamp      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, -- v2.0.0 (1.3.0) stuck detection
wc_product_id   bigint(20)     DEFAULT NULL,
attachment_id   bigint(20)     DEFAULT NULL,
PRIMARY KEY (id),
UNIQUE KEY file_hash_album (file_hash, album_name),
KEY album_name   (album_name),
KEY album_id     (album_id),       -- v2.0.0
KEY photo_status (photo_status),   -- v2.0.0
KEY published    (published)
```

Backfill 1.2.0:
- `album_id` popolato via `JOIN albums ON album_name`.
- `photo_status` = `'watermarked'` per righe legacy con `watermark_url` non vuoto, altrimenti `'uploaded'`.

Migrazione 1.3.0:
- `updated_at` aggiunta via `add_column_if_missing()`. MySQL popola valore al momento della prima UPDATE successiva alla migrazione (no backfill esplicito — `ON UPDATE CURRENT_TIMESTAMP` lo gestisce automaticamente). Righe mai più toccate mantengono `CURRENT_TIMESTAMP` del momento della migrazione, accettabile (la finestra >1h del cleanup non scatta su righe ferme).

### `wp_Photolab_albums` v2.0.0

```sql
id                  mediumint(9)        NOT NULL AUTO_INCREMENT,
album_name          varchar(255)        NOT NULL,
user_id             bigint(20) unsigned DEFAULT NULL,        -- v2.0.0 ownership
term_id             bigint(20)          DEFAULT NULL,
status              varchar(20)         NOT NULL DEFAULT 'idle', -- widened
watermark_snapshot  varchar(500)        DEFAULT NULL,
expiration_date     datetime            DEFAULT NULL,
upload_started_at   datetime            DEFAULT NULL,        -- v2.0.0 recovery
last_heartbeat      datetime            DEFAULT NULL,        -- v2.0.0 recovery
aborted_at          datetime            DEFAULT NULL,        -- v2.0.0 recovery
created_at          datetime            DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY (id),
UNIQUE KEY album_name      (album_name),
KEY status                 (status),
KEY user_id                (user_id),                        -- v2.0.0
KEY status_heartbeat       (status, last_heartbeat)          -- v2.0.0 recovery scan
```

`status` ammette ora: `idle | uploading | watermarking | deleting | aborted`. Album pre-v2.0.0 mantengono `user_id = NULL`: gli endpoint trattano `NULL` come legacy (no ownership check).

---

# File System

```
wp-content/uploads/Photolab/
├── assets/
│   ├── watermark.png               # watermark attivo (pubblico per anteprima)
│   └── watermark_<timestamp>.png   # snapshot durante upload batch (temp)
├── photos/<Album>/                 # protetta via .htaccess (originali, mai pubblici)
└── watermarked/<Album>/            # pubblica (featured images servite ai clienti)
```

Protezione `.htaccess` scritta in `register_activation_hook`:
```apache
Options -Indexes
<FilesMatch ".*">
  Order Allow,Deny
  Deny from all
</FilesMatch>
```

---

# Prevenzione Race Condition

| RC | Scenario | Fix |
|---|---|---|
| RC-1 | Doppio submit `/upload/start` stesso album | Lock atomico: `UPDATE ... SET status='uploading' WHERE status='idle'` — se `affected_rows=0` → 409 |
| RC-2 | Watermark sostituito durante chunk in volo | Snapshot al `/start`, chunk legge snapshot non `watermark.png` live |
| RC-3 | Stesso file caricato due volte nello stesso album | SHA256 + `UNIQUE KEY file_hash_album (file_hash, album_name)` — duplicato dentro stesso album → skip. Stesso file in album diversi è permesso. |
| RC-4 | Delete album durante upload | DELETE REST verifica `status='idle'`; se `uploading` → 409 |
| RC-5 | Term WC duplicato da chunk paralleli | Term creato solo in `/start`, `term_id` passato ai chunk come parametro |
| RC-6 | Cleanup AS + DELETE REST stessa foto | Query cleanup filtra `album.status IN ('idle','aborted')` via EXISTS subquery (join su `album_id`, fallback `album_name` per righe legacy) — salta album in `uploading`/`watermarking`/`deleting` |
| RC-7 | Recovery cron vs upload lento ma vivo | Heartbeat 30s lato JS + refresh opportunistico nel `/chunk`. Soglie 5/10 min. |
| RC-8 | Recovery scan vs DELETE admin contemporanei | Recovery CAS `WHERE status='uploading'`; DELETE CAS `WHERE status IN ('idle','aborted')`. Set disgiunti, no overlap. |
| RC-9 | Reset `aborted→idle` vs nuovo `/start` | `/start` esegue CAS `idle→uploading`: dopo reset l'utente può ripartire. Sequenza forzata dal CAS. |
| RC-10 | Heartbeat `{aborted:true}` mentre ultimo chunk in volo | `/chunk` controlla `status='uploading'` prima di processare; se `aborted` risponde 409. File già scritti restano. |
| RC-11 | Due esecuzioni recovery scan in parallelo | CAS `uploading→aborted`: solo una ottiene `affected_rows=1`, l'altra skippa. |
| RC-12 | Daily cleanup vs watermark job in volo (stessa foto) | CAS `watermarking→failed` su foto stuck: se il job legittimo sta processando la stessa riga, una delle due CAS fallisce (`affected_rows=0`). Il job perdente skippa o rethrow → AS retry. Mai stato inconsistente. |
| RC-13 | Daily cleanup vs `photolab_recovery_scan` | Daily filtra `album.status='watermarking'` per retrigger; recovery filtra `album.status='uploading'` per abort. Set disgiunti per costruzione. |
| RC-14 | Cleanup re-enqueue vs job AS già pendente per album | Guard `as_next_scheduled_action(WATERMARK_HOOK, null, "photolab_album_{id}")` prima di `schedule_single`. Skip se job esistente. |
| RC-15 | Notifica admin retry esaurite duplicata | Guard option `photolab_watermark_notified_{photo_id}` settata dopo prima notifica. Cancellata da `Watermark_Job` su CAS→`watermarked` per consentire ri-notifica futura se la foto fallisce nuovamente dopo retry manuale. |
| RC-16 | Chunk concorrente stesso album cross-node (multi-server) | Lock distribuito FASE 8 via `wp_cache_add` (Redis SET NX) o transient. Secondo nodo riceve 423. CAS DB `uploading→watermarking` resta last-line guard se lock fallisce/scade. |

---

# REST API Endpoint

Tutti protetti da `permission_callback` con `current_user_can('manage_options')` e nonce `wp_rest`.

| Metodo | Endpoint | Scopo |
|---|---|---|
| `POST` | `/photolab/v1/upload/start` | Crea album, snapshot watermark, term WC |
| `POST` | `/photolab/v1/upload/chunk` | Processa N file: upload + watermark + prodotto WC. Header `Idempotency-Key` (FASE 5). HTTP 423 `album_locked` se distributed lock acquisito da altro nodo (FASE 8). |
| `GET` | `/photolab/v1/upload/status` | Progresso job |
| `POST` | `/photolab/v1/upload/complete` | Finalizza, cleanup snapshot |
| `GET` | `/photolab/v1/albums` | Lista paginata per `#albumsTable` |
| `DELETE` | `/photolab/v1/albums/{id}` | Elimina album (solo se `status=idle`) |
| `POST` | `/photolab/v1/watermark` | Upload/sostituzione watermark (param: `position`) |
| `POST` | `/photolab/v1/watermark/position` | Aggiorna solo posizione watermark senza re-upload |
| `DELETE` | `/photolab/v1/watermark` | Rimozione watermark |
| `GET` | `/photolab/v1/settings` | Opzioni globali (incl. `watermark_position`) |
| `POST` | `/photolab/v1/upload/heartbeat` | **v2.0.0** — refresh `last_heartbeat` (CAS `status=uploading + user_id`) |
| `POST` | `/photolab/v1/albums/{id}/reset` | **v2.0.0** — CAS `aborted → idle`, clears `aborted_at` |
| `GET`  | `/photolab/v1/photos/watermark-status` | **v2.0.0 FASE 3** — aggregato `{pending, completed, failed, total}`, transient cache 2s |

**FASE 5 — Filtri + headers extra (no nuovi endpoint):**
- `woocommerce_product_file_download_path` (filter, priority 10) — gate sul download originale via `Download_Guard::filter_download_path()`. Block se `photo_status` non è `watermarked`. Non interferisce con prodotti non-Photolab.
- `POST /upload/chunk` accetta header opzionale `Idempotency-Key`. TTL transient 24h, prefisso `photolab_idempotent_`.

**FASE 6 — AS hooks + filter (no nuovi endpoint):**
- `photolab_daily_cleanup` (AS hook, cadence 24h, primo run `tomorrow 03:00:00`) — handler `Cleanup_Scheduler::run_daily_cleanup()`.
- `action_scheduler_retention_period` (filter top-level) — ritorna `7 * DAY_IN_SECONDS`. AS auto-elimina actions completate/failed più vecchie di 7 giorni.
- Re-enqueue `photolab_watermark_batch` (gruppo `photolab_album_{id}`) da `Cleanup_Scheduler::enqueue_watermark_retry()` quando una foto stuck/failed viene rimessa in coda e nessun job AS è già pendente per l'album.

**Endpoint v2.0.0 (FASE 4) — comportamento aggiornato:**
- `/upload/start` — **Rate limit ≥3 job attivi/utente → 429** "Maximum 3 concurrent uploads...". **Dedup `album_name+user_id` in `uploading`/`watermarking` → 409** "An album with this name is already...". CAS `idle→uploading` o INSERT diretto, `user_id` sempre scritto. Risposta include `album_id`, `status`. Rollback automatico in caso di term/snapshot fallito.
- `/upload/chunk` — **Ownership check** (`album.user_id === current user` o legacy `user_id=NULL`), status guard accetta `uploading` o `watermarking`, refresh heartbeat opportunistico. Foto inserite con `album_id`, `photo_status='uploaded'`, `retry_count=0`, `watermark_url=NULL`, `attachment_id=NULL`. Dopo loop: CAS `uploading→watermarking` (idempotente) + enqueue `photolab_watermark_batch` con gruppo `photolab_album_{id}`.
- `/upload/status` — **Ownership check** (introdotto FASE 4). Restituisce progresso da `wp_Photolab_albums`. 404 se album non trovato, 403 se ownership fallita.
- `/upload/complete` — **Ownership check**, CAS `uploading→idle`. Tipicamente fallisce (album già in `watermarking` dopo primo chunk): no-op idempotente, risposta include `album_status` corrente. Cleanup snapshot/price spostato a settle del job AS.
- `/upload/heartbeat` — **Ownership check** (introdotto FASE 4 per robustezza). Fast path: UPDATE atomico filtrato. Slow path: ispezione stato, risponde `{aborted:true}` se la recovery ha già deciso.
- `DELETE /albums/{id}` — **Ownership check** (legacy `user_id=NULL` esente). Catena CAS: `idle→deleting`, fallback `aborted→deleting`. Risposta 409 con `album_status` se entrambe falliscono.
- `POST /albums/{id}/reset` — **Ownership check**, CAS `aborted→idle`, clears `aborted_at`. Log info con album_id e stato precedente.
- `GET /photos/watermark-status?album_id=X` — **Ownership check**. Singola query aggregata su `wp_Photolab_photos` (counts per `photo_status`). Cache transient 2s. Frontend polling 2s dopo `/upload/complete`.

---

# Interfaccia Admin

SPA senza ricaricamenti di pagina. Tailwind via CDN. **JS vanilla puro** — nessuna Interactivity API, nessun ES module.

- Config passata da PHP a JS via `wp_localize_script` → `window.photolabConfig` (`restUrl`, `nonce`, `chunkSize`, `watermarkActive`, `watermarkUrl`).
- Il template `admin-page.php` usa `hidden` attribute HTML e `style="display:none"` per elementi inizialmente nascosti — **non** `data-wp-*`.
- Modal watermark usa `style.display = 'flex'/'none'` (non `hidden`) perché Tailwind `flex` sovrascrive `display:none` di `hidden`.
- `data-pl="closeWatermarkModal"` — selector usato dal JS per i pulsanti chiusura modal.

**La sezione "Apply Changes" è rimossa.** Il plugin appare nella sidebar WP con icona SVG (`assets/icon.svg`) registrata come data URI base64.

## Sezione "Upload Photo"
- `#albumName` — nome album
- `#expiration` — data scadenza
- `#price` — prezzo
- `#files` — selezione file multipli
- `#watermarkModalButton` — apre modal watermark
- `#uploadPhotosButton` — avvia upload chunked (5 file/chunk, parallelo)
- `#statusLoading` — contenitore progress bar (hidden di default)
- `#uploadProgressBar` — barra progresso
- `#uploadPhotosStatus` — testo contatore "3 / 10"
- `#uploadPhotosAlert` — alert successo/errore

## Sezione "Galleries Status"
- `#albumsTable` / `#albumsTbody` — tabella album con paginazione server-side
- `#loadMoreAlbumsButton` — carica altri album via REST senza reload
- Ogni riga: Album, N. Foto, Scadenza, Stato, pulsante Delete
- **v2.0.0** — Stato `aborted`: badge rosso (`bg-red-50 text-red-700`), tooltip `Upload interrupted — N photo(s) uploaded`, pulsante **Reset** giallo-ambra (`POST /albums/{id}/reset`) accanto a Delete. Selettori bottone in `data-pl-action="reset|delete"`.
- **FASE 4** — Stato badge/UI migliorato: `uploading` → "Uploading", `watermarking` → "Processing" (giallo), `aborted` → "Aborted" (rosso), `deleting` → "Deleting". Pulsante Delete disabilitato UI quando status `uploading`/`watermarking`/`deleting` (cursor-not-allowed, gray). Reset button visibile solo per `aborted`. Tooltip mostra conteggio foto nel caso `aborted`.
- **v2.0.0/FASE 4** — Heartbeat JS: `setInterval(30s)` parte dopo `/upload/start`, ferma su `/upload/complete` o quando heartbeat risponde `{aborted:true}`. Flag `state.upload.aborted` interrompe il loop chunk. Feedback toaste per reset success.

## Modale Watermark (`#watermarkModal`)
- **Stato A** (`#uploadWatermark`) — nessun watermark: form upload PNG
- **Stato B** (`#showWatermark`) — watermark esistente: preview
- Radio `watermarkPosition` (`fullwidth` | `bottom_right`) — sempre visibile, default `bottom_right`. Salvato in `photolab_watermark_position` WP option. Letto da `apply_watermark()` via `get_option()` durante upload chunk.
- `#saveWatermarkButton` — **biforcato**: se watermark attivo → `POST /watermark/position` (solo posizione); se non attivo → `POST /watermark` (file + posizione). Sempre visibile.
- `#deleteWatermarkButton` — chiama REST DELETE `/watermark`
- `#uploadWatermarkAlert` — feedback operazione

---

# Performance per Elevati Volumi

- Upload chunked: 5 file per chunk (filtrabile via `apply_filters('photolab_chunk_size', 5)`), sequenziale → ~4–5 min per 2000 foto.
- `wp_generate_attachment_metadata()` saltato per immagini watermarked → ~150ms risparmio/foto.
- `remove_all_filters('woocommerce_after_product_object_save')` durante batch → disabilita hook terzi lenti.
- Watermark: Imagick diretto (`new \Imagick()`) preferito; GD fallback con `imagecreatefrom*()`. **Non usare `wp_get_image_editor()`** per compositing watermark.
- Action Scheduler usato **solo** per cleanup file scaduti (background, non upload). Schedule in `plugins_loaded`, non in `activation_hook`.
- Indici DB su `album_name`, `published`, `file_hash_album` (chiave composta).
- `set_time_limit(120)` chiamato per ogni file nel loop chunk — wrappato in `function_exists()` check (WP.org compliance).
- Ogni file nel loop è wrappato in `try/catch \Throwable` — errori per singolo file non bloccano il chunk.

---

# v2.0.0 — Mappa Moduli FSM + Recovery + Watermark Async

| File | Ruolo |
|---|---|
| `includes/class-state-machine.php` | FSM: costanti `ALBUM_*` / `PHOTO_*`, `transition_album()`, `transition_photo()`, `is_valid_transition()`, `get_album()`, `get_photo()`. Build SQL parametrizzato con whitelist colonne. |
| `includes/class-lock.php` | **FASE 8** — `Lock::acquire/release/is_available` statici. `wp_cache_add` (object cache) o `set_transient` (fallback). Filter `photolab_use_distributed_lock` (default true) per disable. Group `photolab-locks`, prefix `photolab_lock_`. Layer opzionale, mai sostituto del CAS. |
| `includes/class-recovery-scheduler.php` | AS hook `photolab_recovery_scan` ogni 900s. Marca `uploading→aborted` con CAS quando heartbeat stale (>5 min) o `upload_started_at` >10 min senza heartbeat. Elimina `watermark_snapshot` orfano dentro `assets/`. |
| `includes/class-watermark-processor.php` | **FASE 3** — `Watermark_Processor::apply($source, $watermark, $dest, $context)` statico. Imagick + GD fallback. Posizione da `photolab_watermark_position`. Condiviso tra Watermark_Job (async) e qualsiasi futuro caller sincrono. |
| `includes/class-watermark-job.php` | **FASE 3** — `Watermark_Job::process_batch($album_id, $photo_ids)`. AS hook `photolab_watermark_batch`. CAS per-foto, `wp_insert_attachment`, `set_post_thumbnail`, retry budget option `photolab_watermark_attempt_{id}` (max 5, filtro `photolab_watermark_max_retries`), email admin su esaurimento. `maybe_finalise_album()` settle CAS + cleanup snapshot/price. |
| `includes/rest/class-heartbeat-controller.php` | `POST /upload/heartbeat`. Fast path: UPDATE atomico filtrato. Slow path: ispezione stato, risponde `{aborted:true}` quando il recovery cron ha già preso la decisione. |
| `includes/rest/class-photo-controller.php` | **FASE 3** — `GET /photos/watermark-status?album_id=X`. Query aggregata su `photo_status`. Ownership check + transient cache 2s. |
| `includes/class-download-guard.php` | **FASE 5** — `Download_Guard::init()` registra `woocommerce_product_file_download_path` (priority 10, 3 args). `filter_download_path()` lookup `photo_status` per `wc_product_id`, allow `watermarked`, block altri. Fail-open su DB error. |
| `includes/class-cleanup-scheduler.php` (esteso FASE 6) | **FASE 6** — `Cleanup_Scheduler::init()` registra anche AS hook `photolab_daily_cleanup`. `schedule_daily()`/`unschedule_daily()` (cadence 24h, primo run `tomorrow 03:00:00`). `run_daily_cleanup()` orchestra: 6.1.1 stuck AS jobs → 6.1.2 stuck `watermarking` photos retrigger → 6.1.3 `failed` retrigger budget-aware → 6.1.4 idempotency transients purge → 6.2 orphan disk/DB scan (log only) → log riepilogativo. Helper privati: `find_stuck_watermark_jobs`, `recover_stuck_watermarking_photos`, `retrigger_failed_photos`, `cleanup_idempotency_transients`, `scan_orphans`, `notify_admin`, `is_album_job_pending` (via `as_next_scheduled_action`), `enqueue_watermark_retry`, `extract_album_id_from_args`. Costanti: `DAILY_HOOK`, `WATERMARK_HOOK`, `PHOTO_RETRY_LIMIT=5`, `STUCK_THRESHOLD_SECONDS=HOUR_IN_SECONDS`. |
| `includes/class-watermark-job.php` (esteso FASE 6) | **FASE 6** — `bump_photo_retry_counter()` privato chiamato nel branch catch della process_batch: `update_option(photolab_watermark_retry_{photo_id}, +1)` + mirror `wp_Photolab_photos.retry_count`. Su CAS→`watermarked`: `delete_option(photolab_watermark_retry_{id})` + `delete_option(photolab_watermark_notified_{id})` per evitare accumulo permanente. |

**Bootstrap (`photolab.php`)**: i sei file vengono `require_once` insieme a `Database`/`Cleanup_Scheduler`. `Recovery_Scheduler::init()` + `::schedule()` chiamati in `plugins_loaded` (Action Scheduler non disponibile in `activation_hook`). `Cleanup_Scheduler::schedule_daily()` chiamato accanto a `::schedule()` in `plugins_loaded`. Filter `action_scheduler_retention_period` registrato a top-level (fuori da hook) per restituire `7 * DAY_IN_SECONDS`. Deactivation hook `Cleanup_Scheduler::unschedule_daily` aggiunto. `Heartbeat_Controller` + `Photo_Controller` registrati in `photolab_register_rest_routes()`. `add_action('photolab_watermark_batch', [Watermark_Job::class, 'process_batch'], 10, 2)` registrato a fondo `class-watermark-job.php`. `add_action('photolab_daily_cleanup', [$cleanup, 'run_daily_cleanup'])` registrato dentro `Cleanup_Scheduler::init()`.

**Logging v2.0.0 (FASE 4 aggiunto)**:
| Evento | Source | Livello |
|---|---|---|
| Transizione FSM riuscita | `photolab-fsm` | `info` |
| Transizione FSM fallita (`affected_rows=0`) | `photolab-fsm` | `warning` |
| Errore SQL nelle CAS | `photolab-fsm` | `error` |
| Rate limit raggiunto in `/upload/start` | `photolab-rate-limit` | `warning` |
| Dedup album_name bloccata in `/upload/start` | `photolab-rate-limit` | `debug` |
| Ownership check fallito su qualsiasi endpoint | `photolab-ownership` | `warning` |
| Heartbeat ricevuto | `photolab-heartbeat` | `debug` (solo `WP_DEBUG`) |
| Album abortito da recovery | `photolab-recovery` | `warning` |
| Reset album | `photolab-fsm` | `info` (via `Album_Controller::reset_item`) |
| Delete album abortito | `photolab-fsm` | `info` |
| Job watermark start/end batch | `photolab-watermark-job` | `info` |
| Foto watermarked OK | `photolab-watermark-job` | `info` |
| Foto skip (deleted/conflict) | `photolab-watermark-job` | `debug` |
| Eccezione watermark + retry | `photolab-watermark-job` | `error` |
| Lock acquisito | `photolab-lock` | `debug` |
| Lock busy (concurrent worker) | `photolab-lock` | `info` |
| Lock rilasciato | `photolab-lock` | `debug` |
| Lock release exception | `photolab-lock` | `warning` |
| Retry esaurite, email admin | `photolab-watermark-job` | `error` |
| Enqueue chunk → AS | `photolab-upload` | `info` |
| Watermark engine OK (Imagick/GD) | `photolab-watermark-job` | `debug` |
| Download bloccato (`uploaded`/`watermarking`) | `photolab-download-guard` | `info` |
| Download bloccato (`failed`/`deleted`/unknown) | `photolab-download-guard` | `warning` |
| SQL error in lookup `photo_status` | `photolab-download-guard` | `error` |
| Idempotent replay hit | `photolab-idempotency` | `debug` |
| Idempotent response cached | `photolab-idempotency` | `debug` |
| Daily cleanup start/end + summary | `photolab-cleanup` | `info` |
| Stuck AS watermark job rilevato | `photolab-cleanup` | `warning` (o `error` se attempts ≥ 5 + notify) |
| Foto stuck `watermarking` >1h | `photolab-cleanup` | `warning` (CAS→failed) |
| Foto failed retriggered | `photolab-cleanup` | `info` (CAS failed→uploaded + nuovo retry_count) |
| Foto retry esaurite (≥5) | `photolab-cleanup` | `error` + notify admin (one-shot via guard option) |
| Idempotency transients purged | `photolab-cleanup` | `debug` (count) |
| Orphan watermarked file su disco (album `aborted`) | `photolab-cleanup` | `warning` |
| Orphan photo row (album mancante) | `photolab-cleanup` | `warning` |
| Notifica admin inviata | `photolab-cleanup` | `info` (subject) |
| Re-enqueue watermark batch da cleanup | `photolab-cleanup` | `info` (album, photo count, action_id) |
| Bump retry counter foto | `photolab-watermark-job` | `debug` (photo_id, retry_count) |

**Stati FSM**

```
Album
  idle ──► uploading ──► watermarking ──► idle
   ▲           │                            │
   │           └──► aborted ◄───────────────┘
   │                  │
   └──────────────────┘  (POST /albums/{id}/reset)

   idle ──► deleting
   aborted ──► deleting

Foto
  uploaded → watermarking → watermarked
                          ↘ failed → watermarking (retry, max 5)
  * → deleted
```

---

# Codice

- Namespace: `Photolab` (PascalCase, tutti i file PHP).
- Segui le **WordPress Coding Standards**.
- Ogni funzione/classe deve avere blocco PHPDoc completo.
- Log con `wc_get_logger()->info()` / `debug()` / `error()` all'inizio, fine e punti critici.
- Non lasciare mai funzioni vuote — se funzionalità non sviluppata, lancia eccezione esplicita.
- Usa hook nativi (`add_action`, `add_filter`, `do_action`) per estensibilità.
- Tutti gli input validati e sanitizzati. Tutti gli output escaped. Tutte le query con `$wpdb->prepare()`.

---

# Controlli Continui

Durante lo sviluppo, verifica sempre:
- Soluzione non replica funzioni già presenti in WP/WC.
- Pattern utilizzati (REST controller, taxonomie, attachment) sono quelli raccomandati dal Core.
- Sicurezza rispettata: nonce, escaping, validazione, `$wpdb->prepare()`.
- Race condition coperte dai fix concordati.

---

# Stato Pubblicazione WP.org

Analisi completata il 2026-04-26. File `publication_issues.md` nella root.

**Fix applicati (tutti i bloccanti risolti):**
- `class-activator.php` — `wp_die()` ora usa `esc_html__()` e `array_map('esc_html', $errors)`
- `assets/js/admin.js` — tutte le stringhe italiane tradotte in inglese
- `photolab/readme.txt` — creato con struttura standard WP.org (inclusa nota Apache/Nginx)
- `photolab/languages/photolab.pot` — generato manualmente (44 stringhe)
- `photolab.php` — aggiunto `Domain Path: /languages` nell'header
- **Tailwind CDN → build locale** — `assets/css/admin.css` generato via Tailwind CLI v3 (v1.0.9)

**Warning non bloccanti residui:**
- ~~`set_time_limit(120)` in `class-upload-controller.php`~~ — **Risolto in v2.0.0** (wrap in `function_exists()` aggiunto).
- **`Plugin URI`** in `photolab.php` — aggiornare con URL pubblico valido
- `esc_url()`/`esc_html()` in JSON response `Settings_Controller` — semanticamente improprio ma non causa rifiuto

**Strumenti:**
```bash
# Rigenerare .pot dopo modifiche PHP
wp i18n make-pot photolab/ photolab/languages/photolab.pot --domain=photolab

# Verificare coding standards
./vendor/bin/phpcs --standard=WordPress photolab/

# Ricompilare Tailwind CSS (dopo modifiche a templates/ o assets/js/)
cd photolab && npm run build:css
```

---

# Consegna

Il plugin finale dovrà essere:
- Completamente funzionante secondo i flussi descritti.
- Privo di bug noti.
- Documentato (README, PHPDoc nel codice).
- Pronto per installazione su hosting managed con volumi di foto elevati.
