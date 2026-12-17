<?php
namespace BICB\Templates;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

require_once BICB_DIR_PATH . '/includes/Templates/Image.php';

/**
 * Template Library: AJAX endpoints the editor's library modal calls.
 *
 * The templates come from the bPlugins template server (see "External services" in readme.txt).
 * Nothing is requested from it until an administrator has connected the library on this site,
 * and the requests carry no site URL.
 */
class Templates {
	// The connection and the favorites are kept in bicbOptions (\BICB\Options): templateConsent and favoriteTemplates.

	/**
	 * This plugin's slug in the template library.
	 */
	const PLUGIN = 'b-carousel-block';

	/**
	 * How long the category list and the counts are kept, in seconds (12 hours).
	 */
	const CACHE_TTL = 43200;

	/**
	 * Registers the AJAX handlers.
	 */
	public function __construct() {
		add_action( 'wp_ajax_bicb_template_consent', [$this, 'bicb_template_consent'] );
		add_action( 'wp_ajax_bicb_templates_main', [$this, 'bicb_templates_main'] );
		add_action( 'wp_ajax_bicb_templates', [$this, 'bicb_templates'] );
		add_action( 'wp_ajax_bicb_template_import', [$this, 'bicb_template_import'] );
		add_action( 'wp_ajax_bicb_template_counts', [$this, 'bicb_template_counts'] );
		add_action( 'wp_ajax_bicb_template_favorites', [$this, 'bicb_template_favorites'] );
	}

	/**
	 * A posted template type, limited to the types the library has.
	 *
	 * @param string $type Posted value.
	 * @return string patterns or pages.
	 */
	private static function sanitize_type( $type ) {
		return 'pages' === $type ? 'pages' : 'patterns';
	}

