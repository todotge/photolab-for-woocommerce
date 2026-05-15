# Report WP.org Plugin Directory — Photolab v1.0.9

Data analisi: 2026-04-26
Aggiornato: 2026-04-27 (v2.0.0 — FSM + recovery + FASE 3 watermark async + FASE 6 daily cleanup failsafe, DB schema 1.3.0)

---

## Aggiornamenti v2.0.0 (2026-04-27)

| # | Item | Stato |
|---|------|-------|
| W1 | `set_time_limit(120)` wrappato in `function_exists()` (`class-upload-controller.php`) | ✅ Risolto |
| Nuovo | `class-state-machine.php` — namespace, PHPDoc completo, `defined('ABSPATH')` guard | ✅ Pass |
| Nuovo | `class-recovery-scheduler.php` — analogo | ✅ Pass |
| Nuovo | `class-heartbeat-controller.php` — REST controller con `permission_callback` + nonce | ✅ Pass |
| Nuovo | `class-watermark-processor.php` — namespace, PHPDoc, `defined('ABSPATH')` guard, classe statica | ✅ Pass |
| Nuovo | `class-watermark-job.php` — namespace, PHPDoc, AS hook registrato a fondo file, `wp_mail` solo a `admin_email` | ✅ Pass |
| Nuovo | `class-photo-controller.php` — REST GET con `permission_callback` `manage_options` + nonce, transient cache, `$wpdb->prepare()` con costanti FSM come placeholder | ✅ Pass |
| Nuovo | DB migration 1.1.0 → 1.2.0 idempotente (`add_column_if_missing`, `add_index_if_missing`) | ✅ Pass |
| Nuovo | DB migration 1.2.0 → 1.3.0 idempotente — aggiunta `wp_Photolab_photos.updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` via `add_column_if_missing()` (FASE 6) | ✅ Pass |
| Nuovo | `class-cleanup-scheduler.php` esteso (FASE 6) — handler `run_daily_cleanup()`, `schedule_daily()`/`unschedule_daily()`, query AS via `$wpdb->prepare()`, `delete_transient()` per idempotency cleanup, `glob()` + `wp_basename()` + `sanitize_file_name()` per orphan scan | ✅ Pass |
| Nuovo | `class-watermark-job.php` esteso (FASE 6) — `bump_photo_retry_counter()` privato, mirror `retry_count` via `$wpdb->update()` con format spec | ✅ Pass |
| Nuovo | Tutte le query CAS via `$wpdb->prepare()` con whitelist colonne in `State_Machine::build_transition_sql()` | ✅ Pass |
| Nuovo | Stringhe utente in `__()` / `esc_html__()` con domain `'photolab'` | ✅ Pass |
| Nuovo | `unlink()` annotati `phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink` con guard `realpath()` + `str_starts_with()` su `assets/` (anche in `Watermark_Job::cleanup_snapshot_file()`) | ✅ Pass |
| Nuovo | Filter `action_scheduler_retention_period` (FASE 6) registrato a top-level in `photolab.php`, ritorna `7 * DAY_IN_SECONDS` | ✅ Pass |
| Nuovo | Email admin (FASE 6) in inglese, body plaintext, recipient da `get_option('admin_email')`, guard option `photolab_watermark_notified_{id}` per idempotenza | ✅ Pass |
| Da fare | Rigenerare `.pot` dopo aggiunte stringhe v2.0.0/FASE 3/FASE 6: `wp i18n make-pot photolab/ photolab/languages/photolab.pot --domain=photolab` | ⚠️ Pendente |
| Da fare | `Plugin URI` ancora `https://todot.it` placeholder | ⚠️ Pendente |
| Nuovo | Stringhe JS aggiunte in FASE 3 (`Watermarking in progress...`, `Watermarking: X / Y photos`, `✓ Watermarking complete!`, timeout warning) — testo inglese fisso, no `wp.i18n` (coerente con resto admin.js vanilla) | ⚠️ Warning non bloccante |

**Versione plugin**: `2.0.0`. **DB schema**: `1.3.0`.

---

## 1. Licenza e GPL

