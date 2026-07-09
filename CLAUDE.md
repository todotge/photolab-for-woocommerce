# Photolab v2.2.5 — Guida per Claude Code

## Prima di Tutto

Leggi `ARCHITECTURE.md` per l'architettura completa, `FLOWS.md` per i diagrammi di flusso, `INSTRUCTIONS.md` per setup e troubleshooting.

## Tooling

```bash
# Graphify v0.9.7
graphify query "<domanda>"        # BFS traversal
graphify path "<A>" "<B>"        # shortest path
graphify explain "<concept>"      # nodo explanation
graphify update .                # AST-only (zero costo API)
graphify extract . --no-cluster  # headless extraction
graphify cluster-only .          # ri-clustering
graphify label .                 # ri-nomina comunità (LLM)
graphify affected "X"            # reverse traversal

# Graphify-temporal v1.0.0
PATH=/media/luke/TODOT/axis_venv/bin:$PATH
graphify-temporal enrich --git
graphify-temporal query "<search>"
graphify-temporal timeline "<node_id>"
graphify-temporal impact "A" "B"
graphify-temporal stats

# Build
composer run test                        # PHPUnit
composer run phpcs                       # Coding standards
npm run build:css                        # Tailwind CSS
```

## Architettura (riassunto)

### Upload Pipeline (inline watermark)
```
POST /upload/start → N × POST /upload/chunk → POST /upload/complete
```

Ogni chunk: 5 foto, ognuna → MIME check → SHA256 dedup → upload originale → WC product → **watermark inline** (resize 1200px + compositing + Media Library + thumbnail) → watermarked.

Niente Action Scheduler per watermark. Niente coda AS. Niente recovery per watermark.

### Watermark Processing
1. Imagick → resize 1200px → compose → JPEG q75
2. GD fallback → memory guard → dynamic quality
3. CLI ImageMagix fallback (se `exec()` disponibile)

Solo `woocommerce_thumbnail` generato (300×300 crop).

### FSM Album
```
idle ──→ uploading ──→ watermarking ──→ idle
  ↑          │               │
  │          ↓               ↓
  │       aborted ←───── aborted
  │          │
  └────── deleting ──→ aborted
```

### FSM Photo
```
uploaded ──→ watermarking ──→ watermarked
  │               │
  ↓               ↓
failed ←──── watermarking
```

### Recovery (ogni 5 min)
- Aborta upload stale (heartbeat >5 min)
- Ri-accoda TUTTE le uploaded/failed su album watermarking
- Re-triggera failed photos (max 5 retry)
- Auto-settle album quando tutte le foto sono terminali
- Dead letter: failed foto >7gg

### Cleanup (ogni ora)
- Foto expired → trash WC product + unpublished
- Transienti idempotency scaduti
- File orfani su disco

### Sicurezza
- REST: `current_user_can('manage_options')` + `X-WP-Nonce`
- File originali: `.htaccess Deny from all` in `photos/<Album>/`
- Download: `Download_Guard` verifica `photo_status = 'watermarked'`
- Snapshot watermark: path validato con `realpath()` prima di `unlink()`

### Performance
- Resize 1200px prima del watermark
- Solo `woocommerce_thumbnail` generato
- `remove_all_filters('woocommerce_after_product_object_save')` nel loop chunk
- `set_time_limit(120)` per foto
- CAS per tutte le transizioni (nessun lock)

## Nomi File e Classi

```
photolab.php                       → Bootstrap
includes/class-activator.php      → Attivazione/disattivazione
includes/class-admin.php           → Menu admin, enqueue, settings UI
includes/class-admin-notices.php   → Notice dismissibili
includes/class-cleanup-scheduler.php → Cleanup, recovery watermark, dead letter
includes/class-database.php        → Schema, migrazioni, indici
includes/class-download-guard.php  → Blocca download non watermarked
includes/class-lock.php            → Lock distribuito
includes/class-logger.php          → Logger strutturato
includes/class-recovery-scheduler.php → Upload stale abort, re-enqueue
includes/class-state-machine.php   → FSM con CAS
includes/class-watermark-job.php   → generate_thumbnail_meta(), legacy AS worker
includes/class-watermark-processor.php → Compositing Immagini (Imagick/GD/CLI)
includes/rest/class-upload-controller.php → Upload pipeline
includes/rest/class-heartbeat-controller.php → Heartbeat
includes/rest/class-album-controller.php → CRUD album
includes/rest/class-photo-controller.php → Watermark status
includes/rest/class-watermark-controller.php → Caricamento watermark
includes/rest/class-settings-controller.php → Impostazioni
```

## Decisioni Architetturali Bloccanti

- **Inline watermark** (v2.2.4): applicato durante chunk, non AS
- **Nessuna Interactivity API**: JS vanilla SPA
- **Nessun CDN Tailwind**: build locale via CLI
- **Watermark snapshot**: copia al `/start`, non watermark live
- **Recovery sempre attivo**: nessun blocco `is_album_job_pending()`

## Database

### `wp_Photolab_albums`
`id`, `album_name`(UNIQUE), `term_id`, `user_id`, `status`, `watermark_snapshot`, `expiration_date`, `upload_started_at`, `last_heartbeat`, `aborted_at`, `created_at`

### `wp_Photolab_photos`
`id`, `album_id`(FK), `album_name`, `photo_name`, `photo_price`, `file_url`, `watermark_url`, `file_hash`, `expiration_date`, `published`, `wc_product_id`, `attachment_id`, `photo_status`, `retry_count`, `updated_at`

Indici: UNIQUE `(file_hash, album_name)`, `photo_status`, `published`

## REST API

Namespace `photolab/v1`. Tutti con `permission_callback` = `current_user_can('manage_options')` + nonce.

| Endpoint | Metodo | Scopo |
|----------|--------|-------|
| /upload/start | POST | Crea album, snapshot watermark |
| /upload/chunk | POST | Upload + watermark inline |
| /upload/complete | POST | Finalizza album |
| /upload/status | GET | Progresso |
| /upload/heartbeat | POST | Liveness (30s) |
| /albums | GET | Lista paginata |
| /albums/{id} | DELETE | Elimina album |
| /albums/{id}/reset | POST | Reset aborted→idle |
| /photos/watermark-status | GET | Progresso watermark |
| /watermark | POST/DELETE | Carica/rimuovi watermark |
| /watermark/position | POST | Aggiorna posizione |
| /settings | GET | Impostazioni globali |

## Standard

- PHP 8.1+, WordPress Coding Standards
- Namespace `Photolab`, PHPDoc completo
- `$wpdb->prepare()` per tutte le query
- Input sanitized, output escaped
- Nonce via `X-WP-Nonce` header
- Tutte le foto wrappate in try/catch \Throwable

## CI

GitHub Actions: PHP 8.1/8.2/8.3 lint + test + Tailwind build.
```bash
composer run phpcs   # 0 errori (--warning-severity=0)
composer run test    # 9 test, 42 assertion
```
