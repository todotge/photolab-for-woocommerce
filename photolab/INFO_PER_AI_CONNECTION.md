# INFO_PER_AI_CONNECTION.md — Photolab v2.2.0

Piattaforma estensibile per AI, face recognition, webhook, agentic work, multidominio.

## Indice
1. [Face Recognition Pipeline](#1-face-recognition-pipeline)
2. [Webhook Callbacks](#2-webhook-callbacks)
3. [Multidominio](#3-multidominio)
4. [Agentic Work](#4-agentic-work)
5. [Riepilogo Hook Esterni](#5-riepilogo-hook-esterni)
6. [Roadmap Suggerita](#6-roadmap-suggerita)

---

## 1. Face Recognition Pipeline

### Obiettivo
All'upload di ogni foto, inviare l'immagine a un AI service per estrarre volti, oggetti, embedding. I risultati associabili alla foto per ricerche, tag automatici, categorizzazione.

### Punto di innesto
`includes/rest/class-upload-controller.php:process_single_file()` — dopo `$photo_id = (int) $wpdb->insert_id` (line 1417), prima del `return $photo_id`:

```php
do_action( 'photolab_after_photo_upload', (int) $photo_id, $file['tmp_name'], $original_url );
```

### Hook proposti

| Hook | Args | Timing |
|------|------|--------|
| `photolab_after_photo_upload` | `$photo_id, $tmp_path, $original_url` | Dopo INSERT, prima del return |
| `photolab_face_data_processed` | `$photo_id, $face_data` | Dopo risposta AI service |

### Storage raccomandato

**Migration 1.5.0** — tabella `wp_Photolab_photo_meta` (pattern WordPress standard):

```sql
CREATE TABLE {$wpdb->prefix}Photolab_photo_meta (
    meta_id bigint(20) NOT NULL AUTO_INCREMENT,
    photo_id mediumint(9) NOT NULL,
    meta_key varchar(255) NOT NULL,
    meta_value longtext NOT NULL,
    PRIMARY KEY (meta_id),
    KEY photo_id (photo_id),
    KEY meta_key (meta_key)
);
```

Alternativa per MySQL 8.0+: colonna JSON `meta` direttamente su `wp_Photolab_photos`.

### AI service abstraction

```php
$service = apply_filters( 'photolab_face_recognition_service', 'none' );
// 'none' = disabilitato (default, 0 dipendenze)
// 'aws_rekognition'  → AWS SDK PHP o REST diretto
// 'google_vision'    → Google Cloud Vision o REST diretto
// 'custom'           → richiede filter 'photolab_custom_face_recognition'
```

### Flusso
```
1. process_single_file() → INSERT photo row
2. do_action('photolab_after_photo_upload')
3. Extension hook → schedule_single AS job 'photolab_face_recognition'
4. AS job: invia foto a AI service → parse response
5. INSERT/UPDATE wp_Photolab_photo_meta con risultati
6. do_action('photolab_face_data_processed')
```

### Dipendenze
- Core plugin: **zero** (filter `'none'` è default)
- AWS Rekognition: `composer require aws/aws-sdk-php` o direct REST
- Google Vision: `composer require google/cloud-vision` o direct REST

---

## 2. Webhook Callbacks

### Obiettivo
Notificare sistemi esterni (Zapier, n8n, Make, webhook custom) quando eventi significativi accadono.

### Eventi con hook

| Evento | Hook | Args | Dove aggiungere |
|--------|------|------|-----------------|
| Foto caricata | `photolab_after_photo_upload` | `$photo_id, $tmp_path, $original_url` | process_single_file() |
| Foto watermarked | `photolab_photo_watermarked` | `$photo_id, $product_id, $attachment_id` | Watermark_Job dopo CAS→watermarked |
| Album completato | `photolab_album_settled` | `$album_id` | auto_settle_albums() + maybe_finalise_album() |
| Album abortito | `photolab_album_aborted` | `$album_id` | scan_and_recover() dopo CAS→aborted |
| Watermark fallito | `photolab_watermark_failed` | `$photo_id, $retry_count` | Watermark_Job dopo esaurimento retry |

### Webhook dispatcher (plugin extension, non core)

```php
// Registrato su ogni hook Photolab:
add_action( 'photolab_photo_watermarked', 'pl_webhook_dispatch', 10, 1 );
function pl_webhook_dispatch( $photo_id ) {
    $webhooks = get_option( 'photolab_webhooks', array() );
    foreach ( $webhooks as $hook ) {
        if ( ! in_array( 'photo_watermarked', $hook['events'], true ) ) {
            continue;
        }
        WC()->queue()->schedule_single( time(), 'photolab_webhook_job', array(
            'url'     => $hook['url'],
            'secret'  => $hook['secret'] ?? '',
            'event'   => 'photo_watermarked',
            'payload' => array( 'photo_id' => $photo_id, 'time' => gmdate( 'c' ) ),
        ));
    }
}
```

### Webhook job handler

```php
add_action( 'photolab_webhook_job', 'pl_webhook_send', 10, 1 );
function pl_webhook_send( $args ) {
    $response = wp_remote_post( $args['url'], array(
        'headers' => array(
            'Content-Type'  => 'application/json',
            'X-Webhook-Id'  => wp_generate_uuid4(),
            'X-Signature'   => hash_hmac( 'sha256', wp_json_encode( $args['payload'] ), $args['secret'] ),
        ),
        'body'    => wp_json_encode( $args['payload'] ),
        'timeout' => 5,
        'blocking' => false,
    ) );
    if ( is_wp_error( $response ) ) {
        // Log + AS retry automatico (re-schedule con backoff)
    }
}
```

### Registrazione webhook
REST endpoint (plugin extension):
- `POST /photolab/v1/webhooks` — registra URL + eventi + secret
- `DELETE /photolab/v1/webhooks/{id}` — rimuove webhook
- `GET /photolab/v1/webhooks` — lista webhook

Storage: `update_option('photolab_webhooks', $webhooks)`.

---

## 3. Multidominio

### Stato attuale
- Plugin extension `multidomain/` già esiste come progetto separato
- Core plugin usa `$wpdb->prefix` per tutte le tabelle → compatibile con multisite WP nativamente
- Ownership per `user_id` su tutti gli endpoint (già implementata)

### Architettura

| Scenario | Separazione dati | Azione necessaria |
|----------|-----------------|-------------------|
| WordPress Multisite | Automatica (`$wpdb->prefix` per site) | Nessuna. Core già compatibile. |
| Installazioni WP separate, DB condiviso | Manuale | Aggiungere `site_id` a tabelle Photolab. Migration 1.6.0. |
| Uploads condivisi tra domini | `wp_upload_dir()` filter | Già usato dal plugin per i chunk. Sovrascrivibile via `upload_dir` filter. |

### Cross-dominio REST
- Le chiamate REST API funzionano su qualsiasi dominio che monta la stessa installazione WP
- La multidomain extension instrada le richieste o sovrascrive permessi → nessuna modifica al core

### Raccomandazione
Il core non deve cambiare. L'estensione `multidomain/` gestisce:
- Mapping dominio → album
- Filtro `photolab_chunk_size` per limite per-dominio
- Eventuali override di `wp_upload_dir()` per uploads separati

---

## 4. Agentic Work

### Obiettivo
Agenti AI esterni (Claude Code, n8n, Make, script custom) possono interagire con Photolab programmaticamente in un ciclo autonomo.

### Già pronto nel core

| Capacità | Meccanismo |
|----------|-----------|
| REST API completa | Tutti gli endpoint sotto `/photolab/v1/` |
| Autenticazione | WP REST API (Application Passwords, nonce, cookie) |
| Idempotency | `Idempotency-Key` header su `/upload/chunk` → retry sicuri |
| Stato queryabile | `GET /upload/status`, `GET /photos/watermark-status` |
| Azioni asincrone | `POST /albums/{id}/reset`, `DELETE /albums/{id}` |
| Rate limiting | Max 3 upload concorrenti per user (HTTP 429) |
| Eventuale consistenza | Self-healing: ogni stato ha recovery automatica entro 5 min |

### Da aggiungere per agentic flow completo

| Cosa | Dove | Effort |
|------|------|--------|
| **Webhook output** | Plugin extension (AS job dispatcher) | 1 classe |
| **API key authentication** | Filter su `permission_callback` dei controller REST | 1 filter |
| **Progress callback URL** | Parametro `callback_url` su `/upload/start` → POST a URL su eventi | 1 param + 3 do_action |
| **Bulk operations** | `POST /photos/bulk` per azioni su gruppi di foto | 1 endpoint |

### API key authentication (suggerimento)

```php
// In photolab.php o extension:
add_filter( 'photolab_rest_permission_check', function( $allowed ) {
    $api_key = isset( $_SERVER['HTTP_X_API_KEY'] ) ? sanitize_text_field( $_SERVER['HTTP_X_API_KEY'] ) : '';
    if ( '' !== $api_key && get_option( 'photolab_api_key' ) === $api_key ) {
        return true;
    }
    return $allowed;
});
```

Nei `permission_callback` dei controller:
```php
$allowed = current_user_can( 'manage_options' );
return apply_filters( 'photolab_rest_permission_check', $allowed );
```

### Esempio flusso agentico completo

```yaml
# Workflow Claude Code / n8n / Make:
1. POST /photolab/v1/upload/start
   Body: { album_name: "Evento X", price: 9.99, callback_url: "https://agent.example.com/hook" }
   → Response: { job_id: 42, term_id: 137 }

2. POST /photolab/v1/upload/chunk (×N, in parallelo o sequenziale)
   Body: multipart (job_id, term_id, files[])
   Header: Idempotency-Key: uuid-per-chunk
   → Response: { processed: 5, total: 5, errors: [] }

3. (Opzionale) GET /photolab/v1/upload/status?job_id=42
   → Response: { status: "watermarking", processed: 42 }

4. Webhook (automatico) → POST a callback_url
   Body: { event: "photo_watermarked", photo_id: 101, product_id: 500 }

5. POST /photolab/v1/upload/complete
   Body: { job_id: 42 }
   → Response: { success: true, status: "completed" }

6. Webhook (automatico) → POST a callback_url
   Body: { event: "album_settled", album_id: 42, photo_count: 50 }
```

---

## 5. Riepilogo Hook Esterni

| Hook | Args | Scopo |
|------|------|-------|
| `photolab_after_photo_upload` | `$photo_id, $tmp_path, $original_url` | Face recognition, webhook |
| `photolab_photo_watermarked` | `$photo_id, $product_id, $attachment_id` | Webhook |
| `photolab_album_settled` | `$album_id` | Webhook |
| `photolab_album_aborted` | `$album_id` | Webhook |
| `photolab_watermark_failed` | `$photo_id, $attempts` | Webhook, alerting |
| `photolab_face_recognition_service` | `$service` | AI backend selection |
| `photolab_custom_face_recognition` | `$photo_id, $tmp_path` | Custom AI integration |
| `photolab_rest_permission_check` | `$allowed` | API key / agent auth |

---

## 6. Roadmap Suggerita

| Fase | Cosa | Dipende da | File | Righe |
|------|------|-----------|------|-------|
| 1 | Aggiungere `photolab_after_photo_upload` hook | — | `class-upload-controller.php` | +1 |
| 2 | Aggiungere `photolab_photo_watermarked` hook | — | `class-watermark-job.php` | +1 |
| 3 | Aggiungere `photolab_album_settled` hook | — | `class-cleanup-scheduler.php` | +1 |
| 4 | Aggiungere `photolab_album_aborted` hook | — | `class-recovery-scheduler.php` | +1 |
| 5 | Aggiungere `photolab_watermark_failed` hook | — | `class-watermark-job.php` | +1 |
| 6 | Migration 1.5.0: tabella `wp_Photolab_photo_meta` | — | `class-database.php` | 1 migrazione |
| 7 | Filter `photolab_rest_permission_check` | Fase 1-5 | `class-*-controller.php` | 1 filter per controller |
| 8 | Webhook dispatcher (plugin extension) | Fase 1-5 | Nuovo file | 1 classe |
| 9 | Face recognition AS job (plugin extension) | Fase 6 | Nuovo file | 1 classe |
| 10 | `callback_url` parametro su `/upload/start` | Fase 1-5 | `class-upload-controller.php` | 3 righe |

**Totale effort core:** ~10 righe di hook + 1 migration.  
**Plugin extension:** 1 classe webhook + 1 classe face recognition (entrambi opzionali, zero dipendenze core).