| # | Check | Esito |
|---|-------|-------|
| 1.1 | Header `License: GPL-2.0-or-later` presente | ✅ Pass |
| 1.2 | `License URI` punta a gnu.org | ✅ Pass |
| 1.3 | Nessuna terza parte non-GPL inclusa | ✅ Pass |
| 1.4 | Nessun link affiliazione/upsell | ✅ Pass |
| 1.5 | Tailwind MIT (compatibile GPL) — build locale in `assets/css/admin.css` | ✅ Pass |

---

## 2. Struttura del Plugin

| # | Check | Esito |
|---|-------|-------|
| 2.1 | Header `photolab.php` completo: Name, Description, Version, Author, License, Text Domain, Domain Path, WC requires | ✅ Pass |
| 2.2 | `Requires at least: 6.5`, `Requires PHP: 8.1` dichiarati | ✅ Pass |
| 2.3 | **`readme.txt` assente** | ❌ FAIL |
| 2.4 | Tutti i PHP: `namespace Photolab;` + `defined('ABSPATH') \|\| exit;` | ✅ Pass |
| 2.5 | Nessun `eval()`, `base64_decode()`, codice offuscato | ✅ Pass |
| 2.6 | `Plugin_URI: https://github.com/photolab` — URL non valido (repo inesistente o privato) | ⚠️ Warning |
| 2.7 | Icona sidebar: SVG base64 data URI — non file esterno | ✅ Pass |

**Fix 2.3** — Creare `photolab/readme.txt` con struttura obbligatoria (vedi §8).

---

## 3. Sanitizzazione Input

| # | Check | Esito |
|---|-------|-------|
| 3.1 | REST args usano `sanitize_callback` + `validate_callback` | ✅ Pass |
| 3.2 | `album_name` → `sanitize_text_field()` | ✅ Pass |
| 3.3 | `price` → `(float)` cast | ✅ Pass |
| 3.4 | `expiration_date` → `sanitize_text_field()` + validazione `DateTime` | ✅ Pass |
| 3.5 | `job_id`, `term_id`, `id` → `(int)` cast | ✅ Pass |
| 3.6 | Nomi file → `sanitize_file_name()` | ✅ Pass |
| 3.7 | MIME type file: `wp_check_filetype_and_ext()` | ✅ Pass |
| 3.8 | SHA256: `hash_file()` — solo confronto, mai eseguito | ✅ Pass |
| 3.9 | `$_FILES['files']` — phpcs ignore con nota, `normalise_files()` accede solo a indici sicuri | ✅ Pass |
| 3.10 | Watermark position: `sanitize_key()` + whitelist `['fullwidth','bottom_right']` | ✅ Pass |
| 3.11 | **`set_time_limit(120)` — nessun controllo `function_exists()`** | ⚠️ Warning |

**Fix 3.11** — `class-upload-controller.php:373`:
```php
if ( function_exists( 'set_time_limit' ) ) {
    set_time_limit( 120 );
}
```

---

## 4. Escaping Output

| # | Check | Esito |
|---|-------|-------|
| 4.1 | `admin-page.php`: tutte le stringhe PHP → `esc_html_e()` | ✅ Pass |
| 4.2 | `esc_attr_e()` su alt immagine watermark | ✅ Pass |
| 4.3 | `esc_url()` su `watermarkUrl` in `wp_localize_script` | ✅ Pass |
| 4.4 | `esc_html()` su notice PHP admin (photolab.php:193, class-admin.php:162, 199) | ✅ Pass |
| 4.5 | JS: `escHtml()` usato su `album.album_name`, `expiration`, `album.status` in `renderAlbumsTable()` | ✅ Pass |
| 4.6 | `photo_count` inserito in innerHTML senza `escHtml()` (admin.js:444) — solo `parseInt()`, accettabile numericamente | ✅ Pass |
| 4.7 | `album.id` in `data-album-id`: solo `parseInt()` | ✅ Pass |
| 4.8 | Alert JS (`setUploadAlert`, `setWatermarkAlert`) usano `.textContent` — non innerHTML | ✅ Pass |
| 4.9 | REST JSON response: `esc_url_raw()` su `watermark_url` in `/watermark` POST — uso corretto (sanitize per JSON, non HTML) | ✅ Pass |
| 4.10 | `Settings_Controller`: `esc_url()` e `esc_html()` sui valori JSON — tecnicamente errato per JSON context | ⚠️ Warning |
| 4.11 | **`wp_die()` in `class-activator.php:58` — HTML non escaped nel primo argomento** | ❌ FAIL |

