<?php
/**
 * Unit tests for Heartbeat_Controller.
 *
 * @package Photolab
 */

namespace Photolab;

use PHPUnit\Framework\TestCase;

class Heartbeat_ControllerTest extends TestCase {

	private Heartbeat_Controller $controller;

	public function setUp(): void {
		parent::setUp();
		$this->controller = new Heartbeat_Controller();
	}

	public function test_register_routes_does_not_throw(): void { $this->markTestSkipped("Requires real WordPress REST server."); return;
		$this->controller->register_routes();
		$this->assertTrue( true, 'register_routes should run without exception' );
	}

	public function test_admin_permissions_check_returns_error_for_non_admin(): void {
		// In unit tests, current_user_can stub returns false.
		$request = new \WP_REST_Request( 'POST', '/photolab/v1/upload/heartbeat' );
		$result  = $this->controller->admin_permissions_check( $request );
		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	public function test_handle_heartbeat_rejects_missing_album_id(): void {
		$request = new \WP_REST_Request( 'POST', '/photolab/v1/upload/heartbeat' );
		$result  = $this->controller->handle_heartbeat( $request );
		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	public function test_handle_heartbeat_updates_timestamp_for_valid_album(): void {
		global $wpdb;

		// Insert a test album.
		$wpdb->insert( $wpdb->prefix . 'Photolab_albums', array(
			'album_name' => 'hb-test-' . uniqid(),
			'status'     => 'uploading',
			'user_id'    => 1,
		) );
		$album_id = (int) $wpdb->insert_id;

		$request = new \WP_REST_Request( 'POST', '/photolab/v1/upload/heartbeat' );
		$request->set_param( 'album_id', $album_id );

		$result = $this->controller->handle_heartbeat( $request );
		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertEquals( 200, $result->get_status() );
	}
}
