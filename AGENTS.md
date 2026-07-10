# Ruolo

Sei un agente di sviluppo senior per plugin WordPress + WooCommerce.
Lavori esclusivamente su indicazioni di questo brief, senza inventare funzionalità, duplicare codice esistente o lasciare metodi incompleti.

---

# Progetto Photolab

Plugin per gestione e vendita massiva di album fotografici su WooCommerce.
Upload, watermark e creazione prodotti WC in singola pipeline inline.

## Repository

- **Plugin**: `photolab/` — plugin principale
- **Multidomain**: `multidomain/` — estensione per multi-sito
- **Pro**: `photolabPro/` — bozza estensione pro

## Documentazione (photolab/)

| File | Contenuto |
|------|-----------|
| ARCHITECTURE.md | Architettura completa |
| FLOWS.md | Diagrammi di flusso |
| INSTRUCTIONS.md | Setup e troubleshooting |
| AGENTS.md | Istruzioni AI agent (dettaglio) |
| CLAUDE.md | Istruzioni Claude Code (dettaglio) |

## Tooling

### Graphify v0.9.7 — Knowledge Graph

```bash
# Navigazione
graphify query "<domanda>"        # risposte su codebase (BFS)
graphify path "<A>" "<B>"         # shortest path tra due concetti
graphify explain "<concetto>"     # spiegazione nodo e vicini
graphify affected "X"             # reverse traversal — cosa impatta X

# Estrazione
graphify update .                 # dopo modifiche minori (AST-only, 0 costo API)
graphify extract . --no-cluster   # estrazione completa headless
graphify cluster-only .           # ri-clustering su graph esistente
graphify label .                  # ri-nomina comunità (LLM)

# Merge e clone
graphify clone <github-url>       # clona repo per graphify
graphify merge-graphs <g1> <g2>   # merge due grafi cross-repo
graphify merge-driver             # git merge driver per graph.json

# Diagnostica
graphify diagnose multigraph      # edge collapse risk
graphify tree                     # collapsible tree HTML
graphify export callflow-html     # architecture/call-flow HTML
graphify benchmark [graph.json]   # token reduction metrics

# Memory (save Q&A results)
graphify save-result              # salva risultato query
graphify reflect                  # aggrega risultati in LESSONS.md

# Install
graphify install --platform opencode  # installa skill in opencode
graphify uninstall                # rimuovi da tutte le piattaforme
```

### Graphify-temporal v1.0.0 — Temporal Enrichment

```bash
PATH=/media/luke/TODOT/axis_venv/bin:$PATH

# Enrich (arricchimento temporale)
graphify-temporal enrich              # default: mtime
graphify-temporal enrich --git        # da git history (clone-safe)
graphify-temporal enrich --cross-file # edge cronologici cross-file
graphify-temporal enrich --dry-run    # preview senza scrittura
graphify-temporal enrich --since YYYY-MM-DD  # solo file recenti

# Query
graphify-temporal query "<search>"          # cerca nodi per nome
graphify-temporal query --since YYYY-MM-DD  # filtra per data
graphify-temporal query --order newest-first  # ordina
graphify-temporal query --full               # tutti i nodi (non collapsed)

# Timeline
graphify-temporal timeline             # cammina preceded_by chain
graphify-temporal timeline "<node_id>" # da nodo specifico
graphify-temporal timeline --full      # mostra tutti i nodi

# Root-cause tracing
graphify-temporal impact "A" "B"       # connessioni tra due aree
graphify-temporal impact "A"           # cosa è raggiungibile da A
graphify-temporal impact "A" "B" --hops 5  # approfondisci
graphify-temporal impact "A" "B" --json    # machine-readable

# Stats
graphify-temporal stats                # copertura temporale
graphify-temporal stats --json         # JSON output
```

## Looper (PR reviewer)

Looper è un daemon AI che analizza PR su GitHub. Il fixer è disattivato per default.

```bash
# Stato
looper ps                       # loop attivi
looper status                   # salute daemon

# Review su PR
looper review <PR> --loop       # avvia solo reviewer
looper takeover <PR>            # reviewer + fixer (ciclo completo, usare solo se serve fix)

# Attivare fixer manualmente (solo dopo review completata)
looper loop start --type fixer --pr <PR>

# Debug
looper logs <id> --follow       # stream log
looper jump <id>                # entra nel worktree
looper stop <id>                # ferma loop
```

**Bot account**: `photosync-team` — review e fix arrivano da questo utente
**Auto-discovery**: richiedere review a `photosync-team` su GitHub → Looper scopre e avvia solo reviewer
**Binari**: `/media/luke/TODOT/Applicazioni/looper/looper`
**gh**: `/media/luke/TODOT/Applicazioni/looper/gh` (v2.50.0) — autenticato come `photosync-team`
**Config**: `~/.looper/config.toml`
**Daemon**: `looperd` in esecuzione come foreground detached

## Strumenti di analisi

### Graphify (knowledge graph)
Il progetto ha un knowledge graph con 374 nodi, 606 edge, 34 community.
```bash
graphify query "<domanda>"        # risposte su codebase (BFS)
graphify path "<A>" "<B>"         # shortest path tra due concetti
graphify explain "<concetto>"     # spiegazione nodo e vicini
graphify update .                 # aggiorna grafo dopo modifiche
graphify extract . --no-cluster   # estrazione completa
```

### Graphify-temporal (analisi temporale)
```bash
PATH=/media/luke/TODOT/axis_venv/bin:$PATH
graphify-temporal enrich --git    # arricchimento temporale
graphify-temporal query "<search>"# cerca nodi per nome/data
graphify-temporal impact "A" "B"  # root-cause tracing
graphify-temporal timeline        # cammina catena cronologica
```

### References (contesto progetto)
Configurate in `opencode.json`:
- `wordpress-documentation` — `.agents/skills/` — skill per WP core
- `woocommerce-docs` — `.agents/skills/` — skill per WooCommerce
- `graphify` — `./graphify-out` — knowledge graph del progetto
- `wp-core` — `/media/luke/TODOT/Downloads/wordpress` — sorgente WP 6.8.1
- `useful-connected-memory` — memoria progetto da claude-code
- `multidomain-extension` / `photolab-pro-extension` — estensioni

### Skills
```bash
graphify              # analisi codebase e knowledge graph
graphify-temporal     # arricchimento temporale del grafo
woocommerce-docs      # API, hooks, classi WooCommerce
wordpress-documentation # funzioni, classi, hooks WordPress
woocommerce-backend-dev # sviluppo backend WC
wp-plugin-development   # sviluppo plugin WP
wp-rest-api           # REST API WordPress
systematic-debugging  # debug strutturato
test-driven-development # TDD
```

### CI Gates (verificati su ogni push)
- PHPStan level 6 (type checking)
- PHPCS WordPress standard (coding standards)
- PHPUnit (9 test)
- reviewdog posta errori come commenti inline sulla PR

### Comandi Plugin
```bash
cd photolab && npm run build:css   # ricompila Tailwind
cd photolab && composer run test   # PHPUnit (9 test)
cd photolab && composer run phpcs  # PHPCS (--warning-severity=0)
```

Usa sempre `/graphify` prima di modificare codice sconosciuto.
