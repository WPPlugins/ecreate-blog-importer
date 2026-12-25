<?php
/**
 * Creates posts from the staging table, and takes them away again.
 *
 * A post is imported over one or more requests: first its pictures, a few at
 * a time so a slow image server cannot run into the host's time limit, then
 * the post itself. The pictures already copied are remembered in the staging
 * row, so a request that times out loses nothing.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports and undoes posts.
 */
class Ecbimp_Import {

	/**
	 * Post meta holding the post's address on the old site.
	 */
	const LINK_KEY = '_ecbimp_link';

	/**
	 * Seconds of picture copying allowed in one request.
	 */
	const TIME_BUDGET = 8;

	/**
	 * The import choices, with defaults filled in.
	 *
	 * @param array $options Choices from the screen.
	 * @return array
	 */
	public static function options( $options ) {

		$options = wp_parse_args(
			(array) $options,
			array(
				'status'   => 'original',
				'category' => 0,
				'terms'    => true,
				'featured' => true,
				'pictures' => true,
			)
		);

		$options['status']   = 'draft' === $options['status'] ? 'draft' : 'original';
		$options['category'] = absint( $options['category'] );
		$options['terms']    = (bool) $options['terms'];
		$options['featured'] = (bool) $options['featured'];
		$options['pictures'] = (bool) $options['pictures'];

		return $options;
	}

	/**
	 * Do the next piece of work on one post.
	 *
	 * @param int   $item_id Staging row id.
	 * @param array $batch   The import in progress.
	 * @return array|WP_Error done (bool), and post_id once done.
	 */
	public static function step( $item_id, $batch ) {

		$item = Ecbimp_Items::get( $item_id );

		if ( ! $item || $item['batch'] !== $batch['id'] ) {
			return new WP_Error( 'ecbimp_missing', __( 'This post is no longer waiting to be imported.', 'ecreate-blog-importer' ) );
		}

		if ( Ecbimp_Items::IMPORTED === $item['state'] ) {
			return array(
				'done'    => true,
				'post_id' => (int) $item['post_ref'],
			);
		}

		$options = self::options( isset( $batch['options'] ) ? $batch['options'] : array() );

		if ( $options['pictures'] ) {
			$waiting = self::copy_pictures( $item, $batch['id'] );
			if ( $waiting ) {
				return array(
					'done'    => false,
					'waiting' => $waiting,
				);
			}

			// Read the row again: it now holds the copies just made.
			$item = Ecbimp_Items::get( $item_id );
		}

		$post_id = self::create( $item, $batch, $options );

		if ( is_wp_error( $post_id ) ) {
			Ecbimp_Items::update(
				$item_id,
				array(
					'state' => Ecbimp_Items::FAILED,
					'note'  => $post_id->get_error_message(),
				)
			);
			return $post_id;
		}

		Ecbimp_Items::update(
			$item_id,
			array(
				'state'    => Ecbimp_Items::IMPORTED,
				'post_ref' => $post_id,
				'note'     => '',
			)
		);

		return array(
			'done'    => true,
			'post_id' => $post_id,
		);
	}

	/**
	 * Copy the post's pictures that are not yet copied, until the time for
	 * this request runs out.
	 *
	 * @param array  $item  Staging row.
	 * @param string $batch Import id.
	 * @return int How many pictures are still to do.
	 */
	private static function copy_pictures( $item, $batch ) {

		$sources = Ecbimp_Html::image_sources( $item['content'] );

		if ( $item['cover'] && ! in_array( $item['cover'], $sources, true ) ) {
			array_unshift( $sources, $item['cover'] );
		}

		$media   = $item['media'];
		$started = microtime( true );
		$waiting = 0;
		$changed = false;

		foreach ( $sources as $src ) {

			if ( array_key_exists( $src, $media ) ) {
				continue;
			}

			// At least one picture per request, then as many as fit.
			if ( $changed && microtime( true ) - $started > self::TIME_BUDGET ) {
				++$waiting;
				continue;
			}

			// False is remembered too, so a picture that cannot be fetched is
			// not tried again on every request.
			$media[ $src ] = Ecbimp_Media::import( $src, $batch );
			$changed       = true;
		}

		if ( $changed ) {
			Ecbimp_Items::update( $item['item_id'], array( 'media' => wp_json_encode( $media ) ) );
		}

		return $waiting;
	}

