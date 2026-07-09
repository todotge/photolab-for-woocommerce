# Over-engineering Review — Photolab v2.2.4

> ~930 linee rimovibili. Ogni fix ha modalità: `delete`, `shrink`, `extract`.

Over-engineering Review — Photolab Plugin
DELETE — dead code / speculative features
L1: class-lock.php intero file — delete file. Distributed lock per multi-server WordPress. La transient fallback ammette di avere race condition; il filtro di disabilitazione lo rende opzionale. L'unica garanzia atomica reale è il FSM CAS. Non esiste multi-server WP con Photolab. ~248 linee rimosse.

L2: Watermark_Processor::apply() CLI fallback (L118-131, L283-409) — delete. Terzo engine (convert CLI) per host che hanno il binary ma non l'estensione PHP. Scenario inesistente su WP managed hosting. exec() + shell_exec() sono funzioni sconsigliate. ~130 linee rimosse.

L3: Admin::user_can_upload() (L146-167) — delete. Duplica il rate-limit già in Upload_Controller::start(). Il JS riceve maxConcurrentUploads: 3 e fa già il check. 22 linee rimosse.

L4: Upload_Controller Idempotency-Key system (L836-902) — delete (~70 linee + transient storage + cleanup). Il FSM CAS impedisce già il doppio-processing. Retry lato client con stesso chunk viene gestito dalla guardia SHA256 + CAS. L'unico scenario non coperto (HTTP response persa dopo INSERT riuscito) è un edge case che non giustifica 4 helper + transient lifetime.

L5: photolab_log_security_audit() (L189-240) — delete. Duplica Activator::check_requirements(). Corsa una volta per versione su plugins_loaded quando i requisiti sono già stati verificati in register_activation_hook. 50 linee rimosse.

YAGNI — speculative abstractions
L6: Cleanup_Scheduler::scan_orphans() (L1275-1393) — guard-only, mai cancella. ~120 linee di codice di debugging in produzione. Spostare dietro WP_DEBUG.

L7: Cleanup_Scheduler::cleanup_idempotency_transients() (L1196-1253) — transients scaduti già puliti da WP su accesso. ~60 linee per un non-problema.

SHRINK — stessa logica, meno linee
L8: State_Machine::transition_album() + transition_photo() (L116-334) — ~80% identici. Un singolo metodo generico transition(string $table, int $id, ...) taglia ~150 linee.

L9: admin_permissions_check() in 6 controller — stesse 8 linee. Un trait Admin_Permission_Check o base class. Taglia ~40 linee.

L10: cleanup_snapshot_file() duplicato — Upload_Controller::cleanup_snapshot_file() (L1133-1163) e Watermark_Job::cleanup_snapshot_file() (L473-496). Stessa identica logica. Metodo statico su Watermark_Processor o utility. Taglia ~30 linee.

L11: Logger::sanitize_context() nested loop (L382-407) — O(n*m) su ogni log call. Regex single pass preg_match($pattern, $key) taglia 10 linee + migliora performance.

L12: Cleanup_Scheduler::run_daily_cleanup_inner() four catch paths — consolidated the first two (find_stuck_watermark_jobs + cleanup_idempotency_transients) into a foreach loop. Taglia ~15 linee.

NATIVE — funzioni standard ignorate
L13: class-activator.php L275, L320 — elseif ( true ) pattern. else basta. 2 minori.

L14: Watermark_Processor::cli_convert_available() — usa exec()/shell_exec(). WP sconsiglia entrambi. Se Imagick fallisce, GD è l'unico fallback WP-standard.

DUPLICATE — copia-incolla
L15: notify_admin() / notify_admin_failure() — Cleanup_Scheduler::notify_admin() (L1413-1432) e Watermark_Job::notify_admin_failure() (L555-567). Wrapper wp_mail() identico concettualmente.

