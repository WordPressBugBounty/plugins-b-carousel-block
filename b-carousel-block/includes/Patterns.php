<?php
namespace BICB;

if ( !defined( 'ABSPATH' ) ) { exit; }

/**
 * Patterns class.
 *
 * Registers block patterns and pattern categories for the Carousel block.
 *
 * @since 1.0.6
 * @package BICB
 */
class Patterns{
	/**
	 * Constructor.
	 *
	 * Hooks pattern registration to the init action.
	 */
	public function __construct(){
		add_action( 'init', [$this, 'onInit'] );
	}

	/**
	 * Registers block pattern category and individual patterns from JSON.
	 *
	 * @since 1.0.6
	 *
	 * @return void
	 */
	public function onInit(){
		$patterns = wp_json_file_decode( __DIR__ . '/patterns.json', [ 'associative' => true ] );

		// Register Pattern Category
		if ( function_exists( 'register_block_pattern_category' ) ) {
			register_block_pattern_category( 'bicbPattern', [ 'label' => __( 'Carousel', 'b-carousel-block' ) ] );
		}

		// Register Pattern
		if ( !empty( $patterns ) ) {
			$labels = $this->getPatternLabels();
			$images_url = $this->imagesUrl();

			foreach ( $patterns as $pattern ) {
				if ( function_exists( 'register_block_pattern' ) ) {
					$label = $labels[ $pattern['name'] ] ?? [];

					register_block_pattern( $pattern['name'], [
						'title'			=> $label['title'] ?? $pattern['title'],
						'content'		=> str_replace( '{bicbImagesUrl}', $images_url, $pattern['content'] ),
						'description'	=> $label['description'] ?? $pattern['description'],
						'categories'	=> [ 'bicbPattern' ],
						'keywords'		=> $pattern['keywords'],
						'blockTypes'	=> $pattern['blockTypes'],
						'viewportWidth'	=> 1200
					] );
				}
			}
		}
	}

	/**
	 * URL of the images bundled in includes/images, for the {bicbImagesUrl} placeholder in patterns.json.
	 *
	 * The patterns use these local copies, so inserting one loads nothing from another server.
	 * The URL goes into a block comment's JSON, so it is escaped the way core serializes block attributes.
	 *
	 * @return string
	 */
	private function imagesUrl() {
		return substr( serialize_block_attributes( esc_url_raw( plugin_dir_url( __FILE__ ) . 'images/' ) ), 1, -1 );
	}

	/**
	 * Translatable titles and descriptions for the patterns in patterns.json, keyed by pattern name.
	 *
	 * @return array
	 */
	private function getPatternLabels() {
		return [
			'bicb-patterns/default'			=> [
				'title'			=> __( 'Carousel- Default', 'b-carousel-block' ),
				'description'	=> __( 'Carousel Default skin', 'b-carousel-block' )
			],
			'bicb-patterns/caption'			=> [
				'title'			=> __( 'Carousel- Caption', 'b-carousel-block' ),
				'description'	=> __( 'Carousel with Caption', 'b-carousel-block' )
			],
			'bicb-patterns/center-caption'	=> [
				'title'			=> __( 'Carousel- Center Caption', 'b-carousel-block' ),
				'description'	=> __( 'Carousel with center caption', 'b-carousel-block' )
			],
			'bicb-patterns/fade'			=> [
				'title'			=> __( 'Carousel- Fade', 'b-carousel-block' ),
				'description'	=> __( 'Carousel Fade effect', 'b-carousel-block' )
			],
			'bicb-patterns/creative'		=> [
				'title'			=> __( 'Carousel- Creative', 'b-carousel-block' ),
				'description'	=> __( 'Carousel Creative effect', 'b-carousel-block' )
			]
		];
	}
}
new Patterns();