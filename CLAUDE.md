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

## Looper (AI reviewer + fixer)

Looper è un daemon che analizza e corregge PR automaticamente.

```bash
# Comandi utili
looper ps                       # stato loop attivi
looper takeover <PR>            # reviewer + fixer su una PR
looper review <PR> --loop       # solo reviewer (no fix automatico)
looper loop start --type fixer --pr <PR>  # attiva fixer manualmente
looper logs <id> --follow       # log in tempo reale
looper stop <id>                # ferma un loop
looper jump <id>                # entra nel worktree
```

**Quando sei eseguito come reviewer/fixer Looper:**

**Cosa considerare:**
- Errori veri: bug, type safety, security, WP/WooCommerce standard violations
- Commenti reviewdog/PHPStan/PHPCS sulla PR — se segnalano errori reali, vanno fixati
- CI gates: PHPStan level 6, PHPCS WordPress standard, PHPUnit — devono passare tutti

**Cosa NON fare:**
- Non cambiare stile per preferenza personale (spazi vs tab, naming, formato)
- Non riscrivere codice funzionante "perché più moderno" — se funziona e passa CI, si lascia
- Non aggiungere commenti al codice ("// this is X") — il codice deve parlare da solo
- Non estrarre metodi/classi solo per ridurre linee — l'overhead di astrazione non vale il guadagno
- Non toccare codice non direttamente correlato al fix — una PR fa una cosa sola
- Non cambiare logica di business (stati FSM, watermark pipeline, prezzi, expiration) se non richiesto esplicitamente
- Se un fix è ambiguo o richiede una decisione di design → usa HITL (chiedi via PR comment) invece di scegliere arbitrariamente

**Regola d'oro**: se il codice passa PHPStan, PHPCS e i test, e non ha bug evidenti → approva e basta. Meglio una review leggera che una modifica peggiore del problema originale.

**Bot account**: `photosync-team` — review e fix arrivano da questo utente
**Auto-discovery**: richiedere review a `photosync-team` su GitHub → Looper parte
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
