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
# Graphify (analisi codebase)
graphify query "<domanda>"
graphify path "<A>" "<B>"

# Graphify-temporal
/media/luke/TODOT/axis_venv/bin/graphify-temporal enrich --git

# Plugin
cd photolab && composer run test
cd photolab && npm run build:css
```

## Documentazione principale

Leggi `photolab/ARCHITECTURE.md`, `photolab/FLOWS.md`, `photolab/INSTRUCTIONS.md` prima di modificare codice.
