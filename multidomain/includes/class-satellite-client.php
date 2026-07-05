<?php
/**
 * HTTP client for calling a satellite's Photolab REST API.
 *
 * Uses WordPress Application Passwords (Basic Auth) — no custom signing,
 * no nonce toward the satellite (nonce only makes sense for cookie auth,
 * see CLAUDE.md "Decisione architetturale bloccante").
 *
 * @package PhotolabMultidomain
 */

namespace PhotolabMultidomain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Photolab\Multidomain\Satellite_Client — outbound calls to a satellite site.
 */
class Satellite_Client {

	/**
	 * Default HTTP timeout (seconds) for JSON calls.
	 *
	 * @var int
	 */
	const TIMEOUT_DEFAULT = 120;

	/**
	 * Short timeout for lightweight checks (ping).
	 *
	 * @var int
	 */
	const TIMEOUT_PING = 15;

	/**
	 * Timeout for upload orchestration (matches satellite's set_time_limit).
	 *
	 * @var int
	 */
	const TIMEOUT_UPLOAD = 180;

	/**
	 * Base path of the satellite's Photolab REST namespace.
	 *
	 * @var string
	 */
	const SATELLITE_NAMESPACE = 'photolab/v1';

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Build the Basic Auth header for a satellite.
	 *
	 * @param array<string, string> $satellite Satellite row.
	 * @return string
	 */
	private static function auth_header( array $satellite ): string {
		return 'Basic ' . base64_encode( $satellite['username'] . ':' . $satellite['app_password'] );
	}

	/**
	 * Build the full REST URL for a satellite path.
	 *
	 * @param array<string, string> $satellite Satellite row.
	 * @param string                $path      Path under the Photolab namespace, e.g. '/settings'.
	 * @return string
	 */
	private static function build_url( array $satellite, string $path ): string {
		return rtrim( $satellite['url'], '/' ) . '/wp-json/' . self::SATELLITE_NAMESPACE . $path;
	}

