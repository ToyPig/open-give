<?php
/**
 * Plugin Name:       OpenGive
 * Plugin URI:        https://github.com/ToyPig/open-give
 * Description:       Simple, free, open source donations for WordPress. One-off and recurring gifts through Stripe Checkout, with a block, a shortcode and a donations list.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Toypig
 * Author URI:        https://github.com/ToyPig
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       open-give
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

define( 'OPENGIVE_VERSION', '1.0.0' );
define( 'OPENGIVE_FILE', __FILE__ );
define( 'OPENGIVE_DIR', __DIR__ );
define( 'OPENGIVE_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/class-opengive-db.php';
require_once __DIR__ . '/includes/class-opengive-settings.php';
require_once __DIR__ . '/includes/class-opengive-stripe.php';
require_once __DIR__ . '/includes/class-opengive-money.php';
require_once __DIR__ . '/includes/class-opengive-form.php';
require_once __DIR__ . '/includes/class-opengive-checkout.php';
require_once __DIR__ . '/includes/class-opengive-webhook.php';
require_once __DIR__ . '/includes/class-opengive-emails.php';
require_once __DIR__ . '/includes/class-opengive-manage.php';
require_once __DIR__ . '/includes/class-opengive-privacy.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-opengive-admin.php';
	require_once __DIR__ . '/includes/class-opengive-list-table.php';
	require_once __DIR__ . '/includes/class-opengive-setup.php';
}

register_activation_hook( __FILE__, array( 'OpenGive_DB', 'install' ) );

add_action( 'plugins_loaded', array( 'OpenGive_DB', 'maybe_upgrade' ) );

OpenGive_Settings::init();
OpenGive_Form::init();
OpenGive_Checkout::init();
OpenGive_Webhook::init();
OpenGive_Manage::init();
OpenGive_Privacy::init();

if ( is_admin() ) {
	OpenGive_Admin::init();
	OpenGive_Setup::init();
}
