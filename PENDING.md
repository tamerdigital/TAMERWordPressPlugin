# Pending work — TAMER Publisher rollout

Everything that's NOT code. Code is done and compiles. These are the
distribution + content tasks that need to happen for the plugin to be
live end-to-end.

---

## 1. Push the plugin repo to GitHub

Local repo is initialised with `main` branch + 2 commits. Needs a remote.

```powershell
# Create the empty repo first at github.com/tamerdigital/TAMERWordPressPlugin
# (PUBLIC — wordpress.org reviewers will look at it)
cd C:\Users\Owner\OneDrive\Desktop\Full\TAMERWordPressPlugin
git remote add origin git@github.com:tamerdigital/TAMERWordPressPlugin.git
git push -u origin main
```

**Why:** required before the wordpress.org submission (they ask for a
public repo / homepage URL) and useful for issue tracking from users.

---

## 2. Submit to WordPress.org plugin directory

The canonical install path for end users (search in `wp-admin → Plugins
→ Add New`).

**Steps:**

1. Generate the ZIP:
   ```powershell
   cd C:\Users\Owner\OneDrive\Desktop\Full\TAMERWordPressPlugin
   powershell -ExecutionPolicy Bypass -File ./build-zip.ps1
   # → build/tamer-publisher-1.0.0.zip
   ```
2. Go to <https://wordpress.org/plugins/developers/add/>.
3. Sign in with a WordPress.org account (create one if needed — that's
   the username that appears as "Contributor" on the listing).
