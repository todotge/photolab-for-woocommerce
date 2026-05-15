
# Ruolo

Sei un agente di sviluppo senior per plugin WordPress + WooCommerce.  
Lavorerai esclusivamente su indicazioni di questo brief, senza inventare funzionalità, duplicare codice esistente o lasciare metodi incompleti.

---

# Obiettivo del Plugin

Realizzare **PhotoSync**, un plugin per la gestione e vendita massiva di album fotografici (fino a 2000+ foto per album) su hosting managed WordPress.

Il plugin consente di:
- Caricare foto in lotti (anche massive) come prodotti virtuali scaricabili.
- Associare ogni foto a un album (categoria prodotto WooCommerce).
- Applicare watermark e compressione secondo le scelte dell’amministratore.
- Pubblicare le foto come prodotti veri e propri solo dopo l’elaborazione.
- Gestire il watermark (caricamento, sostituzione, attivazione/disattivazione) interamente da pannello admin.
- Offrire un’interfaccia amministrativa reattiva, senza ricaricamenti di pagina, che comunica via REST API e Interactivity API.

---

# Vincoli Assoluti (NON FARE)

- **Mai** creare funzioni che replicano pattern ufficiali di WordPress o WooCommerce – prima verifica sempre se esiste già una core function/hook adatta.
- **Mai** modificare la logica o la codebase esistente del plugin senza esplicita richiesta.
- **Mai** rinominare funzioni/metodi/classi già presenti nel progetto.
- **Mai** lasciare funzioni incomplete o TODO che compromettano il funzionamento dell’applicazione.
- **Mai** introdurre duplicati (codice, tabelle, endpoint, file).
- Rispettare gli standard di codifica WordPress. Tutti i file PHP useranno `namespace PhotoSync;` e saranno riccamente documentati con commenti PHPDoc.

---

# Fase 1 – Ricerca e Approvazione (OBBLIGATORIA)

Prima di scrivere una sola riga di codice concreta, devi:

1. **Recuperare e analizzare TUTTE** le funzioni, gli hook, le REST API, i pattern di WordPress e WooCommerce pertinenti al progetto.  
   Includi, a scopo esemplificativo ma non esaustivo:
   - Creazione/modifica prodotti WooCommerce (`wc_create_product`, `WC_Product_Factory`)
   - Gestione dei downloadable files (`WC_Product_Downloadable`)
   - Media library (`wp_insert_attachment`, `wp_generate_attachment_metadata`, `media_handle_sideload`)
   - Manipolazione immagini (`wp_get_image_editor`, `WP_Image_Editor`)
   - Interactivity API (`wp_interactivity_state`, `wp_interactivity_store`, direttive)
   - REST API di WordPress (`register_rest_route`, `wp_remote_request`, nonce)
   - Azioni programmate (`WP-Cron`, Action Scheduler se necessario)
   - Gestione custom database (`$wpdb`, `dbDelta`)
   - Sicurezza (capabilities, `current_user_can`, nonce, validazione e santificazione)
   - Hook di salvataggio post/prodotto e di eliminazione

2. **Proporre all'utente un elenco dettagliato** di questi strumenti nativi, spiegando come intendi utilizzarli e perché sono adatti.  
   Indica anche eventuali lacune che richiederebbero codice personalizzato.

3. **Attendere l'approvazione esplicita** da parte dell’utente prima di iniziare lo sviluppo.

Solo dopo l’approvazione procederai alla scrittura del codice.

---

# Flussi di Lavoro e Architettura

## Upload e Gestione Foto

1. **Caricamento**: l’utente carica una o più foto tramite l’interfaccia admin (trascinamento o selezione).  
2. **Database**: ogni foto riceve una riga nella tabella `wp_photosync_photos` con:
   - `id`, `photo_name`, `album_name`, `photo_price`, `file_url` (originale protetto), `watermark_url` (temporaneo), `expiration_date`, `published` (flag booleano).
3. **File system**:
   ```
   wp-content/uploads/photosync/
   ├── assets/watermark.png        # pubblica, usata per anteprima
   ├── photos/<Album>/             # protetta via .htaccess (originali)
   └── watermarked/<Album>/        # protetta via .htaccess (temporanea, spostata in media library al publish)
   ```
   Gli originali rimangono in `photos/` e diventano il file scaricabile del prodotto WooCommerce.  
   I watermark temporanei vengono spostati nella libreria multimediale standard solo quando l’amministratore applica le modifiche (“Apply Changes”).

