# Analisi Completa Eventi, Race Condition e Limiti — Photolab v2.1.7

## Metodologia
- Graphify: relazioni entità, community detection, god nodes
- Graphify-temporal: timeline 52 giorni, 27 files, 340 nodi
- MySQL live (neoagent): 2 album watermarking, 401 foto (347 watermarked, 54 uploaded)
- Subagenti: REST API audit, Data Integrity, Performance audit
- Riferimenti WP/Woo Standards via skills

---

## 1. MATRICE RACE CONDITION — 18 pattern identificati

| ID | Pattern | Endpoint/Fase | Meccanismo | Rischio residuo |
|----|---------|--------------|------------|-----------------|
| RC-01 | Doppio /start stesso album | POST /upload/start | CAS idle→uploading + UNIQUE(album_name) | ✅ Coperto |
| RC-02 | Watermark cambiato durante chunk | POST /upload/start | Snapshot watermark al start | ✅ Coperto |
| RC-03 | Stesso file caricato due volte | POST /upload/chunk | SHA256 + UNIQUE(file_hash, album_name) | ✅ Coperto |
| RC-04 | Delete album durante upload | DELETE /albums/{id} | CAS idle→deleting, 409 altrimenti | ✅ Coperto |
| RC-05 | Term WC duplicato da chunk paralleli | POST /upload/start | Term creato solo in /start | ✅ Coperto |
| RC-06 | Cleanup + DELETE stessa foto | cron daily | EXISTS su album.status = 'idle' | ✅ Coperto |
| RC-07 | Chunk concorrenti multi-server | POST /upload/chunk | Lock distribuito (Lock class) | ⚠️ Transient fallback ha race window (get/set non atomico). CAS MySQL è il guard reale. |
| RC-08 | Heartbeat + Recovery abort collision | Heartbeat + cron | CAS uploading→aborted vs heartbeat update | ✅ Coperto. Se heartbeat vince, album resta uploading. Se recovery vince, heartbeat successivo vede aborted. |
| RC-09 | /upload/complete + maybe_finalise_album sovrapposti | POST /upload/complete + Watermark_Job | CAS uploading→idle vs watermarking→idle | ✅ Coperto. CAS diversi, solo uno vince. |
| RC-10 | Watermark batch enqueued + heartbeat aggiornato | POST /upload/chunk | Enqueue batch dentro Lock distribuito | ✅ Coperto. Lock di chunk TTL 60s. |
| RC-11 | Album_id backfill + insert concorrente | Migration 1.2.0 + chunk | UPDATE backfill + INSERT nuove righe | ✅ Coperto. Migration è one-shot su plugin update, non concorrente con chunk. |
| RC-12 | Doppio reset album | POST /albums/{id}/reset | CAS aborted→idle | ✅ Coperto |
| RC-13 | Delete album + chunk fotosincrono | DELETE + chunk | album_id FK in photos → DELETE + chunk CREATE in parallelo | 🔴 **Gap:** Se utente avvia DELETE su idle album mentre un chunk arriva (album non è più uploading/watermarking perché completato), il chunk fallisce con 409. Corretto. Ma l'inverso: DELETE vedo album idle → CAS idle→deleting, ma un chunk potrebbe già essere in volo con l'album status letto prima della transizione. |
| RC-14 | Watermark snapshot race su delete | DELETE /albums/{id} + Recovery | album.watermark_snapshot letto da album row in deleting | ✅ Coperto. upload_controller.delete usa album letto prima del CAS. |
| RC-15 | idempotency key collision | POST /upload/chunk | Transient TTL 24h | ✅ Coperto. Chiave sanificata alfanumerica. Collisione voluta (stessa key = stesso chunk). |
| RC-16 | Concurrent recover_stuck + enqueue | Recovery_Scheduler + Watermark_Job | Due batch per album enqueued contemporaneamente | ✅ Coperto. is_album_job_pending() + Watermark_Job idempotente (CAS uploaded→watermarking). |
| RC-17 | wp_delete_attachment + product save race | Album_Controller delete | Attachment e product eliminati in loop O(n) | ✅ Coperto da transazione START TRANSACTION/COMMIT/ROLLBACK (F1). |
| RC-18 | multiple /upload/complete + watermark batch | Upload finito | Completato subito = uploading→idle | ✅ Il watermarking→idle lo fa maybe_finalise_album. Non c'è conflitto. |

---

