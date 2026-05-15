
# Stato (aggiornato 2026-04-27)

- **Implementazione:** non iniziata. Solo brief in questo file (`ls photolabPro/` → solo `CLAUDE.md`).
- **Plugin base attuale:** Photolab v2.0.0 (DB schema 1.3.0). Spec sotto cita ≥1.0.8 — obsoleto.
- **Hook richiesti dal PRO** (`photolab_before_upload_chunk`, `photolab_after_upload_chunk`, `photolab_before_product_save`, `photolab_after_product_save`, `photolab_album_actions`, `photolab_album_bulk_actions`, `photolab_watermark_positions`, `photolab_settings_fields`, `photolab_settings_page`): **da verificare in base v2.0.0** prima di iniziare PRO. Probabilmente assenti → primo task = patch base per esporli.
- **Watermark async (FASE 3 base):** `/upload/chunk` non applica più watermark; lo fa job AS `photolab_watermark_batch` via `Watermark_Processor::apply()` (statico). PRO deve agganciarsi al processor / al job, NON al chunk. Hook `photolab_before_product_save` resta valido (prodotto WC creato sincrono nel chunk).

---

# Ruolo

Sei un agente di sviluppo senior per plugin WordPress + WooCommerce.  
Lavorerai **esclusivamente** su questa estensione PRO del plugin Photolab, senza alterare la codebase del plugin base (se non per introdurre i filtri/azioni necessari, come specificato). Nessuna invenzione, duplicazione o funzione incompleta.

---

# Obiettivo dell’Estensione Photolab PRO

**Photolab PRO** è un add‑on premium che estende il plugin gratuito **Photolab** con funzionalità avanzate per la gestione professionale di album fotografici.

Deve:

- Aggiungere **nuove posizioni del watermark** (bottom‑left, top‑left, top‑right, e coordinate personalizzate X/Y).
- Consentire **azioni in “Galleries Status”** su ciascun album: *Metti in bozza tutti i prodotti* e *Rinomina album*.
- Permettere la **modifica inline della data di scadenza** di un album (icona ✏️ → datepicker).
- Fornire un **pannello Settings** aggiuntivo nel menu di WordPress con:
  - Numero file per chunk,
  - Formato di compressione output,
  - Tempo massimo di esecuzione per file,
  - Opacità del watermark.
- Integrarsi **senza rompere** la base (nessuna modifica a classi e template del plugin gratuito, solo agganci via hook). Il JS è **vanilla puro**, come nel plugin base.

---

# Requisiti Tecnici

- **Photolab base** versione ≥ 2.0.0 già installato e attivo.
- Tutti i requisiti di sistema del plugin base sono ereditati.
- L’estensione si attiva solo se Photolab è presente; altrimenti emette un avviso e si disattiva.
- Niente Interactivity API, solo JS vanilla in `assets/js/photolab-pro.js`.
- Tailwind CDN già presente nella pagina admin di Photolab; il PRO lo eredita.

---

# Integrazione con il Plugin Base

Il plugin base deve esporre alcuni hook per permettere al PRO di inserirsi nel flusso. **La prima attività sarà aggiungere questi hook nel plugin Photolab (da includere nel suo prossimo aggiornamento), ma in questo brief diamo per scontato che siano disponibili.**

Hook necessari (azioni e filtri):

- `photolab_before_upload_chunk( $job_id, $term_id )` – prima che un chunk venga processato.
- `photolab_after_upload_chunk( $job_id, $term_id, $processed )` – dopo la fine di un chunk.
- `photolab_before_product_save( $product, $photo_data )` – prima di salvare un prodotto WC durante l’upload.
- `photolab_after_product_save( $product_id, $photo_data )` – dopo il salvataggio.
- `photolab_album_actions( $album_id )` – azione per costruire i pulsanti extra nella riga della tabella album.
- `photolab_album_bulk_actions` – filtro per aggiungere azioni bulk (es. “Draft all”).
- `photolab_watermark_positions` – filtro per registrare nuove posizioni del watermark.
- `photolab_settings_fields` – filtro per aggiungere campi alla pagina impostazioni (usato dal PRO per il nuovo pannello).
- `photolab_settings_page` – permette di renderizzare il contenuto della pagina settings PRO.

Questi hook vanno implementati nel plugin base (o già lo sono). In ogni caso, il PRO deve usarli.

---

# Struttura dell’Estensione

