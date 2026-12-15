# Changelog — Photolab for WooCommerce (Free)

Tutte le modifiche al plugin base gratuito.
Le feature PRO-only sono in `photolabPro/CHANGELOG.md`.

---

## [0.0.6] — In sviluppo

### Diagnostica & Resilienza
- **Health check endpoint** — `GET /photolab/v1/health` restituisce versione PHP/WP/WC, image engine, memory/upload limits, directory permissions. Nessuna auth richiesta.
- **System status page** — tabella read-only "System Info" nella admin page: PHP version, Imagick/GD status con checkmark/cross, memory limit, upload limits, DB schema version, directory writability.
- **Codici errore machine-readable** — tutte le REST responses includono `code` (es. `album_name_conflict`, `rate_limit_exceeded`, `chunk_too_large`) oltre a `message`. Client JS può ramificare su `code` invece che su stringhe localizzate.
- **Nginx config notice** — banner admin dismissibile che mostra il location block Nginx da copiare se il server non è Apache. Visibile solo se `$_SERVER['SERVER_SOFTWARE']` non contiene 'Apache'.
- **Watermark preview** — nel watermark modal, carica un'immagine di test e applica watermark con posizione corrente, mostra anteprima senza salvare. Usa la prima foto dell'ultimo album come canvas di test.

---

## [0.0.7] — Album Management

### Galleries Status migliorata
- **Ricerca testuale** — input search sopra tabella, filtra per nome album lato server (`GET /albums?search=`).
- **Filtro per stato** — dropdown con stati FSM (idle, uploading, watermarking, aborted). Combina con search.
- **Bulk delete** — checkbox su ogni riga + "Delete Selected" button. `DELETE /albums/bulk` con body `{"ids":[1,2,3]}`, atomico (fallisce tutta se un ID non è cancellabile).
- **Dettaglio album espandibile** — click su riga album espande pannello sotto con lista foto: nome file, dimensione, stato watermark, WC product ID, link edit product. Dati già in `wp_Photolab_photos`, solo UI.

### Ordinamento foto
- **Drag & drop riordino foto** — nella vista dettaglio, trascina foto per riordinare. Salva ordine in `menu_order` dei WC products. Cambia ordine visualizzazione nella categoria WooCommerce.
- Endpoint `POST /albums/{id}/reorder` con body `{"order": [photo_id, ...]}`.

---

## [0.0.8] — Export & Organizzazione

### Export
- **CSV export albums** — bottone "Export CSV" sopra tabella. `GET /albums/export` restituisce CSV con colonne: album name, photo count, price per photo, expiration date, status, created date, total revenue.
- **Download album ZIP** — nel dettaglio album, bottone "Download ZIP". `GET /albums/{id}/download` → ZIP di tutte le foto originali. Solo admin. Stream progressivo, no memory limit.

### Organizzazione
- **Note interne album** — campo textarea "Internal notes" nell'upload form. Salvato in colonna `notes` (NULLABLE) di `wp_Photolab_albums`. Visibile nel dettaglio album. Non esposto ai clienti.
- **Category prefix** — opzione `photolab_category_prefix` (default vuoto). Es: "Photolab — " → `product_cat` create sono "Photolab — Matrimonio". Separa prodotti Photolab da altri nel frontend shop.

### Duplicazione album
- `POST /albums/{id}/duplicate` — copia album con nuovo nome (es. "Matrimonio (copia)"). Crea nuovi WC products dalle stesse foto. Utile per ristampe o varianti di pricing.

---

## [0.0.9] — Performance & Power-user

### Upload migliorato
- **Speed indicator** — durante upload, mostra MB/s e ETA stimato. Calcolato lato client su media ultimi 3 chunk. Aggiornato ad ogni chunk completato.
- **WebP output** — se server supporta WebP, watermark salvati in formato WebP (qualità 82). Riduce dimensione file del 40-60%. Controllo `wp_image_editor_supports('image/webp')`. Fallback JPEG.
- **Thumbnail quality** — filtro `photolab_watermark_quality` (default 82, range 1-100) per controllare compressione JPEG/WebP output.

### WP-CLI
- `wp photolab list-albums [--status=<state>] [--format=table|csv|json]` — lista album
- `wp photolab cleanup-orphans [--dry-run]` — trova e rimuovi record orfani (foto senza album, prodotti WC eliminati)
- `wp photolab reset-album <id>` — reset album bloccato
- `wp photolab migrate-db [--dry-run]` — esegui migrazioni DB pendenti
- `wp photolab stats` — statistiche: album totali, foto totali, spazio disco, engine usato

### Resilienza
- **Retry automatico watermark falliti** — opzione `photolab_watermark_auto_retry` (default on). Foto in stato `failed` vengono ri-accodate automaticamente dal recovery scheduler dopo 1 ora.
- **Alert watermark esauriti** — admin notice se >5 foto in stato `failed` nello stesso album.

---

## [0.0.5] — 2026-07-10 — Initial Public Release

- Bulk chunked upload (5 files/chunk, supports 2000+ photos per album)
- Inline watermarking during upload (Imagick preferred, GD fallback)
- Configurable watermark position: full-width or bottom-right
- Each photo becomes a virtual downloadable WooCommerce product
- Original photos protected from public access (`.htaccess` deny)
- Download blocked until watermark completes (HTTP 425) or expired (HTTP 410)
- Multi-upload: up to 3 concurrent album uploads per user with rate limiting
- Automatic recovery of interrupted uploads (client heartbeat 30s + server cron 5min)
- FSM with CAS transitions (album: idle/uploading/watermarking/aborted/deleting)
- Idempotency-Key on chunk endpoints for safe retry
- Distributed lock (MySQL GET_LOCK / transient fallback) for multi-server
- Daily cleanup failsafe: stuck photo detection, retry budget (5), orphan scan, log retention (30d)
- Structured logging via `wc_get_logger` (13 sources, auto-context, sensitive data redaction)
- Album expiration management with automatic cleanup
- SHA-256 deduplication within albums
- SPA admin panel (vanilla JS + Tailwind CSS, zero page reloads)
- HPOS compatible
- Pretty Permalinks enforcement notice
- WP-CLI removed: `media regenerate` on activation (incompatible with hosting senza WP-CLI)
- WordPress 6.5+, WooCommerce 8.0+, PHP 8.1+