	/**
	 * Sends the library's categories for one template type.
	 *
	 * @return void
	 */
	public function bicb_templates_main(){
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if( !wp_verify_nonce( $nonce, 'bicb_template' )){
			wp_send_json_error( __( 'Invalid Request', 'b-carousel-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'b-carousel-block' ) );
		}

		self::require_consent();

		$type = self::sanitize_type( sanitize_key( wp_unslash( $_POST['type'] ?? 'patterns' ) ) );
		$typeFilter = $type . '-category';
		$cacheKey = 'bicb_templates_main_' . $type;

		$body = get_transient( $cacheKey );

		if ( ! is_object( $body ) ) {
			$body = self::request( "taxonomy/taxonomies/plugin,type,{$typeFilter}" );

			// Filter categories to only include those that have templates for this plugin
			if ( $body && isset( $body->{$typeFilter} ) && is_array( $body->{$typeFilter} ) ) {
				$categoryFilter = $this->get_plugin_categories( $type );
				$body->{$typeFilter} = array_values( array_filter( $body->{$typeFilter}, function( $cat ) use ( $categoryFilter ) {
					return isset( $cat->name ) && in_array( $cat->name, $categoryFilter, true );
				} ) );
			}

			if ( ! $body ) {
				wp_send_json_error( __( 'Could not load the templates.', 'b-carousel-block' ) );
			}

			set_transient( $cacheKey, $body, self::CACHE_TTL );
		}

		wp_send_json_success( $body );
	}

	/**
	 * Fetches this plugin's template categories from the library API.
	 *
	 * @param string $type patterns or pages.
	 * @return array
	 */
	private function get_plugin_categories( $type ) {
		$body = self::request( 'blocks', [
			'type'		=> $type,
			'start'		=> 0,
			'limit'		=> 1000,
			'plugin'	=> self::PLUGIN,
			'fields'	=> 'category',
		] );

		if ( ! $body || ! isset( $body->patterns ) || ! is_array( $body->patterns ) ) {
			return [];
		}

		$categories = [];
		foreach ( $body->patterns as $pattern ) {
			if ( isset( $pattern->category ) && is_array( $pattern->category ) ) {
				$categories = array_merge( $categories, $pattern->category );
			}
		}

		return array_unique( $categories );
	}

	/**
	 * Sends one page of templates.
	 *
	 * @return void
	 */
	public function bicb_templates(){
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if( !wp_verify_nonce( $nonce, 'bicb_template' )){
			wp_send_json_error( __( 'Invalid Request', 'b-carousel-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'b-carousel-block' ) );
		}

		self::require_consent();

		$type = self::sanitize_type( sanitize_key( wp_unslash( $_POST['type'] ?? 'patterns' ) ) );
		$category = sanitize_text_field( wp_unslash( $_POST['category'] ?? 'all' ) );
		$pageNumber = max( 1, absint( wp_unslash( $_POST['pageNumber'] ?? 1 ) ) );
		$perPage = min( 100, max( 1, absint( wp_unslash( $_POST['perPage'] ?? 12 ) ) ) );
		$start = $pageNumber - 1;
		$search = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );

		$body = self::request( 'blocks', [
			'type'		=> $type,
			'start'		=> $start,
			'end'		=> $pageNumber,
			'limit'		=> $perPage,
			'plugin'	=> self::PLUGIN,
			'category'	=> $category,
			'keywords'	=> $search,
			'fields'	=> 'ID,category,keywords,original_content,thumbnail,title,type,url,preview_url',
		] );

		if ( null === $body ) {
			wp_send_json_error( __( 'Could not load the templates.', 'b-carousel-block' ) );
		}

		// A template tagged "pro" is built with options that only exist in the separate Pro plugin,
		// so this plugin lists it (title, thumbnail, demo link) and never passes its markup on.
		if ( isset( $body->patterns ) && is_array( $body->patterns ) ) {
			foreach ( $body->patterns as $template ) {
				if ( self::is_pro_template( $template ) ) {
					unset( $template->original_content );
				}
			}
		}

		wp_send_json_success( $body );
	}

	/**
	 * Imports a template. The markup is never read from the request: the editor sends the
	 * template's ID, and when the user may upload files the template is fetched from the library
	 * here and its images are copied into the media library. Otherwise the answer carries no
	 * markup and the editor inserts the copy it already holds.
	 *
	 * @return void
	 */
	public function bicb_template_import(){
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if( !wp_verify_nonce( $nonce, 'bicb_template' )){
			wp_send_json_error( __( 'Invalid Request', 'b-carousel-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'b-carousel-block' ) );
		}

		// Importing fetches the template and its images, so it waits for the connection like the rest of the library.
		self::require_consent();

		$pattern_id = absint( wp_unslash( $_POST['id'] ?? 0 ) );

		if ( ! $pattern_id ) {
			wp_send_json_error( __( 'Invalid Request', 'b-carousel-block' ) );
		}

		$markup = '';

		// Sideloading copies the template's images into the media library, so it is limited to
		// users who may upload. Everyone else gets the template with its original image URLs.
		if ( current_user_can( 'upload_files' ) ) {
			$template = self::find_template( $pattern_id, self::sanitize_type( sanitize_key( wp_unslash( $_POST['type'] ?? 'patterns' ) ) ) );

			if ( $template && self::is_pro_template( $template ) && ! self::pro_templates_allowed() ) {
				wp_send_json_error( __( 'This template cannot be imported here.', 'b-carousel-block' ) );
			}

			if ( $template && ! empty( $template->original_content ) && is_string( $template->original_content ) ) {
				try {
					$markup = Image::instance()->maybe_import_images( $template->original_content, self::image_hosts() );
				} catch ( \Throwable $th ) {
					$markup = $template->original_content;
				}
			}
		}

		$this->track_event( 'download', $pattern_id );

		// An empty answer makes the editor insert its own copy of the template.
		wp_send_json_success( $markup );
	}

	/**
	 * Sends the template counts per category.
	 *
	 * @return void
	 */
	public function bicb_template_counts(){
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if( !wp_verify_nonce( $nonce, 'bicb_template' )){
			wp_send_json_error( __( 'Invalid Request', 'b-carousel-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'b-carousel-block' ) );
		}

		self::require_consent();

		$type = self::sanitize_type( sanitize_key( wp_unslash( $_POST['type'] ?? 'patterns' ) ) );
		$cacheKey = 'bicb_templates_counts_' . $type;

		$counts = get_transient( $cacheKey );

		if ( is_array( $counts ) ) {
			wp_send_json_success( $counts );
		}

		// Fetch all templates for this plugin to count free/pro per category
		$body = self::request( 'blocks', [
			'type'		=> $type,
			'start'		=> 0,
			'end'		=> 10000,
			'limit'		=> 10000,
			'plugin'	=> self::PLUGIN,
			'fields'	=> 'ID,category',
		] );

		if ( null === $body ) {
			wp_send_json_error( __( 'Failed to fetch templates', 'b-carousel-block' ) );
		}

		// Count free/pro per category
		$counts = [
			'all' => 0,
			'free' => 0,
			'pro' => 0,
			'categories' => []
		];

		$templates = isset( $body->patterns ) && is_array( $body->patterns ) ? $body->patterns : [];

		foreach ( $templates as $template ) {
			$proTemplate = self::is_pro_template( $template );

			// Count in all
			$counts['all']++;
			if ( $proTemplate ) {
				$counts['pro']++;
			} else {
				$counts['free']++;
			}

			// Count per category
			if ( isset( $template->category ) && is_array( $template->category ) ) {
				foreach ( $template->category as $cat ) {
					if ( ! is_string( $cat ) || 'free' === $cat || 'pro' === $cat ) {
						continue;
					}

					if ( ! isset( $counts['categories'][$cat] ) ) {
						$counts['categories'][$cat] = [
							'total' => 0,
							'free' => 0,
							'pro' => 0
						];
					}
					$counts['categories'][$cat]['total']++;
					if ( $proTemplate ) {
						$counts['categories'][$cat]['pro']++;
					} else {
						$counts['categories'][$cat]['free']++;
					}
				}
			}
		}

		set_transient( $cacheKey, $counts, self::CACHE_TTL );

		wp_send_json_success( $counts );
	}

	/**
	 * Reads or updates the favourite templates. The option name is fixed: the posted `prefix`
	 * the library sends along is ignored.
	 *
	 * @return void
	 */
	public function bicb_template_favorites(){
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if( !wp_verify_nonce( $nonce, 'bicb_template' )){
			wp_send_json_error( __( 'Invalid Request', 'b-carousel-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'b-carousel-block' ) );
		}

		$empty = [ 'patterns' => [], 'pages' => [] ];

		// Save when a favorites payload is posted, then return the current state
		if ( isset( $_POST['favorites'] ) ) {
			$before = \BICB\Options::getOptions()['favoriteTemplates'];

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a JSON string, and every decoded value is hard-cast through absint() below.
			$raw = json_decode( wp_unslash( $_POST['favorites'] ), true );
			$raw = is_array( $raw ) ? $raw : [];

			$favorites = [
				'patterns'	=> array_values( array_unique( array_map( 'absint', (array) ( $raw['patterns'] ?? [] ) ) ) ),
				'pages'		=> array_values( array_unique( array_map( 'absint', (array) ( $raw['pages'] ?? [] ) ) ) ),
			];

			\BICB\Options::updateOptions( [ 'favoriteTemplates' => $favorites ] );

			// Tell the pattern library which templates were added or removed.
			foreach ( [ 'patterns', 'pages' ] as $favType ) {
				$was = array_map( 'absint', (array) ( $before[ $favType ] ?? [] ) );

				foreach ( array_diff( $favorites[ $favType ], $was ) as $id ) {
					$this->track_event( 'favorite', $id );
				}

				foreach ( array_diff( $was, $favorites[ $favType ] ) as $id ) {
					$this->track_event( 'unfavorite', $id );
				}
			}
		}

		wp_send_json_success( wp_parse_args( (array) \BICB\Options::getOptions()['favoriteTemplates'], $empty ) );
	}

	/**
	 * Connects or disconnects the library. Only an administrator decides whether this site may
	 * contact the template server; it is off until they turn it on.
	 *
	 * @return void
	 */
	public function bicb_template_consent(){
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if( !wp_verify_nonce( $nonce, 'bicb_template' )){
			wp_send_json_error( __( 'Invalid Request', 'b-carousel-block' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'b-carousel-block' ) );
		}

		$allow = '1' === sanitize_text_field( wp_unslash( $_POST['allow'] ?? '' ) );

		if ( $allow ) {
			\BICB\Options::updateOptions( [ 'templateConsent' => true ] );
		} else {
			\BICB\Options::updateOptions( [ 'templateConsent' => false ] );
			self::clear_cache();
		}

		wp_send_json_success( [ 'granted' => self::has_consent() ] );
	}

	/**
	 * Whether an administrator has connected the library on this site.
	 *
	 * @return bool
	 */
	public static function has_consent() {
		return (bool) \BICB\Options::getOptions()['templateConsent'];
	}

	/**
	 * Ends the request unless the library is connected, so nothing reaches the template server.
	 *
	 * @return void
	 */
	private static function require_consent() {
		if ( ! self::has_consent() ) {
			wp_send_json_error( __( 'The Template Library is not connected.', 'b-carousel-block' ) );
		}
	}

	/**
	 * Deletes the cached category lists and counts.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		foreach ( [ 'patterns', 'pages' ] as $type ) {
			delete_transient( 'bicb_templates_main_' . $type );
			delete_transient( 'bicb_templates_counts_' . $type );
		}
	}

	/**
	 * Whether a template is tagged "pro" in the library.
	 *
	 * @param object $template Template from the library API.
	 * @return bool
	 */
	private static function is_pro_template( $template ) {
		return isset( $template->category ) && is_array( $template->category ) && in_array( 'pro', $template->category, true );
	}

	/**
	 * Whether templates tagged "pro" may be imported. They are built with options that only exist
	 * in the separate Pro plugin, so this plugin never imports them.
	 *
	 * @return bool
	 */
	private static function pro_templates_allowed() {
		return false;
	}

	/**
	 * Finds one template, with its markup, in this plugin's part of the library. The library has
	 * no lookup by ID, so its pages are read until the template turns up.
	 *
	 * @param int    $pattern_id Template ID.
	 * @param string $type       patterns or pages.
	 * @return object|null
	 */
	private static function find_template( $pattern_id, $type ) {
		$limit = 100;

		for ( $start = 0; $start < 10; $start++ ) {
			$body = self::request( 'blocks', [
				'type'		=> $type,
				'start'		=> $start,
				'limit'		=> $limit,
				'plugin'	=> self::PLUGIN,
				'fields'	=> 'ID,category,original_content',
			] );

			if ( ! $body || ! isset( $body->patterns ) || ! is_array( $body->patterns ) ) {
				return null;
			}

			foreach ( $body->patterns as $template ) {
				if ( isset( $template->ID ) && absint( $template->ID ) === $pattern_id ) {
					return $template;
				}
			}

			if ( count( $body->patterns ) < $limit ) {
				return null;
			}
		}

		return null;
	}

	/**
	 * Hosts a template's images may be copied from: the template server only.
	 *
	 * @return string[]
	 */
	private static function image_hosts() {
		$hosts = [ 'templates.bplugins.com', (string) wp_parse_url( self::api_base(), PHP_URL_HOST ) ];

		/**
		 * Filters the hosts the Template Library copies images from when a template is imported.
		 *
		 * @param string[] $hosts Host names.
		 */
		return array_values( array_filter( array_unique( (array) apply_filters( 'bicb_templates_image_hosts', $hosts ) ) ) );
	}

	/**
	 * Base URL of the pattern library. Filterable so a local copy of the
	 * library can be used while developing.
	 *
	 * @return string
	 */
	private static function api_base() {
		return untrailingslashit( apply_filters( 'bicb_templates_api_base', 'https://templates.bplugins.com' ) );
	}

	/**
	 * What every request to the pattern library is sent with. WordPress adds the site URL to its
	 * default User-Agent; this one names the plugin and nothing about the site.
	 *
	 * @return array
	 */
	private static function request_args() {
		return [
			'timeout'		=> 15,
			'user-agent'	=> 'CarouselBlock/' . BICB_VERSION,
		];
	}

	/**
	 * Reads one route of the pattern library. Only called once the library is connected.
	 *
	 * @param string $route Route under the library's REST namespace.
	 * @param array  $query Query arguments; every value is URL-encoded.
	 * @return object|null The decoded body, or null when the request failed.
	 */
	private static function request( $route, $query = [] ) {
		if ( ! self::has_consent() ) {
			return null;
		}

		$url = self::api_base() . '/wp-json/gutenberg-templates/v1/' . $route;
		if ( $query ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), $url );
		}

		$response = wp_remote_get( $url, self::request_args() );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ) );

		return is_object( $body ) ? $body : null;
	}

	/**
	 * Whether the site owner agreed to share usage data.
	 *
	 * bicb_fs() is the Freemius SDK in Pro, and also in Free when another active
	 * plugin loads the full SDK - it knows if the site is registered and allows
	 * tracking. Otherwise it is freemius-lite, which keeps the opt-in in its
	 * accounts option: the site must have finished opting in (not skipped, not
	 * waiting on email confirmation) and still allow site and event tracking.
	 *
	 * @return bool
	 */
	private static function can_track() {
		if ( function_exists( 'bicb_fs' ) && method_exists( bicb_fs(), 'is_tracking_allowed' ) ) {
			$allowed = bicb_fs()->is_tracking_allowed();
		} else {
			$slug		= 'b-carousel-block';
			$accounts	= (array) get_option( 'fs_lite_accounts', [] );
			$data		= (array) ( $accounts['plugin_data'][ $slug ] ?? [] );
			$site		= (object) ( $accounts['sites'][ $slug ] ?? [] );

			$allowed = ! empty( $site->public_key )
				&& empty( ( (array) ( $data['is_anonymous'] ?? [] ) )['is'] )
				&& empty( $accounts['admin_notices'][ $slug ]['activation_pending'] )
				&& ! empty( $data['is_site_tracking_allowed'] )
				&& ! empty( $data['is_events_tracking_allowed'] );
		}

		return (bool) apply_filters( 'bicb_templates_tracking_allowed', $allowed );
	}

	/**
	 * Tell the pattern library about an import or a favourite change.
	 *
	 * Fire and forget: the request is non-blocking, so the user never waits
	 * for it, and a failure never affects the import. Nothing is sent unless
	 * the library is connected and the site owner opted in to usage tracking.
	 *
	 * @param string $event      download, favorite or unfavorite.
	 * @param int    $pattern_id Pattern ID from the library.
	 * @return void
	 */
	private function track_event( $event, $pattern_id ) {
		$pattern_id = absint( $pattern_id );

		if ( ! $pattern_id || ! self::has_consent() || ! self::can_track() ) {
			return;
		}

		wp_remote_post(
			self::api_base() . '/wp-json/gutenberg-templates/v1/track',
			array_merge(
				self::request_args(),
				[
					'blocking'	=> false,
					'timeout'	=> 2,
					'body'		=> [
						'event'		=> $event,
						'id'		=> $pattern_id,
						'plugin'	=> self::PLUGIN,
					],
				]
			)
		);
	}

}
new Templates();
