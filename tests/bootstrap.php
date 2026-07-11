<?php
/**
 * PHPUnit bootstrap for Photolab.
 *
 * Defines WordPress stubs so pure unit tests run without a full WP install.
 *
 * @package Photolab
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', true );
}

define( 'PHOTOLAB_VERSION', '2.2.0' );
define( 'PHOTOLAB_DB_VERSION', '1.4.0' );
define( 'PHOTOLAB_PLUGIN_FILE', dirname( __DIR__ ) . '/photolab.php' );
define( 'PHOTOLAB_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'PHOTOLAB_PLUGIN_URL', 'http://example.com/wp-content/plugins/photolab/' );
define( 'PHOTOLAB_MIN_PHP', '8.1' );
define( 'PHOTOLAB_MIN_WP', '6.5' );
define( 'PHOTOLAB_MIN_WC', '8.0' );

define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS );
define( 'DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS );
define( 'WEEK_IN_SECONDS', 7 * DAY_IN_SECONDS );

// phpcs:disable NeutronStandard.Functions.TypeHint.NoArgumentType -- stubs

if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $method, $message, $version ) {}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, ...$args ) {
		return $args[0] ?? null;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callable, $priority = 10, $accepted_args = 1 ) {}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		static $store = array();
		return $store[ $key ] ?? $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $value, $autoload = true ) {
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $key ) {
		return true;
	}
}

if ( ! function_exists( 'wp_upload_dir' ) ) {
	function wp_upload_dir() {
		return array(
			'dir'     => '/tmp',
			'url'     => 'http://example.com/wp-content/uploads',
			'basedir' => '/tmp',
			'baseurl' => 'http://example.com/wp-content/uploads',
		);
	}
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $path ) {
		return is_dir( $path ) || mkdir( $path, 0755, true );
	}
}

if ( ! function_exists( 'sanitize_file_name' ) ) {
	function sanitize_file_name( $name ) {
		return preg_replace( '/[^a-zA-Z0-9._-]/', '_', $name );
	}
}

if ( ! function_exists( 'wp_basename' ) ) {
	function wp_basename( $path, $suffix = '' ) {
		return basename( $path, $suffix );
	}
}

if ( ! function_exists( 'wp_unique_filename' ) ) {
	function wp_unique_filename( $dir, $filename ) {
		return $filename;
	}
}

if ( ! function_exists( 'wp_check_filetype' ) ) {
	function wp_check_filetype( $filename, $mimes = null ) {
		return array( 'ext' => 'jpg', 'type' => 'image/jpeg' );
	}
}

if ( ! function_exists( 'wp_insert_attachment' ) ) {
	function wp_insert_attachment( $args, $file = '', $parent = 0 ) {
		return 100; // fake attachment id
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return false;
	}
}

if ( ! function_exists( 'set_post_thumbnail' ) ) {
	function set_post_thumbnail( $post, $thumbnail_id ) {}
}

if ( ! function_exists( 'get_attached_file' ) ) {
	function get_attached_file( $attachment_id ) {
		return '/tmp/test-watermarked-' . $attachment_id . '.jpg';
	}
}

if ( ! function_exists( 'wp_get_image_editor' ) ) {
	function wp_get_image_editor( $file ) {
		return new class() {
			public function resize( $width, $height, $crop = false ) { return true; }
			public function save( $dest = null ) {
				return array(
					'path'   => '/tmp/thumb.jpg',
					'file'   => 'thumb.jpg',
					'width'  => 300,
					'height' => 300,
					'mime'   => 'image/jpeg',
				);
			}
		};
	}
}

if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
	function wp_generate_attachment_metadata( $attachment_id, $file ) {
		return array(
			'width'  => 1200,
			'height' => 800,
			'file'   => basename( $file ),
			'sizes'  => array(
				'thumbnail' => array( 'file' => 'thumb.jpg', 'width' => 150, 'height' => 150, 'mime-type' => 'image/jpeg' ),
				'medium'    => array( 'file' => 'medium.jpg', 'width' => 300, 'height' => 200, 'mime-type' => 'image/jpeg' ),
				'medium_large' => array( 'file' => 'medium.jpg', 'width' => 768, 'height' => 512, 'mime-type' => 'image/jpeg' ),
				'large'     => array( 'file' => 'large.jpg', 'width' => 1024, 'height' => 683, 'mime-type' => 'image/jpeg' ),
				'1536x1536' => array( 'file' => '1536.jpg', 'width' => 1536, 'height' => 1024, 'mime-type' => 'image/jpeg' ),
				'2048x2048' => array( 'file' => '2048.jpg', 'width' => 2048, 'height' => 1365, 'mime-type' => 'image/jpeg' ),
				'woocommerce_thumbnail'       => array( 'file' => 'shop.jpg', 'width' => 300, 'height' => 300, 'mime-type' => 'image/jpeg' ),
				'woocommerce_single'           => array( 'file' => 'single.jpg', 'width' => 600, 'height' => 600, 'mime-type' => 'image/jpeg' ),
				'woocommerce_gallery_thumbnail' => array( 'file' => 'gallery.jpg', 'width' => 100, 'height' => 100, 'mime-type' => 'image/jpeg' ),
			),
		);
	}
}

if ( ! function_exists( 'wp_update_attachment_metadata' ) ) {
	function wp_update_attachment_metadata( $id, $meta ) {}
}

if ( ! function_exists( 'wc_get_image_size' ) ) {
	function wc_get_image_size( $name ) {
		return array( 'width' => 300, 'height' => 300, 'crop' => 1 );
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type = 'mysql', $gmt = false ) {
		return $gmt ? gmdate( 'Y-m-d H:i:s' ) : date( 'Y-m-d H:i:s' );
	}
}

if ( ! function_exists( 'wc_get_logger' ) ) {
	function wc_get_logger() {
		return new class() {
			public function info( $msg, $context = array() ) {}
			public function debug( $msg, $context = array() ) {}
			public function warning( $msg, $context = array() ) {}
			public function error( $msg, $context = array() ) {}
		};
	}
}

if ( ! function_exists( 'as_schedule_single_action' ) ) {
	function as_schedule_single_action( $timestamp, $hook, $args = array(), $group = '', $priority = 10, $unique = false ) {
		return 9999;
	}
}

if ( ! function_exists( 'as_has_scheduled_action' ) ) {
	function as_has_scheduled_action( $hook, $args = array(), $group = '' ) {
		return false;
	}
}

if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
	function as_unschedule_all_actions( $hook, $args = array(), $group = '' ) {}
}

if ( ! function_exists( 'as_next_scheduled_action' ) ) {
	function as_next_scheduled_action( $hook, $args = array(), $group = '' ) {
		return false;
	}
}

// Load tested classes.
require_once PHOTOLAB_PLUGIN_DIR . 'includes/class-state-machine.php';
require_once PHOTOLAB_PLUGIN_DIR . 'includes/class-lock.php';
require_once PHOTOLAB_PLUGIN_DIR . 'includes/class-logger.php';
require_once PHOTOLAB_PLUGIN_DIR . 'includes/class-watermark-processor.php';
require_once PHOTOLAB_PLUGIN_DIR . 'includes/class-watermark-job.php';
require_once PHOTOLAB_PLUGIN_DIR . 'includes/class-cleanup-scheduler.php';
require_once PHOTOLAB_PLUGIN_DIR . 'includes/class-recovery-scheduler.php';
