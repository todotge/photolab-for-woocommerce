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
| F4 | Stringhe WP.org (inglese) | 🟢 | Tradurre stringhe italiane residue in inglese | ⬜ |
| F5 | wp_hash() per download IDs | 🟢 | Sostituire md5() con wp_hash() | ⬜ |
