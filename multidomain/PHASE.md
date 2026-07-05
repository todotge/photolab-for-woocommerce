# Fase Corrente — Fase 1+2+3+sessione 2026-07-05: Completate

Vedi `PLAN.md` per la visione d'insieme originale delle 3 fasi, `CLAUDE.md` per architettura e vincoli.

---

## Stato attuale

Tutte e tre le fasi implementate in un colpo solo (sessione 2026-07-03, subito dopo la scrittura dei 4 documenti iniziali) per evitare di dover toccare gli stessi file due volte:

- **Fase 1**: Satellite Repository + CRUD + UI base
- **Fase 2**: Comandi semplici (JSON): delete, reset, lista album
- **Fase 3**: Comando upload (multipart, orchestrazione multi-step)

---

## Riepilogo implementazione completata

### `includes/class-satellite-client.php` (completo, tutte le fasi)

- `ping()` — GET /settings (leggero, verifica connessione + credenziali).
- `request($satellite, $method, $path, $body)` — metodo JSON generico, con unwrap centralizzato degli errori (mai leak di dettagli interni del satellite verso il master, sanitizzazione del messaggio di errore satellite).
- `upload_album($satellite, $album_name, $price, $expiration_date, $files)` — orchestrazione completa: `/upload/start` → chunk singolo multipart → `/upload/complete`. Timeout 180s allineato al `set_time_limit(120)` satellite. Errori gestiti per-step con WP_Error contestualizzato (contesto include il label del satellite per facilitare diagnosi).
- `unwrap()` privato centralizzato — converte ogni risposta HTTP (successo, errore di rete, errore applicativo satellite) in un array o WP_Error pulito. Il messaggio d'errore del satellite (se presente nel JSON body) viene sanitizzato via `sanitize_text_field()` prima di essere inoltrato.

**Security review**:
- L'auth_header non viene mai loggata — il log di contesto nel WP_Error non include header.
- Il body della richiesta JSON è `wp_json_encode()` non concatenazione manuale.
- Il timeout è sempre esplicito (mai default di `wp_remote_post()` che è 5s — inadatto a chiamate esterne).
- Il metodo `upload_chunk_single` verifica che esista almeno un file valido prima di tentare la chiamata POST al satellite.

### `includes/rest/class-command-controller.php` (completo, tutte le fasi)

Endpoint attivi:
- `GET /satellites`, `POST /satellites`, `DELETE /satellites/{id}`, `POST /satellites/{id}/ping` (Fase 1)
- `GET /command/albums?satellite_id=X` (Fase 2)
- `POST /command/album/{id}/delete`, `POST /command/album/{id}/reset` (Fase 2)
- `POST /command/upload` — multipart, orchestrazione lato server (Fase 3)

Pattern: ogni endpoint di comando risolve `satellite_id` in un satellite row via `resolve_satellite()` (DRY, un solo punto dove viene cercato), validando l'esistenza prima di qualsiasi chiamata esterna. I parametri album `{id}` sono dichiarati come `(?P<id>[\d]+)` nella route (solo cifre) e validati ulteriormente come `'type' => 'integer'` nello schema args.

**Security review**:
- `resolve_satellite()` è l'unico punto dove si tocca la lista satelliti per i comandi — nessun endpoint comando bypassa questo passaggio.
- `normalise_files()` gestisce input single-file e multi-file (stesso pattern di `Upload_Controller::normalise_files()` nel plugin base, riusato identico).
- Tutti i parametri utente passano da `sanitize_callback`/`validate_callback` dichiarati nello schema args, non da `$_POST`/`$_GET` diretti.
- `app_password` mascherata in `GET /satellites`, mai restituita in chiaro dopo il create.

### `assets/js/multidomain.js` (completo, tutte le fasi)

Tre sezioni interattive:
1. Satelliti: tabella, form add, bottoni test/elimina.
2. Pannello comandi: select satellite target → carica album → tabella album con bottoni Delete/Reset (abilitati solo per gli stati `idle`/`aborted`, come nella UI del plugin base).
3. Form upload: nome album, prezzo, scadenza, file picker multiplo.

**Error handling JS**:
- `apiFetch()` non sovrascrive `Content-Type` per richieste multipart (FormData) — il browser lo imposta con boundary automatico.
- Delete album/reset album: `confirm()` prima dell'azione distruttiva.
- Reset pannello comandi quando il satellite target cambia (evita di mostrare album del satellite precedente).
- Upload: disabilita il bottone durante il trasferimento (tempo reale via `elUploadStatus`).
- Errori network/REST differenziati via `error.status` (pattern già usato nel plugin base).

### `templates/admin-page.php` (completo, tutte le fasi)

HTML statico, stile nativo WP `widefat`/`form-table`/`notice` — nessuna dipendenza Tailwind (il master potrebbe non avere Photolab installato). Il pannello comandi è nascosto (`display:none`) finché l'utente non carica esplicitamente gli album di un satellite.

---

## Cosa NON è stato implementato (rimandato deliberatamente)

Nessuna delle ottimizzazioni in `OPTIMIZATION.md`:
- Nessun heartbeat lato master durante upload (il chunk singolo è abbastanza veloce da non superare le soglie di recovery del satellite).
- Nessuna cache persistente del catalogo album remoto (fetch on-demand ogni volta che cambia satellite target).
- Nessun retry automatico su errore di rete — l'admin può ricliccare.
- Nessuno streaming multipart per file grandi (file letti in memoria — ok per foto tipiche).
- Nessuna esecuzione multi-satellite in parallelo.

---

## Output verificato

- [x] `php -l` pulito su tutti i file PHP (7 file, nessun errore).
- [x] `node --check` pulito su `multidomain.js`.
- [x] Test end-to-end live (multipart fix + chunking verificati in sessione 2026-07-05).

## Sessione 2026-07-05 — fix multipart + chunking + metadata

Tre problemi risolti dopo il deploy iniziale:

1. **Multipart body manuale**: `wp_remote_post()` con `@` prefix non inviava i file su WP 6.5+ (Requests library come backend HTTP). Fix: body multipart costruito manualmente con boundary esplicito (`Content-Type: multipart/form-data; boundary=...`), file caricati via `file_get_contents()`. Zero dipendenza da internals WordPress.

2. **Chunking lato master**: l'upload singolo di tutte le foto in un colpo esplodeva con 278 file (~360MB). Fix: flusso chunked identico al plugin base — `POST /command/upload/start` → N×`POST /command/upload/chunk` (10 file per chunk) → `POST /command/upload/complete`. Idempotency-Key generato per sessione di upload e inoltrato al satellite (che già lo supporta, FASE 5). Se l'utente lascia la pagina o cambia satellite, l'album resta in `uploading` sul satellite e il recovery cron lo gestisce.

3. **`upload_chunk_single` reso public**: chiamato direttamente dal controller, non più dall'orchestratore monolitico `upload_album()` (rimosso come dead code).