**Fix 4.11** — `class-activator.php:57-63`:
```php
wp_die(
    '<strong>' . esc_html__( 'Photolab non può essere attivato:', 'photolab' ) . '</strong><br>' .
    implode( '<br>', array_map( 'esc_html', $errors ) ) .
    '<br><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">&laquo; ' . esc_html__( 'Torna ai plugin', 'photolab' ) . '</a>',
    esc_html__( 'Photolab — Requisiti mancanti', 'photolab' ),
    array( 'back_link' => false )
);
```

---

## 5. Nonces e CSRF

| # | Check | Esito |
|---|-------|-------|
| 5.1 | Tutti REST endpoints: `permission_callback` con `current_user_can('manage_options')` | ✅ Pass |
| 5.2 | Nonce generato con `wp_create_nonce('wp_rest')` → `wp_localize_script` | ✅ Pass |
| 5.3 | JS invia `X-WP-Nonce` su ogni `apiFetch()` | ✅ Pass |
| 5.4 | WP REST API verifica nonce automaticamente via `rest_cookie_check_errors` | ✅ Pass |
| 5.5 | Nessun form HTML standalone con submit diretto (tutto via REST) | ✅ Pass |

---

## 6. Internazionalizzazione

| # | Check | Esito |
|---|-------|-------|
| 6.1 | Tutte le stringhe PHP → `__()`, `_e()`, `esc_html__()`, `esc_html_e()` | ✅ Pass |
| 6.2 | `Text Domain: photolab` nell'header | ✅ Pass |
| 6.3 | **Directory `languages/` e file `.pot` assenti** | ❌ FAIL |
| 6.4 | JS: stringhe hardcoded in italiano/inglese — vanilla JS, nessun `wp.i18n` | ⚠️ Warning |

**Fix 6.3** — Generare `.pot` con WP-CLI:
```bash
wp i18n make-pot photolab/ photolab/languages/photolab.pot
```

---

## 7. Plugin Check (PCP) e Compatibilità

| # | Check | Esito |
|---|-------|-------|
| 7.1 | PHP 8.1+ — union types, `match`, `str_starts_with`, `str_contains` usati | ✅ Pass |
| 7.2 | `Requires PHP: 8.1` dichiarato nell'header | ✅ Pass |
| 7.3 | `WP_DEBUG` — nessun `var_dump`, `error_log`, `print_r` nel codice | ✅ Pass |
| 7.4 | HPOS WooCommerce — nessun accesso diretto a `wp_posts` | ✅ Pass |
| 7.5 | `WC_Product_Simple::set_downloads()` con URL diretti (no attachment) | ✅ Pass |

---

## 8. Documentazione — `readme.txt`

❌ **FAIL BLOCCANTE** — WP.org richiede `readme.txt` nella root del plugin (formato Markdown specifico).

Struttura minima richiesta:

```
=== Photolab ===
Contributors: tuo-username-wordpress-org
Tags: woocommerce, photos, gallery, watermark, digital downloads
Requires at least: 6.5
Tested up to: 6.7
Stable tag: 1.0.8
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gestione e vendita massiva di album fotografici su WooCommerce.

== Description ==
...

== Installation ==
...

== Frequently Asked Questions ==
...

== Changelog ==

= 1.0.8 =
* Initial public release.
```

---

## 9. Tailwind CSS via CDN — ✅ RISOLTO (2026-04-26)

**Fix applicato in v1.0.9:**

- CDN `cdn.tailwindcss.com` rimosso da `class-admin.php`.
- Build locale generata con Tailwind CLI v3: `assets/css/admin.css` (12.9KB minificato).
- Enqueue aggiornato:
  ```php
  wp_enqueue_style( 'photolab-admin', PHOTOLAB_PLUGIN_URL . 'assets/css/admin.css', array(), PHOTOLAB_VERSION );
  ```
