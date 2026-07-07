# FASI — Photolab Corrections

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
| F6 | Recovery foto `uploaded` su album `watermarking` | 🟡 | Foto in `uploaded` mai recuperate da nessun cron | ✅ |
| S1 | Orphan WC product cleanup | 🔴 | wp_delete_post su fallimento INSERT photo | ✅ |
| S2 | Validare term_id da client | 🟠 | Confronto con album.term_id salvato | ✅ |
| S3 | Save/restore WC hook filters | 🟠 | $wp_filter salvataggio/ripristino | ✅ |
| S4 | Cache watermark_position | 🟠 | Static cache in Watermark_Processor | ✅ |
| S5 | Composite indexes DB | 🟠 | album_id+photo_status e published+expiration | ✅ |
| S6 | Chunked album DELETE | 🟠 | LIMIT 100 + OFFSET + do/while | ✅ |
| F4 | Stringhe WP.org (inglese) | 🟢 | Tradurre stringhe italiane residue in inglese | ✅ |
| F5 | wp_hash() per download IDs | 🟢 | Sostituire md5() con wp_hash() | ✅ |
