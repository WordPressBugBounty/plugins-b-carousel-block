<?php
namespace BICB;

if ( !defined( 'ABSPATH' ) ) { exit; }

/**
 * Options class
 * Everything the plugin stores lives in one option, bicbOptions, and is read and written here.
 *
 * @package BICB
 */
class Options {
	/**
	 * The option that holds all the plugin's settings.
	 */
	const OPTION = 'bicbOptions';

	/**
	 * Options of earlier versions. bicb_options (with delete_data_on_uninstall) is in Pro since 1.2.2; the others were
	 * only in 1.3.0 development builds. They move into bicbOptions once and are then deleted.
	 */
	const LEGACY_OPTIONS = [ 'bicb_options', 'bicbFavoritesTemplates', 'bicb_template_consent', 'bicb_onboarding_editor', 'bicb_onboarding_completed' ];

	/**
	 * Constructor.
	 * Registers options-related hooks.
	 */
	public function __construct() {
		add_action( 'wp_ajax_bicbSaveUninstallOption', [ $this, 'saveUninstallOption' ] );
		add_action( 'wp_ajax_bicbSaveGoogleFonts', [ $this, 'saveGoogleFonts' ] );
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return [
			'deleteDataOnUninstall'	=> false,
			// Whether a font chosen in a carousel's Typography settings loads from Google Fonts. Off until an administrator turns it on.
			'googleFonts'			=> false,
			// Template Library favorites: template IDs per library tab.
			'favoriteTemplates'		=> [ 'patterns' => [], 'pages' => [] ],
			// Whether an administrator connected the Template Library on this site. Nothing is requested from it until then.
			'templateConsent'		=> false,
		];
	}

	/**
	 * Retrieves all plugin options, merged with defaults.
	 *
	 * @return array The plugin options.
	 */
	public static function getOptions() {
		$options = get_option( self::OPTION, false );

		if ( false === $options ) {
			$options = self::migrate();
		}

		return wp_parse_args( is_array( $options ) ? $options : [], self::defaults() );
	}

	/**
	 * Updates plugin options.
	 *
	 * @param array $new_options The options to update.
	 * @return bool True on success, false on failure.
	 */
	public static function updateOptions( $new_options ) {
		$options = self::getOptions();
		$updated_options = array_merge( $options, $new_options );
		return update_option( self::OPTION, $updated_options );
	}

	/**
	 * Moves the options of earlier versions into bicbOptions and deletes them. It runs once: it always saves
	 * bicbOptions, also when there was nothing to move.
	 *
	 * @return array The saved options.
	 */
	private static function migrate() {
		$options	= self::defaults();
		$old		= get_option( 'bicb_options', [] );
		$old		= is_array( $old ) ? $old : [];

		if ( isset( $old['delete_data_on_uninstall'] ) ) {
			$options['deleteDataOnUninstall'] = (bool) $old['delete_data_on_uninstall'];
		}
		if ( isset( $old['google_fonts'] ) ) {
			$options['googleFonts'] = (bool) $old['google_fonts'];
		}

		$favorites = get_option( 'bicbFavoritesTemplates', null );
		if ( is_array( $favorites ) ) {
			foreach ( [ 'patterns', 'pages' ] as $type ) {
				$options['favoriteTemplates'][ $type ] = array_values( array_unique( array_map( 'absint', (array) ( $favorites[ $type ] ?? [] ) ) ) );
			}
		}

		$options['templateConsent'] = (bool) get_option( 'bicb_template_consent', false );

		update_option( self::OPTION, $options );

		foreach ( self::LEGACY_OPTIONS as $name ) {
			delete_option( $name );
		}

		return $options;
	}

	/**
	 * Saves the "delete data on uninstall" option via AJAX.
	 *
	 * @return void
	 */
	public function saveUninstallOption() {
		check_ajax_referer( 'bicbSaveUninstallOption', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'b-carousel-block' ) );
		}

		$enabled = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		self::updateOptions( [ 'deleteDataOnUninstall' => $enabled ] );

		wp_send_json_success( [
			'enabled' => $enabled,
			'message' => $enabled
				? __( 'All plugin data will be deleted when uninstalled.', 'b-carousel-block' )
				: __( 'Plugin data will be preserved when uninstalled.', 'b-carousel-block' )
		] );
	}

	/**
	 * Whether data is deleted when the plugin is uninstalled ("Delete data on uninstall" on the Settings page).
	 *
	 * @return bool
	 */
	public static function deleteDataOnUninstall() {
		return (bool) self::getOptions()['deleteDataOnUninstall'];
	}

	/**
	 * Whether an administrator allowed fonts to load from Google Fonts ("Load Google Fonts" on the Settings page).
	 *
	 * @return bool
	 */
	public static function googleFonts() {
		return (bool) self::getOptions()['googleFonts'];
	}

	/**
	 * Saves the "Load Google Fonts" option via AJAX.
	 *
	 * @return void
	 */
	public function saveGoogleFonts() {
		check_ajax_referer( 'bicbSaveGoogleFonts', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'b-carousel-block' ) );
		}

		$enabled = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		self::updateOptions( [ 'googleFonts' => $enabled ] );

		wp_send_json_success( [
			'enabled' => $enabled,
			'message' => $enabled
				? __( 'Google Fonts are on. Fonts chosen in the carousels now load from Google.', 'b-carousel-block' )
				: __( 'Google Fonts are off. Nothing is loaded from Google.', 'b-carousel-block' )
		] );
	}
}
new Options();
