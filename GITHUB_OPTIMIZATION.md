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
# .github/workflows/ci.yml — jobs shipped in production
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
        with:
          persist-credentials: false
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
          tools: composer
      - uses: reviewdog/action-setup@v1
      - run: composer install
      - run: ./vendor/bin/phpstan analyse --memory-limit=2G --error-format=raw
          | reviewdog -f=phpstan -reporter=github-pr-review -level=error
        env:
          REVIEWDOG_GITHUB_API_TOKEN: ${{ secrets.github_token }}
```

### reviewdog + PHPCS

```yaml
# shipped in ci.yml, same pattern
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
        with:
          persist-credentials: false
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
          tools: composer
      - uses: reviewdog/action-setup@v1
      - run: composer install
      - run: ./vendor/bin/phpcs --standard=WordPress --report=checkstyle --warning-severity=0 --extensions=php includes/ templates/ photolab.php
          | reviewdog -f=checkstyle -reporter=github-pr-review -level=warning
        env:
          REVIEWDOG_GITHUB_API_TOKEN: ${{ secrets.github_token }}
```

**Fork PR note:** `pull_request` trigger on fork PRs restricts `GITHUB_TOKEN` to read-only regardless of declared permissions. Fork contributors see reviewdog output as workflow annotations only — inline comments require a `pull_request_target` or `workflow_run` trusted path.

**Vantaggio**: 100% preciso, nessun falso positivo, commenti direttamente sulle linee incriminate nella PR.

---

## Cluster 2: AI Review — DEPRECATED

CodeRabbit was considered but the GitHub App is no longer publicly available (`.coderabbit.yml` removed in commit `dd8ae7fa`). The current review stack is reviewdog (deterministic PHPStan + PHPCS) with Looper for AI-assisted review iteration.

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
3. **(Opzionale) Looper** — solo se serve active fixing loop.

Risultato finale:

```
PR aperta
  │
  ├─ reviewdog/PHPStan (deterministico, 100%)  ← errori statici
  ├─ reviewdog/PHPCS (deterministico, 100%)    ← coding standards
  └─ CI (PHPCS + PHPStan + test)               ← gate bloccante
```

Niente più falsi positivi. I gate veri sono deterministici (PHPStan, PHPCS, test).
