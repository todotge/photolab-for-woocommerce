<?php
/**
 * CRUD storage for configured satellite sites.
 *
 * Backed by a single autoload=false WP option — no custom DB table.
 *
 * @package PhotolabMultidomain
 */

namespace PhotolabMultidomain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Photolab\Multidomain\Satellite_Repository — satellite list CRUD.
 */
class Satellite_Repository {

	/**
	 * WP option name holding the satellite list.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'photolab_multidomain_satellites';

	/**
	 * Named MySQL lock for read/modify/write atomicity (RC-1 style).
	 *
	 * @var string
	 */
	const LOCK_NAME = 'photolab_md_satellites';

	/**
	 * Return all configured satellites.
	 *
	 * @since 1.0.0
	 * @return array<int, array<string, string>>
	 */
	public static function get_all(): array {
		$satellites = get_option( self::OPTION_NAME, array() );
		return is_array( $satellites ) ? $satellites : array();
	}

	/**
	 * Find a satellite by id.
	 *
	 * @since 1.0.0
	 * @param string $id Satellite id.
	 * @return array<string, string>|null
	 */
	public static function get_by_id( string $id ): ?array {
		foreach ( self::get_all() as $satellite ) {
			if ( $satellite['id'] === $id ) {
				return $satellite;
			}
		}
		return null;
	}

	/**
	 * Add a new satellite. Generates a stable slug id from the label,
	 * appending a numeric suffix on collision.
	 *
	 * @since 1.0.0
	 * @param string $label        Human-readable label.
	 * @param string $url          Satellite site URL.
	 * @param string $username    WP username on the satellite.
	 * @param string $app_password Application Password (as issued by WP, with spaces).
	 * @return array<string, string> The newly created satellite row.
	 */
	public static function add( string $label, string $url, string $username, string $app_password ): array {
		global $wpdb;
		// ponytail: MySQL GET_LOCK — lock name constant, no new deps.
		$wpdb->query( $wpdb->prepare( "SELECT GET_LOCK( %s, 5 )", self::LOCK_NAME ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$satellites = self::get_all();

		$base_id = sanitize_title( $label );
		$id      = $base_id;
		$suffix  = 1;
		while ( self::id_exists( $satellites, $id ) ) {
			++$suffix;
			$id = $base_id . '-' . $suffix;
		}

		$satellite = array(
			'id'           => $id,
			'label'        => $label,
			'url'          => rtrim( $url, '/' ),
			'username'     => $username,
			'app_password' => $app_password,
			'added_at'     => gmdate( 'Y-m-d H:i:s' ),
		);

		$satellites[] = $satellite;
		update_option( self::OPTION_NAME, $satellites, false );
		$wpdb->query( $wpdb->prepare( "SELECT RELEASE_LOCK( %s )", self::LOCK_NAME ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return $satellite;
	}

	/**
	 * Remove a satellite by id.
	 *
	 * @since 1.0.0
	 * @param string $id Satellite id.
	 * @return bool True if a row was removed.
	 */
	public static function delete( string $id ): bool {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "SELECT GET_LOCK( %s, 5 )", self::LOCK_NAME ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$satellites = self::get_all();
		$filtered   = array_values(
			array_filter(
				$satellites,
				static function ( array $satellite ) use ( $id ) {
					return $satellite['id'] !== $id;
				}
			)
		);

		if ( count( $filtered ) === count( $satellites ) ) {
			return false;
		}

		update_option( self::OPTION_NAME, $filtered, false );
		$wpdb->query( $wpdb->prepare( "SELECT RELEASE_LOCK( %s )", self::LOCK_NAME ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}

	/**
	 * Whether a satellite id is already taken.
	 *
	 * @param array<int, array<string, string>> $satellites Current list.
	 * @param string                              $id         Id to check.
	 * @return bool
	 */
	private static function id_exists( array $satellites, string $id ): bool {
		foreach ( $satellites as $satellite ) {
			if ( $satellite['id'] === $id ) {
				return true;
			}
		}
		return false;
	}
}
