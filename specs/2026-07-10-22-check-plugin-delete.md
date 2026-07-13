# Spec: Plugin Deletion Cleanup

> **Issue:** [#22 — Check/ Plugin delete](https://github.com/todotge/Photolab/issues/22)
> **Status:** Planning
> **Date:** 2026-07-10

---

## Problem

Quando un utente elimina il plugin Photolab dalla schermata Plugin di WordPress, **tutti i dati permangono nel database e nel filesystem**. Non esiste alcun meccanismo di uninstall — né `uninstall.php` né `register_uninstall_hook()`.

Questo lascia residui permanenti:

- **2 tabelle custom** (`{$prefix}Photolab_albums`, `{$prefix}Photolab_photos`)
- **15+ opzioni WP** con prefisso `photolab_*`
- **Directory di upload** (`wp-content/uploads/Photolab/`) con foto originali, watermarked e asset
- **Prodotti WooCommerce e media attachments** creati dal plugin (non toccati dalla delete)
- **Transient** (`_transient_photolab_*`) che scadranno naturalmente
- **File `.htaccess`** di protezione nelle directory upload

La deactivation hook esiste ma è volutamente limitata: unschedula solo i job di Action Scheduler, flushatta le rewrite rules e cancella transient temporanei. Non droppa tabelle né opzioni (`class-activator.php:96`: "Does NOT delete user data or DB tables").

---

## Goals

1. **Aggiungere un meccanismo di uninstall** che, alla delete del plugin, ripulisca i dati creati dal plugin
2. **Non toccare la deactivation**: la deactivation deve continuare a preservare i dati (caso d'uso: disattivazione temporanea per debug)
3. **Essere espliciti**: l'utente deve poter scegliere se cancellare o no i dati alla delete (vedi Design Decisions)

---

## Analysis: Cosa Sopravvive alla Delete

| Risorsa | Località | Quantità | Impatto se non pulita |
|---------|----------|----------|----------------------|
| `{$prefix}Photolab_albums` | DB custom table | 1 tabella | Dati album e logica FSM persistono |
| `{$prefix}Photolab_photos` | DB custom table | 1 tabella | Dati foto, hash, watermark status |
| `photolab_db_version` | `wp_options` | 1 opzione | Versione schema, inutile senza plugin |
| `photolab_image_engine` | `wp_options` | 1 opzione | Già cancellata in deactivation |
| `photolab_watermark_*` | `wp_options` | ~4 opzioni | URL, path, active toggle, position |
| `photolab_album_*_price` | `wp_options` | ~1 per album | Prezzi album |
| `photolab_watermark_retry_*` | `wp_options` | ~1 per foto fallita | Retry count |
| `photolab_watermark_notified_*` | `wp_options` | ~1 per foto fallita | Notification flag |
| `uploads/Photolab/` | Filesystem | 1 directory ricorsiva | Tutte le foto caricate |
| Action Scheduler jobs | `wp_actionscheduler_*` | Jobs ricorrenti | Già unschedulati in deactivation |
| WC products | `wp_posts` | 1 per album | Prodotti orfani senza plugin |
| Media attachments | `wp_posts` + files | N per album | Media orfani |

---

## Design Decisions

### Decisione 1: `uninstall.php` vs `register_uninstall_hook()`

**Scelta: `register_uninstall_hook()`**

Motivazioni:
- Coerenza con l'architettura esistente: activation e deactivation sono già callback statiche su `Activator`
- `uninstall.php` è un file standalone che non ha accesso all'autoloader del plugin e richiederebbe require manuali fragili
- Con `register_uninstall_hook()` possiamo riusare `Database` e altre classi già caricate
- WordPress chiama la callback solo se il plugin è stato attivo — sicuro per rete/network activate

```php
// In photolab.php, accanto agli altri hook:
register_uninstall_hook( __FILE__, array( 'Photolab\Activator', 'uninstall' ) );
```

### Decisione 2: Pulizia selettiva o totale?

**Scelta: Totale (rimuovere tutto ciò che il plugin ha creato)**

WordPress core considera la delete come "l'utente vuole rimuovere completamente questo plugin". La deactivation è il meccanismo per disattivare senza perdere dati.

Cosa cancellare:
1. **DROP TABLE** `{$prefix}Photolab_albums`, `{$prefix}Photolab_photos`
2. **DELETE FROM `wp_options`** WHERE `option_name LIKE 'photolab_%'` (tutte le opzioni e transient)
3. **Rimozione directory** `wp-content/uploads/Photolab/` (ricorsivo)

Cosa NON toccare:
- Prodotti WC e media attachments (creati tramite API WC/WP, non sono "proprietà" esclusiva del plugin — altri plugin potrebbero referenziarli)
- Action Scheduler jobs (già unschedulati in deactivation, e le tabelle AS sono condivise con WC)

### Decisione 3: Opzione "Keep data on delete"?

**Scelta: No, per ora.**

Aggiungere una checkbox nelle impostazioni ("Preserve data on plugin deletion") è complessità non richiesta dall'issue. Se emergerà come necessità, si può aggiungere in futuro. La delete di un plugin è un'azione distruttiva intenzionale — WordPress chiede conferma prima di procedere.

---

## Implementation Plan

### File da Modificare

1. **`photolab/photolab.php`** — aggiungere `register_uninstall_hook()`
2. **`photolab/includes/class-activator.php`** — aggiungere metodo `uninstall()`
3. **`photolab/includes/class-database.php`** — aggiungere metodo `drop_tables()`
4. **Test** — test unitario per `uninstall()` (con mock del database)

### Riepilogo Modifiche

#### `photolab.php` (L56-60, aggiungere 1 riga)

```php
register_uninstall_hook( __FILE__, array( 'Photolab\Activator', 'uninstall' ) );
```

#### `class-activator.php` — nuovo metodo statico `uninstall()`

```php
/**
 * Run on plugin uninstall (delete from Plugins screen).
 *
 * Drops custom tables, deletes all photolab_* options,
 * and removes the uploads/Photolab directory.
 *
 * Does NOT delete WooCommerce products or media attachments.
 */
public static function uninstall(): void {
    // Prevent direct call
    if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
        return;
    }

    global $wpdb;

    // 1. Drop custom tables
    $database = new Database();
    $database->drop_tables();

    // 2. Delete all photolab_* options and transients
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( 'photolab_' ) . '%'
        )
    );
    // Also clean up transients (stored in options table with _transient_ prefix)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( '_transient_photolab_' ) . '%'
        )
    );

    // 3. Remove upload directory
    $upload_dir = wp_upload_dir();
    $photolab_dir = $upload_dir['basedir'] . '/Photolab';
    if ( is_dir( $photolab_dir ) ) {
        self::delete_directory( $photolab_dir );
    }

    // 4. Flush rewrite rules (cleanup)
    flush_rewrite_rules();
}
```

#### `class-database.php` — nuovo metodo `drop_tables()`

```php
/**
 * Drop plugin custom tables.
 */
public function drop_tables(): void {
    global $wpdb;

    $tables = array(
        $wpdb->prefix . 'Photolab_photos',
        $wpdb->prefix . 'Photolab_albums',
    );

    foreach ( $tables as $table ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
    }

    // Clean up the version option
    delete_option( Database::VERSION_OPTION );
}
```

#### `class-activator.php` — helper `delete_directory()`

```php
/**
 * Recursively delete a directory.
 */
private static function delete_directory( string $dir ): bool {
    if ( ! is_dir( $dir ) ) {
        return false;
    }

    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
        \RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ( $iterator as $item ) {
        $path = $item->getRealPath();
        if ( false === $path ) {
            continue;
        }
        if ( $item->isDir() ) {
            rmdir( $path );
        } else {
            unlink( $path );
        }
    }

    return rmdir( $dir );
}
```

### Test

Test `ActivatorTest::test_uninstall_drops_tables_and_options()` in `tests/class-activator-test.php`:

1. Mock `$wpdb` per verificare che le query DROP TABLE e DELETE options vengano eseguite
2. Mock `wp_upload_dir()` e `is_dir()` per verificare la rimozione directory
3. Verificare che `WP_UNINSTALL_PLUGIN` sia definito per il test

---

## Risks

| Rischio | Probabilità | Impatto | Mitigazione |
|---------|-------------|---------|-------------|
| **Perdita accidentale dati** — utente delete il plugin senza sapere che i dati vengono cancellati | Bassa (WP mostra conferma) | Alto | Documentare nel readme; WordPress core mostra warning nativo |
| **Multisito** — delete su network admin vs singolo sito | Media | Medio | `register_uninstall_hook()` gestisce già il multisito correttamente (chiamato una volta per l'uninstall globale) |
| **Permessi filesystem** — `wp-content/uploads/Photolab/` potrebbe non essere scrivibile/cancellabile | Bassa | Basso | `is_writable()` check prima di `unlink()`; loggare warning senza bloccare l'uninstall |
| **Tabelle condivise** — altro plugin usa le stesse tabelle | Trascurabile | Basso | Le tabelle hanno prefisso `Photolab_` specifico; scenario improbabile |
| **WC products orfani** — prodotti creati dal plugin restano dopo uninstall | Media | Medio | **Out of scope**: i prodotti WC sono entità WordPress native, non esclusive del plugin. Documentare nel readme che i prodotti vanno cancellati manualmente. |

---

## Validation

1. **Test unitario**: `composer run test` → il nuovo test `test_uninstall_drops_tables_and_options()` passa
2. **Test manuale (staging)**:
   a. Installare il plugin, creare 1-2 album con foto
   b. Verificare che le tabelle `Photolab_*` esistano nel DB
   c. Eliminare il plugin da WP Admin → Plugins → Delete
   d. Verificare che le tabelle NON esistano più
   e. Verificare che `photolab_*` options siano rimosse da `wp_options`
   f. Verificare che `uploads/Photolab/` non esista
3. **PHPCS e PHPStan**: `composer run phpcs` e `composer run phpstan` devono passare
4. **Re-installazione**: dopo uninstall, reinstallare il plugin → deve funzionare come una fresh install (tabelle create da zero)

---

## Out of Scope

- Cancellazione prodotti WooCommerce creati dal plugin (non esclusivi del plugin)
- Cancellazione media attachments
- Opzione "keep data on delete" (toggle in impostazioni)
- Multidomain extension uninstall (issue separata)
