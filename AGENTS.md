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
graphify-temporal enrich --git                # git commit/blame dates instead of stat mtime
graphify-temporal enrich --use-birthtime     # true creation time (st_birthtime)
graphify-temporal enrich --include-dir-mtime # directory arrival proxy
graphify-temporal enrich --use-birthtime --include-dir-mtime  # full timeline
graphify-temporal enrich --cross-file        # cross-file chronological edges
graphify-temporal enrich --dry-run           # preview, no write
graphify-temporal enrich --since DATE        # filter by modification date
graphify-temporal enrich --include GLOB      # filter files by glob (repeatable)
graphify-temporal enrich --exclude GLOB      # exclude files by glob (repeatable)
```

> **Why `--git` exists:** on a cloned repo (GitHub, CI checkout, etc.) `stat()`
> mtime/birthtime reflect the moment of `git clone`/`checkout`, not the file's
> real history — every file lands with nearly the same timestamp. `--git`
> derives dates from `git log`/`git blame` instead: file-level date via one
> `git log` call per unique file, line-accurate `git_commit_date` per node via
> one `git blame --porcelain` call per unique file. Falls back to stat
> automatically when git is missing, the file is untracked, or the path isn't
> a git repo — never a crash. Mutually exclusive with
> `--use-ctime`/`--use-birthtime`. `file_mtime` itself is untouched by other
> modes; only `--git` may source it from git — `query`/`timeline`/`stats`
> keep working unchanged either way.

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

### Root-cause tracing
```bash
graphify-temporal impact NODE_A NODE_B       # how are these two areas connected?
graphify-temporal impact NODE_A              # what's reachable/at-risk around this node?
graphify-temporal impact NODE_A NODE_B --hops 5          # widen the search
graphify-temporal impact NODE_A NODE_B --relations calls,references  # structural-only, no preceded_by
graphify-temporal impact NODE_A NODE_B --json            # machine-readable
```

**Use this proactively during debugging, before manually grepping.** When a user
reports something broke and names (or you can infer) two related areas of code —
"I changed X, then something in Y broke", "what did I touch that could have
caused Z", "this used to work, what changed" — run
`graphify-temporal impact <node_a> <node_b>` first. It walks the graph's
structural edges (calls, imports, references, ...) and temporal history
together and ranks candidate root causes, instead of you reading files one at
a time hoping to spot the connection.

Node ids come from `graphify-temporal query "<search term>"` or `graphify
query` — run one of those first if you don't already know the exact node id.

If the result says `"structural_confidence": "temporal-only"` (or the CLI
prints a `[temporal-only]` warning), the graph currently has no semantic edges
(calls/imports/references/etc.) — only `preceded_by` timestamp-chain edges.
Treat those results as weaker evidence (temporal proximity, not a confirmed
code relationship) and say so if you report them to the user. This can happen
if graphify hasn't run a full semantic pass recently — consider suggesting
`/graphify --update deep` if results look thin.

### Testing
```bash
.venv/bin/pytest tests/ -v
```

### Key facts
- Zero runtime dependencies — stdlib only, Python >= 3.10 (git itself is an
  external binary invoked via subprocess for `--git`, not a pip dependency)
- Idempotent — safe to re-run with different flags (updates in-place)
- Works on Linux, macOS, and Windows
- `st_birthtime` supported on Linux (kernel >= 4.11), macOS, Windows
- `--git` requires the `git` binary on PATH and a git working tree; absent
  either, enrichment falls back to stat automatically (no crash, one notice)
- `impact` is read-only — never writes to graph.json, safe to re-run anytime
  during a debugging session

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

When the user types `/graphify`, use the installed graphify skill or instructions before doing anything else.

Rules:
- For codebase questions, first run `graphify query "<question>"` when graphify-out/graph.json exists. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Dirty graphify-out/ files are expected after hooks or incremental updates; dirty graph files are not a reason to skip graphify. Only skip graphify if the task is about stale or incorrect graph output, or the user explicitly says not to use it.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
