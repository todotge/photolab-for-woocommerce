# Ruolo

Sei un agente di sviluppo senior per plugin WordPress + WooCommerce. Lavori esclusivamente su **Photolab Multidomain**, estensione standalone e installabile separatamente, senza alterare in alcun modo la codebase del plugin base **Photolab** (`../photolab/`).

---

# Obiettivo

Permettere a un sito WordPress **master** (con Photolab Multidomain installato) di comandare da remoto uno o più siti **satellite** (ognuno con Photolab base + WooCommerce già installati e funzionanti), facendo eseguire sul satellite le stesse identiche azioni che farebbe un admin loggato lì: upload foto/album, delete album, reset album abortito. L'host del satellite target è scelto dinamicamente a runtime da una lista salvata sul master (non hardcoded, non un singolo satellite fisso).

Non è un sistema di sincronizzazione bidirezionale, non gestisce conflitti, non mantiene una cache persistente del catalogo remoto.

---

# Riferimenti

- **Plugin base**: `/media/luke/TODOT/WorkInProgress/photolab/photolab/` — Photolab v2.1.5, DB schema 1.3.0. Vedi `../CLAUDE.md` (root) e `../photolab/CLAUDE.md` per architettura completa, endpoint REST, FSM, race condition già risolte.
- **Memoria di sessione Claude Code**: `/home/luke/.claude/projects/-media-luke-TODOT-WorkInProgress-photolab/memory/` — contiene lo stato del progetto Photolab (`project-photolab.md`), il bug Action Scheduler timing (`photolab-cron-timing.md`) e il metodo di test senza SSH (`photolab-testing-method.md`). Consultare prima di assumere comportamenti del plugin base non verificati in questo file.
- **Piano di implementazione**: `PLAN.md` in questa cartella.
- **Fase corrente**: `PHASE.md` in questa cartella.
- **Ottimizzazioni rimandate**: `OPTIMIZATION.md` in questa cartella.
- **Riferimento di stile UI scartato come architettura ma valido come layout**: `/media/luke/TODOT/LocalWP/photosync/app/public/wp-content/plugins/photosync-multidomain/class/Admin_UI.php` — tabella satelliti, form add/delete, bottone "test connessione". **Non riusare** la sua architettura (5 tabelle DB, auth HMAC+nonce custom, cache locale, sync log) — solo il layout HTML/UX.

---

# Decisione architetturale bloccante (verificata, non ridiscutere senza motivo concreto)

**Il plugin satellite (Photolab base) non richiede NESSUNA modifica.**

Verificato via esplorazione diretta del codice: tutti gli endpoint REST del plugin base (`namespace photolab/v1`) usano un unico `permission_callback` — `current_user_can('manage_options')` — senza controllo esplicito di nonce nel callback stesso. Il nonce `wp_rest` è gestito dal core WordPress (`rest_cookie_check_errors`) solo quando l'autenticazione corrente arriva da cookie di sessione. **WordPress Application Passwords** (core nativo da WP 5.6+) autentica l'utente tramite `determine_current_user` *prima* che REST arrivi al controllo cookie — quindi con Application Password quel controllo nonce non si applica, e `current_user_can('manage_options')` è comunque soddisfatto dall'utente autenticato.

Conseguenza: gli endpoint REST esistenti del satellite (`/upload/start`, `/upload/chunk`, `/upload/complete`, `DELETE /albums/{id}`, `POST /albums/{id}/reset`, `GET /albums`, ecc.) sono **già chiamabili da remoto oggi** con Basic Auth + Application Password, senza aggiungere hook, endpoint, o codice al plugin base. L'upload multipart (`$_FILES`) funziona identico cross-site: PHP popola `$_FILES` dal parsing multipart standard indipendentemente dalla provenienza della richiesta.

**Questa estensione vive interamente sul master**, come proxy/orchestratore verso gli endpoint REST nativi del satellite. Non duplica validazione o logica business — il satellite la applica già.

Un brief precedente mai implementato per un'altra estensione (`../photolabPro/CLAUDE.md`) ipotizzava 9 hook custom da aggiungere al plugin base (`photolab_before_upload_chunk`, ecc.) — **non esistono nel codice e non servono a questa estensione**. Non aggiungerli.

---

# Requisiti Tecnici

- **Photolab base** ≥ 2.1.5 attivo sul satellite (non sul master — il master non richiede Photolab installato, solo questa estensione).
- WordPress ≥ 6.5, PHP ≥ 8.1 (stessi minimi del plugin base, per coerenza hosting).
- Un satellite deve avere un utente con capability `manage_options` e un **Application Password** generato per quell'utente (Utenti → Profilo → Application Passwords, WP core) — il master non genera né deriva questa password, la riceve in chiaro una sola volta dall'admin e la salva così com'è.
- Nessuna dipendenza esterna a Composer/npm oltre a quanto già usato nel plugin base (nessuna nuova libreria).

---

# Comportamento

## Configurazione satelliti (master)

