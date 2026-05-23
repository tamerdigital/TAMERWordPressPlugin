<?php
/**
 * Fired when the user clicks "Delete" on the plugin in /wp-admin/plugins.php.
 * Removes the stored token. We do NOT touch any posts — articles published
 * via TAMER stay on the site untouched.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'tamer_publisher_token' );
