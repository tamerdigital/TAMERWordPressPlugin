<?php
/**
 * Admin UI — adds Settings → TAMER Publisher.
 *
 * Renders a one-page form that shows:
 *   - The site URL (so the user pastes the right one into TAMER, not a
 *     local override).
 *   - The connection token, with copy + show/hide buttons.
 *   - A "Regenerate token" button that wipes the old one and creates a new
 *     one (TAMER side must be updated after).
 *   - Step-by-step paste instructions.
 *
 * No POST handler beyond regenerate — there's nothing else to configure.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Tamer_Publisher_Admin {

    private static ?Tamer_Publisher_Admin $instance = null;

    public static function instance(): Tamer_Publisher_Admin {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_post_tamer_publisher_regenerate', array( $this, 'handle_regenerate' ) );
    }

    public function register_menu() {
        add_options_page(
            'TAMER Publisher',           // Page title
            'TAMER Publisher',           // Menu title
            'manage_options',            // Capability
            'tamer-publisher',           // Slug
            array( $this, 'render_page' )
        );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $token    = get_option( TAMER_PUBLISHER_TOKEN_OPTION, '' );
        $site_url = home_url();
        $regen_url = wp_nonce_url(
            admin_url( 'admin-post.php?action=tamer_publisher_regenerate' ),
            'tamer_publisher_regenerate'
        );
        ?>
        <div class="wrap">
            <h1>TAMER Publisher</h1>
            <p style="max-width:720px;">
                This plugin lets <a href="https://tamer.marketing" target="_blank" rel="noreferrer">TAMER</a>
                push generated articles to this WordPress site as regular posts. Copy the
                two values below into TAMER → <strong>Settings → API Connections → CMS &amp; Publishing → WordPress</strong>.
            </p>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="tamer-site-url">Site URL</label></th>
                    <td>
                        <input id="tamer-site-url" type="text" class="regular-text code"
                               readonly value="<?php echo esc_attr( $site_url ); ?>" style="width:480px;" />
                        <button type="button" class="button" onclick="tamerCopy('tamer-site-url', this)">Copy</button>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="tamer-token">Token</label></th>
                    <td>
                        <input id="tamer-token" type="password" class="regular-text code"
                               readonly value="<?php echo esc_attr( $token ); ?>" style="width:480px;" />
                        <button type="button" class="button" onclick="tamerToggleShow('tamer-token', this)">Show</button>
                        <button type="button" class="button" onclick="tamerCopy('tamer-token', this)">Copy</button>
                        <p class="description" style="margin-top:8px;">
                            Treat the token like a password. Regenerating below invalidates the previous one
                            — TAMER will need to be updated after.
                        </p>
                    </td>
                </tr>
            </table>

            <h2>Regenerate token</h2>
            <p>Use this if you think the token leaked. The current TAMER connection will stop working
               until you paste the new token into TAMER.</p>
            <p>
                <a href="<?php echo esc_url( $regen_url ); ?>"
                   class="button button-secondary"
                   onclick="return confirm('Regenerate the token? The current TAMER connection will stop working until you update TAMER with the new token.');">
                   Regenerate token
                </a>
            </p>

            <h2>Status</h2>
            <p>
                The plugin exposes <code>/wp-json/tamer/v1/...</code> for TAMER to call.
                <br />
                Endpoint base: <code><?php echo esc_html( rest_url( 'tamer/v1' ) ); ?></code>
            </p>
        </div>

        <script>
        function tamerCopy(id, btn) {
            var el = document.getElementById(id);
            if (!el) return;
            var prev = el.type;
            el.type = 'text';
            el.select();
            el.setSelectionRange(0, 99999);
            try { document.execCommand('copy'); } catch (e) {}
            el.type = prev;
            var oldText = btn.textContent;
            btn.textContent = 'Copied!';
            setTimeout(function () { btn.textContent = oldText; }, 1500);
        }
        function tamerToggleShow(id, btn) {
            var el = document.getElementById(id);
            if (!el) return;
            if (el.type === 'password') { el.type = 'text'; btn.textContent = 'Hide'; }
            else                          { el.type = 'password'; btn.textContent = 'Show'; }
        }
        </script>
        <?php
    }

    public function handle_regenerate() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'tamer_publisher_regenerate' );

        $new_token = wp_generate_password( 64, false, false );
        update_option( TAMER_PUBLISHER_TOKEN_OPTION, $new_token, false );

        wp_safe_redirect( admin_url( 'options-general.php?page=tamer-publisher&regenerated=1' ) );
        exit;
    }
}
