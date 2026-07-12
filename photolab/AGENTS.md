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
| CODEBASE_MAP.md | Inventario completo: costanti, hook, REST, DB, query SQL, classi, metodi, opzioni WP |
| TESTS_PHOTOLAB.md | Guida completa test: unit (19 file), integration (11 file), bootstrap, CI/CD |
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

## Test

```bash
# Tutti i test
composer run test

# Solo unit (no WP/WC, ovunque)
composer run test -- --testsuite unit

# Solo integration (richiede MySQL + WP + WC in /tmp)
composer run test -- --testsuite integration

# Singolo file / metodo
vendor/bin/phpunit tests/Unit/StateMachineTest.php
vendor/bin/phpunit --filter test_cas_update_fails

# CI gates
composer run phpcs    # WordPress coding standards
composer run phpstan  # Static analysis level 6
```

Per dettagli su bootstrap, stub, integration environment e self-hosted runner: `../TESTS_PHOTOLAB.md`.

## graphify v0.9.7

```bash
# Navigazione codebase
graphify query "<domanda>"         # BFS traversal
graphify query "<domanda>" --dfs   # DFS traversal
graphify path "<A>" "<B>"         # shortest path
graphify explain "<concetto>"      # nodo e vicini
graphify affected "X"              # reverse traversal

# Aggiornamento
graphify update .                  # AST-only, zero costo API
graphify extract . --no-cluster   # estrazione completa headless
graphify cluster-only .           # ri-clustering
graphify label .                  # ri-nomina comunità (LLM)

# Diagnostica
graphify diagnose multigraph      # edge collapse risk
graphify tree                     # collapsible tree HTML
graphify benchmark [graph.json]   # token reduction metrics

# Git integration
graphify clone <github-url>
graphify merge-graphs <g1> <g2>
graphify merge-driver

# Memory / feedback loop
graphify save-result              # salva risultato query
graphify reflect                  # aggrega in LESSONS.md
```

## graphify-temporal v1.0.0

```bash
export PATH=/media/luke/TODOT/axis_venv/bin:$PATH

# Enrich
graphify-temporal enrich              # mtime
graphify-temporal enrich --git        # git history (clone-safe)
graphify-temporal enrich --cross-file # edge cronologici

# Query
graphify-temporal query "<search>"
graphify-temporal query --since YYYY-MM-DD
graphify-temporal query --order newest-first

# Timeline
graphify-temporal timeline "<node_id>"

# Root-cause tracing (prima di grep manuale!)
graphify-temporal impact "A" "B"
graphify-temporal impact "A" "B" --hops 5
graphify-temporal impact "A" "B" --json

# Stats
graphify-temporal stats
graphify-temporal stats --json
```
