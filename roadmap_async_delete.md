# Roadmap — Async Album Delete (FASE 11, non implementata)

Non un bug fix. `DELETE /albums/{id}` è sincrono; su album da 2000+ foto
`set_time_limit(120)` per iterazione (già applicato, v2.1.1) copre il rischio
di timeout PHP — l'operazione **funziona**, solo tiene bloccato un worker
PHP-FPM per l'intera durata (impatto su hosting condiviso a bassa
concorrenza).

Costruire solo se questo impatto diventa un problema misurato in produzione.

## Perché è un cambio architetturale, non un fix

Richiede toccare FSM, REST, cron, frontend — stesso ordine di grandezza di
FASE 3 (watermark async):

1. **FSM** (`class-state-machine.php`) — `ALBUM_DELETING` oggi è terminale
   (`array()`, nessuna transizione d'uscita). Serve `deleting → idle`
   (rollback su fallimento) o solo la riga sparisce a fine job (nessun
   `idle` di ritorno, l'album non esiste più). Probabilmente basta:
   nessuna transizione d'uscita resta corretta se il job cancella la riga
   `wp_Photolab_albums` a fine batch invece di fare CAS a un altro stato.

2. **Batch job AS** — nuovo hook `photolab_delete_batch` (gruppo
   `photolab_album_{id}`, stesso pattern di `photolab_watermark_batch`).
   Ogni batch: `LIMIT 50` foto, `wp_delete_attachment` + `wp_delete_post`,
   poi ri-schedula se restano righe. A batch vuoto: elimina term, directory
   fisiche, riga album.

3. **REST `/upload/status`-style polling** — riusa `Photo_Controller`
   pattern (`GET /photos/watermark-status`) o estende
   `GET /albums/{id}` con conteggio `remaining`. Frontend polling 2s,
   stesso timeout 10 min già usato per watermark.

4. **Endpoint DELETE diventa "avvia il job"** — CAS `idle/aborted →
   deleting`, enqueue primo batch, torna 202 Accepted invece di 200 con
   risultato finale. Rottura di contratto per qualunque client che si
   aspetta risposta sincrona (frontend attuale incluso — va aggiornato).

5. **UI** — riga album in stato `deleting` deve mostrare progresso
   ("Deleting… 340/2000"), non solo badge statico. Serve lo stesso
   meccanismo di polling già costruito per watermark, duplicato per delete.

## Perché aspettare

- `set_time_limit` già elimina il crash reale (timeout → album stuck).
  Il costo residuo è "un worker occupato per N secondi", non un bug.
- Nessun utente ha ancora segnalato lentezza percepita su delete.
- Stesso costo di sviluppo di FASE 3, per un guadagno UX marginale finché
  il volume reale non lo giustifica.

## Trigger per costruirlo

Uno di questi, non tutti:
- Hosting con pochi worker PHP-FPM (es. 2-4) e delete concorrenti che
  saturano la coda per gli altri utenti del sito.
- Album regolarmente >5000 foto (oltre la soglia dove anche 120s×N
  iterazioni rischia di non bastare).
- Richiesta esplicita utente di progress bar su delete.

Se nessuno di questi si verifica, non costruirlo.
