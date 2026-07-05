# Photolab Multidomain — Ottimizzazioni Rimandate

Nessuna di queste va implementata nell'MVP (Fasi 1-3 di `PLAN.md`). Documentate qui per evitare di reintrodurle per speculazione — costruire solo se il trigger indicato si verifica davvero.

---

## 1. Esecuzione comando su più satelliti in parallelo/batch

**Cosa sarebbe**: selezionare N satelliti invece di 1, eseguire lo stesso comando (es. "carica questo album") su tutti contemporaneamente, con esito aggregato per satellite.

**Perché rimandato**: l'utente ha esplicitamente confermato "un satellite alla volta" per l'MVP. Aggiungerlo ora significherebbe gestire esecuzione concorrente (sequenziale con progress bar, o parallela con `curl_multi`), UI per selezione multipla, aggregazione errori per-satellite — complessità reale senza un caso d'uso confermato.

**Trigger per costruirlo**: l'utente chiede esplicitamente di gestire lo stesso comando su più siti in un'unica azione, con volume di satelliti (es. >5) che rende il "un satellite alla volta" scomodo nell'uso quotidiano.

---

## 2. Cache locale del catalogo album satellite

**Cosa sarebbe**: invece di `GET /command/albums` on-demand ogni volta che si seleziona un satellite, mantenere una cache locale (transient o tabella) del catalogo remoto, aggiornata periodicamente o via webhook.

**Perché rimandato**: introduce esattamente la complessità che l'esempio scartato (`photosync-multidomain`) aveva e che l'utente ha giudicato eccessiva — tabella cache, invalidazione, staleness. Il fetch on-demand è più semplice, sempre corretto (nessun rischio di mostrare dati stale), e il costo di un round-trip extra per selezione satellite è trascurabile nell'uso da pannello admin (non è un'operazione ad alta frequenza).

**Trigger per costruirlo**: il numero di satelliti/album cresce al punto che il fetch on-demand diventa percettibilmente lento (centinaia di album per satellite), o serve mostrare più satelliti contemporaneamente in una dashboard (non solo uno alla volta selezionato).

---

## 3. Retry automatico su errore di rete transiente

**Cosa sarebbe**: se una chiamata verso un satellite fallisce per timeout/errore di rete (non errore applicativo del satellite), ritentare automaticamente N volte con backoff prima di mostrare l'errore all'admin.

**Perché rimandato**: nessun requisito di affidabilità automatica è stato posto — i comandi sono azioni manuali innescate da un click admin; se falliscono per rete, l'admin può semplicemente ricliccare. Aggiungere retry automatico ora significherebbe gestire idempotenza (il plugin base già supporta `Idempotency-Key` su `/upload/chunk` — riusabile se serve, ma richiede che il master lo generi e lo passi), stato di retry in corso, UI per mostrarlo.

**Trigger per costruirlo**: comandi verso satelliti su reti/hosting notoriamente instabili, con fallimenti di rete frequenti segnalati dall'utente come fastidio reale (non ipotetico).

---

## 4. Streaming multipart per file grandi (upload)

**Cosa sarebbe**: invece di leggere l'intero file in memoria (`file_get_contents()`) prima di costruire il body multipart verso il satellite, usare uno stream (es. `CURLFile` con cURL nativo invece di `wp_remote_post()`) per non caricare in RAM l'intero file lato master durante il proxy.

**Perché rimandato**: per foto singole (tipicamente qualche MB, anche 30-40MB per scatti RAW/alta risoluzione), `file_get_contents()` è accettabile — è lo stesso ordine di grandezza già gestito lato satellite in `$_FILES` durante un upload normale da browser. Introdurre cURL nativo invece di `wp_remote_post()` rinuncia all'astrazione WP HTTP API (niente filtri, niente compatibilità con proxy HTTP configurati a livello WP) per un guadagno di memoria che serve solo con file eccezionalmente grandi.

**Trigger per costruirlo**: emergono OOM reali nei log del master durante upload multidominio, o il caso d'uso richiede trasferire file video/RAW molto grandi (centinaia di MB) invece di foto JPEG tipiche.

---

## 5. Heartbeat lato master durante upload lunghi

**Cosa sarebbe**: durante l'orchestrazione `/upload/start → chunk → complete` verso un satellite, il master invia anche `POST /upload/heartbeat` ogni 30s (come fa il JS del plugin base lato browser) per evitare che il recovery cron del satellite marchi l'album come `aborted` durante un trasferimento particolarmente lento.

**Perché rimandato**: il recovery cron del satellite (`Recovery_Scheduler`, 15 min di polling, soglie 5-10 min senza heartbeat) è pensato per upload interattivi da browser che possono restare aperti a lungo. Un comando multidominio orchestrato lato server (master→satellite via HTTP sincrono) tipicamente completa in secondi/pochi minuti — ben sotto le soglie di abort. Aggiungere heartbeat ora è complessità per uno scenario (trasferimento di migliaia di foto in un solo comando, che impiega minuti) non ancora richiesto.

**Trigger per costruirlo**: un comando upload verso satellite con centinaia/migliaia di foto in un solo batch, che supera concretamente i tempi di soglia del recovery cron del satellite (verificabile: se un test end-to-end reale mostra l'album marcato `aborted` a metà trasferimento).

---

## 6. Crittografia at-rest delle Application Password

**Cosa sarebbe**: cifrare `app_password` nel DB invece di salvarla in chiaro nell'opzione WP.

**Perché rimandato**: richiederebbe una chiave di cifratura gestita da qualche parte (stesso problema spostato, non risolto, senza un secrets manager esterno). Il vettore d'attacco principale (accesso diretto al DB WP) rende la cifratura simmetrica con chiave nello stesso ambiente un guadagno di sicurezza marginale. Stesso livello di protezione già accettato per altre API key salvate in plugin WordPress comuni (es. chiavi REST WooCommerce).

**Trigger per costruirlo**: requisito esplicito di compliance (es. audit di sicurezza formale) che richiede cifratura at-rest per credenziali di terze parti, con un vault/KMS esterno disponibile per gestire la chiave.
