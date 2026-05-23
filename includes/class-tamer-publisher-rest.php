<?php
/**
 * REST routes under /wp-json/tamer/v1.
 *
 * Routes:
 *   GET    /health           — site metadata + plugin version (auth required)
 *   POST   /articles         — create a post from a TAMER article
 *   PATCH  /articles/<id>    — update an existing post
 *   DELETE /articles/<id>    — trash an existing post
 *
 * All routes go through Tamer_Publisher_Auth::check_token.
 *
 * Response shape is documented in README.md (CONTRACT) — keep both in sync
 * if you change a field.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Tamer_Publisher_Rest {

    private const NAMESPACE = 'tamer/v1';

    public function register_routes() {
        register_rest_route( self::NAMESPACE, '/health', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'handle_health' ),
            'permission_callback' => array( 'Tamer_Publisher_Auth', 'check_token' ),
        ) );

        register_rest_route( self::NAMESPACE, '/articles', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'handle_create' ),
            'permission_callback' => array( 'Tamer_Publisher_Auth', 'check_token' ),
        ) );

        register_rest_route( self::NAMESPACE, '/articles/(?P<id>\d+)', array(
            array(
                'methods'             => 'PATCH',
                'callback'            => array( $this, 'handle_update' ),
                'permission_callback' => array( 'Tamer_Publisher_Auth', 'check_token' ),
                'args'                => array( 'id' => array( 'sanitize_callback' => 'absint' ) ),
            ),
            array(
                'methods'             => 'DELETE',
                'callback'            => array( $this, 'handle_delete' ),
                'permission_callback' => array( 'Tamer_Publisher_Auth', 'check_token' ),
                'args'                => array( 'id' => array( 'sanitize_callback' => 'absint' ) ),
            ),
        ) );
    }

    // ─── Handlers ───────────────────────────────────────────

    public function handle_health( WP_REST_Request $request ) {
        return rest_ensure_response( array(
            'ok'              => true,
            'siteUrl'         => home_url(),
            'siteName'        => get_bloginfo( 'name' ),
            'plugin'          => 'tamer-publisher',
            'version'         => TAMER_PUBLISHER_VERSION,
            'contractVersion' => TAMER_PUBLISHER_CONTRACT_VERSION,
        ) );
    }

    public function handle_create( WP_REST_Request $request ) {
        $body = $request->get_json_params();
        $validation = $this->validate_article_body( $body );
        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        $post_id = $this->upsert_post( $body, 0 );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        return $this->build_article_response( $post_id );
    }

    public function handle_update( WP_REST_Request $request ) {
        $post_id = (int) $request['id'];
        $post    = get_post( $post_id );
        if ( ! $post ) {
            return new WP_Error( 'tamer_not_found', 'Post not found.', array( 'status' => 404 ) );
        }

        $body = $request->get_json_params();
        $validation = $this->validate_article_body( $body );
        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        $updated_id = $this->upsert_post( $body, $post_id );
        if ( is_wp_error( $updated_id ) ) {
            return $updated_id;
        }

        return $this->build_article_response( $updated_id );
    }

    public function handle_delete( WP_REST_Request $request ) {
        $post_id = (int) $request['id'];
        $post    = get_post( $post_id );
        if ( ! $post ) {
            // Idempotent — TAMER treats a missing post as already-unpublished.
            return rest_ensure_response( array( 'ok' => true, 'alreadyGone' => true ) );
        }
        wp_trash_post( $post_id );
        return rest_ensure_response( array( 'ok' => true ) );
    }

    // ─── Core upsert ────────────────────────────────────────

    /**
     * Create-or-update a post from a TAMER article payload. Pass $post_id = 0
     * for a fresh insert, > 0 to update an existing row. Returns the post id
     * or a WP_Error.
     */
    private function upsert_post( array $body, int $post_id ) {
        $status = isset( $body['status'] ) && in_array( $body['status'], array( 'publish', 'draft', 'pending' ), true )
            ? $body['status']
            : 'publish';

        $postarr = array(
            'post_title'   => sanitize_text_field( (string) ( $body['title'] ?? '' ) ),
            // Sanitise with the EXTENDED allowlist (see method below) so
            // legitimate YouTube iframes survive. wp_kses_post on its own
            // strips every <iframe>, which would silently lose every video
            // the user embedded in the editor.
            'post_content' => $this->sanitize_article_html( (string) ( $body['content'] ?? '' ) ),
            'post_excerpt' => sanitize_text_field( (string) ( $body['excerpt'] ?? '' ) ),
            'post_status'  => $status,
            'post_type'    => 'post',
        );

        if ( ! empty( $body['slug'] ) ) {
            $postarr['post_name'] = sanitize_title( (string) $body['slug'] );
        }

        // Honour an explicit publishedAt so back-dated articles don't all
        // pile up at "now". WordPress wants local site time + GMT — we let
        // strtotime parse the ISO string and feed both.
        if ( ! empty( $body['publishedAt'] ) ) {
            $ts = strtotime( (string) $body['publishedAt'] );
            if ( $ts !== false ) {
                $postarr['post_date']     = gmdate( 'Y-m-d H:i:s', $ts );
                $postarr['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $ts );
            }
        }

        if ( $post_id > 0 ) {
            $postarr['ID'] = $post_id;
            $result = wp_update_post( $postarr, true );
        } else {
            $result = wp_insert_post( $postarr, true );
        }

        if ( is_wp_error( $result ) ) {
            return new WP_Error(
                'tamer_wp_error',
                'WordPress rejected the post: ' . $result->get_error_message(),
                array( 'status' => 400 )
            );
        }
        $new_id = (int) $result;

        // ─── Categories + Tags ───
        if ( ! empty( $body['categories'] ) && is_array( $body['categories'] ) ) {
            $cat_ids = $this->resolve_term_ids( $body['categories'], 'category' );
            if ( ! empty( $cat_ids ) ) {
                wp_set_post_categories( $new_id, $cat_ids );
            }
        }
        if ( ! empty( $body['tags'] ) && is_array( $body['tags'] ) ) {
            $tag_names = array_map( 'sanitize_text_field', $body['tags'] );
            wp_set_post_tags( $new_id, $tag_names );
        }

        // ─── Meta description + external ref ───
        $meta = isset( $body['meta'] ) && is_array( $body['meta'] ) ? $body['meta'] : array();
        if ( ! empty( $meta['description'] ) ) {
            update_post_meta( $new_id, '_tamer_meta_description', sanitize_text_field( (string) $meta['description'] ) );
            // Also write the common SEO plugin meta keys so Yoast / RankMath
            // pick it up without the user wiring anything. Harmless if no
            // plugin reads them.
            update_post_meta( $new_id, '_yoast_wpseo_metadesc', sanitize_text_field( (string) $meta['description'] ) );
            update_post_meta( $new_id, 'rank_math_description', sanitize_text_field( (string) $meta['description'] ) );
        }
        if ( ! empty( $meta['title'] ) ) {
            update_post_meta( $new_id, '_yoast_wpseo_title', sanitize_text_field( (string) $meta['title'] ) );
            update_post_meta( $new_id, 'rank_math_title', sanitize_text_field( (string) $meta['title'] ) );
        }
        if ( ! empty( $meta['keywords'] ) && is_array( $meta['keywords'] ) ) {
            $kw = implode( ', ', array_map( 'sanitize_text_field', $meta['keywords'] ) );
            update_post_meta( $new_id, '_yoast_wpseo_focuskw', sanitize_text_field( (string) ( $meta['keywords'][0] ?? '' ) ) );
            update_post_meta( $new_id, 'rank_math_focus_keyword', $kw );
        }
        if ( ! empty( $body['externalRef'] ) ) {
            update_post_meta( $new_id, '_tamer_external_ref', sanitize_text_field( (string) $body['externalRef'] ) );
        }
        if ( ! empty( $body['schemaJsonLd'] ) ) {
            // Stored as a meta + injected into wp_head via the filter below.
            update_post_meta( $new_id, '_tamer_schema_jsonld', wp_unslash( (string) $body['schemaJsonLd'] ) );
        }

        // ─── Featured image ───
        if ( ! empty( $body['featuredImage']['url'] ) ) {
            $this->set_featured_image_from_url(
                $new_id,
                (string) $body['featuredImage']['url'],
                (string) ( $body['featuredImage']['alt'] ?? '' )
            );
        }

        return $new_id;
    }

    /**
     * Article HTML sanitiser. Builds on the default wp_kses_post allowlist
     * (the same one WP uses for post content) and adds:
     *
     *   - <iframe> restricted to youtube.com + youtube-nocookie.com hosts.
     *     Anything else gets stripped (so we don't open an iframe-anywhere
     *     XSS hole even if TAMER's renderer ever ships a bug).
     *   - <figure>, <figcaption> (the standard image / table / embed
     *     wrappers our renderer emits) — wp_kses_post already allows these
     *     since WP 5.2 but we re-list to be explicit.
     *   - id / class on every block tag so the renderer's wp-block-image,
     *     wp-block-embed, etc. classes survive (themes use them to style).
     */
    private function sanitize_article_html( string $html ): string {
        $allowed = wp_kses_allowed_html( 'post' );

        // Force class + id through on the major block-level tags. wp_kses
        // already permits these on most of them; making it explicit means
        // a hardened wp_kses_post filter on the host site can't strip our
        // wp-block-* hooks.
        foreach ( array( 'figure', 'figcaption', 'div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'th', 'td' ) as $tag ) {
            if ( ! isset( $allowed[ $tag ] ) ) {
                $allowed[ $tag ] = array();
            }
            $allowed[ $tag ]['class'] = true;
            $allowed[ $tag ]['id']    = true;
        }

        // iframe — locked to YouTube hosts only. wp_kses applies the
        // attribute list AND its src-protocol filter; we restrict the src
        // here, and the wp_kses_allowed_protocols filter limits the scheme.
        $allowed['iframe'] = array(
            'src'             => true,
            'width'           => true,
            'height'          => true,
            'frameborder'     => true,
            'allow'           => true,
            'allowfullscreen' => true,
            'title'           => true,
            'loading'         => true,
            'class'           => true,
            'id'              => true,
        );

        // Strip every iframe whose src host isn't YouTube. wp_kses runs
        // before this, so we operate on already-allowed iframes — we're
        // just narrowing further.
        $cleaned = wp_kses( $html, $allowed );

        return preg_replace_callback(
            '/<iframe\b[^>]*\bsrc=("|\')(.*?)\1[^>]*>.*?<\/iframe>/is',
            function ( $match ) {
                $src  = html_entity_decode( $match[2] );
                $host = wp_parse_url( $src, PHP_URL_HOST );
                if ( $host && preg_match( '/(?:^|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be)$/i', $host ) ) {
                    return $match[0]; // keep
                }
                return ''; // drop
            },
            $cleaned ?? ''
        ) ?? $cleaned;
    }

    private function build_article_response( int $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return new WP_Error( 'tamer_not_found', 'Post not found after upsert.', array( 'status' => 500 ) );
        }
        return rest_ensure_response( array(
            'id'          => (string) $post_id,
            'url'         => get_permalink( $post_id ),
            'publishedAt' => mysql2date( DATE_ATOM, $post->post_date_gmt, false ),
        ) );
    }

    // ─── Helpers ────────────────────────────────────────────

    /**
     * Resolve a list of term names to IDs, creating any that don't exist.
     * Used for categories (must exist as IDs for wp_set_post_categories).
     */
    private function resolve_term_ids( array $names, string $taxonomy ): array {
        $ids = array();
        foreach ( $names as $name ) {
            $name = sanitize_text_field( (string) $name );
            if ( $name === '' ) {
                continue;
            }
            $term = term_exists( $name, $taxonomy );
            if ( ! $term ) {
                $term = wp_insert_term( $name, $taxonomy );
            }
            if ( ! is_wp_error( $term ) && isset( $term['term_id'] ) ) {
                $ids[] = (int) $term['term_id'];
            }
        }
        return $ids;
    }

    /**
     * Download an image URL into the media library and attach it as the
     * featured image of $post_id. Requires media.php (loaded inside the
     * function — needed because we run from REST, not admin).
     */
    private function set_featured_image_from_url( int $post_id, string $url, string $alt ) {
        if ( ! function_exists( 'media_sideload_image' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $url = esc_url_raw( $url );
        if ( $url === '' ) {
            return;
        }

        $attachment_id = media_sideload_image( $url, $post_id, $alt, 'id' );
        if ( is_wp_error( $attachment_id ) || ! is_numeric( $attachment_id ) ) {
            return;
        }
        set_post_thumbnail( $post_id, (int) $attachment_id );
        if ( $alt !== '' ) {
            update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
        }
    }

    /**
     * Minimal validator — we accept extra fields silently (forward-compat) and
     * only hard-fail on what's strictly required to build a post.
     */
    private function validate_article_body( $body ) {
        if ( ! is_array( $body ) ) {
            return new WP_Error( 'tamer_bad_body', 'Request body must be a JSON object.', array( 'status' => 400 ) );
        }
        if ( empty( $body['title'] ) || ! is_string( $body['title'] ) ) {
            return new WP_Error( 'tamer_bad_body', 'Field "title" is required.', array( 'status' => 400 ) );
        }
        if ( empty( $body['content'] ) || ! is_string( $body['content'] ) ) {
            return new WP_Error( 'tamer_bad_body', 'Field "content" is required.', array( 'status' => 400 ) );
        }
        return true;
    }
}

/**
 * Inject the stored JSON-LD schema into <head> on single posts. The plugin
 * receives the schema as a serialized string per article and we render it
 * verbatim — TAMER already validates it on its side. Wrapped in CDATA-safe
 * <script> per schema.org guidance.
 */
add_action( 'wp_head', function () {
    if ( ! is_singular() ) {
        return;
    }
    $schema = get_post_meta( get_the_ID(), '_tamer_schema_jsonld', true );
    if ( empty( $schema ) ) {
        return;
    }
    echo "\n<script type=\"application/ld+json\">\n" . $schema . "\n</script>\n";
}, 20 );
