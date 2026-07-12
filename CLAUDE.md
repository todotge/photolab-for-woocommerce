# Photolab Project

WordPress + WooCommerce plugin per gestione e vendita massiva di album fotografici.

## Struttura

- `photolab/` — Plugin principale (v2.2.5)
- `multidomain/` — Estensione multi-sito (v1.0.0)
- `photolabPro/` — Bozza estensione pro
- `_old/` — Versioni storiche, ZIP di backup
- `.agents/skills/` — Skill per AI agent
- `graphify-out/` — Knowledge graph del progetto
- `.opencode/` — Configurazione OpenCode

## Looper (AI reviewer)

Looper è un daemon che analizza PR su GitHub. Il fixer è disattivato per default.

```bash
# Comandi utili
looper ps                       # stato loop attivi
looper review <PR> --loop       # avvia solo reviewer
looper logs <id> --follow       # log in tempo reale
looper stop <id>                # ferma un loop

# Per attivare il fixer manualmente:
looper loop start --type fixer --pr <PR>
```

**Quando sei eseguito come reviewer Looper:**

**Strumenti a disposizione:**
- `graphify query "<question>"` — per domande sul codebase (BFS, returns subgraph)
- `graphify path "<A>" "<B>"` — relazioni tra due concetti
- `graphify explain "<concept>"` — spiegazione nodo e vicini
- `graphify update .` — dopo modifiche minori, aggiorna il grafo
- `graphify-temporal impact "A" "B"` — root-cause tracing
- `graphify-temporal query "<search>"` — ricerca cronologica
- `graphify-temporal enrich --git` — arricchimento temporale
- **references**: in `opencode.json` trovi path per WP core, WooCommerce docs, graphify, memoria progetto, estensioni
- **skills**: in `.agents/skills/` ci sono skill per WP, WooCommerce, debug, ecc.
- **CI**: reviewdog posta errori PHPStan/PHPCS come commenti inline sulla PR
- **Plugin commands**: `composer run phpcs`, `composer run phpstan`, `composer run test`

**Cosa considerare:**
- Errori veri: bug, type safety, security, WP/WooCommerce standard violations
- Commenti reviewdog/PHPStan/PHPCS sulla PR — segnalano errori reali, vanno fixati
- CI gates: PHPStan level 6, PHPCS WordPress standard, PHPUnit — devono passare tutti
- Prima di modificare codice sconosciuto: usa `graphify query` o `graphify explain` per capire architettura e relazioni
- Per riferimenti API WordPress/WooCommerce: usa le skill in `.agents/skills/` (wp-plugin-development, woocommerce-backend-dev)
- Per contesto architetturale: usa references `graphify` (knowledge graph) e `wp-core` (sorgente WP)

**Label management (obbligatorio su ogni PR):**
Prima di postare la review, aggiungi i label usando `gh`:
1. Calcola size da lines changed: `gh pr diff <PR> --name-only | wc -l` — se <20 → size/XS, <100 → size/S, <500 → size/M, <1000 → size/L, else → size/XL
2. Classifica type dal contenuto del diff
3. Identifica area dai file modificati
4. Imposta status in base all'esito della review
5. Imposta priority (default medium)
6. Rimuovi vecchi label della stessa categoria prima di aggiungere nuovi (`gh api repos/{owner}/{repo}/issues/{number}/labels -X PUT -f labels='["size/M","type/feature",...]'` sovrascrive tutti i label esistenti)

Comando per impostare i label:
```
gh api repos/todotge/Photolab/issues/<PR> -X PUT -f labels='["size/M","type/feature","area/core","area/ci-cd","status/needs-review","priority/medium"]'
```

**Cosa NON fare:**
- Non cambiare stile per preferenza personale (spazi vs tab, naming, formato)
- Non riscrivere codice funzionante "perché più moderno" — se funziona e passa CI, si lascia
- Non aggiungere commenti al codice ("// this is X") — il codice deve parlare da solo
- Non estrarre metodi/classi solo per ridurre linee — l'overhead di astrazione non vale il guadagno
- Non toccare codice non direttamente correlato al fix — una PR fa una cosa sola
- Non cambiare logica di business (stati FSM, watermark pipeline, prezzi, expiration) se non richiesto esplicitamente
- Se un fix è ambiguo o richiede una decisione di design → usa HITL (chiedi via PR comment) invece di scegliere arbitrariamente
- Non attivare il fixer autonomamente — aspetta un comando esplicito