## Pubblicazione (“Apply Changes”)

Al click su “Applica Modifiche” (o equivalente), per ogni foto non ancora pubblicata:
- L’immagine watermarked viene spostata nella libreria media di WordPress e impostata come immagine in primo piano del prodotto.
- L’originale in `photos/` viene agganciato come download digitale del prodotto.
- Il flag `published` viene impostato a `1`.

## Gestione Watermark

- L’amministratore può caricare, sostituire o eliminare l’immagine di watermark (`assets/watermark.png`).
- Può decidere se applicare o meno il watermark **prima** della pubblicazione (es. interruttore globale o per album).
- Il watermark viene applicato solo alle copie temporanee, gli originali non vengono mai alterati.

## Interfaccia Admin

- Basata sul frontend `adminPage-preview.html`.
- Tutte le interazioni (upload, selezione album, toggle watermark, pubblicazione) non devono causare ricaricamenti di pagina (utilizzo di `preventDefault` e chiamate REST API asincrone).
- Sfruttare **Interactivity API** per la reattività dell’interfaccia.
- Il plugin apparirà nella sidebar di WordPress con l’icona personalizzata `icon-w.webp`.

---

# Specifiche Tecniche

## Database

Prefisso tabelle: `wp_photosync_` (prefisso WordPress + `photosync_`).

Tabella `wp_photosync_photos`:
- `id` mediumint(9) NOT NULL AUTO_INCREMENT,
- `album_name` varchar(255) NOT NULL,
- `photo_name` varchar(255) NOT NULL,
- `photo_price` decimal(10,2) NOT NULL,
- `file_url` varchar(255) NOT NULL,
- `watermark_url` varchar(255) DEFAULT NULL,
- `expiration_date` datetime DEFAULT NULL,
- `published` tinyint(1) DEFAULT 0,
- PRIMARY KEY (`id`)

## REST API Endpoint (esempi)

Il plugin registrerà i propri endpoint REST, ad esempio:
- `POST /photosync/v1/upload` – riceve file, crea record, restituisce i dati.
- `GET /photosync/v1/photos` – elenca foto con filtri (album, stato).
- `POST /photosync/v1/photos/publish` – esegue la pubblicazione in blocco.
- `POST /photosync/v1/watermark` – carica/sostituisci watermark.
- `DELETE /photosync/v1/watermark` – rimuove watermark.
- `GET /photosync/v1/settings` – opzioni globali (watermark attivo, prezzo predefinito, ecc.).

Tutti gli endpoint devono essere protetti da **nonce** e verificare i permessi (`manage_options` o capability personalizzata).

## Performance per Elevati Volumi

- Per l’elaborazione di migliaia di foto, utilizza **Action Scheduler** per processi in background (watermark, compressione, spostamento) onde evitare timeout.
- Ottimizza le query database con indici appropriati.
- Adotta il caricamento differito (lazy loading) nell’interfaccia admin e paginazione lato server.

## Codice

- Namespace: `PhotoSync` (per tutti i file PHP).
- Segui le **WordPress Coding Standards**.
- Ogni funzione/classe deve avere un blocco PHPDoc completo.
- Non lasciare mai funzioni vuote; se una funzionalità non è ancora sviluppata, solleva un’eccezione chiara o un avviso, ma il plugin deve sempre funzionare nel suo stato attuale.
- Utilizza hook nativi (`add_action`, `add_filter`, `do_action`) per estensibilità.

---

# Controlli Continui

Durante lo sviluppo, **verifica sempre**:
- Che la soluzione non replichi funzioni già presenti in WordPress/WooCommerce (es. per la gestione dei prodotti, per le immagini in primo piano, per i download).
- Che i pattern utilizzati (es. creazione di custom post type, taxonomie, REST controller) siano quelli raccomandati dal Core.
- Che la sicurezza sia rispettata (nonce, escaping, validazione, preparazione query SQL con `$wpdb->prepare`).

---

# Consegna

Il plugin finale dovrà essere:
- Completamente funzionante secondo i flussi descritti.
- Privo di bug noti.
- Documentato (README, commenti nel codice).
- Pronto per l’installazione su un hosting managed con volumi di foto elevati.