Net linee removibili
Categoria	Linee	Note
class-lock.php	−248	YAGNI
CLI fallback	−130	Terzo engine speculativo
Idempotency system	−70	4 helper per edge case
transizioni duplicati	−150	Un metodo generico
permissions_check	−40	1 trait
cleanup_snapshot_file	−30	Duplicato
notify_admin	−20	Wrapper wp_mail duplicato
user_can_upload	−22	JS-side cosmetico
log_security_audit	−50	Duplica activation check
scan_orphans	−120	Debug tool
idempotency transients	−60	Non-problema
daily cleanup shrink	−15	Foreach consolidation
Log sanitize nested	−10	Regex single pass
activator elseif	−2	else basta
Totale	−967	
WooCommerce/WP Standards
Hook woocommerce_product_file_download_path usato correttamente in Download_Guard. OK
WC_Product_Simple() creato con setter chain. OK
remove_all_filters('woocommerce_after_product_object_save') ha save/restore. OK (già notato)
wc_get_logger() usato correttamente. OK
REST routes registrate con namespace photolab/v1. register_rest_route() usato. OK
$wpdb->prepare() on tutte le query. OK
current_user_can('manage_options') su tutti gli endpoint. OK
wp_verify_nonce con wp_rest nonce. OK
sanitize_text_field, esc_html, esc_url, absint etc. OK
Namespace Photolab\ corretto. OK
PHP 8.1 type hints su tutti i metodi. OK
set_time_limit(120) wrappato in function_exists(). OK

---

## Cluster 1: Speculative infrastructure (DELETE)

Tre feature costruite per scenari multi-server / edge che non esistono.

| # | File | Cosa | Linee | Impatto | Fix |
|---|------|------|-------|---------|-----|
| 1 | `class-lock.php` | Distributed lock con fallback transient e filter per disabilitarlo. L'unica garanzia reale è il FSM CAS. | −248 | Medio: 248 linee mai usate + transient writes su ogni chunk. | `delete` — intero file. Rimuovi from `photolab.php` e da `Upload_Controller::chunk()`. |
| 2 | `class-watermark-processor.php` L118-131, L283-409 | ImageMagick CLI fallback — terzo engine (exec/convert). Richiede binary CLI + proc_open. | −130 | Basso: codice mai eseguito su hosting WP standard. Usa `exec()`/`shell_exec()`. | `delete` — rimuovi tutto. GD fallback resta. |
| 3 | `class-upload-controller.php` L836-902 | Idempotency-Key system — 4 helper + transient storage + cleanup. FSM CAS già copre il retry. | −70 | Basso: i transient _timeout restano in wp_options. | `delete` — rimuovi `sanitise_idempotency_key`, `get_idempotent_response`, `store_idempotent_response`, `truncate_key_for_log`. Rimuovi check in `chunk()` e `chunk_locked()`. |

**Relazione**: 1 + 2 + 3 nascono dallo stesso errore — aggiungere layer invece di fidarsi del FSM CAS. 1 e 3 sono guard additive safety, 2 è un fallback speculativo. Tutti e tre hanno un filter/dismission path che conferma servono a zero utenti.

**Dopo fix**: `photolab.php` perde 1 require, `Watermark_Processor::apply()` perde 130 linee, `Upload_Controller::chunk()` perde idempotency routing.

---

## Cluster 2: Duplicated code (SHRINK / EXTRACT)

Stessa logica copiata in 2+ file.

| # | Cosa | Linee | Impatto | Fix |
|---|------|-------|---------|-----|
| 4 | `transition_album()` + `transition_photo()` in `State_Machine` — ~80% identici. SQL building, validation, error handling duplicati. | −150 | Medio: ogni modifica allo schema richiede due cambi. Bug risk su asymmetric fixes. | `shrink` — metodo privato `transition(string $table, int $id, string $from, string $to, array $extra, array $allowed, string $status_col = 'status'): bool`. I due public methods diventano one-liner. |
| 5 | `admin_permissions_check()` in 6 REST controllers. Stessa implementazione. | −40 | Basso: boilerplate. | `extract` — trait `Admin_Permission_Check` con `public function admin_permissions_check(): bool|\WP_Error`. `use` in ogni controller. |
| 6 | `cleanup_snapshot_file()` in `Upload_Controller` L1133 e `Watermark_Job` L473. Stessa logica. | −30 | Medio: mantenere due copie è fragile. | `extract` — metodo statico su `Watermark_Processor::cleanup_snapshot(string $path): void`. Chiamato da entrambi. |
| 7 | `notify_admin()` in `Cleanup_Scheduler` L1413 vs `Watermark_Job::notify_admin_failure()` L555. Wrapper wp_mail duplicato. | −20 | Basso. | `extract` — unico metodo statico `Admin_Notices::mail(string $subject, string $body): void`. |

