<?php
/**
 * Shared watermark compositing helper.
 *
 * Provides the single image-processing entry point used by both the
 * synchronous upload pipeline (legacy paths) and the asynchronous
 * Watermark_Job worker. Loads the source image directly with Imagick
 * (preferred) or GD (fallback), composites the watermark PNG either at
 * full width (top-left) or bottom-right (30% photo width, 2% padding),
 * and writes the result to disk.
 *
 * `WP_Image_Editor` is intentionally NOT used: its internal image
 * resource is `protected` and cannot be reached from outside the class,
 * making it impossible to composite a watermark layer with it.
 *
 * @package Photolab
 * @since   2.0.0
 */

namespace Photolab;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Photolab\Watermark_Processor — image compositing utility.
 *
 * @since 2.0.0
 */
class Watermark_Processor {

	/**
	 * Composite the active watermark onto a source image and save the result.
	 *
	 * Behaviour:
	 *  - Imagick available → uses `new \Imagick()` directly. Position read from
	 *    the `photolab_watermark_position` option (`fullwidth` or `bottom_right`).
	 *  - Imagick unavailable → falls back to GD (`imagecreatefromjpeg/png/webp/gif`).
	 *  - `$watermark_path` empty or missing → source is copied verbatim to
	 *    destination (no watermark applied).
	 *
	 * Returns `true` on success or a human-readable error message string on
	 * failure (callers compare with `=== true`). Errors are also logged.
	 *
	 * @since 2.0.0
	 *
	 * @param string $source_path    Absolute path to the original image.
	 * @param string $watermark_path Absolute path to the watermark PNG, or empty
	 *                               string to skip compositing.
	 * @param string $dest_path      Absolute path where the watermarked copy
	 *                               must be written.
	 * @param array  $context        Logger context (typically `['source' => '...']`).
	 * @return true|string True on success; error message on failure.
	 */
	public static function apply( string $source_path, string $watermark_path, string $dest_path, array $context = array() ): true|string {
		// Imagick path.
		if ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) ) {
			try {
				$imagick = new \Imagick( $source_path );

				if ( '' !== $watermark_path ) {
					$watermark = new \Imagick( $watermark_path );
					$position  = (string) get_option( 'photolab_watermark_position', 'bottom_right' );
					$photo_w   = $imagick->getImageWidth();

					if ( 'fullwidth' === $position ) {
						// Stretch to full photo width, height proportional, composite at top-left.
						$watermark->resizeImage( $photo_w, 0, \Imagick::FILTER_LANCZOS, 1 );
						$imagick->compositeImage( $watermark, \Imagick::COMPOSITE_OVER, 0, 0 );
					} else {
						// Bottom-right: 30% photo width, 2% padding.
						$wm_target = (int) ( $photo_w * 0.30 );
						$watermark->resizeImage( $wm_target, 0, \Imagick::FILTER_LANCZOS, 1 );
						$padding = (int) ( $photo_w * 0.02 );
						$wm_w    = $watermark->getImageWidth();
						$wm_h    = $watermark->getImageHeight();
						$x       = $imagick->getImageWidth()  - $wm_w - $padding;
						$y       = $imagick->getImageHeight() - $wm_h - $padding;
						$imagick->compositeImage( $watermark, \Imagick::COMPOSITE_OVER, $x, $y );
					}

					$watermark->destroy();
				}

				$imagick->writeImage( $dest_path );
				$imagick->destroy();

				Logger::debug( 'Watermark_Processor::apply — Imagick OK.', $context );
				return true;

			} catch ( \ImagickException $e ) {
				Logger::error( sprintf( 'Watermark_Processor::apply — Imagick errore: %s', $e->getMessage() ), $context );
				return $e->getMessage();
			}
		}

		// GD fallback.
		if ( extension_loaded( 'gd' ) ) {
			try {
				$image_info = getimagesize( $source_path );
				if ( false === $image_info ) {
					return 'GD: impossibile leggere dimensioni immagine.';
				}

				$mime = $image_info['mime'];

				$base = match ( $mime ) {
					'image/jpeg' => imagecreatefromjpeg( $source_path ),
					'image/png'  => imagecreatefrompng( $source_path ),
					'image/webp' => imagecreatefromwebp( $source_path ),
					'image/gif'  => imagecreatefromgif( $source_path ),
					default      => false,
				};

				if ( false === $base ) {
					return 'GD: impossibile caricare immagine sorgente.';
				}

				if ( '' !== $watermark_path ) {
					$wm = imagecreatefrompng( $watermark_path );

					if ( false !== $wm ) {
						$photo_w   = imagesx( $base );
						$photo_h   = imagesy( $base );
						$wm_orig_w = imagesx( $wm );
						$wm_orig_h = imagesy( $wm );
						$position  = (string) get_option( 'photolab_watermark_position', 'bottom_right' );

						if ( 'fullwidth' === $position ) {
							// Stretch to full photo width, height proportional, composite at top-left.
							$wm_target_w = $photo_w;
							$wm_target_h = (int) ( $wm_orig_h * ( $wm_target_w / $wm_orig_w ) );
							$wm_scaled   = imagecreatetruecolor( $wm_target_w, $wm_target_h );
							imagealphablending( $wm_scaled, false );
							imagesavealpha( $wm_scaled, true );
							imagecopyresampled( $wm_scaled, $wm, 0, 0, 0, 0, $wm_target_w, $wm_target_h, $wm_orig_w, $wm_orig_h );
							imagedestroy( $wm );
							imagecopy( $base, $wm_scaled, 0, 0, 0, 0, $wm_target_w, $wm_target_h );
							imagedestroy( $wm_scaled );
						} else {
							// Bottom-right: 30% photo width, 2% padding.
							$wm_target_w = (int) ( $photo_w * 0.30 );
							$wm_target_h = (int) ( $wm_orig_h * ( $wm_target_w / $wm_orig_w ) );
							$wm_scaled   = imagecreatetruecolor( $wm_target_w, $wm_target_h );
							imagealphablending( $wm_scaled, false );
							imagesavealpha( $wm_scaled, true );
							imagecopyresampled( $wm_scaled, $wm, 0, 0, 0, 0, $wm_target_w, $wm_target_h, $wm_orig_w, $wm_orig_h );
							imagedestroy( $wm );
							$padding = (int) ( $photo_w * 0.02 );
							$dst_x   = $photo_w - $wm_target_w - $padding;
							$dst_y   = $photo_h - $wm_target_h - $padding;
							imagecopy( $base, $wm_scaled, $dst_x, $dst_y, 0, 0, $wm_target_w, $wm_target_h );
							imagedestroy( $wm_scaled );
						}
					}
				}

				$result = match ( $mime ) {
					'image/jpeg' => imagejpeg( $base, $dest_path, 90 ),
					'image/png'  => imagepng( $base, $dest_path ),
					'image/webp' => imagewebp( $base, $dest_path, 90 ),
					'image/gif'  => imagegif( $base, $dest_path ),
					default      => false,
				};

				imagedestroy( $base );

				if ( false === $result ) {
					return 'GD: impossibile salvare immagine watermarked.';
				}

				Logger::debug( 'Watermark_Processor::apply — GD OK.', $context );
				return true;

			} catch ( \Throwable $e ) {
				Logger::error( sprintf( 'Watermark_Processor::apply — GD errore: %s', $e->getMessage() ), $context );
				return $e->getMessage();
			}
		}

		return 'Nessun engine immagini disponibile (Imagick o GD richiesti).';
	}
}
