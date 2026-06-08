<?php
/**
 * Plugin Name:       tamerWriter
 * Plugin URI:        https://tamer.marketing
 * Description:       Publish AI-generated articles from tamerWriter directly to this WordPress site.
 * Version:           1.1.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            TAMER
 * Author URI:        https://tamer.marketing
 * License:           Proprietary
 * Text Domain:       tamer-publisher
 *
 * What this plugin does:
 *   - Adds a small REST namespace (/wp-json/tamer/v1) that TAMER calls
 *     to create / update / delete posts.
 *   - Adds a Settings page (Settings → TAMER Publisher) where the user
 *     copies the site URL + token to paste back into TAMER (the admin
 *     page is under Settings → tamerWriter — see admin class).
 *   - Stores ONE token in wp_options. Regenerating invalidates the old.
 *
 * It does NOT:
 *   - Run any outbound HTTP. TAMER pushes to this site, never the reverse.
 *   - Track or analytics anything.
 *   - Modify the site theme, posts, or settings beyond the option storing
 *     the token.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Direct file access blocked — WP loads us, nothing else should.
}

define( 'TAMER_PUBLISHER_VERSION', '1.1.0' );
define( 'TAMER_PUBLISHER_CONTRACT_VERSION', 1 );
define( 'TAMER_PUBLISHER_TOKEN_OPTION', 'tamer_publisher_token' );
define( 'TAMER_PUBLISHER_FILE', __FILE__ );

require_once plugin_dir_path( __FILE__ ) . 'includes/class-tamer-publisher-auth.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tamer-publisher-rest.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tamer-publisher-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tamer-publisher-verify.php';

// License-verify (phone-home): schedules the daily cron, fires an
// immediate verify on activation, and registers the admin notice when
// the plugin is unregistered or registered to a different domain. The
// REST auth gate above also checks this status. See class for details.
Tamer_Publisher_Verify::bootstrap( __FILE__ );

/**
 * Activation: generate a token on first activation (and only then — never
 * overwrite an existing token, in case the plugin is reactivated and TAMER
 * already has the token saved). Using wp_generate_password for entropy +
 * url-safe chars.
 */
function tamer_publisher_activate() {
    if ( ! get_option( TAMER_PUBLISHER_TOKEN_OPTION ) ) {
        update_option(
            TAMER_PUBLISHER_TOKEN_OPTION,
            wp_generate_password( 64, false, false ),
            false // not autoloaded — only read inside our REST handlers
        );
    }
}
register_activation_hook( __FILE__, 'tamer_publisher_activate' );

/**
 * Deactivation: deliberately a NOOP. We don't delete the token because
 * (a) reactivating shouldn't break the TAMER connection silently, and
 * (b) uninstall.php handles real cleanup when the user removes the plugin.
 */

// Boot the three subsystems on `init` so options + i18n are loaded.
add_action( 'init', function () {
    Tamer_Publisher_Admin::instance();
} );

add_action( 'rest_api_init', function () {
    ( new Tamer_Publisher_Rest() )->register_routes();
} );