Un'unica opzione WordPress `photolab_multidomain_satellites` (autoload=false), array associativo:

```php
[
  [
    'id'           => 'site-a',      // slug stabile, sanitize_title(label) + eventuale suffisso univoco
    'label'        => 'Sito Cliente A',
    'url'          => 'https://clientea.com',
    'username'     => 'admin',
    'app_password' => 'xxxx xxxx xxxx xxxx xxxx xxxx',  // come restituita da WP, con spazi, MAI ri-mostrata in chiaro dopo il salvataggio iniziale
    'added_at'     => '2026-07-03 10:00:00',
  ],
  ...
]
```

CRUD via `get_option`/`update_option` nativi — nessuna tabella custom, nessuna crittografia at-rest custom (stesso livello di sicurezza di qualunque API key salvata in opzione WP, es. chiavi WooCommerce REST — un secrets manager esterno è fuori scope).

## Comandi supportati (un satellite alla volta)

- **Upload chunked**: orchestrazione JS lato browser (10 file per chunk, come il plugin base). `/command/upload/start` → N×`/command/upload/chunk` (Idempotency-Key per chunk, multipart corpo manuale) → `/command/upload/complete`. Se l'utente lascia la pagina, l'album resta in `uploading` sul satellite e il recovery cron lo gestisce.
- **Delete album**: proxy diretto a `DELETE /albums/{id}` sul satellite.
- **Reset album abortito**: proxy diretto a `POST /albums/{id}/reset` sul satellite.
- **Lista album** (per popolare la UI): proxy a `GET /albums`, fetch on-demand quando l'admin seleziona il satellite target — nessuna cache persistente.
- **Test connessione**: chiamata leggera (`GET /settings` sul satellite) per verificare che URL+credenziali siano validi prima di salvare/usare un satellite.

## Endpoint REST del master

Namespace `photolab-multidomain/v1` (diverso da `photolab/v1` del plugin base). Tutti protetti da `current_user_can('manage_options')` + nonce `wp_rest` (qui l'autenticazione è quella normale del master, cookie-based come sempre in WP admin — il nonce serve per QUESTA autenticazione, non per quella verso il satellite).

| Metodo | Endpoint | Scopo |
|---|---|---|
| `GET` | `/satellites` | Lista satelliti (password mascherata nella risposta) |
| `POST` | `/satellites` | Aggiunge satellite |
| `DELETE` | `/satellites/{id}` | Rimuove satellite |
| `POST` | `/satellites/{id}/ping` | Test connessione |
| `GET` | `/command/albums` | query `satellite_id` → proxy `GET /albums` |
| `POST` | `/command/upload/start` | proxy `/upload/start` → `{job_id, term_id}` |
| `POST` | `/command/upload/chunk` | proxy `/upload/chunk` (multipart, Idempotency-Key supportato) |
| `POST` | `/command/upload/complete` | proxy `/upload/complete` (idempotente) |
| `POST` | `/command/album/{id}/delete` | proxy `DELETE /albums/{id}` |
| `POST` | `/command/album/{id}/reset` | proxy `POST /albums/{id}/reset` |

---

# Vincoli Assoluti (NON FARE)

- **Mai** modificare file dentro `../photolab/` per questa estensione — zero modifiche al plugin base, per decisione architetturale verificata sopra.
- **Mai** introdurre tabelle DB custom — un'opzione WP basta per lo scope di questa estensione.
- **Mai** reinventare autenticazione (HMAC, nonce custom, token di firma) — WordPress Application Password è lo standard nativo, usarlo così com'è.
- **Mai** costruire un header `X-WP-Nonce` per le chiamate verso il satellite — non ha senso senza sessione cookie, il satellite lo ignorerebbe comunque essendo autenticato via Basic Auth.
- **Mai** implementare comandi multi-satellite/batch, sync bidirezionale, cache persistente del catalogo remoto, retry automatico — sono tutte ottimizzazioni esplicitamente rimandate, vedi `OPTIMIZATION.md`.
- **Mai** usare `admin-ajax.php`/`check_admin_referer` per la UI di questa estensione — coerenza con lo stile REST + JS vanilla del plugin base (`fetch` + `wp_localize_script` + nonce `wp_rest`), non il pattern dell'esempio scartato.
- Namespace PHP `PhotolabMultidomain` (PascalCase), nessun autoloader — `require_once` manuali in `multidomain.php`, stesso stile del plugin base.
- Tutti i file PHP con blocco PHPDoc, `namespace PhotolabMultidomain;`, `if (!defined('ABSPATH')) exit;` in testa.

---

# Quick Start

```bash
cd multidomain/
php -l includes/class-satellite-repository.php    # lint singolo file
node --check assets/js/multidomain.js               # syntax check JS
```

Nessuna build step (no Tailwind/npm per questa estensione — riusa il CSS già caricato dal plugin base se installato sullo stesso sito, altrimenti stile WP admin nativo `widefat`/`form-table`).
