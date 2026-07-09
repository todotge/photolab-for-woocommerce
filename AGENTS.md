# Ruolo

Sei un agente di sviluppo senior per plugin WordPress + WooCommerce.  
Lavorerai esclusivamente su indicazioni di questo brief, senza inventare funzionalità, duplicare codice esistente o lasciare metodi incompleti.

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

# Stato Attuale

Versione plugin: **1.0.9**. Tutte le fasi (1–8) completate. Plugin deployato su sito live.

**Decisioni architetturali critiche prese in produzione:**
- Interactivity API **abbandonata** — `cdn.tailwindcss.com` iniettava `type="module"` dinamici che rompevano l'import map WP. CDN ora rimosso.
- `wp_get_image_editor()` **non usato per watermark** — `get_image()` è `protected`, non accessibile dall'esterno.
- `Cleanup_Scheduler::schedule()` **non chiamato in `activation_hook`** — Action Scheduler non è inizializzato in quel momento. Viene chiamato in `plugins_loaded`.
- Watermark: `new \Imagick($path)` diretto oppure GD con `imagecreatefromjpeg/png/webp/gif`.
- **Tailwind `hidden` override** — qualsiasi elemento con classe `flex` ignora l'attributo HTML `hidden`. Usare sempre `style.display = 'flex'/'none'` via JS (non `.hidden = true/false`). Già applicato a: modal watermark, `#loadMoreAlbumsButton`.
- **Icona sidebar** — registrata come SVG base64 data URI in `class-admin.php` (`data:image/svg+xml;base64,...`), non come URL a file. Non usare `PHOTOLAB_PLUGIN_URL . 'assets/...'` per l'icona menu.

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
Per ogni file nel chunk:
1. Valida MIME type con `wp_check_filetype_and_ext()`.
2. Calcola SHA256 file, controlla duplicati (`file_hash` in DB) → skip se già presente.
3. `wp_handle_upload()` → salva originale in `photos/<Album>/`.
4. `wp_unique_filename()` → nome univoco.
5. Watermark applicato direttamente con `new \Imagick($path)` (o GD fallback) — **NON** usare `wp_get_image_editor()` per il watermark (il suo resource interno è `protected` e non accessibile). Salva in `watermarked/<Album>/`.
6. `wp_insert_attachment()` → watermarked entra in Media Library (ottieni `attachment_id`). **NON** chiamare `wp_generate_attachment_metadata()`.
7. `remove_all_filters('woocommerce_after_product_object_save')` → disabilita hook terzi.
8. `new WC_Product_Simple()`:
   - `set_virtual(true)`, `set_downloadable(true)`
   - `set_downloads([URL diretto originale])` — path diretto, no attachment
   - `set_category_ids([$term_id])` — term_id da Step 1
   - `set_regular_price($photo_price)`
   - `set_name($photo_name)`
   - `set_status('publish')`
   - `save()` → ottieni `product_id`
9. `set_post_thumbnail($product_id, $attachment_id)`.
10. `INSERT wp_Photolab_photos` con `published=1`, `wc_product_id`, `attachment_id`, `file_hash`, `expiration_date` (propagata da `wp_Photolab_albums.expiration_date` letta al `/chunk`).
11. Ripristina filtri WC.
12. Ritorna `{ processed, total, errors }`.

## Step 3 — `/upload/status`
Legge progresso da `wp_Photolab_albums`. Frontend polling ogni chunk.

## Step 4 — `/upload/complete`
Imposta `album_status = idle`. Elimina snapshot watermark temporaneo.

---

# Database

Prefisso tabelle: `wp_Photolab_` (prefisso WordPress + `Photolab_`).

## `wp_Photolab_photos`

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

## `wp_Photolab_albums`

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
| RC-6 | Cleanup AS + DELETE REST stessa foto | Query cleanup filtra `album.status = 'idle'` via EXISTS subquery — salta album in `deleting` |

---

# REST API Endpoint

Tutti protetti da `permission_callback` con `current_user_can('manage_options')` e nonce `wp_rest`.

| Metodo | Endpoint | Scopo |
|---|---|---|
| `POST` | `/photolab/v1/upload/start` | Crea album, snapshot watermark, term WC |
| `POST` | `/photolab/v1/upload/chunk` | Processa N file: upload + watermark + prodotto WC |
| `GET` | `/photolab/v1/upload/status` | Progresso job |
| `POST` | `/photolab/v1/upload/complete` | Finalizza, cleanup snapshot |
| `GET` | `/photolab/v1/albums` | Lista paginata per `#albumsTable` |
| `DELETE` | `/photolab/v1/albums/{id}` | Elimina album (solo se `status=idle`) |
| `POST` | `/photolab/v1/watermark` | Upload/sostituzione watermark (param: `position`) |
| `POST` | `/photolab/v1/watermark/position` | Aggiorna solo posizione watermark senza re-upload |
| `DELETE` | `/photolab/v1/watermark` | Rimozione watermark |
| `GET` | `/photolab/v1/settings` | Opzioni globali (incl. `watermark_position`) |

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
- `set_time_limit(120)` in `class-upload-controller.php:373` — wrappare in `if ( function_exists( 'set_time_limit' ) )`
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

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

When the user types `/graphify`, invoke the `skill` tool with `skill: "graphify"` before doing anything else.

Rules:
- For codebase questions, first run `graphify query "<question>"` when graphify-out/graph.json exists. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Dirty graphify-out/ files are expected after hooks or incremental updates; dirty graph files are not a reason to skip graphify. Only skip graphify if the task is about stale or incorrect graph output, or the user explicitly says not to use it.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