- Tutte le classi dinamiche JS (`bg-green-50`, `text-green-600`, `border-red-200`, ecc.) verificate nel CSS compilato.
- Build pipeline: `tailwind.config.js` + `assets/css/admin-input.css` + `package.json` con script `build:css` / `watch:css`.
- Per ricompilare: `npm run build:css` dalla root del plugin.

---

## 10. Sicurezza Specifica Photolab

| # | Check | Esito |
|---|-------|-------|
| 10.1 | `.htaccess` scritto solo in `photos/` — `watermarked/` lasciato pubblico (corretto) | ✅ Pass |
| 10.2 | Validazione path snapshot prima di `unlink()` in `complete()`: `realpath()` + `str_starts_with()` | ✅ Pass |
| 10.3 | Protezione `.htaccess` su Nginx non funziona — solo Apache | ⚠️ Warning |
| 10.4 | `move_uploaded_file()` in Watermark_Controller preceduto da `wp_check_filetype_and_ext()` — accettabile | ✅ Pass |
| 10.5 | `file_get_contents()` in `photolab_log_security_audit()` — annotato con `phpcs:ignore` corretto | ✅ Pass |
| 10.6 | `unlink()` diretto in cleanup/delete — annotato con `phpcs:ignore` | ✅ Pass |
| 10.7 | Watermark snapshot cleanup: sempre eseguito in `/upload/complete` | ✅ Pass |

**Fix 10.3** — Documentare nel `readme.txt` che la protezione `photos/` richiede Apache con `mod_rewrite`. Su Nginx richiedere configurazione server aggiuntiva.

---

## Verdetto Finale

> **Richiede modifiche prima della submission.**

### ❌ FAIL Bloccanti (rifiuto garantito)

| # | File | Problema | Fix |
|---|------|----------|-----|
| F1 | `readme.txt` | ~~Assente~~ — **✅ RISOLTO** (2026-04-26) | Rigenerare se versione cambia |
| F2 | `languages/photolab.pot` | ~~Assente~~ — **✅ RISOLTO** (2026-04-26) | Rigenerare con WP-CLI dopo ogni modifica PHP |
| F3 | CDN Tailwind | ~~**Viola Guideline #8**~~ — **✅ RISOLTO** (2026-04-26) | Build locale `assets/css/admin.css`, enqueue via `wp_enqueue_style` |
| F4 | `class-activator.php:57` | ~~`wp_die()` con HTML non escaped~~ — **✅ RISOLTO** (2026-04-26) | |

### ⚠️ Warning Non Bloccanti (consigliati prima di submission)

| # | Problema | Fix |
|---|----------|-----|
| W1 | ~~`set_time_limit(120)` senza `function_exists()` — `class-upload-controller.php:373`~~ — **✅ RISOLTO in v2.0.0** | |
| W2 | `Plugin URI` punta a GitHub repo privato/inesistente | URL valido e pubblico |
| W3 | ~~Stringhe JS hardcoded in italiano/inglese miste~~ — **✅ RISOLTO** (2026-04-26) | |
| W4 | Protezione `.htaccess` solo Apache — Nginx non protetto | Documentare nel readme |
| W5 | `esc_url()`/`esc_html()` in JSON response in `Settings_Controller` | Non causa rifiuto, semanticamente improprio |

### Stima lavoro residuo

| Task | Stato | Note |
|------|-------|------|
| F1 — `readme.txt` | ✅ Risolto | |
| F2 — file `.pot` | ✅ Risolto | Rigenerare dopo ogni modifica PHP |
| F3 — Tailwind build locale | ✅ Risolto (v1.0.9) | `npm run build:css` dopo modifiche template/JS |
| F4 — `wp_die()` escaping | ✅ Risolto | |
| W1 — `function_exists('set_time_limit')` | ✅ Risolto v2.0.0 | wrap aggiunto |
| W2 — `Plugin URI` valido | ⚠️ Pendente | Aggiornare con URL pubblico reale |
| W6 — Rigenerare `.pot` per stringhe v2.0.0 | ⚠️ Pendente | `wp i18n make-pot photolab/ photolab/languages/photolab.pot --domain=photolab` |
| W7 — FASE 6 nessuna stringa nuova UI | ✅ N/A | Email admin in inglese (richiesto da spec); body plaintext senza i18n necessario. |