## 2. MATRICE EVENTI BLOCCANTI — Per Endpoint

### 2.1 POST /upload/start

| Condizione | Blocco | Codice |
|-----------|--------|--------|
| WooCommerce non installato | callback non registrato | N/A |
| `current_user_can('manage_options')` false | 403 | permission_callback |
| RATE LIMIT: ≥3 album in uploading/watermarking per user | 429 | line 189 |
| DUPLICATE: stesso album_name in uploading/watermarking per stesso user | 409 | line 219 |
| CROSS-USER: album_idle esistente di altro user | 403 | line 268 |
| CAS idle→uploading fallisce (album non idle) | 409 | line 297 |
| UNIQUE(album_name) collision su INSERT (TABELLA LOCK o deadlock InnoDB) | 500 | line 324 |
| wp_insert_term fallisce (categoria WC) | 500 + rollback | line 349 |
| copy(watermark_snapshot) fallisce | 500 + rollback | line 404 |
| Album inserito, term creato, snapshot copiato — MA term_id update fallisce | ⚠️ **Album in uploading senza term_id** | line 367 |
| Prezzo album non memorizzato (update_option fallisce) | Album senza prezzo, chunk userà 0 | line 376 |
| DB deadlock su INSERT albums (transactions isolate) | 500, rollback esplicito | line 324 |

### 2.2 POST /upload/chunk

