<?php
/**
 * Reads a blog into the staging table: from a web address, one feed page per
 * request, or from an uploaded file in one go.
 *
 * Somebody pasting their blog's address rarely knows its feed address, so the
 * feed is found the way a feed reader finds it: from the link in the page's
 * head, and failing that from the addresses the common platforms use.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The import in progress, and reading posts into it.
 */
class Ecbimp_Reader {

	/**
	 * Option holding the import in progress.
	 */
	const OPTION = 'ecbimp_batch';

	/**
	 * Most feed pages read for one blog.
	 */
	const MAX_PAGES = 500;

	/**
	 * Largest feed or page accepted, in bytes.
	 */
	const MAX_BYTES = 26214400;

	/**
	 * Post meta holding where an imported post came from.
	 */
	const SOURCE_KEY = '_ecbimp_source';

	/**
	 * The import in progress, or an empty array.
	 *
	 * @return array
	 */
	public static function batch() {
		$batch = get_option( self::OPTION, array() );
		return is_array( $batch ) && ! empty( $batch['id'] ) ? $batch : array();
	}

	/**
	 * Save the import in progress.
	 *
	 * @param array $batch Batch.
	 */
	public static function save( $batch ) {
		update_option( self::OPTION, $batch, false );
	}

	/**
	 * Forget the import in progress. Imported posts are not touched.
	 */
	public static function clear() {
		$batch = self::batch();
		if ( $batch ) {
			Ecbimp_Items::delete_batch( $batch['id'] );
		}
		delete_option( self::OPTION );
	}

	/**
	 * A new, empty import.
	 *
	 * @param string $kind   feed or substack.
	 * @param string $source Address or file name, for display.
	 * @return array
	 */
	private static function new_batch( $kind, $source ) {
		return array(
			'id'      => strtolower( wp_generate_password( 20, false, false ) ),
			'kind'    => $kind,
			'source'  => $source,
			'title'   => '',
			'site'    => '',
			'feed'    => '',
			'next'    => '',
			'mode'    => '',
			'page'    => 0,
			'state'   => 'reading',
			'notes'   => array(),
			'options' => array(),
			'started' => time(),
		);
	}

	/**
	 * What this server lacks for the importer to work, if anything.
	 *
	 * @return string Message, or an empty string when all is well.
	 */
	public static function problem() {

		if ( ! class_exists( 'DOMDocument' ) ) {
			return __( 'This server cannot read feeds, because the PHP extension "dom" is off. Ask your host to turn it on.', 'ecreate-blog-importer' );
		}

		// The version is recorded only when the table was created.
		if ( ! get_option( 'ecbimp_version' ) ) {
			return __( 'The importer could not create its table in the database, so it cannot work yet. Ask your host whether the database user may create tables, then reload this page to try again.', 'ecreate-blog-importer' );
		}

		return '';
	}

	/**
	 * Start reading a blog from its address. The reading itself happens in
	 * read_step(), one page per request.
	 *
	 * @param string $url Address somebody typed.
	 * @return array|WP_Error Batch.
	 */
	public static function start_url( $url ) {

		$url = self::normalise_url( $url );

		if ( ! $url ) {
			return new WP_Error( 'ecbimp_bad_url', __( 'Please enter the address of your blog or its feed, starting with https://', 'ecreate-blog-importer' ) );
		}

		self::clear();

		$batch         = self::new_batch( 'feed', $url );
		$batch['next'] = $url;
		self::save( $batch );

		return $batch;
	}

	/**
	 * Read an uploaded file: a Substack export ZIP, or a feed saved as a file.
	 *
	 * @param string $path Temporary path of the upload.
	 * @param string $name Original file name.
	 * @return array|WP_Error Batch.
	 */
	public static function from_file( $path, $name ) {

		$extension = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );

		// Every post of the blog is held in memory while it is stored.
		wp_raise_memory_limit( 'admin' );

		if ( 'zip' === $extension ) {
			$read = Ecbimp_Substack::read( $path );
			$kind = 'substack';
		} elseif ( in_array( $extension, array( 'xml', 'rss', 'atom', 'txt' ), true ) ) {
			global $wp_filesystem;
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( ! WP_Filesystem() || ! $wp_filesystem ) {
				return new WP_Error( 'ecbimp_filesystem', __( 'The uploaded file could not be read.', 'ecreate-blog-importer' ) );
			}
			$xml  = $wp_filesystem->get_contents( $path );
			$read = false === $xml ? new WP_Error( 'ecbimp_read', __( 'The uploaded file could not be read.', 'ecreate-blog-importer' ) ) : Ecbimp_Feed::parse( $xml );
			$kind = 'feed';
		} else {
			return new WP_Error( 'ecbimp_type', __( 'Upload a Substack export (.zip) or a feed file (.xml).', 'ecreate-blog-importer' ) );
		}