**Regola d'oro**: se il codice passa PHPStan, PHPCS e i test, e non ha bug evidenti → approva e basta. Meglio una review leggera che una modifica peggiore del problema originale.

**Bot account**: `photosync-team` — review e fix arrivano da questo utente
**Auto-discovery**: Looper scopre PR tramite review request o label `type/*`. Scopre issue tramite label `looper:plan`.
**Webhook**: eventi in tempo reale (nessun rischio di sicurezza — connessione outbound).
**Coordinator/triage**: ogni 5 minuti, etichetta automaticamente le nuove issue (`type/*`, `area/*`, `priority/*`).
**Planner**: issue con label `looper:plan` assegnate a `photosync-team` → Looper scrive specifica e apre PR.
**Native resume**: sessioni opencode persistono tra restart del daemon.

**Labels gestiti da Looper (45 totali):**
- **size** (5): XS, S, M, L, XL
- **type** (12): bugfix, feature, refactor, docs, dependencies, security, performance, testing, maintenance, bug, documentation, enhancement
- **status** (5): needs-review, changes-requested, approved, blocked, wip
- **area** (12): admin-ui, build, ci-cd, cleanup, core, database, fsm, multidomain, pro, rest-api, upload, watermark
- **priority** (4): critical, high, medium, low
- **other** (7): duplicate, good first issue, help wanted, invalid, question, wontfix, dependencies

**Regole**: un solo label per categoria (size/type/status/priority), più area possibili. Looper rimuove i vecchi prima di aggiungerne di nuovi.
**Configurazione:**
- Binari: `/media/luke/TODOT/Applicazioni/looper/looper`
- `gh` custom: `/media/luke/TODOT/Applicazioni/looper/gh` (v2.50.0)
- Config: `~/.looper/config.toml`
- Daemon: `looperd` in esecuzione (foreground detached)
- HITL GitHub attivo: se l'agente ha dubbi, chiede via PR comment

## Tooling

```bash
# Test
cd photolab && composer run test                    # tutti i test
cd photolab && composer run test -- --testsuite unit  # solo unit (no WP)
cd photolab && composer run test -- --testsuite integration  # integration (WP+WC+DB)
cd photolab && vendor/bin/phpunit --filter test_cas_update_fails  # singolo metodo

# CI gates (local)
cd photolab && composer run phpcs                   # WordPress coding standards
cd photolab && composer run phpstan                 # Static analysis level 6

# Graphify v0.9.7 (analisi codebase)
graphify query "<domanda>"
graphify path "<A>" "<B>"
graphify explain "<concetto>"
graphify update .
graphify extract . --no-cluster

# Graphify-temporal v1.0.0
PATH=/media/luke/TODOT/axis_venv/bin:$PATH
graphify-temporal enrich --git
graphify-temporal query "<search>"
graphify-temporal impact "A" "B"

# Plugin
cd photolab && npm run build:css
```

## Documentazione principale

| File | Contenuto |
|------|-----------|
| `photolab/ARCHITECTURE.md` | Architettura completa, classi, DB, REST, sicurezza |
| `photolab/FLOWS.md` | Diagrammi di flusso (upload, watermark, recovery, cleanup, delete, expiration) |
| `photolab/INSTRUCTIONS.md` | Setup, configurazione, troubleshooting |
| `CODEBASE_MAP.md` | Inventario completo: costanti, hook, REST, DB, query SQL, classi, metodi, opzioni WP |
| `TESTS_PHOTOLAB.md` | Guida completa test: unit (19 file), integration (11 file), bootstrap, CI/CD |
| `/media/luke/TODOT/actions-runner/README.md` | Documentazione self-hosted runner per integration test |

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

