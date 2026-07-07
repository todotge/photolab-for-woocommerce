# FASI — Photolab Corrections v2.2.0

| # | Fase | Priorità | Cosa | Stato |
|---|------|----------|------|-------|
| F1 | Transazione DELETE album | 🔴 | Wrappare DELETE photos + albums in transazione | ✅ |
|   | Subordinate secondarie | | | |
|   | ↳ F1a | 🟡 | Cleanup_Scheduler::maybe_delete_album — stesso pattern senza transazione | ✳️ |
| F2 | JOIN su album_id in GET /albums | 🟡 | Usare FK album_id invece di album_name | ✅ |
| F3 | Heartbeat in watermarking | 🟡 | Aggiornare last_heartbeat anche quando album è watermarking | ✅ |
|   | Subordinate scoperte/fixate | | | |
|   | ↳ F3a | 🟢 | Heartbeat_Controller same fix — rimosso status filter | ✅ |
|   | ↳ F3b | 🟢 | Recovery_Scheduler INTERVAL 900→300 (5 min) | ✅ |
|   | ↳ F3c | 🟢 | Daily cleanup: rimosse §6.1.2 + §6.1.3 (duplicati) | ✅ |
| F6 | Recovery foto `uploaded` su album `watermarking` | 🟡 | §6.1.2b — foto in `uploaded` mai recuperate | ✅ |
| S1 | Orphan WC product cleanup | 🔴 | wp_delete_post su fallimento INSERT photo | ✅ |
| S2 | Validare term_id da client | 🟠 | Confronto con album.term_id salvato | ✅ |
| S3 | Save/restore WC hook filters | 🟠 | $wp_filter salvataggio/ripristino nel chunk loop | ✅ |
| S4 | Cache watermark_position | 🟠 | Static cache in Watermark_Processor elimina N+1 | ✅ |
| S5 | Composite indexes DB | 🟠 | Migration 1.4.0: (album_id,photo_status)+(published,expiration) | ✅ |
| S6 | Chunked album DELETE | 🟠 | LIMIT 100 + OFFSET + do/while | ✅ |
| F4 | Stringhe WP.org (inglese) | 🟢 | 27 stringhe italiane tradotte in 8 file | ✅ |
| F5 | wp_hash() per download IDs | 🟢 | md5() → 'pl_' . wp_hash() | ✅ |
| P1 | Recovery uploaded su aborted | 🟢 | recover_uploaded_on_aborted() — enqueue watermark per foto uploaded su album abortiti | ✅ |
| P2 | Auto-settle album | 🟢 | auto_settle_albums() → watermarked/aborted→idle se foto complete | ✅ |
| P3 | Immagini PNG preservate | 🟢 | getImageFormat() preserva formato originale (PNG lossless, JPEG compresso) | ✅ |
| P4 | Dead letter failed >7gg | 🟢 | delete_stale_failed_photos() + delete_option counters | ✅ |
| G1 | Stuck in deleting | 🔴 | G1: scan `deleting` >1h → CAS deleting→aborted | ✅ |
| G2 | Orphan option counters | 🟢 | delete_option retry/notified counters in dead letter | ✅ |
| G3 | Orphan price option su abort | 🟢 | delete_option photolab_album_{id}_price su abort | ✅ |
| AS | AS dispatch immediato | 🟢 | maybe_dispatch_async_request() su admin page + dopo enqueue batch | ✅ |
| IM | Performance Imagick | 🟠 | CATROM filter, INTERLACE_NO, qualità 75, preserva formato | ✅ |
