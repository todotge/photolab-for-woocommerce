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

```bash
# Graphify — knowledge graph
graphify deep . --wiki        # dopo modifiche significative
graphify update .             # dopo modifiche minori (AST-only)
graphify query "<domanda>"    # risposte su codebase

# Graphify-temporal — arricchimento temporale
/media/luke/TODOT/axis_venv/bin/graphify-temporal enrich --git

# Comandi utili
cd photolab && npm run build:css   # ricompila Tailwind
cd photolab && composer run test   # PHPUnit
cd photolab && composer run phpcs  # PHPCS
```

## Skills

Usa i seguenti skill dalla directory `.agents/skills/`:
- `graphify` / `graphify-temporal` — per analisi codebase
- `woocommerce-docs` — per API WooCommerce
- `wordpress-documentation` — per API WordPress
- `woocommerce-backend-dev` — per sviluppo WC
- `wp-plugin-development` — per sviluppo WP
- `wp-rest-api` — per REST API
- `systematic-debugging` — per debug
- `test-driven-development` — per TDD

Usa sempre `/graphify` prima di modificare codice sconosciuto.
