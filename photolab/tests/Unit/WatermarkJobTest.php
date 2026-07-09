<?php
/**
 * Unit tests for Watermark_Job optimized thumbnail generation.
 *
 * Verifies that the new generate_thumbnail_meta() helper produces
 * only woocommerce_thumbnail size metadata instead of all intermediate
 * image sizes, saving ~50s per photo on large originals.
 *
 * @package Photolab
 */

namespace Photolab;

use PHPUnit\Framework\TestCase;

/**
 * Verify Watermark_Job produces woocommerce_thumbnail-only metadata.
 */
class WatermarkJobTest extends TestCase {

	private string $test_file = '';

	protected function setUp(): void {
		$this->test_file = \tempnam( \sys_get_temp_dir(), 'photolab_test_' ) . '.jpg';
		// Fallback: write a zero-byte file so file_exists() returns true.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		\file_put_contents( $this->test_file, '' );
	}

	protected function tearDown(): void {
		if ( '' !== $this->test_file && file_exists( $this->test_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $this->test_file );
		}
	}

	/**
	 * generate_thumbnail_meta returns metadata with woocommerce_thumbnail.
	 */
	public function test_generate_thumbnail_meta_contains_woocommerce_thumbnail(): void {
		$meta = Watermark_Job::generate_thumbnail_meta( 1, $this->test_file );
		$this->assertArrayHasKey(
			'woocommerce_thumbnail',
			$meta['sizes'],
			'sizes must contain woocommerce_thumbnail'
		);

		$thumb = $meta['sizes']['woocommerce_thumbnail'];
		$this->assertArrayHasKey( 'file', $thumb );
		$this->assertArrayHasKey( 'width', $thumb );
		$this->assertArrayHasKey( 'height', $thumb );
		$this->assertArrayHasKey( 'mime-type', $thumb );
	}

	/**
	 * Metadata must NOT contain other intermediate sizes.
	 */
	public function test_generate_thumbnail_meta_contains_only_woocommerce_size(): void {
		$meta = Watermark_Job::generate_thumbnail_meta( 1, $this->test_file );

		$allowed = array( 'woocommerce_thumbnail' );
		foreach ( $meta['sizes'] as $size_name => $size_data ) {
			$this->assertContains(
				$size_name,
				$allowed,
				'Generated sizes should only contain woocommerce_thumbnail, got ' . $size_name
			);
		}
	}

	/**
	 * Missing file returns empty metadata.
	 */
	public function test_generate_thumbnail_meta_missing_file(): void {
		$meta = Watermark_Job::generate_thumbnail_meta( 2, '/tmp/nonexistent-photo.jpg' );

		$this->assertIsArray( $meta );
		$this->assertEmpty( $meta, 'generate_thumbnail_meta should return empty array for missing file' );
	}
}
