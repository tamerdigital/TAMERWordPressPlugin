=== tamerWriter ===
Contributors: tamermarketing
Tags: ai, ai content, content marketing, publishing, seo
Requires at least: 5.6
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.0
License: Proprietary
License URI: https://tamer.marketing

Push AI-generated articles from TAMER straight to your WordPress site as native posts — themes, SEO plugins and comments keep working.

== Description ==

**tamerWriter** is the bridge plugin that lets the [TAMER](https://tamer.marketing) content generator publish articles to this WordPress site as regular posts. After you connect your site once, every article you finish in TAMER can be published — or re-published — with one click.

= What it does =

* Adds a small REST namespace at `/wp-json/tamer/v1` that TAMER calls.
* Creates new posts with the article HTML, featured image, excerpt and meta description.
* Updates a post in place when you re-publish from TAMER (no duplicates).
* Trashes a post when you unpublish from TAMER.
* Writes the meta description into Yoast SEO and Rank Math meta keys, so whichever SEO plugin you use picks it up automatically.
* Injects the article's JSON-LD schema into `<head>` on the single post view.
* Runs a license/verify ping to tamer.marketing on activation and once a day. This is what lets us auto-disable the plugin if the connection token is reused on a different site.

= What it does NOT do =

* Track you, your visitors, or your site.
* Replace your theme, editor or SEO plugin.
* Modify any existing posts, pages or settings beyond the one option storing the connection token.

= How it works =

1. Install + activate the plugin.
2. Open **Settings → tamerWriter** and copy the Site URL + Token.
3. In TAMER (Settings → API Connections → CMS & Publishing → WordPress), paste both and connect. We run a live health check on your site before saving.
4. Generate articles in TAMER as usual; the editor's Publish drawer now shows your site as a target.

== Installation ==

= Manual upload (recommended for now) =

1. Download the ZIP from your TAMER dashboard.
2. In wp-admin go to **Plugins → Add New → Upload Plugin**.
3. Upload the ZIP, then activate.
4. Go to **Settings → tamerWriter** to grab your Site URL + Token.

== Frequently Asked Questions ==

= Do I need a TAMER account to use this plugin? =

Yes. The plugin is the receiver — TAMER is what sends articles to it. Without a TAMER account there's nothing for the plugin to do.

= Where is the token stored? =

In your WordPress `wp_options` table as `tamer_publisher_token`. It's generated locally on activation with `wp_generate_password()` and only ever leaves your site if you copy it into TAMER yourself.

= I think the token leaked, how do I rotate it? =

Go to **Settings → tamerWriter → Regenerate token**. The old token stops working immediately; copy the new one into TAMER's connection screen to keep publishing.

= What happens to my posts if I deactivate the plugin? =

Nothing — posts published via TAMER are regular WordPress posts. Deactivating only stops new publishes from working. Uninstalling removes the stored token but leaves every post in place.

= Does it support custom post types or page builders? =

v1 publishes to the standard `post` post type. Page builder content (Elementor, Divi, etc.) renders fine because the HTML is stored in `post_content` as usual.

= What data is sent to tamer.marketing? =

Only on activation + once a day, the plugin POSTs `{siteUrl, token, pluginVersion}` to `tamer.marketing/wordpress-plugin/verify` so the backend can confirm the token is still authorised for this site. No post content, no visitor data, no analytics.

= What WordPress versions does it support? =

WordPress 5.6+ and PHP 7.4+ — the same baseline the WordPress.org "Recommended" requirements ask for.

== Changelog ==

= 1.1.0 =
* Added license/verify daily ping. The plugin now phones home to tamer.marketing on activation + once daily to confirm the connection token is registered to this site. If the same token is detected on a different domain, the plugin disables itself and shows an admin notice.
* Renamed to **tamerWriter** (user-facing). REST namespace, token option key and PHP class names unchanged — existing connections keep working through the upgrade.

= 1.0.0 =
* Initial release.
* REST namespace `/wp-json/tamer/v1` with `/health`, `POST /articles`, `PATCH /articles/<id>`, `DELETE /articles/<id>`.
* Settings page with site URL, token (show/hide/copy), and regenerate.
* Yoast + Rank Math meta-description compatibility.
* JSON-LD schema injection into `<head>` on single posts.
* Featured image side-loading via the standard WordPress media pipeline.