```
photolab-pro/
├── photolab-pro.php                    # header, costanti, verifica dipendenze, bootstrap
├── assets/
│   └── js/photolab-pro.js              # JS vanilla (nessun framework)
├── includes/
│   ├── class-activator.php             # verifica Photolab, requisiti
│   ├── class-admin.php                 # menu, enqueue scripts
│   ├── class-settings.php              # pagina opzioni PRO (chunk, formato, max time, opacity)
│   ├── class-watermark-extensions.php  # nuove posizioni watermark, gestione opacità
│   └── rest/
│       ├── class-album-actions-controller.php  # rename, bulk draft, update expiration
│       └── class-settings-controller.php       # endpoint per salvare/leggere opzioni PRO
└── templates/
    └── pro-settings-page.php           # HTML per la pagina Impostazioni PRO
```

---

# Database & Opzioni

Non sono necessarie nuove tabelle; tutte le configurazioni PRO sono salvate come opzioni di WordPress con prefisso `photolab_pro_`.

| Opzione | Tipo | Default | Descrizione |
|---|---|---|---|
| `photolab_pro_chunk_size` | int | 5 | Numero file per chunk (come nel plugin base) |
| `photolab_pro_output_format` | string | `jpg` | Formato file compresso: `jpg`, `webp`, `png` |
| `photolab_pro_output_quality` | int | 82 | Qualità compressione (0‑100) |
| `photolab_pro_max_execution_time_per_file` | int | 30 | Secondi massimi per elaborare un singolo file |
| `photolab_pro_watermark_opacity` | float | 0.5 | Opacità watermark (0.0‑1.0) |
| `photolab_pro_watermark_position` | string | `bottom_right` | Posizione corrente (ereditata dal base ma può essere sovrascritta) |
| `photolab_pro_watermark_x` | int | 0 | Coordinata X per posizione `custom` |
| `photolab_pro_watermark_y` | int | 0 | Coordinata Y per posizione `custom` |

La posizione del watermark è gestita dal plugin base, ma il PRO può estendere l’elenco delle posizioni e salvare i valori custom.

---

# Flusso delle Nuove Funzionalità

## 1. Watermark Avanzato
- Il PRO registra le nuove posizioni tramite il filtro `photolab_watermark_positions`:
  - `bottom_left`, `top_left`, `top_right`, `custom`
- Se la posizione è `custom`, le coordinate X/Y sono prese da `photolab_pro_watermark_x` e `_y`, salvate tramite il settings panel.
- L’opacità del watermark viene letta da `photolab_pro_watermark_opacity` e passata alla funzione di applicazione (Imagick/GD) durante l’upload o in anteprima.

Modifiche al **controller watermark** del PRO:
- `POST /photolab-pro/v1/watermark/position` accetta anche `x` e `y` se position=custom.
- L’endpoint del plugin base per il salvataggio della posizione deve essere esteso (o il PRO ne fornisce uno proprio). Più semplice: il PRO fornisce un proprio endpoint `POST /photolab-pro/v1/watermark/advanced` per salvare posizione, opacità e coordinate custom.

## 2. Azioni “Galleries Status”
Sotto la tabella album, ogni riga avrà pulsanti aggiuntivi (forniti dal PRO) che chiamano endpoint REST dedicati:

- **Draft all products**: `POST /photolab-pro/v1/albums/{id}/draft` imposta tutti i prodotti dell’album a stato `draft`.
- **Rename album**: `POST /photolab-pro/v1/albums/{id}/rename` con parametro `new_name`. Aggiorna sia il termine `product_cat` che il nome dell’album nel DB.

Il JS PRO aggiungerà listener su questi pulsanti e gestirà la UI feedback.

## 3. Modifica Data Scadenza
Accanto alla data di scadenza nella tabella, verrà visualizzata un’icona a forma di matita (✏️). Al click, apparirà un datepicker (input HTML con `type=date`) per modificare la data. Al submit, una chiamata `PUT /photolab-pro/v1/albums/{id}/expiration` con il nuovo valore aggiorna la data sia nella tabella `wp_Photolab_albums` che in tutte le foto dell’album (`wp_Photolab_photos`).

## 4. Pannello Impostazioni PRO
Una nuova voce di menu sotto **Photolab → PRO Settings** (o come sottomenu “Impostazioni”) mostrerà un form con i campi:
- **Chunk size**: numero intero.
- **Output format**: select con opzioni `jpg`, `webp`, `png`.
- **Output quality**: slider o input number (0‑100).
- **Max execution time per file**: input number (secondi).
- **Watermark opacity**: slider (0.0‑1.0, step 0.1).
- Possibilità di salvare le coordinate custom per la posizione custom (forse già presente nella sezione watermark, ma qui per coerenza).

Il salvataggio avviene via AJAX su endpoint `POST /photolab-pro/v1/settings`.

