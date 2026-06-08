<?php
/**
 * Token auth for the /wp-json/tamer/v1/* endpoints.
 *
 * Single shared secret stored in wp_options, sent by TAMER on every
 * request as the `X-TAMER-Token` header. Verified with hash_equals so
 * the comparison is constant-time (no timing-side-channel reveals
 * matching prefixes).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Tamer_Publisher_Auth {

    /**
     * REST permission callback. Returns true on a matching token, otherwise
     * a WP_Error with 401 that becomes the JSON response.
     *
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    public static function check_token( WP_REST_Request $request ) {
        $provided = $request->get_header( 'x_tamer_token' );
        if ( empty( $provided ) ) {
            // WP normalizes header names — also try the dashed form just in
            // case (different proxies / setups can strip one or the other).
            $provided = $request->get_header( 'x-tamer-token' );
        }
        if ( empty( $provided ) || ! is_string( $provided ) ) {
            return new WP_Error(
                'tamer_auth_missing',
                'Missing X-TAMER-Token header.',
                array( 'status' => 401 )
            );
        }

        $stored = get_option( TAMER_PUBLISHER_TOKEN_OPTION );
        if ( empty( $stored ) ) {
            // Token was deleted / never generated — refuse rather than
            // accepting an empty match.
            return new WP_Error(
                'tamer_auth_unconfigured',
                'TAMER Publisher has no token configured. Regenerate from Settings → TAMER Publisher.',
                array( 'status' => 401 )
            );
        }

        if ( ! hash_equals( (string) $stored, (string) $provided ) ) {
            return new WP_Error(
                'tamer_auth_invalid',
                'Invalid token.',
                array( 'status' => 401 )
            );
        }

        // License gate: if the last verify reported domain_mismatch (token
        // is registered to a different site — almost certainly a copied
        // plugin), refuse REST traffic even though the local token matches.
        // not_registered + ok both fall through (a fresh install hasn't
        // verified yet and a healthy install both need to keep serving).
        if ( class_exists( 'Tamer_Publisher_Verify' ) && ! Tamer_Publisher_Verify::is_authorised_for_rest() ) {
            return new WP_Error(
                'tamer_auth_domain_mismatch',
                'This plugin token is registered to a different WordPress site. Reconnect from TAMER to authorise this site.',
                array( 'status' => 403 )
            );
        }

        return true;
    }
}