**Relazione**: 4+5+6+7 sono copia-incolla. 6 e 7 sono particolarmente pericolosi perché differenze silenziose tra i due (tipo percorso snapshot diverso) non sarebbero mai scoperte. 4 è il più impattante perché tocca logica di stato critica.

**Dopo fix**: `State_Machine` perde ~150 linee, ogni controller perde 8 linee, due classi perdono snapshot duplication.

---

## Cluster 3: YAGNI production features

Feature che in sviluppo avevano senso ma in produzione non servono.

| # | Cosa | Linee | Impatto | Fix |
|---|------|-------|---------|-----|
| 8 | `photolab_log_security_audit()` in `photolab.php` L189-240 — logga 6 check una volta per versione. Duplica `Activator::check_requirements()`. | −50 | Basso: 6 query/read su ogni update. | `delete` — funzione e relativa transient guard in `plugins_loaded`. |
| 9 | `Admin::user_can_upload()` in `class-admin.php` L146-167 — duplica rate-limit check server-side già in `Upload_Controller::start()`. | −22 | Basso: 1 query COUNT per pagina admin. | `delete` — metodo e relativo `userCanUpload` in `wp_localize_script`. JS deve sempre permettere upload, server rifiuta con 429. |
| 10 | `Cleanup_Scheduler::scan_orphans()` L1275-1393 — scan log-only, mai cancella. Strumento di debugging. | −120 | Basso: I/O disk + query su ogni run daily. | `delete` o guard dietro `WP_DEBUG`. |
| 11 | `Cleanup_Scheduler::cleanup_idempotency_transients()` L1196-1253 — pulisce transients scaduti che WP già elimina su accesso. | −60 | Basso: 1 query + N delete_opzioni su ogni run daily. Se togli idempotency (#3), questo è morto. | `delete` — dipende da #3. |

**Relazione**: 10 + 11 girano su ogni `photolab_daily_cleanup`. Se fai #3 (delete idempotency), #11 diventa morto automaticamente. 8 è activation logic in runtime.

**Dopo fix**: `run_daily_cleanup` perde 2 steps (10+11). `plugins_loaded` perde audit log. Admin JS perde un campo.

---

## Cluster 4: Sub-optimal patterns (SHRINK)

Piccole ottimizzazioni che sommate fanno differenza.

| # | Cosa | Linee | Impatto | Fix |
|---|------|-------|---------|-----|
| 12 | `Logger::sanitize_context()` nested loop O(n*m). | −10 | Minimo: su 1000 log call, 100k iterazioni. | `shrink` — regex `preg_match('/' . implode('|', $hints) . '/i', $key)`. Una passata. |
| 13 | `run_daily_cleanup()` 5 try/catch blocks identici. | −15 | Minimo. | `shrink` — array `[['find_stuck_watermark_jobs', 'stuck_jobs'], ...]` + foreach. |
| 14 | `class-activator.php` L275, L320 — `elseif ( true )`. | −2 | Minimo. | `shrink` — `else` basta. |

---

## Riepilogo

```
Cluster 1 (speculative) :  -448  delete
Cluster 2 (duplicated)  :  -240  shrink/extract
Cluster 3 (YAGNI)       :  -252  delete
Cluster 4 (sub-optimal) :   -27  shrink
                          ─────
TOTALE                   :  -967  linee
```

### Ordine di esecuzione

1. `class-lock.php` — più linee, zero impatto su flussi esistenti
2. CLI fallback in `Watermark_Processor` — toglie 130 linee, chi non ha GD ora sa che non funziona
3. Idempotency system + cleanup transients — legati, fatti insieme
4. `admin_permissions_check` trait — refactor meccanico, safe
5. `transition()` unification — testare con `composer run test` dopo
6. Snapshot + notify extraction — safe se static method chiamato con stessi args
7. YAGNI minori (audit, userCanUpload, scan_orphans)
8. Logger e run_daily_cleanup shrink


