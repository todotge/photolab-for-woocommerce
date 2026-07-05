<?php
/**
 * Activation hook for Photolab Multidomain.
 *
 * Unlike the Photolab base plugin, this extension does NOT require
 * WooCommerce or Photolab to be installed on the same site — it is a
 * remote-command panel that can run standalone, talking only to satellite
 * sites over HTTP. See CLAUDE.md "Decisione architetturale bloccante".
 *
 * @package PhotolabMultidomain
 */

namespace PhotolabMultidomain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin activation and system requirement checks.
 */
class Activator {

	/**
	 * Run on plugin activation.
	 *
	 * Verifies minimum PHP/WordPress versions only. No DB schema, no
	 * upload directories — this extension has no local storage besides a
	 * single WP option.
	 *
	 * @return void
	 */
	public static function activate(): void {
		$errors = self::check_requirements();

		if ( empty( $errors ) ) {
			return;
		}

		deactivate_plugins( plugin_basename( PHOTOLAB_MULTIDOMAIN_PLUGIN_FILE ) );

		wp_die(
			'<strong>' . esc_html__( 'Photolab Multidomain non può essere attivato:', 'photolab-multidomain' ) . '</strong><br>' .
			implode( '<br>', array_map( 'esc_html', $errors ) ) .
			'<br><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">&laquo; ' . esc_html__( 'Torna ai plugin', 'photolab-multidomain' ) . '</a>',
			esc_html__( 'Photolab Multidomain — Requisiti mancanti', 'photolab-multidomain' ),
			array( 'back_link' => false )
		);
	}

	/**
	 * Check minimum PHP/WordPress version requirements.
	 *
	 * @return string[] Error messages, empty if all requirements are met.
	 */
	private static function check_requirements(): array {
		$errors = array();

		if ( version_compare( PHP_VERSION, PHOTOLAB_MULTIDOMAIN_MIN_PHP, '<' ) ) {
			$errors[] = sprintf(
				'PHP %s+ richiesto. Versione attuale: %s.',
				PHOTOLAB_MULTIDOMAIN_MIN_PHP,
				PHP_VERSION
			);
		}

		if ( version_compare( get_bloginfo( 'version' ), PHOTOLAB_MULTIDOMAIN_MIN_WP, '<' ) ) {
			$errors[] = sprintf(
				'WordPress %s+ richiesto. Versione attuale: %s.',
				PHOTOLAB_MULTIDOMAIN_MIN_WP,
				get_bloginfo( 'version' )
			);
		}

		return $errors;
	}
}
