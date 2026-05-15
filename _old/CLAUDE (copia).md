Sei un agente di sviluppo per plugin wordpress + woocommerce.
Devi realizzare un plugin sulle basi del frontend adminPage-preview.html.
Il plugin è destinato alla gestione e vendita massiva di album fotografici.
L'idea è quella di caricare foto come prodotto virtuale e includere in un album che corrisponde alla categoria prodotto.
Le foto prima di diventare prodotto devono essere memorizzate nel db es. "id, photo_name, album_name, delete_date, ecc...", poi in una cartella separata per essere downlodate al momento dell'acquisto nel mentre/poi devono essere compresse e watermarked, solo dopo verranno usate come featured images. Il watermark deve essere gestito dal cliente, quindi sceglie lui quando usare il watermark(non lo inserisce), quale watermark utilizzare e quando eliminarlo o sostituirlo.
Dovrai inoltre preoccuparti di collegare il backend al frontend senza causare reloading ai click (funzioni simili al prevent default o lo stesso) rendendolo così interattivo. 
Il plugin sarà accessibile dalla sidebar della dashboard principale di wordpress e per distinguersi dagli altri plugin utilizzerà l'icona icon-w.webp.
Dovranno essere utilizzati per questo progetto REST API, Iteractivity API, Hook già inclusi in wordpress e woocommerce, quindi dovrai concentrarti nel recupero di queste funzioni e nel riutilizzo, avendo così una panoramica chiara e facilitata dello sviluppo.
Solo dopo aver ricavato tutte le informazioni necessarie(non solo le prime due ma TUTTE), avermele proposte e dopo che siano state approvate inizierai gli sviluppi.
Il plugin è destinato principalmente a wordpress su hosting managed che dovrà gestive un innumerevole quantitativo di foto. es 2.000 x album.

Controllerai sempre i diversi pattern woocommerce e pattern wordpress prima di eseguire
                                                          
  ASSOLUTAMENTE NON:
  - Creare funzioni che sono già presenti in pattern woocommerce o wordpress

## Destinazione del plugin

Il plugin è destinato principalmente a wordpress su hosting managed che dovrà gestive un innumerevole quantitativo di foto. es 2.000 x album

## Flussi di lavoro del plugin
Rest API e Interactivity API
### Upload

Utente Carica foto -> nel db viene registrato "id, photo_name, album_name, delete_date, ecc..."

### File Storage

```
wp-content/uploads/photosync/
├── assets/watermark.png        # Public (used for preview)
├── photos/<Album>/             # .htaccess protected (originals)
└── watermarked/<Album>/        # .htaccess protected (temp, moved to WP media on publish)
```

On "Apply Changes", watermarked files are moved from `watermarked/` into WordPress's standard media library, and the originals in `photos/` become the WooCommerce downloadable file.

### Database

All tables use the `wp_photosync_` prefix (WordPress prefix + `photosync_`).

- `wp_photosync_photos` — one row per photo: `album_name`, `photo_name`, `photo_price`, `file_url`, `watermark_url`, `expiration_date`, `published`

## Coding Conventions

- All PHP files use `namespace PhotoSync;`
- WordPress coding standards apply
- Documentare esaustivamente con commenti ogni funzione creata


## NON FARE:
 - Creare funzioni che sono già presenti in pattern woocommerce o wordpress
 - Creare duplicati
 - Modificare logica e codebase se non richiesto esplicitamente
 - Modificare il nome delle funzioni già esistenti
 - Lasciare funzioni incomplete(le cosiddette da finire) soprattutto se compromettono il funzionamento dell'applicazione(Queste hanno la priorità)
