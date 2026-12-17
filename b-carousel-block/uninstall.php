<?php
/**
 * Uninstall handler for Carousel Block.
 *
 * Cleans up plugin data when the plugin is deleted from the admin.
 * Only runs if the user has opted in via the "Delete data on uninstall" setting.
 *
 * @package b-carousel-block
 */

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Everything the plugin stores is in bicbOptions. Earlier versions kept the uninstall choice in bicb_options.
$bicb_options = get_option( 'bicbOptions', false );
if ( is_array( $bicb_options ) ) {
	$bicb_delete_data = ! empty( $bicb_options['deleteDataOnUninstall'] );
} else {
	$bicb_legacy = get_option( 'bicb_options', [] );
	$bicb_delete_data = ! empty( $bicb_legacy['delete_data_on_uninstall'] );
}

if ( ! $bicb_delete_data ) {
	return;
}

// The other edition of Carousel Block uses the same options: keep the data while it is installed.
// Both editions share the text domain.
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$bicb_this_plugin = plugin_basename( __DIR__ . '/index.php' );
foreach ( get_plugins() as $bicb_plugin_file => $bicb_plugin_data ) {
	if ( $bicb_plugin_file !== $bicb_this_plugin && 'b-carousel-block' === ( $bicb_plugin_data['TextDomain'] ?? '' ) ) {
		return;
	}
}

// Saved carousels (the 'bicb' post type and its shortcode) belong to Carousel Block Pro; the free plugin has neither,
// so it leaves them alone. Pro's own uninstall deletes them.

// Delete the plugin's options: bicbOptions (settings, Template Library connection and favorites) and those of earlier versions.
foreach ( [ 'bicbOptions', 'bicb_options', 'bicbFavoritesTemplates', 'bicb_template_consent', 'bicb_onboarding_editor', 'bicb_onboarding_completed' ] as $bicb_option ) {
	delete_option( $bicb_option );
}
foreach ( [ 'patterns', 'pages' ] as $bicb_type ) { // Cached template categories and counts.
	delete_transient( 'bicb_templates_main_' . $bicb_type );
	delete_transient( 'bicb_templates_counts_' . $bicb_type );
}