		if ( is_wp_error( $read ) ) {
			return $read;
		}

		if ( empty( $read['items'] ) ) {
			return new WP_Error( 'ecbimp_no_posts', __( 'No posts were found in this file.', 'ecreate-blog-importer' ) );
		}

		self::clear();

		$batch          = self::new_batch( $kind, sanitize_file_name( $name ) );
		$batch['title'] = isset( $read['title'] ) ? $read['title'] : '';
		$batch['site']  = isset( $read['link'] ) ? esc_url_raw( $read['link'] ) : '';

		self::store( $batch, $read['items'] );

		$batch['state'] = 'ready';
		$batch['notes'] = self::notes( $batch );
		self::save( $batch );

		return $batch;
	}

	/**
	 * Read the next page of the feed.
	 *
	 * @return array|WP_Error done (bool), added and found.
	 */
	public static function read_step() {

		$batch = self::batch();

		if ( ! $batch || 'reading' !== $batch['state'] ) {
			return new WP_Error( 'ecbimp_no_batch', __( 'There is nothing to read. Please start again.', 'ecreate-blog-importer' ) );
		}

		$first = 0 === (int) $batch['page'];
		$url   = $batch['next'];

		if ( $first ) {
			$found = self::discover( $url );
			if ( is_wp_error( $found ) ) {
				self::clear();
				return $found;
			}
			$batch['feed'] = $found['url'];
			$body          = $found['body'];
		} else {
			$body = self::fetch( $url );
			if ( is_wp_error( $body ) ) {
				// A page past the end usually answers "not found": the end.
				return self::finish( $batch, 0 );
			}
		}

		$feed = Ecbimp_Feed::parse( $body, $first ? $batch['feed'] : $url );

		if ( is_wp_error( $feed ) ) {
			if ( $first ) {
				self::clear();
				return $feed;
			}
			return self::finish( $batch, 0 );
		}

		++$batch['page'];

		if ( $first ) {
			$batch['title'] = $feed['title'];
			$batch['site']  = $feed['link'] ? esc_url_raw( $feed['link'] ) : self::origin( $batch['feed'] );
			$batch['mode']  = self::paging_mode( $feed, $batch['feed'] );
		}

		$added = self::store( $batch, $feed['items'] );

		// Work out the next page: the feed's own next link, or the paging
		// the platform is known to use.
		$next = '';

		if ( $feed['next'] && $feed['next'] !== $url ) {
			$next = $feed['next'];
		} elseif ( 'wordpress' === $batch['mode'] ) {
			$next = add_query_arg( 'paged', $batch['page'] + 1, $batch['feed'] );
		} elseif ( 'ghost' === $batch['mode'] ) {
			$next = trailingslashit( preg_replace( '#/rss(/\d+)?/?$#', '/rss', untrailingslashit( $batch['feed'] ) ) ) . ( $batch['page'] + 1 ) . '/';
		}

		if ( ! $added || ! $next || $batch['page'] >= self::MAX_PAGES ) {
			return self::finish( $batch, $added );
		}

		$batch['next'] = $next;
		self::save( $batch );

		return array(
			'done'  => false,
			'added' => $added,
			'found' => Ecbimp_Items::counts( $batch['id'] )['total'],
			'title' => $batch['title'],
		);
	}

	/**
	 * End the reading step.
	 *
	 * @param array $batch Batch.
	 * @param int   $added Posts added by the last page.
	 * @return array|WP_Error
	 */
	private static function finish( $batch, $added ) {

		$found = Ecbimp_Items::counts( $batch['id'] )['total'];

		if ( ! $found ) {
			self::clear();
			return new WP_Error( 'ecbimp_no_posts', __( 'The feed was found, but it has no posts in it.', 'ecreate-blog-importer' ) );
		}

		$batch['state'] = 'ready';
		$batch['next']  = '';
		$batch['notes'] = self::notes( $batch );
		self::save( $batch );

		return array(
			'done'  => true,
			'added' => $added,
			'found' => $found,
			'title' => $batch['title'],
		);
	}

	/**
	 * Put posts into the staging table, skipping ones already there and
	 * marking ones already imported to this site.
	 *
	 * @param array $batch Batch.
	 * @param array $items Posts read.
	 * @return int How many were added.
	 */
	private static function store( $batch, $items ) {

		$added = 0;

		foreach ( (array) $items as $item ) {

			$key = isset( $item['key'] ) ? trim( $item['key'] ) : '';

			if ( '' === $key ) {
				$key = ! empty( $item['link'] ) ? $item['link'] : md5( $item['title'] . '|' . $item['date'] );
			}

			if ( Ecbimp_Items::has_key( $batch['id'], $key ) ) {
				continue;
			}

			$content = isset( $item['content'] ) ? (string) $item['content'] : '';
			$exists  = self::imported_before( $key );

			Ecbimp_Items::add(
				array(
					'batch'        => $batch['id'],
					'source_key'   => $key,
					'title'        => $item['title'],
					'slug'         => isset( $item['slug'] ) ? $item['slug'] : '',
					'link'         => isset( $item['link'] ) ? $item['link'] : '',
					'pub_date'     => ! empty( $item['date'] ) ? $item['date'] : '',
					'author_name'  => isset( $item['author'] ) ? $item['author'] : '',
					'terms'        => isset( $item['terms'] ) ? $item['terms'] : array(),
					'content'      => $content,
					'excerpt'      => isset( $item['excerpt'] ) ? $item['excerpt'] : '',
					'cover'        => isset( $item['cover'] ) ? $item['cover'] : '',
					'audio'        => isset( $item['audio'] ) ? $item['audio'] : '',
					'was_draft'    => ! empty( $item['was_draft'] ),
					'summary_only' => ! empty( $item['summary_only'] ),
					'pictures'     => count( Ecbimp_Html::image_sources( $content ) ),
					'words'        => str_word_count( wp_strip_all_tags( $content ) ),
					'state'        => $exists ? Ecbimp_Items::EXISTS : Ecbimp_Items::WAITING,
					'note'         => $exists ? (string) $exists : '',
					// Already imported posts and unpublished drafts start unticked.
					'selected'     => ! $exists && empty( $item['was_draft'] ),
				)
			);

			++$added;
		}

		return $added;
	}

	/**
	 * The post this source was imported as before, if it still exists.
	 *
	 * @param string $key Source key.
	 * @return int Post id, or 0.
	 */
	public static function imported_before( $key ) {

		$found = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'meta_key'         => self::SOURCE_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => substr( (string) $key, 0, 191 ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Find the feed for an address: the address itself, the feed a page
	 * links to, or the address a known platform uses.
	 *
	 * @param string $url Address somebody typed.
	 * @return array|WP_Error url and body of the feed.
	 */
	public static function discover( $url ) {

		$tried = array();
		$first = self::fetch( $url );

		$tried[] = $url;

		if ( ! is_wp_error( $first ) && Ecbimp_Feed::looks_like_feed( $first ) ) {
			return array(
				'url'  => $url,
				'body' => $first,
			);
		}

		$candidates = array();

		if ( ! is_wp_error( $first ) ) {
			$candidates = self::linked_feeds( $first, $url );
		}

		$candidates = array_merge( $candidates, self::likely_feeds( $url ) );

		foreach ( array_unique( $candidates ) as $candidate ) {

			if ( in_array( $candidate, $tried, true ) || count( $tried ) > 9 ) {
				continue;
			}

			$tried[] = $candidate;
			$body    = self::fetch( $candidate );

			if ( ! is_wp_error( $body ) && Ecbimp_Feed::looks_like_feed( $body ) ) {
				return array(
					'url'  => $candidate,
					'body' => $body,
				);
			}
		}

		if ( is_wp_error( $first ) ) {
			return new WP_Error(
				'ecbimp_unreachable',
				sprintf(
					/* translators: %s: the reason the site could not be reached. */
					__( 'The address could not be reached: %s', 'ecreate-blog-importer' ),
					$first->get_error_message()
				)
			);
		}

		return new WP_Error( 'ecbimp_no_feed', __( 'This site has no RSS or Atom feed, so its posts cannot be read from here. Most blog platforms publish one; if yours does, paste the feed address (often ending in /feed or /rss).', 'ecreate-blog-importer' ) );
	}

	/**
	 * Feeds a web page announces in its head.
	 *
	 * @param string $html Page.
	 * @param string $url  Its address.
	 * @return array
	 */
	private static function linked_feeds( $html, $url ) {

		$found = array();

		if ( ! preg_match_all( '/<link\b[^>]*>/i', $html, $tags ) ) {
			return $found;
		}

		foreach ( $tags[0] as $tag ) {

			if ( ! preg_match( '/\brel\s*=\s*["\']?alternate/i', $tag ) || ! preg_match( '/\btype\s*=\s*["\']?application\/(rss|atom)\+xml/i', $tag ) ) {
				continue;
			}

			if ( ! preg_match( '/\bhref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $href ) ) {
				continue;
			}

			$address = html_entity_decode( end( $href ), ENT_QUOTES, 'UTF-8' );

			// The comments feed is not the posts.
			if ( preg_match( '#/comments/feed|comments#i', $address ) ) {
				continue;
			}

			$found[] = Ecbimp_Feed::absolute( $address, $url );
		}

		return $found;
	}

	/**
	 * Feed addresses the common platforms use, worth trying in turn.
	 *
	 * @param string $url Address somebody typed.
	 * @return array
	 */
	private static function likely_feeds( $url ) {

		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		$path  = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
		$root  = self::origin( $url );
		$list  = array();

		// Medium: medium.com/@name has its feed at medium.com/feed/@name.
		if ( 'medium.com' === $host && preg_match( '#^/(@[^/]+|[^/@][^/]*)#', $path, $match ) ) {
			$list[] = $root . '/feed/' . ltrim( $match[1], '/' );
		}

		if ( '' !== $path ) {
			$list[] = $root . $path . '/feed/';
			$list[] = $root . $path . '/rss/';
			$list[] = add_query_arg( 'format', 'rss', $root . $path );
		}

		$list[] = $root . '/feed/';
		$list[] = $root . '/rss/';
		$list[] = $root . '/blog-feed.xml';
		$list[] = $root . '/feed.xml';
		$list[] = $root . '/atom.xml';

		return $list;
	}

	/**
	 * How the feed's later pages are reached, if it does not say itself.
	 *
	 * @param array  $feed Parsed first page.
	 * @param string $url  Feed address.
	 * @return string wordpress, ghost or an empty string.
	 */
	private static function paging_mode( $feed, $url ) {

		$generator = strtolower( $feed['generator'] );

		if ( false !== strpos( $generator, 'wordpress.org' ) || false !== strpos( $generator, 'wordpress.com' ) ) {
			return 'wordpress';
		}

		if ( false !== strpos( $generator, 'ghost' ) && preg_match( '#/rss/?$#', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			return 'ghost';
		}

		return '';
	}

	/**
	 * Notes for the review screen about what the source can and cannot give.
	 *
	 * @param array $batch Batch.
	 * @return array Keys of the notes that apply.
	 */
	private static function notes( $batch ) {

		$notes  = array();
		$counts = Ecbimp_Items::counts( $batch['id'] );
		$host   = strtolower( (string) wp_parse_url( $batch['feed'] ? $batch['feed'] : $batch['site'], PHP_URL_HOST ) );

		if ( $counts['summary_only'] ) {
			$notes[] = 'summary';
		}

		if ( 'feed' === $batch['kind'] && ( false !== strpos( $host, 'substack.com' ) || false !== strpos( strtolower( $batch['title'] . ' ' . $batch['feed'] ), 'substack' ) ) ) {
			$notes[] = 'substack';
		} elseif ( 'feed' === $batch['kind'] && false !== strpos( $host, 'medium.com' ) ) {
			$notes[] = 'medium';
		} elseif ( 'feed' === $batch['kind'] && '' === $batch['mode'] && 1 === (int) $batch['page'] && in_array( $counts['total'], array( 10, 15, 20, 25, 50 ), true ) ) {
			// One page of a round size, with no way to ask for more: the feed
			// probably holds only the latest posts.
			$notes[] = 'partial';
		}

		return $notes;
	}

	/**
	 * Fetch an address, refusing anything on this server or a private
	 * network.
	 *
	 * @param string $url Address.
	 * @return string|WP_Error Body.
	 */
	public static function fetch( $url ) {

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 25,
				'redirection'         => 5,
				'limit_response_size' => self::MAX_BYTES,
				'user-agent'          => 'WordPress/' . get_bloginfo( 'version' ) . '; Ecreate Blog Importer/' . ECBIMP_VERSION,
				'headers'             => array( 'Accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.9, text/html;q=0.8, */*;q=0.5' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			return new WP_Error(
				'ecbimp_http',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'the site answered with error %d.', 'ecreate-blog-importer' ),
					$code
				)
			);
		}

		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * A typed address made usable: a scheme added when missing.
	 *
	 * @param string $url Address.
	 * @return string Empty when it is not a web address.
	 */
	public static function normalise_url( $url ) {

		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}

		$url = esc_url_raw( $url, array( 'http', 'https' ) );

		if ( ! $url || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Scheme and host of an address.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function origin( $url ) {

		$parts = wp_parse_url( (string) $url );

		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		return $parts['scheme'] . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}
}
