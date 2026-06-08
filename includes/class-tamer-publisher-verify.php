<?php
/**
 * License-verify / phone-home subsystem.
 *
 * Why this exists:
 *   - The plugin source is PHP — anyone with the ZIP can read it. The
 *     real protection is that the plugin is USELESS without TAMER's
 *     backend confirming it. This class is the link.
 *   - On activation + once a day we POST the site URL + token to
 *     TAMER's /wordpress-plugin/verify endpoint. The backend looks up
 *     the (siteUrl, token) pair against the saved API connections and
 *     replies one of:
 *         ok                — verified, all good
 *         not_registered    — token isn't tied to any TAMER account
 *                             yet (fresh plugin install, user hasn't
 *                             pasted it into TAMER yet — soft warning)
 *         domain_mismatch   — token IS registered, but to a DIFFERENT
 *                             site. Almost certainly a copied/cloned
 *                             plugin — we hard-disable the REST routes
 *                             and show a red admin notice.
 *   - Verification status + last-checked timestamp live in wp_options.
 *     class-tamer-publisher-auth.php reads them to refuse REST traffic
 *     when status is domain_mismatch.
 *
 * Backend URL:
 *   Defaults to https://api.tamer.marketing. Override via a constant
 *   in wp-config.php if you're testing against staging / local:
 *     define( 'TAMER_PUBLISHER_BACKEND_URL', 'https://your-host' );
 *
 * Failure modes:
 *   - Backend unreachable → leave status as-is (don't disable on a
 *     network blip).
 *   - HTTP 5xx → same.
 *   - HTTP 200 with one of the three statuses → store + act.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Tamer_Publisher_Verify {

    const OPTION_STATUS    = 'tamer_publisher_verify_status';
    const OPTION_CHECKED   = 'tamer_publisher_verify_checked_at';
    const OPTION_REASON    = 'tamer_publisher_verify_reason';
    const CRON_HOOK        = 'tamer_publisher_verify_daily';

    public static function default_backend_url(): string {
        if ( defined( 'TAMER_PUBLISHER_BACKEND_URL' ) && is_string( TAMER_PUBLISHER_BACKEND_URL ) ) {
            return rtrim( TAMER_PUBLISHER_BACKEND_URL, '/' );
        }
        return 'https://api.tamer.marketing';
    }

    /**
     * Wire the activation + cron hooks. Called from the plugin bootstrap.
     */
    public static function bootstrap( string $plugin_file ): void {
        register_activation_hook( $plugin_file, array( __CLASS__, 'on_activate' ) );
        register_deactivation_hook( $plugin_file, array( __CLASS__, 'on_deactivate' ) );
        add_action( self::CRON_HOOK, array( __CLASS__, 'run_verify' ) );
        add_action( 'admin_notices', array( __CLASS__, 'maybe_render_notice' ) );
    }

    public static function on_activate(): void {
        // Schedule the daily cron if not already pending. WP's cron runs on
        // page-loads; missing one day is fine, we just want a heartbeat.
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
        }
        // Fire an immediate verify so the admin sees the result on first
        // load instead of waiting a day. Async (single non-blocking call).
        self::run_verify();
    }

    public static function on_deactivate(): void {
        $ts = wp_next_scheduled( self::CRON_HOOK );
        if ( $ts ) {
            wp_unschedule_event( $ts, self::CRON_HOOK );
        }
    }

    /**
     * The actual phone-home. Safe to call repeatedly; if the network is
     * down we just leave the last good status untouched.
     */
    public static function run_verify(): void {
        $token = get_option( TAMER_PUBLISHER_TOKEN_OPTION, '' );
        if ( empty( $token ) ) {
            // Plugin activated without a token (shouldn't happen because
            // activation generates one, but defend against the edge case).
            update_option( self::OPTION_STATUS, 'not_registered', false );
            update_option( self::OPTION_REASON, 'No token present on the plugin.', false );
            update_option( self::OPTION_CHECKED, time(), false );
            return;
        }

        $url  = self::default_backend_url() . '/wordpress-plugin/verify';
        $body = wp_json_encode( array(
            'siteUrl'       => home_url(),
            'token'         => $token,
            'pluginVersion' => defined( 'TAMER_PUBLISHER_VERSION' ) ? TAMER_PUBLISHER_VERSION : 'unknown',
        ) );

        $response = wp_remote_post( $url, array(
            'timeout' => 12,
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ),
            'body'    => $body,
        ) );

        if ( is_wp_error( $response ) ) {
            // Network error — keep previous status; just bump the timestamp
            // so the admin sees we tried.
            update_option( self::OPTION_CHECKED, time(), false );
            return;
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code >= 500 ) {
            update_option( self::OPTION_CHECKED, time(), false );
            return;
        }

        $raw = wp_remote_retrieve_body( $response );
        $data = json_decode( $raw, true );
        if ( ! is_array( $data ) || empty( $data['status'] ) ) {
            update_option( self::OPTION_CHECKED, time(), false );
            return;
        }

        $status = (string) $data['status'];
        if ( ! in_array( $status, array( 'ok', 'not_registered', 'domain_mismatch' ), true ) ) {
            $status = 'not_registered';
        }
        update_option( self::OPTION_STATUS, $status, false );
        update_option( self::OPTION_REASON, isset( $data['reason'] ) ? sanitize_text_field( (string) $data['reason'] ) : '', false );
        update_option( self::OPTION_CHECKED, time(), false );
    }

    /**
     * Convenience for the auth gate. Returns true if the plugin is
     * currently authorised to serve REST traffic. domain_mismatch hard-
     * blocks; not_registered is a soft state (allows the user to
     * activate + paste the token into TAMER without errors flying around).
     */
    public static function is_authorised_for_rest(): bool {
        $status = get_option( self::OPTION_STATUS, '' );
        return $status !== 'domain_mismatch';
    }

    public static function get_status(): array {
        return array(
            'status'    => get_option( self::OPTION_STATUS, '' ),
            'reason'    => get_option( self::OPTION_REASON, '' ),
            'checkedAt' => (int) get_option( self::OPTION_CHECKED, 0 ),
        );
    }

    /**
     * Render an admin notice when the plugin is unverified or mismatched.
     * Only shows to admins (manage_options) and only on wp-admin pages.
     */
    public static function maybe_render_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $status = get_option( self::OPTION_STATUS, '' );

        if ( $status === 'domain_mismatch' ) {
            $reason = get_option( self::OPTION_REASON, '' );
            echo '<div class="notice notice-error"><p><strong>tamerWriter:</strong> ' .
                esc_html( $reason ?: 'This plugin token is registered to a different WordPress site. The connection is disabled until reconnected.' ) .
                '</p></div>';
            return;
        }

        if ( $status === 'not_registered' ) {
            echo '<div class="notice notice-warning"><p><strong>tamerWriter:</strong> ' .
                esc_html__( 'This plugin is not connected to a TAMER account yet. Open Settings → tamerWriter and paste the values into your TAMER dashboard.', 'tamer-publisher' ) .
                '</p></div>';
        }
    }
}
