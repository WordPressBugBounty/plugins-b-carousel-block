<?php
namespace BICB;

if ( !defined( 'ABSPATH' ) ) { exit; }

/**
 * RenderApi class.
 *
 * REST route the editor uses to render a Custom Blocks item's markup exactly like render.php does on the frontend,
 * so the canvas gets dynamic blocks and the layout classes/CSS core adds while rendering.
 *
 * @since 1.2.4
 * @package BICB
 */
class RenderApi{
	/**
	 * Constructor.
	 *
	 * Hooks route registration to the rest_api_init action.
	 */
	public function __construct(){
		add_action( 'rest_api_init', [$this, 'registerRoutes'] );
	}

	/**
	 * Registers the POST /bicb/v1/render route.
	 *
	 * @since 1.2.4
	 *
	 * @return void
	 */
	public function registerRoutes(){
		register_rest_route( 'bicb/v1', '/render', [
			'methods'				=> \WP_REST_Server::CREATABLE,
			'callback'				=> [$this, 'render'],
			'permission_callback'	=> function() {
				return current_user_can( 'edit_posts' );
			},
			'args'					=> [
				'content'	=> [
					'type'				=> 'string',
					'required'			=> true,
					// Block markup rendered for the current user only and never stored, so it is validated but not sanitized
					'validate_callback'	=> function( $value ) {
						return is_string( $value );
					}
				]
			]
		] );
	}

	/**
	 * Renders block markup the same way render.php does, plus the CSS core generated for it.
	 *
	 * @since 1.2.4
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response
	 */
	public function render( $request ){
		$html = Animation::renderContent( $request->get_param( 'content' ) ); // Element animation markup included, so the editor carousel plays them too

		return rest_ensure_response( [
			'html'	=> $html,
			// Per-block layout CSS (e.g. .wp-container-core-buttons-is-layout-...) core stores while rendering; on the frontend it prints in the footer
			'css'	=> wp_style_engine_get_stylesheet_from_context( 'block-supports', [ 'prettify' => false ] )
		] );
	}
}
new RenderApi();