	/**
	 * Standardise the satellite error response into a WP_Error.
	 *
	 * Never exposes the satellite's raw body/stack trace to the caller.
	 *
	 * @param array|\WP_Error $response wp_remote_* response or error.
	 * @param string          $context  Human-readable context for the error message.
	 * @return array|\WP_Error
	 */
	private static function unwrap( array|\WP_Error $response, string $context ): array|\WP_Error {
		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'photolab_multidomain_http_error',
				sprintf(
					/* translators: 1: context, 2: error message */
					__( '%1$s: errore di rete — %2$s', 'photolab-multidomain' ),
					$context,
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( $code < 200 || $code >= 300 ) {
			// Try to surface the satellite's REST error message, but sanitised.
			$satellite_message = '';
			$decoded           = json_decode( $body, true );
			if ( is_array( $decoded ) && ! empty( $decoded['message'] ) ) {
				$satellite_message = ' — ' . sanitize_text_field( (string) $decoded['message'] );
			}

			return new \WP_Error(
				'photolab_multidomain_satellite_error',
				sprintf(
					/* translators: 1: context, 2: HTTP status code, 3: satellite error message (may be empty) */
					__( '%1$s: il satellite ha risposto %2$d%3$s.', 'photolab-multidomain' ),
					$context,
					$code,
					$satellite_message
				),
				array( 'status' => $code )
			);
		}

		$data = json_decode( $body, true );
		return is_array( $data ) ? $data : array();
	}

	// -------------------------------------------------------------------------
	// Ping
	// -------------------------------------------------------------------------

	/**
	 * Lightweight connectivity + credentials check — GET /settings on the satellite.
	 *
	 * @param array<string, string> $satellite Satellite row.
	 * @return array|\WP_Error Decoded JSON body on success, WP_Error otherwise.
	 */
	public static function ping( array $satellite ): array|\WP_Error {
		$response = wp_remote_get(
			self::build_url( $satellite, '/settings' ),
			array(
				'timeout' => self::TIMEOUT_PING,
				'headers' => array( 'Authorization' => self::auth_header( $satellite ) ),
			)
		);

		return self::unwrap( $response, 'Ping' );
	}

	// -------------------------------------------------------------------------
	// Generic JSON request
	// -------------------------------------------------------------------------

	/**
	 * Make an authenticated JSON request to a satellite.
	 *
	 * @param array<string, string> $satellite Satellite row.
	 * @param string                $method    HTTP method (GET, POST, DELETE).
	 * @param string                $path      REST path under the Photolab namespace.
	 * @param array                 $body      Associative array to send as JSON body (ignored for GET/DELETE).
	 * @return array|\WP_Error
	 */
	public static function request( array $satellite, string $method, string $path, array $body = array() ): array|\WP_Error {
		$args = array(
			'timeout' => self::TIMEOUT_DEFAULT,
			'headers' => array(
				'Authorization' => self::auth_header( $satellite ),
				'Content-Type'  => 'application/json',
			),
		);

		if ( ! empty( $body ) && 'GET' !== strtoupper( $method ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = 'GET' === strtoupper( $method )
			? wp_remote_get( self::build_url( $satellite, $path ), $args )
			: wp_remote_request( self::build_url( $satellite, $path ), array_merge( $args, array( 'method' => strtoupper( $method ) ) ) );

		return self::unwrap( $response, $method . ' ' . $path );
	}

	// -------------------------------------------------------------------------
	// Upload orchestration
	// -------------------------------------------------------------------------

	/**
	 * Upload files to a new album on the satellite.
	 *
	 * Orchestrates the full multiphase flow:
	 *   1. POST /upload/start  — create album, get job_id + term_id
	 *   2. POST /upload/chunk  — send all files in a single chunk
	 *   3. POST /upload/complete — finalise
	 *
	 * On any step failure the album may be left in a transient state
	 * (uploading/aborted) — the satellite's own recovery cron will eventually
	 * clean it up. We don't attempt rollback here (the satellite has no
	 * rollback API, and partial-state albums are harmless).
	 *
	 * @param array<string, string> $satellite       Satellite row.
	 * @param string                $album_name      Album name.
	 * @param float                 $price           Price per photo.
	 * @param string                $expiration_date Y-m-d or empty.
	 * @param array<int, array>     $files           Array of $_FILES-style file arrays, each with 'tmp_name','name','type','size'.
	 * @return array|\WP_Error On success: ['album_name','job_id','processed','total','errors'].
	 */
	public static function upload_album(
		array $satellite,
		string $album_name,
		float $price,
		string $expiration_date,
		array $files
	): array|\WP_Error {

		$context = 'Upload verso ' . ( $satellite['label'] ?? $satellite['url'] );

		// ── Step 1: start ─────────────────────────────────────────────────
		$start_body = array(
			'album_name' => $album_name,
			'price'      => $price,
		);
		if ( '' !== $expiration_date ) {
			$start_body['expiration_date'] = $expiration_date;
		}

		$start = self::request( $satellite, 'POST', '/upload/start', $start_body );
		if ( is_wp_error( $start ) ) {
			return $start;
		}

		$job_id  = (int) ( $start['job_id'] ?? 0 );
		$term_id = (int) ( $start['term_id'] ?? 0 );
		if ( $job_id <= 0 || $term_id <= 0 ) {
			return new \WP_Error(
				'photolab_multidomain_upload_start',
				sprintf(
					/* translators: %s = context */
					__( '%s: /upload/start ha risposto senza job_id o term_id validi.', 'photolab-multidomain' ),
					$context
				)
			);
		}

		// ── Step 2: chunk ─────────────────────────────────────────────────
		$chunk_data = self::upload_chunk_single( $satellite, $job_id, $term_id, $album_name, $files, $context );
		if ( is_wp_error( $chunk_data ) ) {
			return $chunk_data;
		}

		// ── Step 3: complete ──────────────────────────────────────────────
		self::request( $satellite, 'POST', '/upload/complete', array( 'job_id' => $job_id ) );
		// /complete is idempotent (no-op if already in watermarking) — ignore errors.

		return array_merge(
			array(
				'album_name' => $album_name,
				'job_id'     => $job_id,
			),
			$chunk_data
		);
	}

	/**
	 * Send a single multipart chunk to the satellite.
	 *
	 * Builds the multipart/form-data body manually (string with boundary)
	 * rather than relying on WordPress HTTP API's @-prefix file detection.
	 * The @-prefix approach is fragile across WP/Requests-library versions,
	 * and on WP 6.5+ with cURL transport it can silently treat the path as
	 * a literal string instead of sending the file bytes — producing
	 * "Nessun file ricevuto nel chunk" on the satellite.
	 *
	 * @param array<string, string> $satellite  Satellite row.
	 * @param int                   $job_id     Album id from /upload/start.
	 * @param int                   $term_id    Term id from /upload/start.
	 * @param string                $album_name Album name.
	 * @param array<int, array>     $files      Files to upload, each with 'tmp_name','name','type'.
	 * @param string                $context    Error context label.
	 * @return array|\WP_Error
	 */
	private static function upload_chunk_single(
		array $satellite,
		int $job_id,
		int $term_id,
		string $album_name,
		array $files,
		string $context
	): array|\WP_Error {

		$boundary = '----PhotolabMD' . md5( uniqid( '', true ) );

		// Build the multipart body as a raw string — no dependency on
		// WP HTTP API internals for file detection.
		$body = '';

		// Regular form fields.
		foreach ( array(
			'job_id'     => (string) $job_id,
			'term_id'    => (string) $term_id,
			'album_name' => $album_name,
		) as $name => $value ) {
			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"{$name}\"\r\n\r\n";
			$body .= $value . "\r\n";
		}

		// File fields.
		$file_count = 0;
		foreach ( $files as $i => $f ) {
			if ( empty( $f['tmp_name'] ) || ! file_exists( $f['tmp_name'] ) ) {
				continue;
			}
			$mime  = ! empty( $f['type'] ) ? $f['type'] : 'image/jpeg';
			$fname = ! empty( $f['name'] ) ? $f['name'] : 'photo-' . $i . '.jpg';

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"files[{$i}]\"; filename=\"{$fname}\"\r\n";
			$body .= "Content-Type: {$mime}\r\n\r\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$body .= file_get_contents( $f['tmp_name'] ) . "\r\n";
			++$file_count;
		}

		// Closing boundary.
		$body .= "--{$boundary}--\r\n";

		if ( 0 === $file_count ) {
			return new \WP_Error(
				'photolab_multidomain_no_files',
				sprintf(
					/* translators: %s = context */
					__( '%s: nessun file valido da caricare.', 'photolab-multidomain' ),
					$context
				)
			);
		}

		$response = wp_remote_post(
			self::build_url( $satellite, '/upload/chunk' ),
			array(
				'timeout' => self::TIMEOUT_UPLOAD,
				'headers' => array(
					'Authorization' => self::auth_header( $satellite ),
					'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
				),
				'body' => $body,
			)
		);

		$result = self::unwrap( $response, $context . ' chunk' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Expected shape: {"processed": N, "total": N, "errors": [...], "queued_photo_ids": [...]}
		return array(
			'processed'        => (int) ( $result['processed'] ?? 0 ),
			'total'            => (int) ( $result['total'] ?? 0 ),
			'errors'           => $result['errors'] ?? array(),
			'queued_photo_ids' => $result['queued_photo_ids'] ?? array(),
		);
	}
}
