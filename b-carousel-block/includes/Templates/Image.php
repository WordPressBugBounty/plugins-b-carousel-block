<?php
namespace BICB\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copies a template's images into the media library and rewrites its markup to use them.
 *
 * Only images on the template server's hosts are copied; every other URL in the markup is left
 * as it is. A copied file must be a real image: WordPress checks its contents and extension
 * before it is added to the media library.
 */
class Image {
	/**
	 * Attachment IDs already imported or reused during this request.
	 *
	 * @var array
	 */
	private $already_imported_ids = array();

	/**
	 * Shared instance.
	 *
	 * @var Image|null
	 */
	private static $instance = null;

	/**
	 * Nothing to set up.
	 */
	public function __construct() {
	}

	/**
	 * Imports the images in a template's markup that are on an allowed host and swaps in the local URLs.
	 *
	 * @param string   $content Template markup.
	 * @param string[] $hosts   Hosts images may be copied from.
	 * @return string
	 */
	public function maybe_import_images( $content, $hosts = array() ) {
		$content = (string) $content;
		$hosts   = array_map( 'strtolower', (array) $hosts );

		if ( '' === $content || empty( $hosts ) ) {
			return $content;
		}

		// Inside block attributes quotes are written as \u0022, so a URL may start right after one (no word
		// boundary) and ends at a quote or a backslash.
		preg_match_all( '#https?://[^\s"\'<>()\\\\,]+#i', $content, $match );

		$all_links = array_unique( $match[0] );

		if ( empty( $all_links ) ) {
			return $content;
		}

		$link_mapping	= array();

		foreach ( $all_links as $link ) {
			if (
				! $this->is_valid_image( $link, $hosts ) ||
				false !== strpos( $link, '-150x' ) ||
				false !== strpos( $link, '-300x' ) ||
				false !== strpos( $link, '-1024x' )
			) {
				continue;
			}

			$downloaded_image = $this->import(
				array(
					'url'	=> $link,
					'id'	=> 0,
				)
			);

			if ( ! empty( $downloaded_image['url'] ) && $downloaded_image['url'] !== $link ) {
				$link_mapping[ $link ] = $downloaded_image['url'];
			}
		}

		foreach ( $link_mapping as $old_url => $new_url ) {
			$old_url = (string) $old_url;
			$content = str_replace( $old_url, $new_url, $content );

			$old_url = str_replace( '/', '/\\', $old_url );
			$new_url = str_replace( '/', '/\\', $new_url );
			$content = str_replace( $old_url, $new_url, $content );
		}
		return $content;
	}

	/**
	 * Finds an earlier import of the same image.
	 *
	 * @param array $attachment Remote image with `url`.
	 * @return array Status and attachment.
	 */
	private function get_saved_image( $attachment ) {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- looks up an attachment by the hash it was imported with; runs only while a template is imported.
		$post_id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_bicb_templates_image_hash' AND meta_value = %s LIMIT 1", $this->get_hash_image( $attachment['url'] ) ) );

		if ( empty( $post_id ) ) {
			$filename = $this->get_file_name( $attachment['url'] );

			if ( '' !== $filename ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reuses an attachment of the same file name; runs only while a template is imported.
				$post_id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1", '%/' . $wpdb->esc_like( $filename ) . '%' ) );
			}
		}

		if ( $post_id && wp_get_attachment_url( $post_id ) ) {
			$new_attachment = array(
				'id'	=> (int) $post_id,
				'url'	=> wp_get_attachment_url( $post_id ),
			);
			$this->already_imported_ids[] = (int) $post_id;

			return array(
				'status'		=> true,
				'attachment'	=> $new_attachment,
			);
		}

		return array(
			'status'		=> false,
			'attachment'	=> $attachment,
		);
	}

	/**
	 * Sideloads one image, or reuses an earlier import of it.
	 *
	 * The image is downloaded to a temporary file and handed to media_handle_sideload(), which
	 * checks that it really is an image of an allowed type before it is added to the media
	 * library. On any failure the temporary file is deleted and the remote URL is kept.
	 *
	 * @param array $attachment Remote image with `url`.
	 * @return array Local attachment with `id` and `url`, or the remote one when it could not be copied.
	 */
	public function import( $attachment ) {

		$saved_image = $this->get_saved_image( $attachment );

		if ( $saved_image['status'] ) {
			return $saved_image['attachment'];
		}

		$filename = $this->get_file_name( $attachment['url'] );

		if ( '' === $filename ) {
			return $attachment;
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		// Like download_url(), but with a User-Agent that names the plugin and not the site, and no
		// redirects, so the file comes from the allowed host itself.
		$tmp_file = wp_tempnam( $filename );

		if ( ! $tmp_file ) {
			return $attachment;
		}

		$response = wp_safe_remote_get(
			$attachment['url'],
			array(
				'timeout'		=> 60,
				'redirection'	=> 0,
				'stream'		=> true,
				'filename'		=> $tmp_file,
				'user-agent'	=> 'CarouselBlock/' . ( defined( 'BICB_VERSION' ) ? BICB_VERSION : '' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			wp_delete_file( $tmp_file );
			return $attachment;
		}

		$file = array(
			'name'		=> $filename,
			'tmp_name'	=> $tmp_file,
		);

		$post_id = media_handle_sideload( $file, 0, null, array( 'post_title' => $filename ) );

		if ( is_wp_error( $post_id ) ) {
			if ( file_exists( $tmp_file ) ) {
				wp_delete_file( $tmp_file );
			}
			return $attachment;
		}

		update_post_meta( $post_id, '_bicb_templates_image_hash', $this->get_hash_image( $attachment['url'] ) );

		$new_attachment = array(
			'id'	=> $post_id,
			'url'	=> wp_get_attachment_url( $post_id ),
		);

		$this->already_imported_ids[] = $post_id;

		return $new_attachment;
	}

	/**
	 * Key an imported image is remembered by.
	 *
	 * @param string $attachment_url Remote image URL.
	 * @return string
	 */
	public function get_hash_image( $attachment_url ) {
		return sha1( $attachment_url );
	}

	/**
	 * Shared instance.
	 *
	 * @return Image
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * A safe file name for a remote image, from its URL path.
	 *
	 * @param string $url Remote image URL.
	 * @return string
	 */
	private function get_file_name( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		return sanitize_file_name( wp_basename( $path ) );
	}

	/**
	 * Whether a URL is a jpg, png, gif or webp image over https on one of the allowed hosts.
	 *
	 * @param string   $link  URL.
	 * @param string[] $hosts Allowed hosts, lower case.
	 * @return bool
	 */
	public function is_valid_image( $link = '', $hosts = array() ) {
		$parts = wp_parse_url( $link );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['path'] ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) ) {
			return false;
		}

		if ( ! in_array( strtolower( $parts['host'] ), (array) $hosts, true ) ) {
			return false;
		}

		return (bool) preg_match( '/\.(jpe?g|png|gif|webp)$/i', $parts['path'] );
	}
}