	/**
	 * Create the post.
	 *
	 * @param array $item    Staging row.
	 * @param array $batch   The import in progress.
	 * @param array $options Import choices.
	 * @return int|WP_Error Post id.
	 */
	private static function create( $item, $batch, $options ) {

		Ecbimp_Html::$images = array_filter( $item['media'] );

		$content = Ecbimp_Html::to_blocks( $item['content'] );

		Ecbimp_Html::$images = array();

		// A podcast episode starts with its audio.
		if ( $item['audio'] ) {
			$content = Ecbimp_Blocks::join( array( Ecbimp_Blocks::audio( $item['audio'] ), $content ) );
		}

		// Another site's markup is never trusted, whoever runs the import.
		$content = wp_kses_post( $content );

		$title = '' !== $item['title'] ? $item['title'] : wp_trim_words( wp_strip_all_tags( $item['content'] ), 8, '' );

		$status = 'draft';

		if ( 'original' === $options['status'] && ! (int) $item['was_draft'] ) {
			$status = 'publish';
		}

		$post = array(
			'post_type'      => 'post',
			'post_title'     => $title,
			'post_content'   => $content,
			'post_excerpt'   => $item['excerpt'],
			'post_status'    => $status,
			'post_author'    => get_current_user_id(),
			'comment_status' => get_default_comment_status( 'post' ),
		);

		if ( '' !== $item['slug'] ) {
			$post['post_name'] = $item['slug'];
		}

		$date = $item['pub_date'];

		if ( $date && '0000-00-00 00:00:00' !== $date ) {
			$post['post_date_gmt'] = $date;
			$post['post_date']     = get_date_from_gmt( $date );

			// A post dated in the future would otherwise be scheduled; it was
			// published on the old site, so it is published now.
			if ( 'publish' === $status && strtotime( $date . ' UTC' ) > time() ) {
				$post['post_date_gmt'] = gmdate( 'Y-m-d H:i:s' );
				$post['post_date']     = current_time( 'mysql' );
			}

			// A draft keeps its date only once published; WordPress needs
			// edit_date to keep it on a draft.
			if ( 'draft' === $status ) {
				$post['edit_date'] = true;
			}
		}

		// wp_insert_post() expects slashed data, like a form submission.
		$post_id = wp_insert_post( wp_slash( $post ), true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, Ecbimp_Reader::SOURCE_KEY, substr( $item['source_key'], 0, 191 ) );
		update_post_meta( $post_id, Ecbimp_Media::BATCH_KEY, $batch['id'] );

		$old = self::old_address( $item, $batch );

		if ( $old ) {
			update_post_meta( $post_id, self::LINK_KEY, esc_url_raw( $old ) );
		}

		self::set_terms( $post_id, $item, $options );

		// The copied pictures belong to this post now.
		foreach ( array_filter( $item['media'] ) as $image ) {
			if ( ! empty( $image['id'] ) && ! wp_get_post_parent_id( (int) $image['id'] ) ) {
				wp_update_post(
					array(
						'ID'          => (int) $image['id'],
						'post_parent' => $post_id,
					)
				);
			}
		}

		if ( $options['featured'] ) {
			self::set_featured( $post_id, $item );
		}

		return (int) $post_id;
	}

