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
cd photolab && composer run test
cd photolab && npm run build:css
```

## Documentazione principale

Leggi `photolab/ARCHITECTURE.md`, `photolab/FLOWS.md`, `photolab/INSTRUCTIONS.md` prima di modificare codice.
