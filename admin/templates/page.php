<?php
/**
 * The Blog Importer screen.
 *
 * @package Ecreate_Blog_Importer
 *
 * @var string      $view   start, reading or review.
 * @var array       $batch  The import in progress.
 * @var array       $counts Counts by state.
 * @var array       $rows   Rows of the current list page.
 * @var int         $paged  Current list page.
 * @var int         $pages  Number of list pages.
 * @var array|false $notice Message carried over a redirect.
 * @var string      $problem What this server lacks, or an empty string.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ecbimp_contact = 'https://www.ecreateinfotech.com/contact/?utm_source=wp-plugin&utm_medium=' . ( 'start' === $view ? 'start' : 'importer' ) . '&utm_campaign=ecreate-blog-importer';
?>
<div class="wrap ecbimp-wrap">

	<h1><?php esc_html_e( 'Blog Importer', 'ecreate-blog-importer' ); ?></h1>

	<?php if ( $notice ) : ?>
		<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== $problem ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $problem ); ?></p></div>
	<?php endif; ?>

	<div class="ecbimp-layout">

		<div class="ecbimp-main">

			<?php if ( 'start' === $view ) : ?>

				<form class="ecbimp-card ecbimp-start" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="ecbimp_start" />
					<?php wp_nonce_field( 'ecbimp_start' ); ?>

					<h2><?php esc_html_e( 'Where is the blog you want to import?', 'ecreate-blog-importer' ); ?></h2>

					<div class="ecbimp-choice">
						<label for="ecbimp-url" class="ecbimp-choice-label"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><?php esc_html_e( 'The blog\'s address', 'ecreate-blog-importer' ); ?></label>
						<div class="ecbimp-url-row">
							<input type="url" id="ecbimp-url" name="ecbimp_url" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. https://yourblog.com/feed/', 'ecreate-blog-importer' ); ?>" autocomplete="url" aria-describedby="ecbimp-url-help ecbimp-url-examples" />
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Find posts', 'ecreate-blog-importer' ); ?></button>
						</div>
						<p class="ecbimp-muted" id="ecbimp-url-help"><?php esc_html_e( 'Paste the address of the blog, or of its feed. The feed is found for you, and every page of it is read where the platform allows.', 'ecreate-blog-importer' ); ?></p>
						<p class="ecbimp-examples" id="ecbimp-url-examples">
							<span class="ecbimp-examples-label"><?php esc_html_e( 'Examples:', 'ecreate-blog-importer' ); ?></span>
							<?php
							$ecbimp_examples = array(
								'https://yourblog.com/feed/',
								'https://yourname.substack.com',
								'https://medium.com/@yourname',
								'https://yourblog.ghost.io',
								'https://yourname.tumblr.com',
							);
							foreach ( $ecbimp_examples as $ecbimp_example ) {
								echo '<code>' . esc_html( $ecbimp_example ) . '</code> ';
							}
							?>
						</p>
					</div>

					<div class="ecbimp-or"><span><?php esc_html_e( 'or', 'ecreate-blog-importer' ); ?></span></div>

					<div class="ecbimp-choice">
						<label for="ecbimp-file" class="ecbimp-choice-label"><span class="dashicons dashicons-upload" aria-hidden="true"></span><?php esc_html_e( 'Upload a file', 'ecreate-blog-importer' ); ?></label>
						<div class="ecbimp-url-row">
							<input type="file" id="ecbimp-file" name="ecbimp_file" accept=".zip,.xml,.rss,.atom" />
							<button type="submit" class="button"><?php esc_html_e( 'Upload and read', 'ecreate-blog-importer' ); ?></button>
						</div>
						<p class="ecbimp-muted">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: largest upload size, such as 8 MB. */
									__( 'A Substack export (.zip) or a saved feed (.xml). Largest file: %s.', 'ecreate-blog-importer' ),
									size_format( wp_max_upload_size() )
								)
							);
							?>
						</p>
					</div>
				</form>

				<div class="ecbimp-card ecbimp-help">
					<h2 class="ecbimp-card-title"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><?php esc_html_e( 'Which way suits your blog', 'ecreate-blog-importer' ); ?></h2>
					<table class="ecbimp-platforms">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'Substack', 'ecreate-blog-importer' ); ?></th>
								<td><?php esc_html_e( 'Upload the export: in Substack open Settings, then Exports, then Create new export. It holds every post, paid posts and drafts included. The address works too, but Substack\'s feed only holds the latest 20 posts.', 'ecreate-blog-importer' ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'WordPress and WordPress.com', 'ecreate-blog-importer' ); ?></th>
								<td><?php esc_html_e( 'Paste the address. Every page of the feed is read, so the whole blog comes across.', 'ecreate-blog-importer' ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Ghost, Blogger, Tumblr', 'ecreate-blog-importer' ); ?></th>
								<td><?php esc_html_e( 'Paste the address. Ghost and Blogger feeds are read page by page.', 'ecreate-blog-importer' ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Medium, Wix, Squarespace and others', 'ecreate-blog-importer' ); ?></th>
								<td><?php esc_html_e( 'Paste the address. Their feeds hold only recent posts, and Wix gives only a summary of each; the list tells you when that is the case.', 'ecreate-blog-importer' ); ?></td>
							</tr>
						</tbody>
					</table>
					<ul class="ecbimp-help-list">
						<li><strong><?php esc_html_e( 'Nothing changes until you say so.', 'ecreate-blog-importer' ); ?></strong> <?php esc_html_e( 'You see every post found, and choose which to import.', 'ecreate-blog-importer' ); ?></li>
						<li><strong><?php esc_html_e( 'Pictures move too.', 'ecreate-blog-importer' ); ?></strong> <?php esc_html_e( 'They are copied into your Media Library, so they keep working after the old blog is closed.', 'ecreate-blog-importer' ); ?></li>
						<li><strong><?php esc_html_e( 'Undo is one click.', 'ecreate-blog-importer' ); ?></strong> <?php esc_html_e( 'It deletes every post and picture the import created.', 'ecreate-blog-importer' ); ?></li>
					</ul>
				</div>

			<?php elseif ( 'reading' === $view ) : ?>

				<div class="ecbimp-card ecbimp-reading" id="ecbimp-reading">
					<span class="spinner is-active" aria-hidden="true"></span>
					<h2><?php esc_html_e( 'Reading your blog', 'ecreate-blog-importer' ); ?></h2>
					<p class="ecbimp-muted ecbimp-source"><?php echo esc_html( $batch['source'] ); ?></p>
					<p class="ecbimp-status" id="ecbimp-read-status" role="status" aria-live="polite"><?php esc_html_e( 'Finding the feed...', 'ecreate-blog-importer' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ecbimp-inline-form">
						<input type="hidden" name="action" value="ecbimp_clear" />
						<?php wp_nonce_field( 'ecbimp_clear' ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( 'Cancel', 'ecreate-blog-importer' ); ?></button>
					</form>
				</div>

			<?php else : ?>

				<?php
				$ecbimp_done     = $counts[ Ecbimp_Items::IMPORTED ];
				$ecbimp_waiting  = $counts[ Ecbimp_Items::WAITING ] + $counts[ Ecbimp_Items::FAILED ];
				$ecbimp_selected = $counts['selected'];
				$ecbimp_title    = '' !== $batch['title'] ? $batch['title'] : $batch['source'];
				$ecbimp_options  = Ecbimp_Import::options( $batch['options'] );
				$ecbimp_has_cats = Ecbimp_Items::has_terms( $batch['id'] );
				?>

				<?php if ( $ecbimp_done && ( 'done' === $batch['state'] || ! $ecbimp_selected ) ) : ?>
					<div class="ecbimp-card ecbimp-finished">
						<span class="dashicons dashicons-yes-alt ecbimp-finished-icon" aria-hidden="true"></span>
						<div class="ecbimp-finished-text">
							<h2>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: number of posts. */
										_n( '%s post imported', '%s posts imported', $ecbimp_done, 'ecreate-blog-importer' ),
										number_format_i18n( $ecbimp_done )
									)
								);
								?>
							</h2>
							<p class="ecbimp-muted">
								<?php
								if ( $counts[ Ecbimp_Items::FAILED ] ) {
									echo esc_html(
										sprintf(
											/* translators: %s: number of posts. */
											_n( '%s post could not be imported; the reason is shown beside it below.', '%s posts could not be imported; the reason is shown beside each below.', $counts[ Ecbimp_Items::FAILED ], 'ecreate-blog-importer' ),
											number_format_i18n( $counts[ Ecbimp_Items::FAILED ] )
										)
									);
								} else {
									esc_html_e( 'Check a few of them, then point your old addresses at the new posts with the redirect list.', 'ecreate-blog-importer' );
								}
								?>
							</p>
							<div class="ecbimp-actions">
								<a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>"><?php esc_html_e( 'See your posts', 'ecreate-blog-importer' ); ?></a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ecbimp-inline-form">
									<input type="hidden" name="action" value="ecbimp_redirects" />
									<?php wp_nonce_field( 'ecbimp_redirects' ); ?>
									<button type="submit" class="button"><span class="dashicons dashicons-randomize" aria-hidden="true"></span><?php esc_html_e( 'Download redirect list', 'ecreate-blog-importer' ); ?></button>
								</form>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ecbimp-inline-form" id="ecbimp-undo-form">
									<input type="hidden" name="action" value="ecbimp_undo" />
									<?php wp_nonce_field( 'ecbimp_undo' ); ?>
									<button type="submit" class="button ecbimp-danger"><?php esc_html_e( 'Undo this import', 'ecreate-blog-importer' ); ?></button>
								</form>
							</div>
							<div class="ecbimp-confirm-slot" id="ecbimp-undo-confirm"></div>
							<p class="ecbimp-muted ecbimp-small"><?php esc_html_e( 'The redirect list is a CSV of old address and new address. It loads straight into the free Redirection plugin (Tools > Redirection > Import), and works with any other redirect tool.', 'ecreate-blog-importer' ); ?></p>
						</div>
					</div>
				<?php endif; ?>

				<div class="ecbimp-card ecbimp-summary">
					<div class="ecbimp-summary-head">
						<div>
							<h2>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: number of posts, 2: blog name or file name. */
										_n( '%1$s post found in %2$s', '%1$s posts found in %2$s', $counts['total'], 'ecreate-blog-importer' ),
										number_format_i18n( $counts['total'] ),
										$ecbimp_title
									)
								);
								?>
							</h2>
							<p class="ecbimp-muted ecbimp-source">
								<?php echo esc_html( 'substack' === $batch['kind'] ? __( 'Substack export', 'ecreate-blog-importer' ) : ( $batch['feed'] ? $batch['feed'] : $batch['source'] ) ); ?>
							</p>
						</div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ecbimp-inline-form" id="ecbimp-clear-form">
							<input type="hidden" name="action" value="ecbimp_clear" />
							<?php wp_nonce_field( 'ecbimp_clear' ); ?>
							<button type="submit" class="button-link"><?php esc_html_e( 'Import a different blog', 'ecreate-blog-importer' ); ?></button>
						</form>
					</div>
					<div class="ecbimp-confirm-slot" id="ecbimp-clear-confirm"></div>

					<?php foreach ( (array) $batch['notes'] as $ecbimp_note ) : ?>
						<div class="ecbimp-note-box">
							<span class="dashicons dashicons-warning" aria-hidden="true"></span>
							<p>
								<?php
								if ( 'summary' === $ecbimp_note ) {
									esc_html_e( 'Some posts in this feed are summaries, not the whole post: the feed gives only the first lines. They are marked "Summary only" below. Importing them still gives you the title, date and summary, with a link back to the full post.', 'ecreate-blog-importer' );
								} elseif ( 'substack' === $ecbimp_note ) {
									esc_html_e( 'A Substack feed holds only your latest 20 posts. For every post, export from Substack (Settings > Exports > Create new export) and upload the ZIP instead.', 'ecreate-blog-importer' );
								} elseif ( 'medium' === $ecbimp_note ) {
									esc_html_e( 'A Medium feed holds only your 10 latest posts. Older posts are not in it.', 'ecreate-blog-importer' );
								} elseif ( 'partial' === $ecbimp_note ) {
									esc_html_e( 'This feed may hold only the latest posts: it gave one page and offers no way to ask for older ones.', 'ecreate-blog-importer' );
								}
								?>
								<?php if ( in_array( $ecbimp_note, array( 'summary', 'partial', 'medium' ), true ) ) : ?>
									<a href="<?php echo esc_url( $ecbimp_contact ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Need every post moved in full? We can do it for you.', 'ecreate-blog-importer' ); ?></a>
								<?php endif; ?>
							</p>
						</div>
					<?php endforeach; ?>

					<?php if ( $ecbimp_waiting ) : ?>
						<div class="ecbimp-options" id="ecbimp-options">
							<fieldset>
								<legend><?php esc_html_e( 'Post status', 'ecreate-blog-importer' ); ?></legend>
								<label><input type="radio" name="ecbimp_status" value="original" <?php checked( 'original', $ecbimp_options['status'] ); ?> /> <?php esc_html_e( 'As on the old blog: published posts are published', 'ecreate-blog-importer' ); ?></label>
								<label><input type="radio" name="ecbimp_status" value="draft" <?php checked( 'draft', $ecbimp_options['status'] ); ?> /> <?php esc_html_e( 'All as drafts, to check before publishing', 'ecreate-blog-importer' ); ?></label>
							</fieldset>
							<fieldset>
								<legend><?php esc_html_e( 'Categories', 'ecreate-blog-importer' ); ?></legend>
								<?php if ( $ecbimp_has_cats ) : ?>
									<label><input type="checkbox" id="ecbimp-terms" <?php checked( $ecbimp_options['terms'] ); ?> /> <?php esc_html_e( 'Keep the blog\'s own categories', 'ecreate-blog-importer' ); ?></label>
								<?php else : ?>
									<input type="hidden" id="ecbimp-terms" value="0" />
								<?php endif; ?>
								<label for="ecbimp-category"><?php esc_html_e( 'Put every post in', 'ecreate-blog-importer' ); ?></label>
								<?php
								wp_dropdown_categories(
									array(
										'id'               => 'ecbimp-category',
										'name'             => 'ecbimp_category',
										'hide_empty'       => false,
										'hierarchical'     => true,
										'show_option_none' => __( 'No extra category', 'ecreate-blog-importer' ),
										'option_none_value' => 0,
										'selected'         => $ecbimp_options['category'],
									)
								);
								?>
							</fieldset>
							<fieldset>
								<legend><?php esc_html_e( 'Pictures', 'ecreate-blog-importer' ); ?></legend>
								<label><input type="checkbox" id="ecbimp-pictures" <?php checked( $ecbimp_options['pictures'] ); ?> /> <?php esc_html_e( 'Copy pictures into the Media Library', 'ecreate-blog-importer' ); ?></label>
								<label><input type="checkbox" id="ecbimp-featured" <?php checked( $ecbimp_options['featured'] ); ?> /> <?php esc_html_e( 'Use the first picture as the featured image', 'ecreate-blog-importer' ); ?></label>
							</fieldset>
						</div>

						<div class="ecbimp-import-row">
							<button type="button" class="button button-primary button-hero" id="ecbimp-import" data-selected="<?php echo (int) $ecbimp_selected; ?>" <?php disabled( 0, $ecbimp_selected ); ?>>
								<?php
								if ( $ecbimp_selected ) {
									echo esc_html(
										sprintf(
											/* translators: %s: number of posts. */
											_n( 'Import %s post', 'Import %s posts', $ecbimp_selected, 'ecreate-blog-importer' ),
											number_format_i18n( $ecbimp_selected )
										)
									);
								} else {
									esc_html_e( 'Tick the posts to import', 'ecreate-blog-importer' );
								}
								?>
							</button>
							<span class="ecbimp-muted"><?php esc_html_e( 'Untick any post you do not want.', 'ecreate-blog-importer' ); ?></span>
						</div>
						<div class="ecbimp-confirm-slot" id="ecbimp-import-confirm"></div>
						<div class="ecbimp-progress" id="ecbimp-progress" hidden><span></span></div>
						<p class="ecbimp-status" id="ecbimp-status" role="status" aria-live="polite"></p>
					<?php endif; ?>
				</div>

				<div class="ecbimp-card ecbimp-list">
					<table class="widefat striped ecbimp-table">
						<thead>
							<tr>
								<td class="manage-column check-column">
									<?php if ( $ecbimp_waiting ) : ?>
										<label class="screen-reader-text" for="ecbimp-pick-all"><?php esc_html_e( 'Tick or untick every post', 'ecreate-blog-importer' ); ?></label>
										<input type="checkbox" id="ecbimp-pick-all" <?php checked( $ecbimp_selected && $ecbimp_selected === $ecbimp_waiting ); ?> />
									<?php endif; ?>
								</td>
								<th class="ecbimp-col-title"><?php esc_html_e( 'Post', 'ecreate-blog-importer' ); ?></th>
								<th class="ecbimp-col-content"><?php esc_html_e( 'Content', 'ecreate-blog-importer' ); ?></th>
								<th class="ecbimp-col-status"><?php esc_html_e( 'Status', 'ecreate-blog-importer' ); ?></th>
							</tr>
						</thead>
						<tbody id="ecbimp-rows">
							<?php
							foreach ( $rows as $ecbimp_row ) {
								echo Ecbimp_Admin::row( $ecbimp_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in Ecbimp_Admin::row().
							}
							?>
						</tbody>
					</table>

					<?php if ( $pages > 1 ) : ?>
						<div class="ecbimp-pagination">
							<?php
							echo wp_kses_post(
								paginate_links(
									array(
										'base'    => add_query_arg( 'paged', '%#%', Ecbimp_Admin::url() ),
										'format'  => '',
										'current' => $paged,
										'total'   => $pages,
									)
								)
							);
							?>
						</div>
					<?php endif; ?>
				</div>

			<?php endif; ?>
		</div>

		<div class="ecbimp-sidebar">

			<div class="ecbimp-promo">
				<span class="ecbimp-promo-icon dashicons dashicons-migrate" aria-hidden="true"></span>
				<div class="ecbimp-promo-text">
					<h3><?php esc_html_e( 'Moving your whole site?', 'ecreate-blog-importer' ); ?></h3>
					<p><?php esc_html_e( 'We move complete sites to WordPress from Wix, Squarespace, Substack, Medium and others: every page rebuilt, design, forms, shop and redirects included. Tell us about your site.', 'ecreate-blog-importer' ); ?></p>
				</div>
				<a class="button ecbimp-promo-button" href="<?php echo esc_url( $ecbimp_contact ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Contact Us', 'ecreate-blog-importer' ); ?>
				</a>
			</div>

			<div class="ecbimp-card ecbimp-more">
				<h3><?php esc_html_e( 'More free plugins by Ecreate', 'ecreate-blog-importer' ); ?></h3>
				<?php $ecbimp_more = Ecbimp_More_Plugins::get( 'ecreate-blog-importer' ); ?>
				<?php if ( $ecbimp_more ) : ?>
					<ul>
						<?php foreach ( $ecbimp_more as $ecbimp_plugin ) : ?>
							<li>
								<a href="<?php echo esc_url( Ecbimp_More_Plugins::plugin_url( $ecbimp_plugin['slug'] ) ); ?>"><?php echo esc_html( $ecbimp_plugin['name'] ); ?></a>
								<span><?php echo esc_html( wp_html_excerpt( $ecbimp_plugin['description'], 90, '...' ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<a href="<?php echo esc_url( Ecbimp_More_Plugins::all_plugins_url() ); ?>"><?php esc_html_e( 'See all our plugins', 'ecreate-blog-importer' ); ?></a>
			</div>
		</div>
	</div>
</div>