4. Upload the ZIP. The form asks for the plugin name + short description
   (both already in `readme.txt`, but it'll prompt anyway).
5. Wait. **First review takes 1–6 weeks.** The reviewer emails back with
   either approval or change requests. Common asks:
   - Add a security disclosure section to the readme (already in ours).
   - Make sure the plugin doesn't add admin notices on every page.
   - Confirm that every `$_POST` / `$_GET` / `$_REQUEST` read is
     sanitized (we have nothing reading those — only the REST handlers
     read JSON via the WP REST framework, which sanitizes for us).
6. On approval, they grant SVN access. SVN is how updates ship after
   that — we tag a release in the SVN repo and the auto-update kicks in
   on every install. (Yes, SVN in 2026 — it's WordPress.)

**Cost:** $0. **Time investment:** ~5–10 hours total counting the back
and forth with the reviewer.

**Once live:** copy the listing URL (e.g.
`https://wordpress.org/plugins/tamer-publisher`) into both placeholder
constants:

- `TAMERFrontend/src/modules/api-settings/components/WordPressConnectionSheet.tsx` → `PLUGIN_STORE_URL`
- `TAMERFrontend/src/modules/api-settings/components/CmsIntegrationsCard.tsx` → `PLUGIN_STORE_URL`

The disabled "WP.org — soon" badges in the UI light up automatically.

---

## 3. Host the ZIP on tamer.marketing

Second download channel for users who'd rather grab the file directly
from us than search the WP directory.

**Steps:**

1. After running `build-zip.ps1`, take `build/tamer-publisher-1.0.0.zip`.
2. Drop it into the marketing site's static folder. Suggested path:
   `https://tamer.marketing/downloads/tamer-publisher-latest.zip`
   (no version in the URL so we don't have to update the link on every
   release — the latest ZIP always replaces the old one).
3. Set `TAMER_DOWNLOAD_URL` in the same two frontend files to that URL.
4. Optional: keep versioned copies at `/downloads/tamer-publisher-1.0.0.zip`
   etc. for users who need to pin a version.

**Recommendation:** automate by adding a step in the marketing site's
deploy to `curl -O` the latest ZIP from a GitHub release. Then a `git
push` of a new tag in the plugin repo → release → marketing site auto
picks it up. Out of scope for v1; do it once you cut v1.0.1.

---

## 4. Record the walkthrough video

The drawer has a 16:9 video card on top with a "Walkthrough video coming
soon" placeholder. Once recorded:

1. Upload to YouTube (unlisted is fine if you don't want it findable).
2. Get the video ID (the `xxxxxxxxxxx` from
   `https://www.youtube.com/watch?v=xxxxxxxxxxx`).
3. Fill the two constants at the top of `WordPressConnectionSheet.tsx`:
   ```ts
   const WALKTHROUGH_URL = "https://www.youtube.com/watch?v=xxxxxxxxxxx";
   const WALKTHROUGH_THUMBNAIL = "https://img.youtube.com/vi/xxxxxxxxxxx/maxresdefault.jpg";
   ```
4. The placeholder turns into a real clickable thumbnail with the
   YouTube play button — opens the video in a new tab.

**Suggested script (2 min):**

1. (10s) Where to go in TAMER → Settings → API Connections → CMS &
   Publishing → click Connect on WordPress.
2. (30s) Download the plugin (show both channels: WP.org search vs
   direct ZIP) → upload + activate in wp-admin.
3. (30s) wp-admin → Settings → TAMER Publisher → copy the URL + Token.
4. (30s) Paste both in the TAMER drawer → click Connect → green "Tested
   live" success.
5. (20s) Open any article in the editor → Publish drawer → click
   "Publish to WordPress" → show it appearing live on the blog.

---

## 5. Write the setup-guide help article

The drawer also has a "Setup Guide" button slot pointing at
`SETUP_GUIDE_URL` (empty by default, button disabled).

Write the same flow as the video but as a step-by-step article with
screenshots on `tamer.marketing/help/connect-wordpress` (or wherever the
help center lives). Then set:

```ts
const SETUP_GUIDE_URL = "https://tamer.marketing/help/connect-wordpress";
```

in both the sheet and the card. Two URL fills total.

---

## 6. (Optional) Logo + screenshots for the WP.org listing

The wp-admin "Add New Plugins" search shows a card with:

- **Icon** 256×256 PNG (square logo, transparent bg). File names:
  `assets/icon-256x256.png` + `icon-128x128.png` inside the SVN repo's
  `assets/` folder (NOT inside the plugin ZIP — they go in a separate
  SVN folder that WP.org reads).
- **Banner** 1544×500 PNG, file name `banner-1544x500.png`. Shown on
  the plugin's listing page header. Optional but makes the listing look
  pro.
- **Screenshots** numbered `screenshot-1.png` through `screenshot-N.png`.
  Each corresponds to the matching `1. Description...` line in the
  readme's `== Screenshots ==` section (we haven't added one yet — add
  it when the screenshots exist).

We can ship v1 without these — the listing just looks plainer. Add for
v1.1 once a designer has spent 30 minutes on it.

---

## Quick reference: where to fill what after each step

| When this is done | Set this constant | In this file(s) |
|---|---|---|
| WP.org listing live | `PLUGIN_STORE_URL` | `WordPressConnectionSheet.tsx`, `CmsIntegrationsCard.tsx` |
| ZIP on tamer.marketing | `TAMER_DOWNLOAD_URL` | same two files |
| Video on YouTube | `WALKTHROUGH_URL` + `WALKTHROUGH_THUMBNAIL` | `WordPressConnectionSheet.tsx` |
| Help article published | `SETUP_GUIDE_URL` | same two files |

Each placeholder is at the top of its file with a `// ─── Placeholders ─`
comment — search "PLUGIN_STORE_URL" and you'll land on them.

---

## What's NOT pending (already done)

- ✅ Plugin code (auth, REST routes, admin page, JSON-LD inject)
- ✅ `readme.txt` in the WP.org-required format
- ✅ `build-zip.ps1` script that packages the ZIP correctly
- ✅ Backend `publishToWordpress` + `unpublishFromWordpress` flows
- ✅ Frontend connection drawer + publish drawer integration
- ✅ Live health-check validation on save (no silent bad-key saves)
- ✅ SSRF guard on the user-supplied siteUrl
- ✅ Local git repo with initial commits

Ready to ship when items 1–3 above are done.
