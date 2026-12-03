<?php
/**
 * BU Slideshow Block
 *
 * @package BU_Slideshow
 */

namespace BU\Plugins\Slideshow;

/**
 * Fetches the slidshow posts to choose from as the source for the block.
 *
 * @return array Array of slideshow posts.
 */
function get_slideshow_posts() {

	$slideshow_ids = get_posts(
		array(
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'post_type'      => 'bu_slideshow',
		)
	);

	$slideshows = array();
	foreach ( $slideshow_ids as $slideshow_id ) {
		$slideshow_meta = get_post_meta( $slideshow_id, '_bu_slideshow', true );
		if ( ! is_object( $slideshow_meta ) || ! isset( $slideshow_meta->name ) || ! is_string( $slideshow_meta->name ) ) {
			continue;
		}
		$slideshows[] = array(
			'id'   => $slideshow_id,
			'name' => $slideshow_meta->name,
		);
	}

	// Sort by name for the block's picker.
	usort(
		$slideshows,
		function( $a, $b ) {
			return strnatcasecmp( $a['name'], $b['name'] );
		}
	);

	return $slideshows;
}

/**
 * Returns block markup for editing preview
 *
 * Takes block attributes as parameters and returns the current markup output.
 * Used for block preview.
 *
 * @param \WP_REST_Request $attributes Parameters from the rest request.
 * @return string Rendered block markup.
 */
function block_markup( $attributes ) {
	return rest_ensure_response( slideshow_block_render_callback( $attributes->get_params() ) );
}

/**
 * Reads a boolean block attribute.
 *
 * @param array  $attributes Block attributes or preview request params.
 * @param string $name       Attribute name.
 * @param bool   $default    Value when the attribute is absent.
 * @return bool
 */
function slideshow_block_bool( $attributes, $name, $default ) {
	if ( ! isset( $attributes[ $name ] ) ) {
		return $default;
	}
	return filter_var( $attributes[ $name ], FILTER_VALIDATE_BOOLEAN );
}

/**
 * Dynamic render callback for the slideshow block
 *
 * @param array $attributes Block attributes.
 */
function slideshow_block_render_callback( $attributes ) {
	$slideshow_id = empty( $attributes['slideshowId'] ) ? 0 : $attributes['slideshowId'];

	if ( empty( $slideshow_id ) ) {
		return '<div>No valid slideshow ID</div>';
	}

	// Setup parameters for slideshow rendering.
	// Saved blocks store only non-default attributes. The editor preview sends all of them.
	$args = array(
		'show_id'          => $slideshow_id,
		'transition'       => empty( $attributes['transition'] ) ? 'slide' : $attributes['transition'],
		'show_nav'         => slideshow_block_bool( $attributes, 'showNav', true ) ? 1 : 0,
		'nav_style'        => array_key_exists( 'navStyle', $attributes ) ? $attributes['navStyle'] : 'icon',
		'autoplay'         => slideshow_block_bool( $attributes, 'autoPlay', true ) ? 1 : 0,
		'shuffle'          => slideshow_block_bool( $attributes, 'shuffle', false ),
		'width'            => array_key_exists( 'width', $attributes ) ? $attributes['width'] : 'auto',
		'transition_delay' => array_key_exists( 'delay', $attributes ) ? $attributes['delay'] : '5',
	);

	// Arrows already show when autoplay is off. This adds them when it is on.
	if ( slideshow_block_bool( $attributes, 'showArrows', false ) ) {
		$args['show_arrows'] = 1;
	}

	// Render the slideshow with the shortcode handler.
	return \BU_Slideshow::shortcode_handler( $args );
}

/**
 * Registers the block
 */
function slideshow_block_init() {

	// Load dependencies.
	$asset_file = include plugin_dir_path( __FILE__ ) . '/../build/index.asset.php';

	wp_register_script(
		'slideshow-block',
		plugins_url( '/../build/index.js', __FILE__ ),
		$asset_file['dependencies'],
		$asset_file['version'],
		true
	);

	register_block_type(
		'bu-slideshow/slideshow-block',
		array(
			'api_version'     => 2,
			'editor_script'   => 'slideshow-block',
			'render_callback' => __NAMESPACE__ . '\slideshow_block_render_callback',
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\slideshow_block_init' );

/**
 * Add REST endpoints for parents query and block preview.
 */
add_action(
	'rest_api_init',
	function() {
		// Endpoint for parent posts.
		register_rest_route(
			'bu-slideshow/v1',
			'/shows/',
			array(
				'methods'             => 'GET',
				'callback'            => __NAMESPACE__ . '\get_slideshow_posts',
				'permission_callback' => function () {
					return current_user_can( 'edit_others_posts' );
				},
			)
		);

		// Endpoint for block preview.
		register_rest_route(
			'bu-slideshow/v1',
			'/markup/',
			array(
				'methods'             => 'GET',
				'callback'            => __NAMESPACE__ . '\block_markup',
				'permission_callback' => function () {
					return current_user_can( 'edit_others_posts' );
				},
			)
		);
	}
);
