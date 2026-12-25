<?php
/**
 * The plugin's screen under Tools, and its requests.
 *
 * One screen that moves through the import: where is the blog, what was
 * found, import, done. Nothing to set up first.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen and its requests.
 */
class Ecbimp_Admin {

	/**
	 * Screen slug.
	 */
	const SLUG = 'ecreate-blog-importer';

	/**
	 * Rows per page of the list.
	 */
	const PER_PAGE = 50;

	/**
	 * Hook suffix of the screen.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Register hooks.
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_importer' ) );
		add_action( 'load-importer-' . self::SLUG, array( $this, 'importer_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_ecbimp_start', array( $this, 'handle_start' ) );
		add_action( 'admin_post_ecbimp_clear', array( $this, 'handle_clear' ) );
		add_action( 'admin_post_ecbimp_undo', array( $this, 'handle_undo' ) );
		add_action( 'admin_post_ecbimp_redirects', array( $this, 'handle_redirects' ) );
		add_action( 'wp_ajax_ecbimp_read', array( $this, 'ajax_read' ) );
		add_action( 'wp_ajax_ecbimp_select', array( $this, 'ajax_select' ) );
		add_action( 'wp_ajax_ecbimp_begin', array( $this, 'ajax_begin' ) );
		add_action( 'wp_ajax_ecbimp_import', array( $this, 'ajax_import' ) );
		add_action( 'wp_ajax_ecbimp_finish', array( $this, 'ajax_finish' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ECBIMP_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add the screen under Tools.
	 */
	public function menu() {
		$this->hook = add_management_page(
			__( 'Blog Importer', 'ecreate-blog-importer' ),
			__( 'Blog Importer', 'ecreate-blog-importer' ),
			'manage_options',
			self::SLUG,
			array( $this, 'page' )
		);
	}

	/**
	 * Show up on Tools > Import as well, which is where somebody wanting to
	 * import a blog looks first.
	 */
	public function register_importer() {

		if ( ! defined( 'WP_LOAD_IMPORTERS' ) || ! function_exists( 'register_importer' ) ) {
			return;
		}

		register_importer(
			self::SLUG,
			__( 'Blog Importer (RSS, Substack)', 'ecreate-blog-importer' ),
			__( 'Import a blog from its RSS or Atom feed, or from a Substack export, with its pictures, dates and categories.', 'ecreate-blog-importer' ),
			array( $this, 'importer_fallback' )
		);
	}

