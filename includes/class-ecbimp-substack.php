<?php
/**
 * Reads a Substack export.
 *
 * Substack's export (Settings > Exports) is a ZIP holding posts.csv, with one
 * line per post, and a posts folder with the body of each post as an HTML
 * file named after the post's id. Unlike the feed, which only ever holds the
 * latest posts, the export holds every post, paid ones and drafts included.
 *
 * The same ZIP also holds the publication's subscriber list. This class never
 * opens it: only posts.csv and the files in the posts folder are read.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a Substack export into a list of posts.
 */
class Ecbimp_Substack {

	/**
	 * Largest single file read out of the ZIP.
	 */
	const MAX_FILE = 20971520;

	/**
	 * Most that is unpacked from one ZIP, all files together.
	 */
	const MAX_TOTAL = 67108864;

	/**
	 * Read an export.
	 *
	 * @param string $path Path of the uploaded ZIP.
	 * @return array|WP_Error Array with title and items.
	 */
	public static function read( $path ) {

		// PHP's zip extension is needed, because it gives a file's unpacked size
		// before unpacking it. Nearly every host has it.
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'ecbimp_no_zip', __( 'This server cannot open ZIP files, because the PHP extension "zip" is off. Ask your host to turn it on, or paste your blog\'s address instead.', 'ecreate-blog-importer' ) );
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $path ) ) {
			return self::bad_zip();
		}

		$result = self::read_posts( $zip );

		$zip->close();

		return $result;
	}

	/**
	 * Read the posts of an open export.
	 *
	 * @param ZipArchive $zip Open ZIP.
	 * @return array|WP_Error Array with title and items.
	 */
	private static function read_posts( $zip ) {

		$files = self::list_files( $zip );
		$used  = 0;
		$csv   = '';

		foreach ( $files as $name ) {
			if ( preg_match( '#(^|/)posts\.csv$#i', $name ) && ( '' === $csv || strlen( $name ) < strlen( $csv ) ) ) {
				$csv = $name;
			}
		}

		if ( '' === $csv ) {
			return new WP_Error(
				'ecbimp_not_substack',
				__( 'This ZIP is not a Substack export: it has no posts.csv inside. In Substack, open Settings, then Exports, and create a new export. Upload the ZIP it gives you without changing it.', 'ecreate-blog-importer' )
			);
		}

		$folder = dirname( $csv );
		$folder = ( '.' === $folder || '' === $folder ) ? '' : trailingslashit( $folder );
		$data   = self::read_file( $zip, $csv, $used );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$rows = self::csv_rows( $data );

		if ( ! $rows ) {
			return new WP_Error( 'ecbimp_empty_export', __( 'The export has no posts in it.', 'ecreate-blog-importer' ) );
		}

		$html_files = array();

		foreach ( $files as $name ) {
			if ( 0 === strpos( $name, $folder . 'posts/' ) && preg_match( '/\.html?$/i', $name ) ) {
				$html_files[ strtolower( preg_replace( '/\.html?$/i', '', basename( $name ) ) ) ] = $name;
			}
		}

		$items = array();

		foreach ( $rows as $row ) {

			$id = isset( $row['post_id'] ) ? trim( $row['post_id'] ) : '';

			if ( '' === $id ) {
				continue;
			}

			$type = isset( $row['type'] ) ? strtolower( trim( $row['type'] ) ) : 'newsletter';

			// Threads are comment discussions, not posts.
			if ( 'thread' === $type ) {
				continue;
			}

			$file    = isset( $html_files[ strtolower( $id ) ] ) ? $html_files[ strtolower( $id ) ] : '';
			$content = $file ? self::read_file( $zip, $file, $used ) : '';
			$slug    = false !== strpos( $id, '.' ) ? substr( $id, strpos( $id, '.' ) + 1 ) : '';
			$title   = isset( $row['title'] ) ? Ecbimp_Feed::clean_text( $row['title'] ) : '';

			if ( is_wp_error( $content ) ) {
				return $content;
			}

			if ( '' === $title && '' === trim( wp_strip_all_tags( $content ) ) ) {
				continue;
			}

			$published = isset( $row['is_published'] ) && in_array( strtolower( trim( $row['is_published'] ) ), array( 'true', '1', 'yes' ), true );
			$date      = '';

			foreach ( array( 'post_date', 'email_sent_at', 'inbox_sent_at' ) as $field ) {
				if ( ! empty( $row[ $field ] ) ) {
					$date = Ecbimp_Feed::gmt_date( $row[ $field ] );
					if ( $date ) {
						break;
					}
				}
			}

			$items[] = array(
				'key'          => 'substack:' . $id,
				'title'        => $title,
				'slug'         => sanitize_title( $slug ),
				'link'         => $slug ? '/p/' . $slug : '',
				'date'         => $date,
				'author'       => '',
				'terms'        => array(),
				'content'      => (string) $content,
				'excerpt'      => isset( $row['subtitle'] ) ? Ecbimp_Feed::clean_text( $row['subtitle'] ) : '',
				'summary_only' => false,
				'cover'        => '',
				'audio'        => ( 'podcast' === $type && ! empty( $row['podcast_url'] ) && preg_match( '#^https?://#i', $row['podcast_url'] ) ) ? trim( $row['podcast_url'] ) : '',
				'was_draft'    => ! $published,
			);
		}

		if ( ! $items ) {
			return new WP_Error( 'ecbimp_empty_export', __( 'The export has no posts in it.', 'ecreate-blog-importer' ) );
		}

		return array(
			'title' => '',
			'items' => $items,
		);
	}

	/**
	 * Lines of posts.csv as arrays keyed by the header row.
	 *
	 * @param string $csv File contents.
	 * @return array
	 */
	private static function csv_rows( $csv ) {

		$csv = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $csv );

		if ( '' === trim( $csv ) ) {
			return array();
		}

		// Read through a memory stream, because a subtitle may hold a line
		// break inside quotes, which splitting on lines would break.
		$stream = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A memory stream, not a file.
		fwrite( $stream, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $stream );

		$header = fgetcsv( $stream, 0, ',', '"', '\\' );
		$rows   = array();

		if ( ! $header ) {
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return array();
		}

		$header = array_map(
			function ( $name ) {
				return strtolower( trim( (string) $name ) );
			},
			$header
		);

		$line = fgetcsv( $stream, 0, ',', '"', '\\' );

		while ( false !== $line ) {
			if ( array( null ) !== $line ) {
				$row = array();
				foreach ( $header as $index => $name ) {
					$row[ $name ] = isset( $line[ $index ] ) ? (string) $line[ $index ] : '';
				}
				$rows[] = $row;
			}
			$line = fgetcsv( $stream, 0, ',', '"', '\\' );
		}

		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $rows;
	}

	/**
	 * Names of the files in a ZIP.
	 *
	 * @param ZipArchive $zip Open ZIP.
	 * @return array
	 */
	private static function list_files( $zip ) {

		$names = array();

		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$name = $zip->getNameIndex( $i );
			if ( false !== $name && '/' !== substr( $name, -1 ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Read one file out of a ZIP, into memory. Nothing is written to disk.
	 *
	 * The unpacked size is checked before anything is unpacked, for this file
	 * and for everything read so far, so a small ZIP that unpacks to something
	 * enormous cannot use up the server's memory. ZipArchive never returns
	 * more than the size it was asked about, so a false size does not help.
	 *
	 * @param ZipArchive $zip  Open ZIP.
	 * @param string     $name File inside it.
	 * @param int        $used Bytes unpacked so far; updated.
	 * @return string|WP_Error
	 */
	private static function read_file( $zip, $name, &$used ) {

		$stat = $zip->statName( $name );

		if ( ! $stat ) {
			return '';
		}

		if ( $stat['size'] > self::MAX_FILE || $used + $stat['size'] > self::MAX_TOTAL ) {
			return new WP_Error(
				'ecbimp_export_large',
				sprintf(
					/* translators: 1: largest size of one file, such as 20 MB. 2: largest size of all files together. */
					__( 'This export is too large to read safely: unpacked, one file may be up to %1$s and all posts together up to %2$s. Nothing was imported.', 'ecreate-blog-importer' ),
					size_format( self::MAX_FILE ),
					size_format( self::MAX_TOTAL )
				)
			);
		}

		$used += $stat['size'];
		$data  = $zip->getFromName( $name );

		return false === $data ? '' : (string) $data;
	}

	/**
	 * The error for a file that is not a ZIP.
	 *
	 * @return WP_Error
	 */
	private static function bad_zip() {
		return new WP_Error( 'ecbimp_bad_zip', __( 'The ZIP file could not be opened. Download the export from Substack again and upload it without unpacking it.', 'ecreate-blog-importer' ) );
	}
}
