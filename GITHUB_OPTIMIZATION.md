# GitHub CI & Review Optimization

## Stato Attuale

| Workflow | File | Cosa fa | Preciso? |
|----------|------|---------|----------|
| CI | `.github/workflows/ci.yml` | PHPCS + PHPStan + Test su push/PR (PHP 8.1-8.3) + Tailwind build | ✅ 100% |
| AI Review | `.github/workflows/ai-review.yml` | Custom DeepSeek script su PR | ❌ 3/5 imprecisi |
| Build ZIP | `.github/workflows/build-zip.yml` | Build artefatto su tag v* | ✅ |

Problemi:
- `ai-review.yml` chiama `.github/scripts/ai-review.js` che **non esiste** (glob ritorna vuoto)
- La review DeepSeek non ha contesto WP/WooCommerce → falsi positivi
- PHPStan e PHPCS girano in CI ma i risultati **non vengono postati sulla PR**
- Nessun gate automatico sulla qualità del codice visibile nella PR

---

## Cluster 1: Deterministic PR Review (reviewdog)

Sostituisce la parte "errore reale" della AI review con tool deterministici che postano risultati direttamente sulla PR.

### reviewdog + PHPStan

```yaml
# .github/workflows/ci.yml — aggiungere dopo il job php
  phpstan-review:
    name: PHPStan review (PR)
    if: github.event_name == 'pull_request'
    runs-on: ubuntu-latest
    defaults:
      run:
        working-directory: photolab
    permissions:
      contents: read
      pull-requests: write
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
          tools: composer
      - run: composer install
      - uses: reviewdog/action-phpstan@v1
        with:
          github_token: ${{ secrets.github_token }}
          level: error
          filter_mode: diff_context
          fail_on_error: false
          phpstan_args: "--memory-limit=2G"
          workdir: photolab
```

### reviewdog + PHPCS

```yaml
# stesso file, altro job
  phpcs-review:
    name: PHPCS review (PR)
    if: github.event_name == 'pull_request'
    runs-on: ubuntu-latest
    defaults:
      run:
        working-directory: photolab
    permissions:
      contents: read
      pull-requests: write
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
          tools: composer
      - run: composer install
      - uses: reviewdog/action-phpcs@v1
        with:
          github_token: ${{ secrets.github_token }}
          standard: WordPress
          level: warning
          filter_mode: diff_context
          fail_on_error: false
          phpcs_args: "--warning-severity=0 --extensions=php"
          workdir: photolab
```

**Vantaggio**: 100% preciso, nessun falso positivo, commenti direttamente sulle linee incriminate nella PR.

---

## Cluster 2: AI Review (CodeRabbit)

Sostituisce il DeepSeek custom con CodeRabbit — specializzato per code review, gratis per open source.

### Setup

1. Installare GitHub App: https://github.com/apps/coderabbit
2. Creare `.coderabbit.yml` nella root del repo:

```yaml
# .coderabbit.yml
reviews:
  profile: assertive
  request_changes_workflow: true
  high_level_summary: true
  poem: false
  review_status: true
  collapse_walkthrough: false
  auto_review:
    enabled: true
    drafts: false
    base_branches:
      - main
      - develop
  path_instructions:
    - path: "**/*.php"
      instructions: |
        Questo è un plugin WordPress + WooCommerce.
        - Usa WordPress Coding Standards e WooCommerce conventions.
        - Le classi sono sotto namespace Photolab.
        - Gli stati album: idle, uploading, watermarking, deleting, aborted.
        - Gli stati foto: uploaded, watermarking, watermarked, failed, deleted.
        - Le transizioni di stato sono CAS (Compare-And-Swap).
        - Logger wraps wc_get_logger().
        - Le route REST sono sotto namespace photolab/v1.
        - Watermark_Processor supporta Imagick e GD.
        - Watermark_Job processa batch async via Action Scheduler.
        - I metodi con `$context: array` passano log context.

chat:
  auto_reply: true
  auto_reply_instructions: |
    Se ti chiedono "why" su una review, spiega la logica.
    Se ti chiedono "fix this", proponi codice concreto.
```

### Perché CodeRabbit > DeepSeek custom

| | DeepSeek attuale | CodeRabbit |
|---|---|---|
| Contesto WP/WooCommerce | Nessuno | Configurabile via `path_instructions` |
| Flow analysis | Solo LLM | Built-in (control flow, data flow) |
| Linguaggi | PHP only | PHP + JS + CSS |
| Manutenzione | Script custom da mantenere | SaaS, zero manutenzione |
| Costo | API key DeepSeek | Gratis per OS |
| File mancante | `.github/scripts/ai-review.js` non esiste | N/A |

### Azione

Rimuovere `ai-review.yml` e `.github/scripts/` (se esiste) dopo aver attivato CodeRabbit.

---

## Cluster 3: Looper (Opzionale)

Per PR complesse dove serve iterazione reviewer ↔ fixer.

```bash
# Installazione una tantum
curl -fsSL https://raw.githubusercontent.com/nexu-io/looper/main/scripts/install.sh | sh
looper bootstrap

# Su PR specifica
looper takeover <owner>/<repo>#<PR> --agent-vendor opencode --merge
```

Daemon `looperd` deve stare in esecuzione — ideale su un VPS o dedicato.
Non necessario per il workflow base.

---

## Ordine di Implementazione

1. **reviewdog + PHPStan** — sostituisce il falso positivo con roba precisa. Impatto: 20 righe di YAML.
2. **reviewdog + PHPCS** — stesso pattern. Errori WPCS direttamente sulla PR.
3. **CodeRabbit** — installare GitHub App + creare `.coderabbit.yml`. Disabilitare `ai-review.yml`.
4. **(Opzionale) Looper** — solo se serve active fixing loop.

Risultato finale:

```
PR aperta
  │
  ├─ reviewdog/PHPStan (deterministico, 100%)  ← errori statici
  ├─ reviewdog/PHPCS (deterministico, 100%)    ← coding standards
  ├─ CodeRabbit (AI, contestuale)              ← bug, security, design
  └─ CI (PHPCS + PHPStan + test)               ← gate bloccante
```

Niente più falsi positivi. I gate veri sono deterministici (PHPStan, PHPCS, test). CodeRabbit è consultivo.
