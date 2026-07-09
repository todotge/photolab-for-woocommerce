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
