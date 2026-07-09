# Photolab v2.2.5 — Self-Healing Upload & Watermark Plugin

## Stato Attuale

Plugin completamente funzionante con inline watermark. Upload → watermark → idle in una singola richiesta HTTP.

| Componente | Versione |
|-----------|----------|
| Plugin | 2.2.5 |
| DB schema | 1.4.0 |
| PHP min | 8.1 |
| WP min | 6.5 |
| WC min | 8.0 |

## Documentazione

| File | Contenuto |
|------|-----------|
| ARCHITECTURE.md | Architettura completa, classi, DB, REST, sicurezza |
| FLOWS.md | Diagrammi di flusso dettagliati (upload, watermark, recovery, cleanup, delete, expiration) |
| INSTRUCTIONS.md | Setup, configurazione, troubleshooting |
| readme.txt | WP.org plugin readme |
| AGENTS.md | Questo file — istruzioni per AI agent |
| CLAUDE.md | Istruzioni per Claude Code |
| FASI.md | Riepilogo fasi correzione |
| STEP_FASI.md | Dettaglio step per ogni correzione |
| ANALISI_COMPLETA_EVENTI.md | Race condition, stuck states, performance |
| publication_issues.md | WP.org publication audit |

## Decisoni Architetturali

- **Inline watermark** (v2.2.4+): applicato durante la stessa richiesta HTTP del chunk, non in coda AS
- **Resize 1200px**: prima del watermark, output max 1200px
- **Solo `woocommerce_thumbnail`**: generato via `wp_get_image_editor()`, non tutti gli intermediate
- **Nessuna Interactivity API**: JS vanilla SPA (`assets/js/admin.js`)
- **Nessun CDN Tailwind**: build locale (`assets/css/admin.css`)
- **CAS per tutte le transizioni**: FSM con `State_Machine`, race condition impossibili
- **Recovery scan ogni 5 min**: ri-accoda sempre tutte le foto pending (nessun blocco `is_album_job_pending`)
- **Watermark snapshot**: copia al `/start`, chunk legge snapshot non live

## Vincoli

- Mai duplicare funzioni WP/WC esistenti
- Mai modificare logica esistente senza richiesta
- Mai rinominare funzioni/metodi/classi
- Mai introdurre TODO o placeholder
- Namespace `Photolab`, PHPDoc completo, `$wpdb->prepare()` sempre
- Tailwind: mai CDN, solo build locale via `npm run build:css`

## graphify

Knowledge graph in `graphify-out/`. Dopo ogni modifica codice:
```bash
graphify update .                        # AST-only, zero costo API
graphify-temporal enrich --git           # timestamps
```

Per domande sul codebase: `graphify query "<domanda>"` o `graphify path "<A>" "<B>"`.

## graphify-temporal

Tool separato per arricchimento temporale del grafo. Installato via pip.
```bash
/media/luke/TODOT/axis_venv/bin/graphify-temporal enrich --git
```

Usare `graphify-temporal impact NODE_A NODE_B` per root-cause tracing prima di grep manuale.
