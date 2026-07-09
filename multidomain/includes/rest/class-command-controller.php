<?php
/**
 * REST controller for the Photolab Multidomain master.
 *
 * @package PhotolabMultidomain
 */

namespace PhotolabMultidomain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Photolab\Multidomain\Command_Controller — master-side REST endpoints.
 *
 * @extends \WP_REST_Controller
 */
class Command_Controller extends \WP_REST_Controller {

	/**
	 * REST namespace — distinct from the satellite's own `photolab/v1`.
	 *
	 * @var string
	 */
	protected $namespace = 'photolab-multidomain/v1';

	/**
	 * Route base for satellite management endpoints.
	 *
	 * @var string
	 */
	protected $rest_base = 'satellites';

	/**
	 * Register routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes(): void {
		// ── Satellite CRUD ──────────────────────────────────────────────

		// GET /satellites.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
				),
			)
		);

		// POST /satellites.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_create_args(),
				),
			)
		);

		// DELETE /satellites/{id}.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\w-]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_id_args(),
				),
			)
		);

		// POST /satellites/{id}/ping.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\w-]+)/ping',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'ping_item' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_id_args(),
				),
			)
		);

		// ── Command endpoints ────────────────────────────────────────────

		// GET /command/albums?satellite_id=X.
		register_rest_route(
			$this->namespace,
			'/command/albums',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_albums' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_satellite_id_args(),
				),
			)
		);

		// POST /command/album/{id}/delete.
		register_rest_route(
			$this->namespace,
			'/command/album/(?P<id>[\d]+)/delete',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'delete_album' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_command_args(),
				),
			)
		);

		// POST /command/album/{id}/reset.
		register_rest_route(
			$this->namespace,
			'/command/album/(?P<id>[\d]+)/reset',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reset_album' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_command_args(),
				),
			)
		);

		// POST /command/upload/start — proxy /upload/start on satellite.
		register_rest_route(
			$this->namespace,
			'/command/upload/start',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_start' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_upload_start_args(),
				),
			)
		);

		// POST /command/upload/chunk — proxy /upload/chunk on satellite.
		register_rest_route(
			$this->namespace,
			'/command/upload/chunk',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_chunk' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
				),
			)
		);

		// POST /command/upload/complete — proxy /upload/complete on satellite.
		register_rest_route(
			$this->namespace,
			'/command/upload/complete',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_complete' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
					'args'                => $this->get_upload_complete_args(),
				),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Permission
	// -------------------------------------------------------------------------

	/**
	 * Check that the current user is an admin.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function admin_permissions_check( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'photolab_multidomain_forbidden',
				__( 'Accesso non autorizzato.', 'photolab-multidomain' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	// -------------------------------------------------------------------------
	// Args schemas
	// -------------------------------------------------------------------------

	/** @return array<string, array> */
	private function get_create_args(): array {
		return array(
			'label'        => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'url'          => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'esc_url_raw',
				'validate_callback' => static function ( $value ) {
					return false !== filter_var( $value, FILTER_VALIDATE_URL );
				},
			),
			'username'     => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'app_password' => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/** @return array<string, array> */
	private function get_id_args(): array {
		return array(
			'id' => array(
				'type'     => 'string',
				'required' => true,
			),
		);
	}

	/** @return array<string, array> */
	private function get_satellite_id_args(): array {
		return array(
			'satellite_id' => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/** @return array<string, array> */
	private function get_command_args(): array {
		return array(
			'satellite_id' => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'id'           => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
	}

	/** @return array<string, array> */
	private function get_upload_start_args(): array {
		return array(
			'satellite_id'   => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'album_name'     => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'price'          => array(
				'type'              => 'number',
				'required'          => true,
				'sanitize_callback' => static function ( $value ) { return (float) $value; },
			),
			'expiration_date' => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/** @return array<string, array> */
	private function get_upload_complete_args(): array {
		return array(
			'satellite_id' => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'job_id'       => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Resolve satellite_id to a satellite row, returning WP_Error if not found.
	 *
	 * @since 1.0.0
	 * @param string $satellite_id Satellite id from the request.
	 * @return array|\WP_Error
	 */
	private function resolve_satellite( string $satellite_id ): array|\WP_Error {
		$satellite = Satellite_Repository::get_by_id( $satellite_id );
		if ( null === $satellite ) {
			return new \WP_Error(
				'photolab_multidomain_not_found',
				__( 'Satellite non trovato.', 'photolab-multidomain' ),
				array( 'status' => 404 )
			);
		}
		return $satellite;
	}

	// -------------------------------------------------------------------------
	// Callbacks — Satellite CRUD (Fase 1)
	// -------------------------------------------------------------------------

	/** @since 1.0.0 */
	public function get_items( $request ): \WP_REST_Response {
		$satellites = array_map(
			static function ( array $satellite ): array {
				$satellite['app_password'] = '••••••••';
				return $satellite;
			},
			Satellite_Repository::get_all()
		);

		return new \WP_REST_Response( $satellites, 200 );
	}

	/** @since 1.0.0 */
	public function create_item( $request ): \WP_REST_Response {
		$satellite = Satellite_Repository::add(
			(string) $request->get_param( 'label' ),
			(string) $request->get_param( 'url' ),
			(string) $request->get_param( 'username' ),
			(string) $request->get_param( 'app_password' )
		);

		$satellite['app_password'] = '••••••••';

		return new \WP_REST_Response( $satellite, 201 );
	}

	/** @since 1.0.0 */
	public function delete_item( $request ): \WP_REST_Response|\WP_Error {
		$id      = (string) $request->get_param( 'id' );
		$deleted = Satellite_Repository::delete( $id );

		if ( ! $deleted ) {
			return new \WP_Error(
				'photolab_multidomain_not_found',
				__( 'Satellite non trovato.', 'photolab-multidomain' ),
				array( 'status' => 404 )
			);
		}

		return new \WP_REST_Response( array( 'success' => true ), 200 );
	}

	/** @since 1.0.0 */
	public function ping_item( $request ): \WP_REST_Response|\WP_Error {
		$id        = (string) $request->get_param( 'id' );
		$satellite = Satellite_Repository::get_by_id( $id );

		if ( null === $satellite ) {
			return new \WP_Error(
				'photolab_multidomain_not_found',
				__( 'Satellite non trovato.', 'photolab-multidomain' ),
				array( 'status' => 404 )
			);
		}

		$result = Satellite_Client::ping( $satellite );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( array( 'success' => true, 'settings' => $result ), 200 );
	}

	// -------------------------------------------------------------------------
	// Callbacks — Command endpoints (Fase 2+3)
	// -------------------------------------------------------------------------

	/**
	 * GET /command/albums?satellite_id=X — proxy GET /albums on the satellite.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_albums( $request ): \WP_REST_Response|\WP_Error {
		$satellite_id = (string) $request->get_param( 'satellite_id' );
		$satellite    = $this->resolve_satellite( $satellite_id );
		if ( is_wp_error( $satellite ) ) {
			return $satellite;
		}

		$result = Satellite_Client::request( $satellite, 'GET', '/albums?per_page=100' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// ponytail: satellite wraps {albums,total,total_pages}, JS wants flat array.
		return new \WP_REST_Response( $result['albums'] ?? array(), 200 );
	}

	/**
	 * POST /command/album/{id}/delete — proxy DELETE /albums/{id} on the satellite.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_album( $request ): \WP_REST_Response|\WP_Error {
		$satellite_id = (string) $request->get_param( 'satellite_id' );
		$satellite    = $this->resolve_satellite( $satellite_id );
		if ( is_wp_error( $satellite ) ) {
			return $satellite;
		}

		$album_id = (int) $request->get_param( 'id' );
		$result   = Satellite_Client::request( $satellite, 'DELETE', '/albums/' . $album_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /command/album/{id}/reset — proxy POST /albums/{id}/reset on the satellite.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reset_album( $request ): \WP_REST_Response|\WP_Error {
		$satellite_id = (string) $request->get_param( 'satellite_id' );
		$satellite    = $this->resolve_satellite( $satellite_id );
		if ( is_wp_error( $satellite ) ) {
			return $satellite;
		}

		$album_id = (int) $request->get_param( 'id' );
		$result   = Satellite_Client::request( $satellite, 'POST', '/albums/' . $album_id . '/reset' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /command/upload/start — proxy /upload/start on satellite.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_start( $request ): \WP_REST_Response|\WP_Error {
		$satellite_id = (string) $request->get_param( 'satellite_id' );
		$satellite    = $this->resolve_satellite( $satellite_id );
		if ( is_wp_error( $satellite ) ) {
			return $satellite;
		}

		$body = array(
			'album_name' => (string) $request->get_param( 'album_name' ),
			'price'      => (float) $request->get_param( 'price' ),
		);

		$expiration = (string) $request->get_param( 'expiration_date' );
		if ( '' !== $expiration ) {
			$body['expiration_date'] = $expiration;
		}

		$result = Satellite_Client::request( $satellite, 'POST', '/upload/start', $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /command/upload/chunk — proxy /upload/chunk on satellite.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_chunk( $request ): \WP_REST_Response|\WP_Error {
		$satellite_id = (string) $request->get_param( 'satellite_id' );
		$satellite    = $this->resolve_satellite( $satellite_id );
		if ( is_wp_error( $satellite ) ) {
			return $satellite;
		}

		$job_id     = (int) $request->get_param( 'job_id' );
		$term_id    = (int) $request->get_param( 'term_id' );
		$album_name = (string) $request->get_param( 'album_name' );

		$files = array();
		if ( ! empty( $_FILES['files'] ) ) {
			$files = $this->normalise_files( $_FILES['files'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}

		if ( empty( $files ) ) {
			return new \WP_Error(
				'photolab_multidomain_no_files',
				__( 'Nessun file ricevuto nel chunk.', 'photolab-multidomain' ),
				array( 'status' => 400 )
			);
		}

		// Forward Idempotency-Key if the browser sent one — the satellite
		// already supports it (Photolab base FASE 5). Let the caller
		// generate it per chunk.
		$idempotency_key = sanitize_text_field( (string) $request->get_header( 'Idempotency-Key' ) );

		$result = \PhotolabMultidomain\Satellite_Client::upload_chunk_single(
			$satellite,
			$job_id,
			$term_id,
			$album_name,
			$files,
			'Chunk'
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /command/upload/complete — proxy /upload/complete on satellite.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_complete( $request ): \WP_REST_Response|\WP_Error {
		$satellite_id = (string) $request->get_param( 'satellite_id' );
		$satellite    = $this->resolve_satellite( $satellite_id );
		if ( is_wp_error( $satellite ) ) {
			return $satellite;
		}

		$job_id = (int) $request->get_param( 'job_id' );

		$result = Satellite_Client::request( $satellite, 'POST', '/upload/complete', array( 'job_id' => $job_id ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Normalise the multi-file $_FILES['files'] structure into a flat array
	 * of individual file arrays, matching the pattern in Upload_Controller.
	 *
	 * @param array $files_raw Raw $_FILES['files'] value.
	 * @return array<int, array>
	 */
	private function normalise_files( array $files_raw ): array {
		// Single-file input: $_FILES['files']['name'] is a string.
		if ( isset( $files_raw['name'] ) && ! is_array( $files_raw['name'] ) ) {
			return array( $files_raw );
		}

		$out = array();
		for ( $i = 0; $i < count( $files_raw['name'] ?? array() ); $i++ ) {
			$out[] = array(
				'name'     => $files_raw['name'][ $i ] ?? '',
				'type'     => $files_raw['type'][ $i ] ?? '',
				'tmp_name' => $files_raw['tmp_name'][ $i ] ?? '',
				'error'    => $files_raw['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
				'size'     => $files_raw['size'][ $i ] ?? 0,
			);
		}
		return $out;
	}
}