	/**
	 * Send somebody who picked the importer on Tools > Import to the screen.
	 */
	public function importer_redirect() {
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Shown only if the redirect could not happen.
	 */
	public function importer_fallback() {
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open the Blog Importer', 'ecreate-blog-importer' ) . '</a></p>';
	}

	/**
	 * A link to the screen from the plugins list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Import a blog', 'ecreate-blog-importer' ) . '</a>' );
		return $links;
	}

	/**
	 * Address of the screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Styles and script, on this screen only.
	 *
	 * @param string $hook Current screen.
	 */
	public function assets( $hook ) {

		if ( $hook !== $this->hook ) {
			return;
		}

		wp_enqueue_style( 'ecbimp-admin', ECBIMP_URL . 'admin/css/ecbimp-admin.css', array(), ECBIMP_VERSION );
		wp_enqueue_script( 'ecbimp-admin', ECBIMP_URL . 'admin/js/ecbimp-admin.js', array( 'jquery' ), ECBIMP_VERSION, true );

		wp_localize_script(
			'ecbimp-admin',
			'ecbimpAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ecbimp_action' ),
				'pageUrl' => self::url(),
				'i18n'    => array(
					/* translators: %s: number of posts. */
					'readingOne'   => __( 'Reading your blog... %s post found so far.', 'ecreate-blog-importer' ),
					/* translators: %s: number of posts. */
					'readingMany'  => __( 'Reading your blog... %s posts found so far.', 'ecreate-blog-importer' ),
					'readDone'     => __( 'Done. Showing what was found...', 'ecreate-blog-importer' ),
					/* translators: 1: number done, 2: total. */
					'progress'     => __( 'Importing %1$s of %2$s...', 'ecreate-blog-importer' ),
					/* translators: 1: number done, 2: total. */
					'pictures'     => __( 'Importing %1$s of %2$s... copying pictures', 'ecreate-blog-importer' ),
					'finishing'    => __( 'Finishing...', 'ecreate-blog-importer' ),
					'error'        => __( 'Something went wrong. Please reload the page and try again.', 'ecreate-blog-importer' ),
					'confirm'      => __( 'Yes, continue', 'ecreate-blog-importer' ),
					'cancel'       => __( 'Cancel', 'ecreate-blog-importer' ),
					/* translators: %s: number of posts. */
					'importAskOne' => __( 'Import %s post now?', 'ecreate-blog-importer' ),
					/* translators: %s: number of posts. */
					'importAsk'    => __( 'Import %s posts now?', 'ecreate-blog-importer' ),
					'importNote'   => __( 'Keep this page open until it finishes. If it stops, open the screen again and it carries on where it left off.', 'ecreate-blog-importer' ),
					'undoAsk'      => __( 'Delete every post this import created, and the pictures it copied? Posts you have edited since are deleted too. This cannot be undone.', 'ecreate-blog-importer' ),
					'clearAsk'     => __( 'Start a new import? The list below is cleared. Posts already imported stay where they are, but this import can no longer be undone from here.', 'ecreate-blog-importer' ),
					/* translators: %s: number of posts. */
					'buttonOne'    => __( 'Import %s post', 'ecreate-blog-importer' ),
					/* translators: %s: number of posts. */
					'buttonMany'   => __( 'Import %s posts', 'ecreate-blog-importer' ),
					'buttonNone'   => __( 'Tick the posts to import', 'ecreate-blog-importer' ),
					'tryAgain'     => __( 'Try another address', 'ecreate-blog-importer' ),
					'noneTicked'   => __( 'Tick at least one post to import.', 'ecreate-blog-importer' ),
				),
			)
		);
	}

	/**
	 * Render the screen.
	 */
	public function page() {

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$batch   = Ecbimp_Reader::batch();
		$notice  = $this->take_notice();
		$problem = Ecbimp_Reader::problem();
		$view    = 'start';
		$counts  = array();
		$rows    = array();
		$paged   = 1;
		$pages   = 1;

		if ( $batch ) {

			$view = 'reading' === $batch['state'] ? 'reading' : 'review';

			if ( 'review' === $view ) {
				$counts = Ecbimp_Items::counts( $batch['id'] );
				$pages  = max( 1, (int) ceil( $counts['total'] / self::PER_PAGE ) );
				$paged  = isset( $_GET['paged'] ) ? max( 1, min( $pages, absint( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$rows   = Ecbimp_Items::page( $batch['id'], $paged, self::PER_PAGE );
			}
		}

		include ECBIMP_DIR . 'admin/templates/page.php';
	}

	/**
	 * One row of the list.
	 *
	 * @param array $row Staging row.
	 * @return string
	 */
	public static function row( $row ) {

		$state  = $row['state'];
		$post   = (int) $row['post_ref'] ? get_post( (int) $row['post_ref'] ) : null;
		$exists = Ecbimp_Items::EXISTS === $state ? (int) $row['note'] : 0;
		$locked = Ecbimp_Items::IMPORTED === $state || Ecbimp_Items::EXISTS === $state;
		$title  = '' !== trim( $row['title'] ) ? $row['title'] : __( '(no title)', 'ecreate-blog-importer' );
		$date   = ( $row['pub_date'] && '0000-00-00 00:00:00' !== $row['pub_date'] ) ? date_i18n( get_option( 'date_format' ), strtotime( $row['pub_date'] . ' UTC' ) ) : '';

		ob_start();
		?>
		<tr class="ecbimp-row is-<?php echo esc_attr( $state ); ?>" data-id="<?php echo (int) $row['item_id']; ?>">
			<th scope="row" class="check-column">
				<?php if ( ! $locked ) : ?>
					<label class="screen-reader-text" for="ecbimp-pick-<?php echo (int) $row['item_id']; ?>">
						<?php
						/* translators: %s: post title. */
						echo esc_html( sprintf( __( 'Import %s', 'ecreate-blog-importer' ), $title ) );
						?>
					</label>
					<input type="checkbox" class="ecbimp-pick" id="ecbimp-pick-<?php echo (int) $row['item_id']; ?>" value="<?php echo (int) $row['item_id']; ?>" <?php checked( (int) $row['selected'] ); ?> />
				<?php endif; ?>
			</th>
			<td class="ecbimp-col-title">
				<strong class="ecbimp-title"><?php echo esc_html( $title ); ?></strong>
				<span class="ecbimp-meta">
					<?php if ( $date ) : ?>
						<span><?php echo esc_html( $date ); ?></span>
					<?php endif; ?>
					<?php if ( preg_match( '#^https?://#i', $row['link'] ) ) : ?>
						<a href="<?php echo esc_url( $row['link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Original', 'ecreate-blog-importer' ); ?></a>
					<?php endif; ?>
				</span>
				<?php if ( (int) $row['was_draft'] ) : ?>
					<span class="ecbimp-badge"><?php esc_html_e( 'Not published on the old blog', 'ecreate-blog-importer' ); ?></span>
				<?php endif; ?>
				<?php if ( (int) $row['summary_only'] ) : ?>
					<span class="ecbimp-badge is-warning"><?php esc_html_e( 'Summary only', 'ecreate-blog-importer' ); ?></span>
				<?php endif; ?>
			</td>
			<td class="ecbimp-col-content">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of words. */
						_n( '%s word', '%s words', (int) $row['words'], 'ecreate-blog-importer' ),
						number_format_i18n( (int) $row['words'] )
					)
				);
				if ( (int) $row['pictures'] ) {
					echo '<br />' . esc_html(
						sprintf(
							/* translators: %s: number of pictures. */
							_n( '%s picture', '%s pictures', (int) $row['pictures'], 'ecreate-blog-importer' ),
							number_format_i18n( (int) $row['pictures'] )
						)
					);
				}
				if ( $row['terms'] ) {
					echo '<br /><span class="ecbimp-terms">' . esc_html( implode( ', ', array_slice( (array) $row['terms'], 0, 4 ) ) . ( count( $row['terms'] ) > 4 ? ', ...' : '' ) ) . '</span>';
				}
				?>
			</td>
			<td class="ecbimp-col-status">
				<?php if ( Ecbimp_Items::IMPORTED === $state && $post ) : ?>
					<span class="ecbimp-state is-done"><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Imported', 'ecreate-blog-importer' ); ?></span>
					<span class="ecbimp-links">
						<a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><?php esc_html_e( 'Edit', 'ecreate-blog-importer' ); ?></a>
						<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'ecreate-blog-importer' ); ?></a>
					</span>
				<?php elseif ( Ecbimp_Items::EXISTS === $state ) : ?>
					<span class="ecbimp-state"><?php esc_html_e( 'Already on this site', 'ecreate-blog-importer' ); ?></span>
					<?php if ( $exists && get_post( $exists ) ) : ?>
						<span class="ecbimp-links"><a href="<?php echo esc_url( get_edit_post_link( $exists ) ); ?>"><?php esc_html_e( 'Edit', 'ecreate-blog-importer' ); ?></a></span>
					<?php endif; ?>
				<?php elseif ( Ecbimp_Items::FAILED === $state ) : ?>
					<span class="ecbimp-state is-error"><?php esc_html_e( 'Not imported', 'ecreate-blog-importer' ); ?></span>
					<span class="ecbimp-note"><?php echo esc_html( $row['note'] ); ?></span>
				<?php else : ?>
					<span class="ecbimp-state"><?php esc_html_e( 'Waiting', 'ecreate-blog-importer' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * A message carried over a redirect, for the current user.
	 *
	 * @param string $type    success or error.
	 * @param string $message Message.
	 */
	private function put_notice( $type, $message ) {
		set_transient(
			'ecbimp_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			120
		);
	}

	/**
	 * The message carried over a redirect, removed once read.
	 *
	 * @return array|false
	 */
	private function take_notice() {
		$key    = 'ecbimp_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		delete_transient( $key );
		return is_array( $notice ) ? $notice : false;
	}

	/**
	 * Stop a request from somebody who may not use the screen.
	 */
	private function must_manage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import posts.', 'ecreate-blog-importer' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Start an import, from an address or an uploaded file.
	 */
	public function handle_start() {

		check_admin_referer( 'ecbimp_start' );
		$this->must_manage();

		$problem = Ecbimp_Reader::problem();

		if ( '' !== $problem ) {
			// The screen shows what is wrong.
			wp_safe_redirect( self::url() );
			exit;
		}

		$has_file = isset( $_FILES['ecbimp_file']['tmp_name'], $_FILES['ecbimp_file']['name'], $_FILES['ecbimp_file']['error'] ) && UPLOAD_ERR_NO_FILE !== (int) $_FILES['ecbimp_file']['error'];
		$url      = isset( $_POST['ecbimp_url'] ) ? sanitize_text_field( wp_unslash( $_POST['ecbimp_url'] ) ) : '';

		if ( $has_file ) {

			$error = (int) $_FILES['ecbimp_file']['error'];

			if ( UPLOAD_ERR_OK !== $error ) {
				$this->put_notice(
					'error',
					in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true )
						? sprintf(
							/* translators: %s: largest upload size, such as 8 MB. */
							__( 'The file is larger than this site accepts (%s). Ask your host to raise the upload limit.', 'ecreate-blog-importer' ),
							size_format( wp_max_upload_size() )
						)
						: __( 'The file could not be uploaded. Please try again.', 'ecreate-blog-importer' )
				);
				wp_safe_redirect( self::url() );
				exit;
			}

			// The temporary path is made by PHP, not sent by the browser, and is
			// checked with is_uploaded_file() below. It is used as it is: unslashing
			// would strip the backslashes of a Windows path, as core also avoids.
			$tmp  = (string) $_FILES['ecbimp_file']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$name = sanitize_file_name( wp_unslash( $_FILES['ecbimp_file']['name'] ) );

			if ( ! is_uploaded_file( $tmp ) ) {
				$this->put_notice( 'error', __( 'The file could not be uploaded. Please try again.', 'ecreate-blog-importer' ) );
				wp_safe_redirect( self::url() );
				exit;
			}

			$result = Ecbimp_Reader::from_file( $tmp, $name );

			// The upload is only read, never kept.
			wp_delete_file( $tmp );

		} elseif ( '' !== $url ) {
			$result = Ecbimp_Reader::start_url( $url );
		} else {
			$result = new WP_Error( 'ecbimp_nothing', __( 'Enter your blog\'s address, or choose a file to upload.', 'ecreate-blog-importer' ) );
		}

		if ( is_wp_error( $result ) ) {
			$this->put_notice( 'error', $result->get_error_message() );
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Clear the list and start again. Imported posts stay.
	 */
	public function handle_clear() {

		check_admin_referer( 'ecbimp_clear' );
		$this->must_manage();

		Ecbimp_Reader::clear();

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Delete what the import created.
	 */
	public function handle_undo() {

		check_admin_referer( 'ecbimp_undo' );
		$this->must_manage();

		$batch = Ecbimp_Reader::batch();

		if ( $batch ) {
			$deleted = Ecbimp_Import::undo( $batch['id'] );

			$batch['state'] = 'ready';
			Ecbimp_Reader::save( $batch );

			$this->put_notice(
				'success',
				sprintf(
					/* translators: %s: number of posts. */
					_n( 'Undone: %s post and its pictures were deleted. The list is ready to import again.', 'Undone: %s posts and their pictures were deleted. The list is ready to import again.', $deleted, 'ecreate-blog-importer' ),
					number_format_i18n( $deleted )
				)
			);
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Download the redirect list as a CSV file: old address, new address.
	 * It loads straight into the Redirection plugin, and the same pairs work
	 * for any other redirect tool or server rule.
	 */
	public function handle_redirects() {

		check_admin_referer( 'ecbimp_redirects' );
		$this->must_manage();

		$batch = Ecbimp_Reader::batch();
		$lines = $batch ? Ecbimp_Import::redirects( $batch ) : array();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writing the download to the response.

		fputcsv( $out, array( 'source', 'target' ), ',', '"', '\\' );

		foreach ( $lines as $line ) {
			// The old address as a path, which is what a redirect matches on
			// once the domain points at this site.
			$old  = wp_parse_url( $line[0] );
			$path = ( isset( $old['path'] ) ? $old['path'] : '/' ) . ( isset( $old['query'] ) ? '?' . $old['query'] : '' );
			fputcsv( $out, array( self::csv_safe( $path ), self::csv_safe( $line[1] ) ), ',', '"', '\\' );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * A value safe to open in a spreadsheet, which would otherwise treat a
	 * leading = + - or @ as a formula.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function csv_safe( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	/**
	 * Check an AJAX request from the screen. Each handler calls this right
	 * after verifying its nonce.
	 *
	 * @return array The import in progress.
	 */
	private function ajax_batch() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to import posts.', 'ecreate-blog-importer' ) ), 403 );
		}

		$batch = Ecbimp_Reader::batch();

		if ( ! $batch ) {
			wp_send_json_error( array( 'message' => __( 'There is no import in progress. Please reload the page.', 'ecreate-blog-importer' ) ) );
		}

		return $batch;
	}

	/**
	 * Read the next page of the feed.
	 */
	public function ajax_read() {

		check_ajax_referer( 'ecbimp_action', 'nonce' );
		$this->ajax_batch();

		$result = Ecbimp_Reader::read_step();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Tick or untick posts.
	 */
	public function ajax_select() {

		check_ajax_referer( 'ecbimp_action', 'nonce' );
		$batch = $this->ajax_batch();

		$on  = ! empty( $_POST['on'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['on'] ) );
		$all = ! empty( $_POST['all'] );
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$ids = array_filter( $ids );

		if ( ! $all && ! $ids ) {
			wp_send_json_error( array( 'message' => __( 'Nothing was chosen.', 'ecreate-blog-importer' ) ) );
		}

		Ecbimp_Items::select( $batch['id'], $all ? array() : $ids, $on );

		wp_send_json_success( array( 'selected' => Ecbimp_Items::counts( $batch['id'] )['selected'] ) );
	}

	/**
	 * Save the import choices and say which posts to import.
	 */
	public function ajax_begin() {

		check_ajax_referer( 'ecbimp_action', 'nonce' );
		$batch = $this->ajax_batch();

		$options = array(
			'status'   => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'original',
			'category' => isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0,
			'terms'    => ! empty( $_POST['terms'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['terms'] ) ),
			'featured' => ! empty( $_POST['featured'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['featured'] ) ),
			'pictures' => ! empty( $_POST['pictures'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['pictures'] ) ),
		);

		$batch['options'] = Ecbimp_Import::options( $options );
		$batch['state']   = 'importing';
		Ecbimp_Reader::save( $batch );

		wp_send_json_success( array( 'ids' => Ecbimp_Items::to_import( $batch['id'] ) ) );
	}

	/**
	 * Import one post, or the next part of it.
	 */
	public function ajax_import() {

		check_ajax_referer( 'ecbimp_action', 'nonce' );
		$batch = $this->ajax_batch();

		if ( ! current_user_can( 'publish_posts' ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to import posts.', 'ecreate-blog-importer' ) ), 403 );
		}

		$item_id = isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
		$result  = Ecbimp_Import::step( $item_id, $batch );
		$row     = Ecbimp_Items::get( $item_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'row'     => $row ? self::row( $row ) : '',
				)
			);
		}

		$result['row'] = ( $row && $result['done'] ) ? self::row( $row ) : '';

		wp_send_json_success( $result );
	}

	/**
	 * Mark the import finished.
	 */
	public function ajax_finish() {

		check_ajax_referer( 'ecbimp_action', 'nonce' );
		$batch = $this->ajax_batch();

		$batch['state'] = 'done';
		Ecbimp_Reader::save( $batch );

		wp_send_json_success();
	}
}
