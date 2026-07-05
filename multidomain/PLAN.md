# Photolab Multidomain — Piano Implementativo

Vedi `CLAUDE.md` per contesto architetturale completo, decisioni bloccanti, riferimenti. Questo file traccia solo le fasi e il loro stato.

---

## Fase 1 — Satellite Repository + CRUD + UI base

**Stato: ✅ Completata** (2026-07-03, insieme a Fase 2 e 3 in unico ciclo)

Obiettivo: gestione completa dei satelliti configurati (aggiungere, listare, rimuovere, testare connessione) senza ancora eseguire comandi reali.

File:
- `includes/class-satellite-repository.php` — CRUD su opzione `photolab_multidomain_satellites`. Metodi: `get_all()`, `get_by_id($id)`, `add($label, $url, $username, $app_password)`, `delete($id)`.
- `includes/rest/class-command-controller.php` — solo endpoint `/satellites*` in questa fase: `GET /satellites`, `POST /satellites`, `DELETE /satellites/{id}`, `POST /satellites/{id}/ping`.
- `includes/class-satellite-client.php` — solo il necessario per il ping in questa fase (chiamata `GET /settings` sul satellite, Basic Auth header).
- `includes/class-admin.php` — `add_submenu_page` sotto il menu `photolab` esistente (se Photolab è installato anche sul master — altrimenti top-level page propria, vedi nota sotto), enqueue script/style, `wp_localize_script`.
- `templates/admin-page.php` — tabella satelliti (label, url, stato ultimo ping, azioni), form aggiunta satellite.
- `assets/js/multidomain.js` — fetch REST per CRUD satelliti + bottone test connessione.
- `multidomain.php` — bootstrap: header plugin, costanti, `require_once` di tutte le classi, hook `plugins_loaded`/`admin_menu`/`rest_api_init`.
- `includes/class-activator.php` — verifica se Photolab base è attivo sullo stesso sito: **non è un requisito bloccante per il master** (il master può non avere Photolab installato, comanda solo satelliti remoti) — verificare invece solo requisiti WP/PHP minimi.

**Nota sul menu admin**: dato che il master potrebbe NON avere Photolab installato (è solo un pannello di comando remoto), il menu non può assumere che esista il top-level page `photolab` di `class-admin.php` del plugin base. Usare `add_menu_page()` proprio (slug `photolab-multidomain`), non `add_submenu_page('photolab', ...)`. Se in futuro il master ha anche Photolab installato in locale, restano due voci di menu separate — comportamento corretto e non ambiguo.

**Output atteso**: admin può aggiungere un satellite (label, URL, username, application password), vederlo in tabella, testare la connessione (ping → esito visibile), rimuoverlo.

---

## Fase 2 — Comandi semplici (JSON): delete, reset, lista album

**Stato: da implementare (dopo Fase 1)**

Obiettivo: eseguire comandi reali verso un satellite selezionato, limitati a operazioni JSON pure (nessun upload di file in questa fase).

File (estensioni ai file di Fase 1, nessun file nuovo):
- `includes/class-satellite-client.php` — aggiunto metodo generico `request(array $satellite, string $method, string $path, array $body = []): array|WP_Error` per chiamate JSON verso il satellite.
- `includes/rest/class-command-controller.php` — aggiunti endpoint: `GET /command/albums` (query `satellite_id`, proxy `GET /albums`), `POST /command/album/{id}/delete` (proxy `DELETE /albums/{id}`), `POST /command/album/{id}/reset` (proxy `POST /albums/{id}/reset`).
- `templates/admin-page.php` + `assets/js/multidomain.js` — select satellite target, select album (popolata via fetch on-demand da `/command/albums` quando si seleziona un satellite), bottoni Delete/Reset con esito mostrato inline.

**Output atteso**: admin seleziona un satellite, vede la lista dei suoi album reali, può eliminare o resettare un album specifico da remoto, vede il risultato (successo/errore con messaggio dal satellite).

---

## Fase 3 — Comando upload (multipart, orchestrazione multi-step)

**Stato: da implementare (dopo Fase 2)**

Obiettivo: permettere di caricare foto su un album di un satellite remoto, replicando lato server la sequenza che il JS del plugin base fa lato browser (`/upload/start` → chunk multipli → `/upload/complete`).

File:
- `includes/class-satellite-client.php` — aggiunto metodo `upload_chunk(array $satellite, string $path, array $body_fields, array $files): array|WP_Error` per richieste multipart/form-data (Basic Auth + file letti in memoria via `file_get_contents()`, sufficiente per l'MVP — vedi `OPTIMIZATION.md` per lo streaming se servirà in futuro).
- `includes/rest/class-command-controller.php` — aggiunto `POST /command/upload`: riceve `{satellite_id, album_name, price, expiration_date, files[]}` dal master, orchestra lato server: (1) `POST /upload/start` sul satellite → ottiene `job_id`/`term_id`; (2) per ogni chunk di file (stesso chunk-size logic del plugin base, o semplicemente tutti i file in un solo chunk se il volume è piccolo — decisione da confermare in fase, non nel piano ora): `POST /upload/chunk`; (3) `POST /upload/complete`. Ritorna esito aggregato (processati, errori) al frontend master.
- `templates/admin-page.php` + `assets/js/multidomain.js` — form upload (nome album, prezzo, scadenza, file picker multiplo) sotto il satellite selezionato.

**Nota**: nessun heartbeat lato master in questa fase (comando manuale singolo, sequenza start→chunk→complete via HTTP dura tipicamente secondi/pochi minuti, ben sotto le soglie di recovery cron del satellite — 5/10 minuti). Vedi `OPTIMIZATION.md` se in futuro servirà per batch molto grandi.

**Output atteso**: admin compila il form upload per un satellite selezionato, carica N foto, vede il progresso/esito finale (foto processate, eventuali errori per singolo file).

---

## Ordine di verifica per fase

Ogni fase termina con: `php -l` su tutti i file toccati, poi test manuale end-to-end via browser (vedi `photolab-testing-method` in memoria di sessione per il playbook Playwright+MySQL read-only, se serve verificare anche lato satellite reale).