	/**
	 * Categories: the old blog's own, when wanted, and the one chosen on the
	 * screen.
	 *
	 * @param int   $post_id Post id.
	 * @param array $item    Staging row.
	 * @param array $options Import choices.
	 */
	private static function set_terms( $post_id, $item, $options ) {

		$ids = array();

		if ( $options['terms'] ) {
			foreach ( (array) $item['terms'] as $name ) {
				$name = trim( (string) $name );
				if ( '' === $name ) {
					continue;
				}
				$term = term_exists( $name, 'category' );
				if ( ! $term ) {
					$term = wp_insert_term( $name, 'category' );
				}
				if ( ! is_wp_error( $term ) && $term ) {
					$ids[] = (int) ( is_array( $term ) ? $term['term_id'] : $term );
				}
			}
		}

		if ( $options['category'] && term_exists( $options['category'], 'category' ) ) {
			$ids[] = $options['category'];
		}

		$ids = array_values( array_unique( array_filter( $ids ) ) );

		if ( $ids ) {
			wp_set_post_categories( $post_id, $ids );
		}
	}

	/**
	 * The featured image: the cover the feed named, or else the first
	 * picture in the post.
	 *
	 * @param int   $post_id Post id.
	 * @param array $item    Staging row.
	 */
	private static function set_featured( $post_id, $item ) {

		$candidates = array();

		if ( $item['cover'] ) {
			$candidates[] = $item['cover'];
		}

		$candidates = array_merge( $candidates, Ecbimp_Html::image_sources( $item['content'] ) );

		foreach ( $candidates as $src ) {
			if ( ! empty( $item['media'][ $src ]['id'] ) ) {
				set_post_thumbnail( $post_id, (int) $item['media'][ $src ]['id'] );
				return;
			}
		}
	}

	/**
	 * The post's full address on the old site.
	 *
	 * @param array $item  Staging row.
	 * @param array $batch The import in progress.
	 * @return string
	 */
	public static function old_address( $item, $batch ) {

		$link = trim( (string) $item['link'] );

		if ( '' === $link ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $link ) ) {
			return $link;
		}

		$site = isset( $batch['old_site'] ) && $batch['old_site'] ? $batch['old_site'] : $batch['site'];

		return $site ? untrailingslashit( Ecbimp_Reader::origin( $site ) ) . '/' . ltrim( $link, '/' ) : $link;
	}

	/**
	 * Lines for the redirect list: old address, then new address.
	 *
	 * @param array $batch The import in progress.
	 * @return array Each an array of two addresses.
	 */
	public static function redirects( $batch ) {

		$lines = array();

		foreach ( Ecbimp_Items::imported( $batch['id'] ) as $row ) {

			$post = get_post( (int) $row['post_ref'] );

			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}

			$old = self::old_address( $row, $batch );

			if ( '' === $old ) {
				continue;
			}

			$lines[] = array( $old, get_permalink( $post ) );
		}

		return $lines;
	}

	/**
	 * Delete everything an import created: its posts and the pictures it
	 * copied. They are deleted outright rather than trashed, because an import
	 * of a few hundred posts would otherwise leave a few hundred things in the
	 * trash. The screen asks before doing it.
	 *
	 * @param string $batch Import id.
	 * @return int How many posts were deleted.
	 */
	public static function undo( $batch ) {

		if ( ! $batch ) {
			return 0;
		}

		$deleted = 0;

		$posts = get_posts(
			array(
				'post_type'        => 'post',
				// "any" leaves out the trash, so the trash is asked for too.
				'post_status'      => array_merge( array_keys( get_post_stati() ), array( 'trash' ) ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'meta_key'         => Ecbimp_Media::BATCH_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $batch, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		foreach ( $posts as $post_id ) {
			if ( wp_delete_post( $post_id, true ) ) {
				++$deleted;
			}
		}

		$images = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'meta_key'         => Ecbimp_Media::BATCH_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $batch, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		foreach ( $images as $image_id ) {
			wp_delete_attachment( $image_id, true );
		}

		Ecbimp_Items::reset( $batch );

		return $deleted;
	}
}
