<?php
/**
 * Admin page registration and asset enqueuing for Photolab Multidomain.
 *
 * @package PhotolabMultidomain
 */

namespace PhotolabMultidomain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI manager.
 */
class Admin {

	/**
	 * Registers all WordPress hooks for the admin layer.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the top-level admin menu page.
	 *
	 * Own top-level page (not a submenu of 'photolab') because the master
	 * running this extension may not have the Photolab base plugin installed
	 * at all — it can be a pure remote-command panel. See CLAUDE.md.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Photolab Multidomain', 'photolab-multidomain' ),
			__( 'Multidomain', 'photolab-multidomain' ),
			'manage_options',
			'photolab-multidomain',
			array( $this, 'render_page' ),
			'dashicons-networking',
			41
		);
	}

	/**
	 * Enqueue scripts only on this plugin's admin page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_photolab-multidomain' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'photolab-multidomain-admin',
			PHOTOLAB_MULTIDOMAIN_PLUGIN_URL . 'assets/js/multidomain.js',
			array(),
			PHOTOLAB_MULTIDOMAIN_VERSION,
			true
		);

		wp_localize_script(
			'photolab-multidomain-admin',
			'photolabMultidomainConfig',
			array(
				'restUrl' => rest_url( 'photolab-multidomain/v1' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		require PHOTOLAB_MULTIDOMAIN_PLUGIN_DIR . 'templates/admin-page.php';
	}
}
