<?php
namespace BICB;

if ( !defined( 'ABSPATH' ) ) { exit; }

/**
 * Layers class.
 *
 * Layers of the Custom Blocks source. Every block type accepts a `bicbLayer` attribute (set in the item's content modal);
 * while a carousel renders its items, this turns that attribute into classes and attributes on the block's first tag,
 * which src/Layers/layers.scss and src/Layers/runtime.js read. Mirrors src/Layers/markup.js.
 * Only the per-device visibility, the click action and the decorative flag render here; other keys (saved by the Premium version) are ignored.
 *
 * It renders exactly when the Animation module's render_block filter is on (Animation::renderContent(), used by render.php and the editor's render route),
 * so both modules share one scope: carousel content only.
 *
 * @since 1.2.4
 * @package BICB
 */
class Layers{
	const ACTIONS = [ 'next', 'prev', 'goto' ];

	/**
	 * Hide class suffix per device: bicbLayerHideDesktop, bicbLayerHideTablet, bicbLayerHideMobile.
	 */
	const HIDE = [ 'desktop' => 'Desktop', 'tablet' => 'Tablet', 'mobile' => 'Mobile' ];

	/**
	 * Constructor.
	 *
	 * Registers the attribute on every block type, and the render filter (it does nothing outside carousel content).
	 */
	public function __construct(){
		add_filter( 'register_block_type_args', [$this, 'registerAttribute'], 10, 2 );
		add_filter( 'render_block', [__CLASS__, 'renderBlock'], 10, 2 );
	}

	/**
	 * Adds the bicbLayer attribute to a block type, so dynamic and server-side rendered blocks accept it too.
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

		if ( !isset( $args['attributes']['bicbLayer'] ) ) {
			$args['attributes']['bicbLayer'] = [ 'type' => 'object' ];
		}

		return $args;
	}

	/**
	 * Whether a carousel is rendering its content right now: Animation::start() switches its own render_block filter on for exactly that.
	 *
	 * @return bool
	 */
	private static function isInCarousel(){
		return false !== has_filter( 'render_block', [ __NAMESPACE__ . '\Animation', 'renderBlock' ] );
	}

	/**
	 * Adds the classes and attributes to the block's first tag.
	 *
	 * @since 1.2.4
	 *
	 * @param string $content Rendered block HTML.
	 * @param array $block Parsed block.
	 * @return string
	 */
	public static function renderBlock( $content, $block ){
		if ( empty( $block['attrs']['bicbLayer'] ) || !is_array( $block['attrs']['bicbLayer'] ) || '' === trim( $content ) || !class_exists( '\WP_HTML_Tag_Processor' ) || !self::isInCarousel() ) {
			return $content;
		}

		$markup = self::getMarkup( $block['attrs']['bicbLayer'], $content );
		if ( !$markup ) {
			return $content;
		}

		$processor = new \WP_HTML_Tag_Processor( $content );
		if ( !$processor->next_tag() ) {
			return $content;
		}

		foreach ( $markup['classes'] as $class ) {
			$processor->add_class( $class );
		}

		foreach ( $markup['attrs'] as $name => $value ) {
			$processor->set_attribute( $name, $value );
		}

		// A click action makes the block a button for keyboards and screen readers, unless it is (or holds) a link or button already
		if ( isset( $markup['attrs']['data-bicb-action'] ) && !in_array( $processor->get_tag(), [ 'A', 'BUTTON' ], true ) && !preg_match( '/<(a\s[^>]*\bhref\s*=|button\b)/i', $content ) ) {
			null === $processor->get_attribute( 'role' ) && $processor->set_attribute( 'role', 'button' );
			null === $processor->get_attribute( 'tabindex' ) && $processor->set_attribute( 'tabindex', '0' );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Sanitizes the attribute into classes and attributes. Every value is whitelisted or clamped.
	 *
	 * @since 1.2.4
	 *
	 * @param array $layer The bicbLayer attribute.
	 * @return array|null [ 'classes' => [], 'attrs' => [] ], or null when the block isn't a layer.
	 */
	public static function getMarkup( $layer, $content = '' ){
		$classes = [];
		$attrs = [];

		// Per-device visibility: display none at the plugin breakpoints
		$hide = is_array( $layer['hide'] ?? null ) ? $layer['hide'] : [];
		foreach ( self::HIDE as $device => $suffix ) {
			if ( true === ( $hide[ $device ] ?? false ) ) {
				$classes[] = "bicbLayerHide$suffix";
			}
		}

		// A Premium layer placed absolutely has no place in the normal flow. A decorative one (a backdrop, a shape, a photo) would come first and push the slide's copy out of view, so it stays hidden; one that carries text stays readable in the flow
		if ( 'absolute' === ( $layer['position'] ?? '' ) && '' === trim( wp_strip_all_tags( (string) $content ) ) ) {
			$classes[] = 'bicbLayerUnplaced';
		}

		$action = $layer['action'] ?? 'none';
		if ( in_array( $action, self::ACTIONS, true ) ) {
			$attrs['data-bicb-action'] = $action;
			if ( 'goto' === $action ) {
				$index = $layer['index'] ?? null;
				$index = ( '' === $index || null === $index || !is_numeric( $index ) ) ? 0 : min( 999, max( 0, (float) $index ) );
				$attrs['data-bicb-goto'] = (string) round( $index );
			}
			$classes[] = 'bicbLayerAction';
		} elseif ( !empty( $layer['decorative'] ) ) {
			// A decorative layer is hidden from screen readers, unless it's a control
			$attrs['aria-hidden'] = 'true';
		}

		if ( !$classes && !$attrs ) {
			return null;
		}

		return [ 'classes' => array_merge( [ 'bicbLayer' ], $classes ), 'attrs' => $attrs ];
	}
}
new Layers();
