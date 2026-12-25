<?php
/**
 * Brings a post's pictures into the Media Library.
 *
 * A blog's pictures live on its old platform's servers, and they stop working
 * when the old account is closed. Every picture is therefore copied here, and
 * the post points at the copy.
 *
 * Fetching happens only during an import somebody has started, only over http
 * and https, and through WordPress's own safe request function, which refuses
 * addresses on this server and on private networks. A picture that cannot be
 * fetched keeps its old address, so nothing is lost from the post.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports pictures from the web.
 */
class Ecbimp_Media {

	/**
	 * Attachment meta holding the address a picture came from.
	 */
	const SOURCE_KEY = '_ecbimp_image_source';

	/**
	 * Post and attachment meta holding the import they belong to.
	 */
	const BATCH_KEY = '_ecbimp_batch';

	/**
	 * Largest picture accepted, in bytes.
	 */
	const MAX_BYTES = 33554432;

	/**
	 * File extensions for the picture types WordPress accepts.
	 *
	 * @var array
	 */
	private static $extensions = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);

	/**
	 * Copy one picture into the Media Library, or find the copy this import
	 * already made.
	 *
	 * @param string $url   Address of the picture.
	 * @param string $batch Import id.
	 * @param string $alt   Alternative text.
	 * @return array|false Array with id and url, or false.
	 */
	public static function import( $url, $batch, $alt = '' ) {

		$url = trim( (string) $url );

		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return false;
		}

		$existing = self::find( $url, $batch );

		if ( $existing ) {
			return $existing;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		// download_url() fetches through wp_safe_remote_get(), which will not
		// follow an address pointing at this server or a private network.
		// The size limit applies while downloading, not only afterwards.
		$limit = function ( $args ) {
			$args['limit_response_size'] = self::MAX_BYTES + 1;
			return $args;
		};

		add_filter( 'http_request_args', $limit );
		$temp = download_url( $url, 15 );
		remove_filter( 'http_request_args', $limit );

		if ( is_wp_error( $temp ) ) {
			return false;
		}

		$size = (int) filesize( $temp );

		if ( $size < 1 || $size > self::MAX_BYTES ) {
			wp_delete_file( $temp );
			return false;
		}

		// Whatever the address says, the bytes have to be a picture, and its
		// real type decides the file extension: image services often send a
		// WebP for an address ending in .jpg.
		$measured = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $temp ) : @getimagesize( $temp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$mime     = is_array( $measured ) && ! empty( $measured['mime'] ) ? strtolower( $measured['mime'] ) : '';

		if ( ! isset( self::$extensions[ $mime ] ) ) {
			wp_delete_file( $temp );
			return false;
		}

		$name = self::file_name( $url, self::$extensions[ $mime ] );

		// The site has to allow this type of file.
		$allowed = wp_check_filetype( $name );

		if ( empty( $allowed['type'] ) ) {
			wp_delete_file( $temp );
			return false;
		}

		$file = array(
			'name'     => $name,
			'tmp_name' => $temp,
		);

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// media_handle_sideload() moves the file into the uploads folder,
		// creates the attachment and its sizes, and removes the temporary
		// file if anything fails.
		$id = media_handle_sideload( $file, 0, self::title_from_name( $name ) );

		if ( is_wp_error( $id ) ) {
			if ( file_exists( $temp ) ) {
				wp_delete_file( $temp );
			}
			return false;
		}

		if ( '' !== trim( (string) $alt ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}

		update_post_meta( $id, self::SOURCE_KEY, $url );
		update_post_meta( $id, self::BATCH_KEY, $batch );

		return array(
			'id'  => (int) $id,
			'url' => wp_get_attachment_url( $id ),
		);
	}

	/**
	 * The copy of a picture this import already made.
	 *
	 * @param string $url   Address of the picture.
	 * @param string $batch Import id.
	 * @return array|false
	 */
	private static function find( $url, $batch ) {

		$found = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'       => array(
					array(
						'key'   => self::SOURCE_KEY,
						'value' => $url,
					),
					array(
						'key'   => self::BATCH_KEY,
						'value' => $batch,
					),
				),
			)
		);

		if ( ! $found ) {
			return false;
		}

		return array(
			'id'  => (int) $found[0],
			'url' => wp_get_attachment_url( (int) $found[0] ),
		);
	}

	/**
	 * A file name for a picture, from its address.
	 *
	 * Image services hide the real name: Substack's addresses end in the
	 * original address, encoded; others put it in the query string. The
	 * innermost name that looks like a file is used.
	 *
	 * @param string $url       Address.
	 * @param string $extension Extension for the real file type.
	 * @return string
	 */
	public static function file_name( $url, $extension ) {

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = rawurldecode( rawurldecode( $path ) );
		$name = basename( str_replace( '\\', '/', $path ) );
		$name = preg_replace( '/[?#].*$/', '', $name );
		$name = pathinfo( $name, PATHINFO_FILENAME );
		$name = sanitize_title( $name );

		if ( '' === $name || strlen( $name ) < 3 || preg_match( '/^[a-f0-9\-]{30,}$/', $name ) ) {
			$name = 'picture-' . substr( md5( $url ), 0, 10 );
		}

		return substr( $name, 0, 80 ) . '.' . $extension;
	}

	/**
	 * A readable title from a file name.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	public static function title_from_name( $name ) {

		$title = pathinfo( $name, PATHINFO_FILENAME );
		$title = str_replace( array( '-', '_' ), ' ', $title );
		$title = preg_replace( '/\s+/', ' ', $title );

		return ucfirst( trim( $title ) );
	}
}
