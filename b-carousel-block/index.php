<?php
/**
 * Plugin Name: Carousel Block
 * Description: Create stunning responsive carousels effortlessly.
 * Version: 1.3.0
 * Author: bPlugins
 * Author URI: https://bplugins.com
 * Plugin URI: https://bplugins.com/products/b-carousel-block/
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.txt
 * Text Domain: b-carousel-block
 * Requires at least: 6.5
 * Requires PHP: 7.4
 */

// ABS PATH
if ( !defined( 'ABSPATH' ) ) { exit; }

/*
 * Carousel Block Pro contains everything this plugin does. While Pro is active this plugin stays
 * idle, so the block and its settings are never loaded twice. It never deactivates Pro, or itself:
 * the administrator decides which plugin to keep. Pro usually loads first and defines bicb_fs();
 * the active-plugins check covers the cases where this plugin loads first (for example when it is
 * network-activated). The check is a function without a name, so a second copy can never clash.
 */
$bicb_pro_is_active = static function () {
	$plugins = wp_get_active_and_valid_plugins();
	if ( is_multisite() ) {
		$plugins = array_merge( $plugins, wp_get_active_network_plugins() );
	}

	foreach ( $plugins as $plugin ) {
		if ( 0 === strpos( plugin_basename( $plugin ), 'b-carousel-block-pro/' ) ) {
			return true;
		}
	}

	return false;
};

