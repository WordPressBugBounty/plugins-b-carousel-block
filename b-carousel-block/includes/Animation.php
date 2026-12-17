<?php
namespace BICB;

if ( !defined( 'ABSPATH' ) ) { exit; }

/**
 * Animation class.
 *
 * Element animations of the Custom Blocks source. Every block type accepts a `bicbAnimation` attribute (set in the item's content modal);
 * while a carousel renders its items, this turns that attribute's IN effect into data attributes and CSS vars on the block's first tag,
 * which src/Animation/runtime.js plays on each slide change. Mirrors src/Animation/markup.js.
 *
 * Any other key of the attribute, or an effect not listed here, is ignored, so such a block simply shows without an animation.
 *
 * @since 1.2.4
 * @package BICB
 */
class Animation{
	/**
	 * Effect names, in sync with src/Animation/presets.js.
	 */
	const EFFECTS = [ 'fade', 'fadeUp', 'fadeDown', 'slideLeft', 'slideRight', 'zoomIn' ];

	const DEFAULT_EASING = 'cubic-bezier(.2,.8,.2,1)';
	const DEFAULT_DURATION = 850;

	/**
	 * Nesting depth of start() calls, so a carousel inside a slide doesn't switch the filter off for its parent.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Constructor.
	 *
	 * Registers the attribute on every block type.
	 */
	public function __construct(){
		add_filter( 'register_block_type_args', [$this, 'registerAttribute'], 10, 2 );
	}

	/**
	 * Adds the bicbAnimation attribute to a block type, so dynamic and server-side rendered blocks accept it too.
	 *
	 * @since 1.2.4
	 *
	 * @param array $args Block type arguments.
	 * @param string $name Block type name.
	 * @return array
	 */
	public function registerAttribute( $args, $name ){
		if ( !isset( $args['attributes'] ) || !is_array( $args['attributes'] ) ) {
			$args['attributes'] = [];
		}

		if ( !isset( $args['attributes']['bicbAnimation'] ) ) {
			$args['attributes']['bicbAnimation'] = [ 'type' => 'object' ];
		}

		return $args;
	}

	/**
	 * Starts adding animation markup to the blocks rendered from now on. Pair every call with stop().
	 *
	 * @since 1.2.4
	 *
	 * @return void
	 */
	public static function start(){
		if ( 0 === self::$depth++ ) {
			add_filter( 'render_block', [__CLASS__, 'renderBlock'], 10, 2 );
		}
	}

	/**
	 * Stops adding animation markup.
	 *
	 * @since 1.2.4
	 *
	 * @return void
	 */
	public static function stop(){
		if ( self::$depth > 0 && 0 === --self::$depth ) {
			remove_filter( 'render_block', [__CLASS__, 'renderBlock'], 10 );
		}
	}

	/**
	 * Renders a Custom Blocks item's markup with its animations, the way render.php and the editor's render route both need it.
	 *
	 * @since 1.2.4
	 *
	 * @param string $content Block markup.
	 * @return string
	 */
	public static function renderContent( $content ){
		self::start();
		$html = do_shortcode( do_blocks( $content ) );
		self::stop();

		return $html;
	}

	/**
	 * Adds the data attribute and CSS vars to the block's first tag.
	 *
	 * @since 1.2.4
	 *
	 * @param string $content Rendered block HTML.
	 * @param array $block Parsed block.
	 * @return string
	 */
	public static function renderBlock( $content, $block ){
		if ( empty( $block['attrs']['bicbAnimation'] ) || !is_array( $block['attrs']['bicbAnimation'] ) || '' === trim( $content ) || !class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $content;
		}

		$markup = self::getMarkup( $block['attrs']['bicbAnimation'] );
		if ( !$markup ) {
			return $content;
		}

		$processor = new \WP_HTML_Tag_Processor( $content );
		if ( !$processor->next_tag() ) {
			return $content;
		}

		foreach ( $markup['attrs'] as $name => $value ) {
			$processor->set_attribute( $name, $value );
		}

		$vars = [];
		foreach ( $markup['vars'] as $name => $value ) {
			$vars[] = "$name:$value";
		}

		$style = $processor->get_attribute( 'style' );
		$style = is_string( $style ) ? rtrim( trim( $style ), ';' ) : '';
		$processor->set_attribute( 'style', ( '' !== $style ? "$style;" : '' ) . implode( ';', $vars ) );

		return $processor->get_updated_html();
	}

	/**
	 * Sanitizes the attribute's IN effect into a data attribute and CSS vars. Every value is whitelisted or clamped.
	 *
	 * @since 1.2.4
	 *
	 * @param array $animation The bicbAnimation attribute.
	 * @return array|null [ 'attrs' => [], 'vars' => [] ], or null when there is nothing to play.
	 */
	public static function getMarkup( $animation ){
		$in = is_array( $animation ) && isset( $animation['in'] ) && is_array( $animation['in'] ) ? $animation['in'] : [];
		$effect = isset( $in['effect'] ) && is_string( $in['effect'] ) ? $in['effect'] : '';

		if ( !in_array( $effect, self::EFFECTS, true ) ) {
			return null;
		}

		return [
			'attrs'	=> [ 'data-bicb-in' => $effect ],
			'vars'	=> [
				'--bicb-in-dur'		=> self::clamp( $in['duration'] ?? null, 0, 10000, self::DEFAULT_DURATION ) . 'ms',
				'--bicb-in-delay'	=> self::clamp( $in['delay'] ?? null, 0, 10000, 0 ) . 'ms',
				'--bicb-in-ease'	=> self::DEFAULT_EASING
			]
		];
	}

	/**
	 * Clamps a number, or returns the fallback for anything that isn't one.
	 *
	 * @param mixed $value Value.
	 * @param int $min Minimum.
	 * @param int $max Maximum.
	 * @param int $fallback Fallback.
	 * @return int
	 */
	private static function clamp( $value, $min, $max, $fallback ){
		if ( !is_numeric( $value ) ) {
			return $fallback;
		}

		return (int) min( $max, max( $min, (int) $value ) );
	}
}
new Animation();
