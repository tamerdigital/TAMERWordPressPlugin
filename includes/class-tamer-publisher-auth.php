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

        return true;
    }
}