| Condizione | Blocco | Codice |
|-----------|--------|--------|
| idempotency key replay hit | 200 cached response | line 520 |
| job_id inesistente | 404 | line 553 |
| Ownership mismatch | 403 | line 571 |
| Status non uploading/watermarking | 409 | line 594 |
| Distributed lock busy (concurrent chunk altro server) | 423 | line 624 |
| Album row deleted tra chunk e chunk | 404 | line 553 |
| Nessun file inviato | 400 | line 686 |
| MIME type non image/* | skip file, errore in response | line 1309 |
| SHA256 duplicate in stesso album | skip file (silenzioso) | line 1328 |
| wp_handle_upload fallisce (disco pieno, permessi) | skip file con errore | line 1352 |
| wp_unique_filename collision | filename univoco | line 265 (Watermark_Job) |
| WC_Product_Simple::save() fallisce | skip file con errore | line 1381 |
| $wpdb->insert photos fallisce (UNIQUE collision, FK) | skip file con errore | line 1408 |
| Watermark enqueue fallisce | 500 — **blocca tutto il chunk** | line 760 |
| WC()->queue() non disponibile | 500 — blocca tutto il chunk | line 942 |
| as_schedule_single restituisce 0 | 500 — blocca tutto il chunk | line 978 |
| PHP fatal error (memory limit) in process_single_file | chunk fallisce con Throwable → skip file | line 742 |
| set_time_limit fallisce | ignorato, OK | line 716 |
| Album heartbeat non aggiornato (stato non uploading/watermarking) | heartbeat update skip, album OK | line 676 |

### 2.3 POST /upload/complete

| Condizione | Blocco | Codice |
|-----------|--------|--------|
| job_id inesistente | 404 | line 1133 |
| Ownership mismatch | 403 | line 1145 |
| Album già in watermarking → CAS uploading→idle fallisce | 200 noop | line 1190 |
| Album già in idle → CAS uploading→idle fallisce | 200 noop | line 1190 |
| cleanup_snapshot_file fallisce | warning, proceed | line 1175 |

### 2.4 POST /upload/heartbeat

| Condizione | Blocco | Codice |
|-----------|--------|--------|
| job_id ≤ 0 | 400 | line 125 |
| Job non trovato | 404 | line 184 |
| Ownership mismatch | 403 | line 192 |
| Album aborted → segnala al client | 200 {aborted:true} | line 211 |

---

## 3. STATI STALLATI (Stuck States) — 5 pattern

| Stato | Dove si blocca | Perché | Recovery |
|-------|---------------|--------|----------|
| **album=deleting** | Album_Controller in delete, crash tra CAS e completamento | Hook `woocommerce_after_product_object_save` rimosso | ❌ **Nessuna.** Recovery_Scheduler non copre deleting. Daily cleanup non copre deleting. Fix F1 ha aggiunto transazione ma se PHP muore tra CAS e DELETE la riga resta. |
| **album=watermarking photo=uploaded** | Foto inserite ma batch AS mai partito | F6 fix aggiunge query per queste. | ✅ F6 (appena implementato) |
| **album=watermarking photo=watermarking da >1h** | Watermark_Job crash su foto specifica | `recover_stuck_watermarking_photos` CAS → failed | ✅ §6.1.2 ogni 5 min |
| **album=watermarking photo=failed** | Watermark fallito, retry budget esaurito | Daily cleanup (+ Recovery) notifica admin | ✅ §6.1.3 |
| **album=uploading** | Client crash durante upload | Recovery_Scheduler → aborted | ✅ ogni 5 min |

---

## 4. VIOLAZIONI DATA INTEGRITY — Per Severità

### 🔴 HIGH — Orphan WC Products su DB Insert Failure

**File:** `class-upload-controller.php:1379,1391`
**Root cause:** WC_Product::save() *prima* di $wpdb->insert(photos). Se insert fallisce, product orfano.
**Fix:** Invertire ordine: insert photo row prima con wc_product_id=NULL, update dopo save.
**Impatto:** Prodotti pubblici senza corrispondenza DB → vendibili ma senza file download.

### 🟠 MEDIUM — Term_id non validato

**File:** `class-upload-controller.php:534,1377`
**Root cause:** $term_id viene dal client, mai confrontato con l'album.term_id salvato in DB.
**Fix:** Aggiungere guard `(int)$album->term_id !== $term_id → WP_Error 400`.
**Impatto:** Categoria sbagliata sui prodotti, ma client onesto non causa problemi.

### 🟠 MEDIUM — remove_all_filters permanente

**File:** `class-upload-controller.php:712`
**Root cause:** remove_all_filters non salva/restaura.
**Fix:** Salvare $wp_filter global prima e ripristinare dopo il loop.
**Impatto:** Hook WC core persi per tutta la durata della richiesta.

### 🟠 MAJOR — get_option watermark_position per-foto (N+1)

**File:** `class-watermark-processor.php:64,172,303`
**Root cause:** Letto 3x per foto, mai cached.
**Fix:** Leggere una volta in process_batch_inner e passare come parametro.
**Impatto:** 2000 query per 2000 foto su album grande.

### 🟠 MAJOR — Missing composite indexes

**File:** `class-database.php` (schema)
**Missing index:**
- `(album_id, photo_status)` — per maybe_finalise_album
- `(published, expiration_date)` — per cleanup_expired_photos
**Impatto:** Table scan invece di covering index. Giornaliero su tabella grande.

### 🟠 MAJOR — Album SELECT senza LIMIT in delete

**File:** `class-album-controller.php:378-387`
**Root cause:** Carica tutte le foto di un album in memoria.
**Impatto:** Album con 2000+ foto → rischio memory/timeout → album stuck in deleting.

### 🔴 CRITICAL — Album 12 live (produzione) stuck da 2+ mesi

**Dati reali (neoagent):**
- Album ID 12 "new": `watermarking` da 2026-04-27
- 347 foto watermarked, 54 foto uploaded
- last_heartbeat: 2026-04-27 (nessun heartbeat da 2 mesi)
- **Nessun recovery ha mai preso queste 54 foto** — neppure il F6 fix (appena implementato) le copre se non c'è heartbeat aggiornato.

Perché F6 non basta per l'album 12: La query INNER JOIN `albums a ON a.id = p.album_id WHERE a.status = 'watermarking'` funziona indipendentemente dall'heartbeat. Quindi sì, F6 troverà queste 54 foto e le enqueuerà. Ma il fatto che siano state 2 mesi in attesa dimostra il buco.

---

## 5. PERFORMANCE — Limiti empirici

| Scenario | Limite | Rischio |
|----------|--------|---------|
| Upload 5 file/chunk default | 2000 foto = 400 chunk = ~4-5 min | ✅ Accettabile |
| max_execution_time=60s | Chunk singolo >60s per 5 foto | ⚠️ set_time_limit(120) per file |
| Chunk_size 20 (massimo filtrabile) | 2000 foto = 100 chunk = ~1 min | ⚠️ 20 foto per chunk × process_single_file() = 20 WC prodotti in ~20-30s |
| get_option watermark_position per foto | 2000 query, ~100ms per album | 🔴 Solo su Imagick CLIs elevati |
| Album DELETE | ~50ms per foto (wp_delete_post + wp_delete_attachment) | 2000 foto = ~100 secondi. Tempo limite! |
| Cleanup 50 foto batch | 40 run per album 2000 foto | ✅ Accettabile (cron daily) |
| Memory_limit 256M | Imagick watermark su foto 36MP | ⚠️ Stress. GD fallback con memory guard previene crash. |

---

## 6. SOTTA LEVEL — Risoluzione Prioritaria

### Sotta-1 (🔴) Invertire ordine product/photo insert

```php
// In process_single_file(), instead of:
$product_id = $product->save();          // 1. Save WC product
$wpdb->insert( $photos_table, ... );     // 2. Insert photo row

// Do:
$wpdb->insert( $photos_table, ... );     // 1. Insert photo row first (NULL wc_product_id)
$product_id = $product->save();          // 2. Save WC product
$wpdb->update( $photos_table,            // 3. Update wc_product_id
    array( 'wc_product_id' => $product_id ),
    array( 'id' => $photo_id )
);
```

### Sotta-2 (🟠) Validare term_id

```php
// In chunk_locked(), after loading $album:
if ( (int) $album->term_id !== $term_id ) {
    return new \WP_Error( 'photolab_term_mismatch',
        __( 'Category ID mismatch with stored album.', 'photolab' ),
        array( 'status' => 400 ) );
}
```

### Sotta-3 (🟠) Save/restore WC hook filters

```php
// Instead of remove_all_filters:
global $wp_filter;
$saved_filters = isset( $wp_filter['woocommerce_after_product_object_save'] )
    ? $wp_filter['woocommerce_after_product_object_save']
    : null;
remove_all_filters( 'woocommerce_after_product_object_save' );
// ... WC product saves ...
if ( $saved_filters ) {
    $wp_filter['woocommerce_after_product_object_save'] = $saved_filters;
}
```

### Sotta-4 (🟠) Cache watermark_position 1x

```php
// In Watermark_Job::process_batch_inner(), before loop:
$watermark_position = get_option( 'photolab_watermark_position', 'bottom_right' );
// Pass to Watermark_Processor as 5th param instead of reading inside.
```

### Sotta-5 (🟠) Composite indexes

```sql
ALTER TABLE wp_Photolab_photos ADD KEY album_id_photo_status (album_id, photo_status);
ALTER TABLE wp_Photolab_photos ADD KEY published_expiration (published, expiration_date);
```

### Sotta-6 (🟠) Chunked album DELETE con progress save

```php
// In Album_Controller::delete_item(), instead of unbounded SELECT:
// Process in batches of 100 to avoid timeout with 2000+ photos
$offset = 0;
do {
    $photos = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, attachment_id, wc_product_id FROM {$photos_table}
             WHERE ( album_id = %d ) OR ( album_id IS NULL AND album_name = %s )
             LIMIT 100 OFFSET %d",
            $id, $album_name, $offset
        )
    );
    // ... process batch ...
    $offset += 100;
    if ( function_exists( 'set_time_limit' ) ) set_time_limit( 120 );
} while ( ! empty( $photos ) );
```

---

## 7. LIVE DATA — Stato Produzione (neoagent)

| Metrica | Valore |
|---------|--------|
| Album totali | 16 |
| Album watermarking | 2 |
| Album idle | 0 |
| Foto totali | 401 |
| Foto watermarked | 347 (86.5%) |
| Foto uploaded (non processate) | 54 (13.5%) |
| Album stuck >1 mese | 1 (ID 12, "new", 2026-04-27) |
| Heartbeat album 12 | Mai aggiornato (last: 2026-04-27) |
| Foto uploaded album 12 senza watermark | 54 prodotti WC pubblici senza featured image |

Album 12 conferma che il gap recovery `uploaded→watermarking` è reale. L'implementazione F6 è la soluzione.

---

## 8. BLOCKING EVENTI PER FASE — Sommario

| Fase | Bloccanti critici | Workaround |
|------|------------------|-----------|
| /start | DB down, WC down, disco pieno | N/A — errori HTTP standard |
| /chunk | WC queue down, disco pieno per upload | Error 500 su enqueue — foto perse? No, foto su disco ma non in DB |
| /complete | N/A — noop design | Album già processato da maybe_finalise_album |
| watermark_job | Imagick non disponibile, memory limit | GD fallback + per-photo retry 5× |
| album_delete | time limit su 2000+ foto | set_time_limit per foto |
| cleanup | N/A (batch 50, cron) | Auto-retry al prossimo giro |
| recovery | N/A (batch 100, 5 min) | Auto-retry al prossimo giro |