if ( function_exists( 'bicb_fs' ) || $bicb_pro_is_active() ) {
	add_action( 'admin_notices', static function () {
		global $pagenow;
		if ( 'plugins.php' !== $pagenow || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			esc_html__( 'Carousel Block Pro is active, so the free Carousel Block plugin is paused. Pro includes everything it does, so you can deactivate the free plugin.', 'b-carousel-block' )
		);
	} );
}else{
	define( 'BICB_VERSION', '1.3.0' );
	define( 'BICB_DIR_URL', plugin_dir_url( __FILE__ ) );
	define( 'BICB_DIR_PATH', plugin_dir_path( __FILE__ ) );

	require_once BICB_DIR_PATH . 'includes/fs-lite.php';
	require_once BICB_DIR_PATH . 'includes/admin/SubMenu.php';

	require_once BICB_DIR_PATH . 'includes/Patterns.php';
	require_once BICB_DIR_PATH . 'includes/RenderApi.php';
	require_once BICB_DIR_PATH . 'includes/Animation.php';
	require_once BICB_DIR_PATH . 'includes/Layers.php';
	require_once BICB_DIR_PATH . 'includes/Templates/Templates.php';
	require_once BICB_DIR_PATH . 'includes/Options.php';

	if( !class_exists( 'BICBPlugin' ) ){
		/**
		 * Main plugin class for Carousel Block.
		 *
		 * Registers the block, enqueues assets, and handles admin functionality.
		 *
		 * @since 1.0.0
		 */
		class BICBPlugin{
			/**
			 * Constructor.
			 *
			 * Registers all hooks for the plugin.
			 */
			public function __construct(){
				add_action( 'init', [ $this, 'onInit' ] );
				add_action( 'admin_enqueue_scripts', [ $this, 'adminEnqueueScripts' ] );
				add_action( 'enqueue_block_editor_assets', [$this, 'enqueueBlockEditorAssets'] );

				add_filter( 'plugin_action_links', [$this, 'pluginActionLinks'], 10, 2 );
				add_filter( 'default_title', [$this, 'defaultTitle'], 10, 2 );
				add_filter( 'default_content', [$this, 'defaultContent'], 10, 2 );
			}
			
			/**
			 * Filters the default post title for new pages created from the dashboard.
			 *
			 * @since 1.0.6
			 *
			 * @param string $title The default post title.
			 * @param \WP_Post $post The post object.
			 * @return string The filtered title.
			 */
			public function defaultTitle( $title, $post ) {
				if ( 'page' === $post->post_type && isset( $_GET['title'] ) ) {
					$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

					if ( wp_verify_nonce( $nonce, 'bicbCreatePage' ) ) {
						return sanitize_text_field( wp_unslash( $_GET['title'] ) );
					}
				}
				return $title;
			}

			/**
			 * Filters the default post content for new pages created from the dashboard.
			 *
			 * @since 1.0.6
			 *
			 * @param string $content The default post content.
			 * @param \WP_Post $post The post object.
			 * @return string The filtered content.
			 */
			public function defaultContent( $content, $post ) {
				if ( 'page' === $post->post_type && isset( $_GET['content'] ) ) {
					$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

					if ( wp_verify_nonce( $nonce, 'bicbCreatePage' ) ) {
						return wp_kses_post( wp_unslash( $_GET['content'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					}
				}
				return $content;
			}

			/**
			 * Adds custom action links to the plugin listing on the Plugins page.
			 *
			 * @since 1.0.0
			 *
			 * @param array $links Existing plugin action links.
			 * @param string $file Plugin file path.
			 * @return array Modified action links.
			 */
			public function pluginActionLinks( $links, $file ) {
				if( plugin_basename( __FILE__ ) === $file ) {
					$helpDemosLink = admin_url( 'tools.php?page=carousel-block#/welcome' );

					$links['help-and-demos'] = sprintf( '<a href="%s" style="%s">%s</a>', esc_url( $helpDemosLink ), 'color:#FF7A00;font-weight:bold', esc_html__( 'Help & Demos', 'b-carousel-block' ) );
				}
	
				return $links;
			}

			/**
			 * Registers the Carousel block type on init.
			 *
			 * @since 1.0.0
			 *
			 * @return void
			 */
			public function onInit(){
				register_block_type( __DIR__ . '/build' );

				// Core registers block.json scripts without a path, so local JSONs need this explicitly
				wp_set_script_translations( 'bicb-carousel-editor-script', 'b-carousel-block', BICB_DIR_PATH . 'languages' );
				wp_set_script_translations( 'bicb-carousel-view-script', 'b-carousel-block', BICB_DIR_PATH . 'languages' );

				// The plugin's URL (for the bundled demo images) and whether a font chosen in the caption Typography
				// may load from Google Fonts: off until an administrator turns on "Load Google Fonts" (Settings page).
				// `var`, so a page that loads both scripts doesn't declare them twice.
				$data = sprintf(
					'var bicbpluginurl = %s; var bicbgooglefonts = %s;',
					wp_json_encode( BICB_DIR_URL ),
					wp_json_encode( \BICB\Options::googleFonts() )
				);
				wp_add_inline_script( 'bicb-carousel-editor-script', $data, 'before' );
				wp_add_inline_script( 'bicb-carousel-view-script', $data, 'before' );
			}

			/**
			 * Enqueues admin dashboard scripts and styles.
			 *
			 * @since 1.0.0
			 *
			 * @param string $hook The current admin page hook suffix.
			 * @return void
			 */
			public function adminEnqueueScripts( $hook ) {
				// Only the plugin's own page (?page=carousel-block). The prefix of its hook name depends on the parent menu and the site language
				if( '_page_carousel-block' === substr( $hook, -20 ) ){
					wp_enqueue_style( 'bicb-admin-dashboard', BICB_DIR_URL . 'build/admin/dashboard.css', [], BICB_VERSION );

					$asset_file = include BICB_DIR_PATH . 'build/admin/dashboard.asset.php';
					wp_enqueue_script( 'bicb-admin-dashboard', BICB_DIR_URL . 'build/admin/dashboard.js', array_merge( $asset_file['dependencies'], [ 'wp-util' ] ), BICB_VERSION, true );
					wp_set_script_translations( 'bicb-admin-dashboard', 'b-carousel-block', BICB_DIR_PATH . 'languages' );
				}
			}

			/**
			 * Enqueues inline script data for the block editor.
			 *
			 * @since 1.0.0
			 *
			 * @return void
			 */
			public function enqueueBlockEditorAssets(){
				// Where an administrator can turn Google Fonts on, shown by the Typography control while they are off
				$fonts_url = ! \BICB\Options::googleFonts() && current_user_can( 'manage_options' ) ? admin_url( 'tools.php?page=carousel-block#/settings' ) : '';
				wp_add_inline_script( 'bicb-carousel-editor-script', 'var bicbgooglefontsurl = ' . wp_json_encode( $fonts_url ) . ';', 'before' );

				wp_add_inline_script( 'bicb-carousel-editor-script', 'const bicbpricingurl = ' . wp_json_encode( admin_url( 'tools.php?page=carousel-block#/pricing' ) ) . ';', 'before' );

				wp_enqueue_script( 'bicb-template-library-script', BICB_DIR_URL . 'build/template-library.js', [ 'wp-api', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-data', 'wp-dom-ready', 'wp-i18n', 'wp-util', 'react', 'react-dom' ], BICB_VERSION, false );
				wp_set_script_translations( 'bicb-template-library-script', 'b-carousel-block', BICB_DIR_PATH . 'languages' );

				wp_enqueue_style( 'bicb-template-library-style', BICB_DIR_URL . 'build/template-library.css', [], BICB_VERSION );

				wp_add_inline_script(
					'bicb-template-library-script',
					sprintf(
						'const bicbtemplatenonce = %s; const bicbtemplateconsent = %s;',
						wp_json_encode( wp_create_nonce( 'bicb_template' ) ),
						wp_json_encode(
							[
								// The library contacts the template server only after an administrator connects it.
								'granted'	=> \BICB\Templates\Templates::has_consent(),
								'canGrant'	=> current_user_can( 'manage_options' ),
							]
						)
					),
					'before'
				);
			}

			/**
			 * New page with the Carousel block already inserted, for the dashboard's Start Now button.
			 *
			 * @since 1.3.0
			 *
			 * @return string
			 */
			public static function startUrl() {
				return admin_url( 'post-new.php?post_type=page&title=' . rawurlencode( 'Carousel Block' ) . '&content=' . rawurlencode( '<!-- wp:bicb/carousel /-->' ) . '&nonce=' . wp_create_nonce( 'bicbCreatePage' ) );
			}

			/**
			 * Renders the admin dashboard page markup.
			 *
			 * @since 1.0.0
			 *
			 * @return void
			 */
			public static function renderDashboard(){ ?>
				<div
					id='bicbDashboard'
					data-info='<?php echo esc_attr( wp_json_encode( [
						'version' => BICB_VERSION,
						'adminUrl' => admin_url(),
						'startUrl' => self::startUrl(),
						'deleteDataOnUninstall' => \BICB\Options::deleteDataOnUninstall(),
						'uninstallNonce' => wp_create_nonce( 'bicbSaveUninstallOption' ),
						'googleFonts' => \BICB\Options::googleFonts(),
						'googleFontsNonce' => wp_create_nonce( 'bicbSaveGoogleFonts' )
					] ) ); ?>'
				></div>
			<?php }
		}
		new BICBPlugin;
	}
}