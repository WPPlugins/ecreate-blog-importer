<?php
/**
 * The staging table.
 *
 * Posts read from a feed or an export wait here until somebody imports them.
 * They are deliberately not drafts: drafts would fill the posts list and fire
 * other plugins' save hooks before anybody has decided to import them. A
 * table stays inert, survives the browser being closed, and lets a long import
 * carry on where it stopped.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the staging table.
 */
class Ecbimp_Items {

	/**
	 * Waiting to be imported.
	 */
	const WAITING = 'waiting';

	/**
	 * Imported as a post.
	 */
	const IMPORTED = 'imported';

	/**
	 * Could not be imported.
	 */
	const FAILED = 'failed';

	/**
	 * Already on this site from an earlier import.
	 */
	const EXISTS = 'exists';

	/**
	 * Fields kept together in the "extra" column.
	 */
	const EXTRA = array( 'author_name', 'excerpt', 'cover', 'audio' );

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ecbimp_items';
	}

	/**
	 * Create or update the table.
	 *
	 * @return bool Whether the table is there afterwards.
	 */
	public static function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		// A database error must not print into the activation; it is still logged.
		$showing = $wpdb->hide_errors();

		// Column names avoid the ones wpdb treats as numbers by name, such as
		// "parent", "count" and "public". The index on source_key covers its
		// first 100 characters: with utf8mb4 that keeps every index under the
		// 767 bytes older MySQL versions allow. Fields only needed while a
		// post is imported share one column, "extra", because those versions
		// also refuse a row with many text columns.
		dbDelta(
			"CREATE TABLE {$table} (
				item_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				batch varchar(32) NOT NULL DEFAULT '',
				source_key varchar(191) NOT NULL DEFAULT '',
				title text NOT NULL,
				slug varchar(200) NOT NULL DEFAULT '',
				link text NOT NULL,
				pub_date datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				terms text NOT NULL,
				content longtext NOT NULL,
				extra longtext NOT NULL,
				was_draft tinyint(1) NOT NULL DEFAULT 0,
				summary_only tinyint(1) NOT NULL DEFAULT 0,
				pictures int(11) NOT NULL DEFAULT 0,
				words int(11) NOT NULL DEFAULT 0,
				state varchar(20) NOT NULL DEFAULT 'waiting',
				selected tinyint(1) NOT NULL DEFAULT 1,
				post_ref bigint(20) unsigned NOT NULL DEFAULT 0,
				media longtext NOT NULL,
				note text NOT NULL,
				PRIMARY KEY  (item_id),
				KEY batch_state (batch,state),
				KEY batch_key (batch,source_key(100))
			) {$collate};"
		);

		$exists = self::table_exists();

		if ( $showing ) {
			$wpdb->show_errors();
		}

		return $exists;
	}

	/**
	 * Whether the table is in the database.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;

		// Looking for the plugin's own staging table.
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Add one post read from the source.
	 *
	 * @param array $item Item fields.
	 * @return int Row id, or 0 on failure.
	 */
	public static function add( $item ) {
		global $wpdb;

		$text  = array( 'batch', 'source_key', 'title', 'slug', 'link', 'content', 'state', 'note' );
		$row   = array();
		$extra = array();

		foreach ( $text as $field ) {
			$row[ $field ] = isset( $item[ $field ] ) ? (string) $item[ $field ] : '';
		}

		foreach ( self::EXTRA as $field ) {
			$extra[ $field ] = isset( $item[ $field ] ) ? (string) $item[ $field ] : '';
		}

		$row['source_key']   = substr( $row['source_key'], 0, 191 );
		$row['slug']         = substr( $row['slug'], 0, 200 );
		$row['extra']        = wp_json_encode( $extra );
		$row['pub_date']     = ! empty( $item['pub_date'] ) ? (string) $item['pub_date'] : '0000-00-00 00:00:00';
		$row['terms']        = wp_json_encode( isset( $item['terms'] ) ? array_values( (array) $item['terms'] ) : array() );
		$row['was_draft']    = empty( $item['was_draft'] ) ? 0 : 1;
		$row['summary_only'] = empty( $item['summary_only'] ) ? 0 : 1;
		$row['pictures']     = isset( $item['pictures'] ) ? (int) $item['pictures'] : 0;
		$row['words']        = isset( $item['words'] ) ? (int) $item['words'] : 0;
		$row['selected']     = isset( $item['selected'] ) ? (int) (bool) $item['selected'] : 1;
		$row['media']        = '';
		$row['state']        = '' !== $row['state'] ? $row['state'] : self::WAITING;

		$formats = array();

		foreach ( $row as $field => $value ) {
			$formats[] = in_array( $field, array( 'was_draft', 'summary_only', 'pictures', 'words', 'selected' ), true ) ? '%d' : '%s';
		}

		// Writing to the plugin's own staging table.
		$wpdb->insert( self::table(), $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		return (int) $wpdb->insert_id;
	}

	/**
	 * Change fields of one row.
	 *
	 * @param int   $id     Row id.
	 * @param array $fields Fields to change.
	 * @return bool
	 */
	public static function update( $id, $fields ) {
		global $wpdb;

		$allowed = array( 'state', 'selected', 'post_ref', 'media', 'note' );
		$clean   = array();
		$formats = array();

		foreach ( $fields as $field => $value ) {
			if ( ! in_array( $field, $allowed, true ) ) {
				continue;
			}
			$numeric         = in_array( $field, array( 'selected', 'post_ref' ), true );
			$clean[ $field ] = $numeric ? (int) $value : (string) $value;
			$formats[]       = $numeric ? '%d' : '%s';
		}

		if ( ! $clean ) {
			return false;
		}

		// Writing to the plugin's own staging table.
		return false !== $wpdb->update( self::table(), $clean, array( 'item_id' => (int) $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * One row.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$table = self::table();

		// Reading the plugin's own staging table; it changes on every request
		// of an import, so there is nothing worth caching.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d', $table, (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Turn the stored JSON fields back into arrays.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function decode( $row ) {

		$terms        = json_decode( (string) $row['terms'], true );
		$media        = json_decode( (string) $row['media'], true );
		$row['terms'] = is_array( $terms ) ? $terms : array();
		$row['media'] = is_array( $media ) ? $media : array();

		// The list does not ask for these, so they are not always there.
		if ( isset( $row['extra'] ) ) {
			$extra = json_decode( (string) $row['extra'], true );
			foreach ( self::EXTRA as $field ) {
				$row[ $field ] = is_array( $extra ) && isset( $extra[ $field ] ) ? (string) $extra[ $field ] : '';
			}
			unset( $row['extra'] );
		}

		return $row;
	}

	/**
	 * Whether a batch already holds a post with this key.
	 *
	 * @param string $batch Batch id.
	 * @param string $key   Source key.
	 * @return bool
	 */
	public static function has_key( $batch, $key ) {
		global $wpdb;

		$table = self::table();

		// Reading the plugin's own staging table.
		$found = $wpdb->get_var( $wpdb->prepare( 'SELECT item_id FROM %i WHERE batch = %s AND source_key = %s LIMIT 1', $table, $batch, substr( (string) $key, 0, 191 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return (bool) $found;
	}

	/**
	 * Rows of a batch for the list, newest first, without their content.
	 *
	 * @param string $batch    Batch id.
	 * @param int    $page     Page number, from 1.
	 * @param int    $per_page Rows per page.
	 * @return array
	 */
	public static function page( $batch, $page, $per_page ) {
		global $wpdb;

		$table  = self::table();
		$offset = max( 0, ( (int) $page - 1 ) * (int) $per_page );

		// Reading the plugin's own staging table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT item_id, title, link, pub_date, terms, was_draft, summary_only, pictures, words, state, selected, post_ref, note FROM %i WHERE batch = %s ORDER BY pub_date DESC, item_id ASC LIMIT %d OFFSET %d', $table, $batch, (int) $per_page, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( (array) $rows as $index => $row ) {
			$row['media']   = '';
			$rows[ $index ] = self::decode( $row );
		}

		return (array) $rows;
	}

	/**
	 * Counts of a batch by state, plus how many waiting rows are ticked.
	 *
	 * @param string $batch Batch id.
	 * @return array
	 */
	public static function counts( $batch ) {
		global $wpdb;

		$table  = self::table();
		$counts = array(
			'total'        => 0,
			self::WAITING  => 0,
			self::IMPORTED => 0,
			self::FAILED   => 0,
			self::EXISTS   => 0,
			'selected'     => 0,
			'summary_only' => 0,
		);

		// Reading the plugin's own staging table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT state, selected, summary_only, COUNT(*) AS how_many FROM %i WHERE batch = %s GROUP BY state, selected, summary_only', $table, $batch ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( (array) $rows as $row ) {

			$number           = (int) $row['how_many'];
			$counts['total'] += $number;

			if ( isset( $counts[ $row['state'] ] ) ) {
				$counts[ $row['state'] ] += $number;
			}

			if ( self::WAITING === $row['state'] && (int) $row['selected'] ) {
				$counts['selected'] += $number;
			}

			if ( (int) $row['summary_only'] ) {
				$counts['summary_only'] += $number;
			}
		}

		return $counts;
	}

	/**
	 * Whether any post of a batch has categories of its own.
	 *
	 * @param string $batch Batch id.
	 * @return bool
	 */
	public static function has_terms( $batch ) {
		global $wpdb;

		$table = self::table();

		// Reading the plugin's own staging table.
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT item_id FROM %i WHERE batch = %s AND terms <> %s LIMIT 1', $table, $batch, '[]' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Ids of the rows that the import should do: ticked and not yet imported.
	 * Rows that failed are tried again.
	 *
	 * @param string $batch Batch id.
	 * @return array
	 */
	public static function to_import( $batch ) {
		global $wpdb;

		$table = self::table();

		// Reading the plugin's own staging table. Oldest first, so posts are
		// created in the order they were written.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT item_id FROM %i WHERE batch = %s AND selected = 1 AND state IN (%s, %s) ORDER BY pub_date ASC, item_id DESC', $table, $batch, self::WAITING, self::FAILED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Tick or untick rows. An empty list of ids means every waiting row.
	 *
	 * @param string $batch Batch id.
	 * @param array  $ids   Row ids, or empty for all.
	 * @param bool   $on    Tick or untick.
	 */
	public static function select( $batch, $ids, $on ) {
		global $wpdb;

		$table = self::table();
		$value = $on ? 1 : 0;
		$ids   = array_filter( array_map( 'absint', (array) $ids ) );

		if ( ! $ids ) {
			// Writing to the plugin's own staging table.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET selected = %d WHERE batch = %s AND state IN (%s, %s)', $table, $value, $batch, self::WAITING, self::FAILED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return;
		}

		foreach ( $ids as $id ) {
			// Writing to the plugin's own staging table, scoped to the batch so
			// a row of another import cannot be changed.
			$where = array(
				'item_id' => $id,
				'batch'   => $batch,
			);
			$wpdb->update( $table, array( 'selected' => $value ), $where, array( '%d' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
	}

	/**
	 * The imported rows of a batch, oldest first, for the redirect list.
	 *
	 * @param string $batch Batch id.
	 * @return array Rows with link and post_ref.
	 */
	public static function imported( $batch ) {
		global $wpdb;

		$table = self::table();

		// Reading the plugin's own staging table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT item_id, link, slug, post_ref FROM %i WHERE batch = %s AND state = %s AND post_ref > 0 ORDER BY pub_date ASC', $table, $batch, self::IMPORTED ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return (array) $rows;
	}

	/**
	 * Put every row of a batch back to waiting, after an undo.
	 *
	 * @param string $batch Batch id.
	 */
	public static function reset( $batch ) {
		global $wpdb;

		$table = self::table();

		// Writing to the plugin's own staging table.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = %s, post_ref = 0, media = '', note = '' WHERE batch = %s AND state IN (%s, %s)", $table, self::WAITING, $batch, self::IMPORTED, self::FAILED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Remove every row of a batch.
	 *
	 * @param string $batch Batch id.
	 */
	public static function delete_batch( $batch ) {
		global $wpdb;

		// Writing to the plugin's own staging table.
		$wpdb->delete( self::table(), array( 'batch' => $batch ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
