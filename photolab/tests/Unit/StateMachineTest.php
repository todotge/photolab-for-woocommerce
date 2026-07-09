<?php
/**
 * Unit tests for State_Machine::is_valid_transition().
 *
 * @package Photolab
 */

namespace Photolab;

use PHPUnit\Framework\TestCase;

/**
 * Verify the static state transition graph for albums and photos.
 */
class StateMachineTest extends TestCase {

	/**
	 * Every valid album transition in the graph.
	 *
	 * @see State_Machine::ALLOWED_TRANSITIONS
	 */
	public function test_valid_album_transitions(): void {
		$valid = array(
			array( State_Machine::ALBUM_IDLE, State_Machine::ALBUM_UPLOADING ),
			array( State_Machine::ALBUM_IDLE, State_Machine::ALBUM_DELETING ),
			array( State_Machine::ALBUM_UPLOADING, State_Machine::ALBUM_WATERMARKING ),
			array( State_Machine::ALBUM_UPLOADING, State_Machine::ALBUM_IDLE ),
			array( State_Machine::ALBUM_UPLOADING, State_Machine::ALBUM_ABORTED ),
			array( State_Machine::ALBUM_WATERMARKING, State_Machine::ALBUM_IDLE ),
			array( State_Machine::ALBUM_WATERMARKING, State_Machine::ALBUM_ABORTED ),
			array( State_Machine::ALBUM_ABORTED, State_Machine::ALBUM_IDLE ),
			array( State_Machine::ALBUM_ABORTED, State_Machine::ALBUM_DELETING ),
		);

		foreach ( $valid as $idx => list( $from, $to ) ) {
			$this->assertTrue(
				State_Machine::is_valid_transition( 'album', $from, $to ),
				"Album transition #{$idx} should be valid: {$from} → {$to}"
			);
		}
	}

	/**
	 * Every invalid album transition.
	 */
	public function test_invalid_album_transitions(): void {
		$invalid = array(
			array( State_Machine::ALBUM_IDLE, State_Machine::ALBUM_WATERMARKING ),
			array( State_Machine::ALBUM_IDLE, State_Machine::ALBUM_ABORTED ),
			array( State_Machine::ALBUM_UPLOADING, State_Machine::ALBUM_DELETING ),
			array( State_Machine::ALBUM_DELETING, State_Machine::ALBUM_IDLE ),
			array( State_Machine::ALBUM_DELETING, State_Machine::ALBUM_UPLOADING ),
			array( State_Machine::ALBUM_WATERMARKING, State_Machine::ALBUM_DELETING ),
			array( State_Machine::ALBUM_WATERMARKING, State_Machine::ALBUM_UPLOADING ),
		);

		foreach ( $invalid as $idx => list( $from, $to ) ) {
			$this->assertFalse(
				State_Machine::is_valid_transition( 'album', $from, $to ),
				"Album transition #{$idx} should be invalid: {$from} → {$to}"
			);
		}
	}

	/**
	 * Every valid photo transition.
	 */
	public function test_valid_photo_transitions(): void {
		$valid = array(
			array( State_Machine::PHOTO_UPLOADED, State_Machine::PHOTO_WATERMARKING ),
			array( State_Machine::PHOTO_UPLOADED, State_Machine::PHOTO_FAILED ),
			array( State_Machine::PHOTO_UPLOADED, State_Machine::PHOTO_DELETED ),
			array( State_Machine::PHOTO_WATERMARKING, State_Machine::PHOTO_WATERMARKED ),
			array( State_Machine::PHOTO_WATERMARKING, State_Machine::PHOTO_FAILED ),
			array( State_Machine::PHOTO_WATERMARKING, State_Machine::PHOTO_DELETED ),
			array( State_Machine::PHOTO_WATERMARKED, State_Machine::PHOTO_DELETED ),
			array( State_Machine::PHOTO_FAILED, State_Machine::PHOTO_UPLOADED ),
			array( State_Machine::PHOTO_FAILED, State_Machine::PHOTO_WATERMARKING ),
			array( State_Machine::PHOTO_FAILED, State_Machine::PHOTO_DELETED ),
		);

		foreach ( $valid as $idx => list( $from, $to ) ) {
			$this->assertTrue(
				State_Machine::is_valid_transition( 'photo', $from, $to ),
				"Photo transition #{$idx} should be valid: {$from} → {$to}"
			);
		}
	}

	/**
	 * Every invalid photo transition.
	 */
	public function test_invalid_photo_transitions(): void {
		$invalid = array(
			array( State_Machine::PHOTO_UPLOADED, State_Machine::PHOTO_WATERMARKED ),
			array( State_Machine::PHOTO_WATERMARKED, State_Machine::PHOTO_UPLOADED ),
			array( State_Machine::PHOTO_WATERMARKED, State_Machine::PHOTO_WATERMARKING ),
			array( State_Machine::PHOTO_WATERMARKED, State_Machine::PHOTO_FAILED ),
			array( State_Machine::PHOTO_DELETED, State_Machine::PHOTO_UPLOADED ),
			array( State_Machine::PHOTO_DELETED, State_Machine::PHOTO_FAILED ),
		);

		foreach ( $invalid as $idx => list( $from, $to ) ) {
			$this->assertFalse(
				State_Machine::is_valid_transition( 'photo', $from, $to ),
				"Photo transition #{$idx} should be invalid: {$from} → {$to}"
			);
		}
	}

	/**
	 * Unknown entity type returns false.
	 */
	public function test_unknown_entity(): void {
		$this->assertFalse( State_Machine::is_valid_transition( 'widget', 'idle', 'deleting' ) );
	}

	/**
	 * Unknown source state returns false.
	 */
	public function test_unknown_source_state(): void {
		$this->assertFalse( State_Machine::is_valid_transition( 'album', 'nonexistent', 'idle' ) );
	}
}
