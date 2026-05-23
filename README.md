# TAMER Publisher — WordPress Plugin

Receives articles pushed from the [TAMER](https://tamer.marketing) content
generator and publishes them as native WordPress posts.

## What it does

Adds a small REST API to your WordPress site under `/wp-json/tamer/v1/...`
that TAMER calls to:

- Create a new post (or page / custom post type) from a generated article.
- Update an existing post (re-publish from TAMER overwrites the content).
- Delete a post (unpublish from TAMER removes it).

Each post is stored as a regular WordPress post — themes, SEO plugins,
caching, comments, etc. all keep working unchanged.

## Install (manual, v1)

1. Download the plugin ZIP from your TAMER dashboard → Settings → API
   Connections → CMS & Publishing → WordPress → "Download Plugin".
2. In WordPress: **Plugins → Add New → Upload Plugin**, pick the ZIP,
   activate.
3. Go to **Settings → TAMER Publisher**.
4. Copy the **Site URL** and **Token** shown there.
5. Back in TAMER: paste both into the WordPress connection form
   ("Connect WordPress" button) and click **Test Connection**. Green
   check means you're done.

The token can be regenerated at any time — doing so invalidates the
previous token.

## REST API contract

Every endpoint requires the header `X-TAMER-Token: <token from settings page>`.

### `GET /wp-json/tamer/v1/health`

Returns site metadata so TAMER can confirm the plugin is installed +
the token is valid.

```json
{
  "ok": true,
  "siteUrl": "https://example.com",
  "siteName": "My Blog",
  "plugin": "tamer-publisher",
  "version": "1.0.0",
  "contractVersion": 1
}
```

### `POST /wp-json/tamer/v1/articles`

Creates a new post. Body:

```json
{
  "externalRef": "tamer-article-123",
  "slug": "content-marketing-saas",
  "title": "Content Marketing for SaaS",
  "language": "en",
  "status": "publish",
  "content": "<p>HTML body...</p>",
  "excerpt": "Short description used for meta description fallback.",
  "meta": {
    "title": "Content Marketing for SaaS | My Blog",
    "description": "How to build...",
    "keywords": ["content marketing", "saas"]
  },
  "featuredImage": {
    "url": "https://cdn.tamer.../image.jpg",
    "alt": "Hero image alt text"
  },
  "categories": ["Marketing"],
  "tags": ["saas", "content"],
  "schemaJsonLd": "{...stringified JSON-LD...}",
  "publishedAt": "2026-05-22T10:30:00Z"
}
```

Returns:

```json
{
  "id": "412",
  "url": "https://example.com/2026/05/content-marketing-saas/",
  "publishedAt": "2026-05-22T10:30:14Z"
}
```

### `PATCH /wp-json/tamer/v1/articles/<id>`

Same body shape as POST; updates the post. Returns same shape as POST.

### `DELETE /wp-json/tamer/v1/articles/<id>`

Removes the post (trash, not permanent delete). Returns `{ "ok": true }`.
A 404 means the post no longer exists — TAMER treats that as success.

## Security

- Token is stored in `wp_options` as `tamer_publisher_token`. Regenerated
  any time from the settings page. Generated with `wp_generate_password()`
  (cryptographically random, 64 chars, no ambiguous characters).
- Every request checks the token via `hash_equals` (constant-time compare,
  no timing-side-channel).
- All input is sanitized via `wp_kses_post` for HTML body, `sanitize_text_field`
  for shorter strings, `esc_url_raw` for URLs.
- Featured images are downloaded with `media_sideload_image` (WP's own
  helper that runs through the standard upload pipeline + MIME checks).

## License

Proprietary, ships with TAMER subscriptions.
