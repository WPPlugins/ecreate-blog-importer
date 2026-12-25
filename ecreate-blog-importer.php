<?php
/**
 * Plugin Name:       Ecreate Blog Importer for RSS and Substack
 * Plugin URI:        https://www.ecreateinfotech.com/services/web-development
 * Description:       Import a blog into WordPress from its RSS or Atom feed, or from a Substack export. Pictures come into the Media Library, posts become clean blocks, and the original dates are kept.
 * Version:           1.0.0
 * Author:            Ecreate Infotech
 * Author URI:        http://ecreateinfotech.com/
 * Requires at least: 6.3
 * Requires PHP:      7.2
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       ecreate-blog-importer
 * Domain Path:       /languages
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECBIMP_VERSION', '1.0.0' );
define( 'ECBIMP_FILE', __FILE__ );
define( 'ECBIMP_DIR', plugin_dir_path( __FILE__ ) );
define( 'ECBIMP_URL', plugin_dir_url( __FILE__ ) );

require_once ECBIMP_DIR . 'includes/class-ecbimp-items.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-feed.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-substack.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-reader.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-blocks.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-html.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-media.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-import.php';
require_once ECBIMP_DIR . 'includes/class-ecbimp-more-plugins.php';
require_once ECBIMP_DIR . 'admin/class-ecbimp-admin.php';

/**
 * Create the staging table on activation. The version is recorded only once
 * the table is really there, so a failed attempt is tried again.
 */
function ecbimp_activate() {
	if ( Ecbimp_Items::create_table() ) {
		update_option( 'ecbimp_version', ECBIMP_VERSION, false );
	} else {
		delete_option( 'ecbimp_version' );
	}
}
register_activation_hook( __FILE__, 'ecbimp_activate' );

/**
 * Start the plugin.
 */
function ecbimp_init() {

	if ( ! is_admin() ) {
		return;
	}

	// The table is created on activation; this also covers an update, a
	// plugin copied in by hand and a table that could not be created before.
	if ( ECBIMP_VERSION !== get_option( 'ecbimp_version' ) ) {
		ecbimp_activate();
	}

	$admin = new Ecbimp_Admin();
	$admin->register_hooks();
}
add_action( 'plugins_loaded', 'ecbimp_init' );