---

# REST API Endpoint (PRO)

Tutti protetti da `current_user_can('manage_options')`, nonce `wp_rest`.

| Metodo | Endpoint | Scope |
|---|---|---|
| `GET` | `/photolab-pro/v1/settings` | Legge tutte le opzioni PRO |
| `POST` | `/photolab-pro/v1/settings` | Salva opzioni PRO |
| `POST` | `/photolab-pro/v1/albums/{id}/draft` | Imposta tutti i prodotti dell’album a bozza |
| `POST` | `/photolab-pro/v1/albums/{id}/rename` | Rinomina album e termine categoria |
| `PUT` | `/photolab-pro/v1/albums/{id}/expiration` | Aggiorna data scadenza album e foto |
| `POST` | `/photolab-pro/v1/watermark/advanced` | Aggiorna posizione, opacità e coordinate custom |

Il controller `Album_Actions_Controller` gestirà le operazioni sugli album, effettuando operazioni su `wp_posts`, `wp_terms` e tabelle Photolab.

---

# Interfaccia Admin & JavaScript

Il frontend dell’estensione è contenuto in `assets/js/photolab-pro.js`, caricato solo sulla pagina admin di Photolab (dopo il plugin base, tramite `wp_enqueue_script` con dipendenza `photolab-admin` o direttamente nello stesso hook).

Il codice JS deve:

1. **Estendere la modale watermark** con le nuove opzioni di posizione (radio button aggiuntivi, campi X/Y). Utilizza gli eventi già presenti e manipola il DOM.
2. **Aggiungere pulsanti extra** alle righe della tabella album:  
   - “Draft All” e “Rename” dopo il pulsante Delete, usando una colonna extra o accodandoli.
3. **Gestire il click sull’icona matita** per la scadenza: aprire un input date, inviare l’aggiornamento e ricaricare la tabella.
4. **Gestire la pagina impostazioni PRO** se separata, altrimenti un tab.
5. Tutte le richieste usano la funzione `apiFetch` già presente nel base (o una copia locale) con `nonce` e `restUrl` passati via `wp_localize_script`. Il PRO può definire il proprio oggetto `window.photolabProConfig` con i dati necessari (nonce, restUrl, opzioni attuali).

# Compatibilità con Tailwind CDN

- Non usare l’attributo `hidden` su elementi che hanno classi `flex` (come da lezione). Gestire la visibilità solo con `style.display`.
- Il datepicker sarà un semplice `<input type="date">` nativo.

---

# Prevenzione Race Condition & Errori

- Le operazioni bulk (draft all) devono controllare che l’album non sia nello stato `uploading` (lock atomico come RC-1). Se l’album sta caricando, restituire 409.
- La rinomina e la modifica della scadenza non richiedono lock particolari, ma devono essere eseguite in transazione per le tabelle coinvolte.
- Tutti i callback REST includono log `wc_get_logger()` per tracciare azioni ed eventuali errori.
- L’opacità e le coordinate custom vengono validate lato server (opacità tra 0.0 e 1.0, coordinate interi positivi).

---

# Performance

- Le impostazioni PRO non devono impattare il flusso di upload se non quando effettivamente utilizzate (es. formato di output e opacità).
- La modifica bulk dei prodotti (draft all) potrebbe coinvolgere molti post; usare `wp_update_post` in un batch con `set_time_limit` per evitare timeout, e loggare il progresso.

---

# Codice

- Namespace: `PhotolabPro` (PascalCase).
- File organizzati come sopra, commenti PHPDoc.
- Ogni metodo pubblico nella REST deve essere documentato con `@since`.
- Usare le API di WordPress e WooCommerce esistenti; non duplicare.
- I log devono essere abilitati solo se l’opzione `photolab_pro_debug` è attivata (opzionale), ma i punti critici vanno sempre loggati.

---

# Controlli Continui

- Ogni nuova funzione non deve replicare codice del plugin base; se una logica è condivisa, usare gli hook del base.
- Verificare che le modifiche al DB vengano fatte con `$wpdb->prepare()`.
- I nuovi endpoint devono essere testati con nonce e permessi.
- Il JS non deve interferire con le funzionalità esistenti; usare `event.stopPropagation()` dove necessario.

---

# Consegna

Il plugin PRO dovrà:

- Essere un pacchetto separato, installabile come plugin standard.
- Richiedere Photolab base all’attivazione, con controllo automatico.
- Contenere un file `readme.txt` con istruzioni chiare.
- Rispettare tutte le specifiche di sicurezza e performance.
- Essere pronto per siti ad alto volume.


