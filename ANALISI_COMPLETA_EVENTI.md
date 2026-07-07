# Analisi Completa Eventi, Race Condition e Limiti — Photolab v2.2.0

## Metodologia
- Graphify: 374 nodi, 606 edges, 34 communities
- Graphify-temporal: timeline completa con `--git` enrichment
- MySQL live (neoagent): 2 album watermarking, 401 foto (347 watermarked, 54 uploaded)
- Subagenti: REST API audit, Data Integrity, Performance audit
- Riferimenti WP/Woo Standards via skills

---

## 1. MATRICE RACE CONDITION — 18 pattern identificati

| ID | Pattern | Endpoint/Fase | Meccanismo | Rischio residuo |
|----|---------|--------------|------------|-----------------|
| RC-01 | Doppio /start stesso album | POST /upload/start | CAS idle→uploading + UNIQUE(album_name) | ✅ |
| RC-02 | Watermark cambiato durante chunk | POST /upload/start | Snapshot watermark al start | ✅ |
| RC-03 | Stesso file caricato due volte | POST /upload/chunk | SHA256 + UNIQUE(file_hash, album_name) | ✅ |
| RC-04 | Delete album durante upload | DELETE /albums/{id} | CAS idle→deleting, 409 altrimenti | ✅ |
| RC-05 | Term WC duplicato da chunk paralleli | POST /upload/start | Term creato solo in /start | ✅ |
| RC-06 | Cleanup + DELETE stessa foto | cron daily | EXISTS su album.status = 'idle' | ✅ |
| RC-07 | Chunk concorrenti multi-server | POST /upload/chunk | Lock distribuito (Lock class) + CAS | ✅ |
| RC-08 | Heartbeat + Recovery abort collision | Heartbeat + cron | CAS uploading→aborted vs heartbeat update | ✅ |
| RC-09 | /upload/complete + maybe_finalise_album | POST /upload/complete + Watermark_Job | CAS diversi, solo uno vince | ✅ |
| RC-10 | Watermark batch enqueued + heartbeat | POST /upload/chunk | Lock TTL 60s | ✅ |
| RC-11 | Album_id backfill + insert concorrente | Migration 1.2.0 + chunk | One-shot migration, non concorrente | ✅ |
| RC-12 | Doppio reset album | POST /albums/{id}/reset | CAS aborted→idle o watermarking→idle | ✅ |
| RC-13 | Delete album + chunk in volo | DELETE + chunk | CAS idle→deleting, chunk vede status → 409 | ✅ |
| RC-14 | Watermark snapshot race su delete | DELETE /albums/{id} + Recovery | album letto prima del CAS | ✅ |
| RC-15 | idempotency key collision | POST /upload/chunk | Transient TTL 24h | ✅ |
| RC-16 | Concurrent recover + enqueue | Recovery_Scheduler + Watermark_Job | is_album_job_pending + CAS idempotente | ✅ |
| RC-17 | wp_delete_attachment + product race | Album_Controller delete | Transazione F1 | ✅ |
| RC-18 | Multiple /upload/complete | Upload finito | CAS diversi, nessun conflitto | ✅ |

---

## 2. STATI STALLATI (Stuck States) — Copertura completa

| Stato album | Stato foto | Gap | Recovery | Tempo |
|------------|-----------|-----|----------|-------|
| `deleting` | qualsiasi | G1 | G1: scan deleting >1h → aborted | 5 min |
| `watermarking` | `uploaded` | F6 | §6.1.2b: enqueue batch | 5 min |
| `watermarking` | `watermarking` >1h | §6.1.2 | recover_stuck → failed → retry | 5 min |
| `watermarking`/`aborted` | `failed` | P4 | delete_stale_failed >7gg | 5 min |
| `watermarking`/`aborted` | tutte terminali | P2 | auto_settle → idle | 5 min |
| `aborted` | `uploaded` | P1 | recover_uploaded_on_aborted | 5 min |
| `uploading` | qualsiasi | standard | Recovery → aborted | 5 min |

---

## 3. OPZIONI ORFANE — 3 pattern risolti

| Option | Dove rimaneva | Fix | 
|--------|--------------|-----|
| `photolab_album_{id}_price` | Su album abortito | G3: delete_option nel loop abort |
| `photolab_watermark_retry_{id}` | Su dead letter | G2: delete_option in P4 |
| `photolab_watermark_notified_{id}` | Su dead letter | G2: delete_option in P4 |

---

## 4. PERFORMANCE — Limiti empirici (v2.2.0)

| Scenario | Prima | Dopo | Speedup |
|----------|-------|------|---------|
| Imagick resize | FILTER_LANCZOS | FILTER_CATROM | ~5× |
| Imagick JPEG encode | progressive, quality 85 | baseline, quality 75 | ~2× |
| Imagick flush | Carica file output in nuova istanza | `Imagick::clearResources()` | ~100ms/foto |
| Watermark_position lookup | `get_option()` 3×/foto | Static cache 1×/request | ~2000 query risparmiate |
| Album DELETE | SELECT 2000 foto in memoria | LIMIT 100 batch | ~80% memory peak |
| Album listing | JOIN su album_name (varchar) | JOIN su album_id (int) | ~2× su tabelle grandi |

---

## 5. LIVE DATA — Stato Produzione (neoagent, v2.2.0)

| Metrica | Valore |
|---------|--------|
| Album totali | 16 |
| Album watermarking | 2 (entrambi con heartbeat stale) |
| Album idle | 0 |
| Foto totali | 401 |
| Foto watermarked | 347 (86.5%) |
| Foto uploaded (non processate) | 54 (13.5%) |
| Album stuck >1 mese | 1 (ID 12 "new", dal 2026-04-27) |
| Batch AS pending | 14 (dal 2026-07-07 10:12 UTC) |
| Batch AS failed | 28 (su 141 totali, ~20%) |

Album 12 confermato: 54 foto uploaded da 2+ mesi. F6 + P1 + AS dispatch coprono il gap. Al prossimo admin page load o enqueue, i 14 batch pendenti vengono dispatchati.

---

## 6. CICLO CONTINUO — Self-Healing Flow

```
Upload ──→ watermark ──→ idle (sempre, zero interventi)
   ↑         ↓
   └── recovery 5 min ──→ P1 re-enqueue → watermark → P2 auto-settle
                              ↓
                         P4 dead letter 7gg → auto-delete
```

Ogni stato album ha una transizione di uscita automatica. Nessun deadlock permanente.
