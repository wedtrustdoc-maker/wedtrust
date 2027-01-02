# WedTrust.lk

Sri Lankan wedding vendor directory and review site. Live at https://wedtrust.lk.
Owner: Jay (WedTrust.lk Team). He is not a developer. **Reply to him in simple Singlish
(Sinhala written in English letters)**, short and step by step, unless he writes in English.

## How the site is built

No framework and no build step. Three parts:

| Path | What it is |
| --- | --- |
| `index.html` | The whole front end: HTML, CSS and vanilla JS in one file (about 150 KB). The 8 site photos are WebP files in `img/`, referenced from `var P`. Pages are hash routes (`#home`, `#vendors`, `#vendor-<id>`, `#review-<id>`, `#join`, `#dashboard`, `#account`, `#admin`, `#planner`, `#protect`, `#legal`, ...). |
| `api/index.php` | The whole back end: one PHP file, JSON API called as `/api/?a=<action>`. Uses PDO; MySQL on the host, SQLite for local tests. Creates and migrates its own tables on first request (`migrate()`), so new columns are added there with a safe `ALTER TABLE` guarded by a `SELECT` check. |
| `.cpanel.yml` | Deploy script that cPanel runs. It copies files into `/home/wedtrust/public_html/`. |
| `.htaccess` | Forces `https://wedtrust.lk` (no www, no http) and maps clean addresses to `page.php`. Also sets caching: photos for 7 days; pages, scripts and styles are checked on every visit. |
| `page.php` | Serves `index.html` for `/vendor/<id>-<slug>`, `/vendors`, `/planner`, `/locations`, `/join`, `/legal` with that page's title, description, canonical and share preview, and builds `/sitemap.xml`. The front end routes from the path when there is no hash. |
| `invite.js`, `invite.css` | Digital invitations for couples: `#invitations` (about), `#invite` (edit), `#guests` (guest list) and the slip list on `#admin`. Uses the helpers in `index.html`. After a change, raise `?v=` in `index.html` and `i.php`. The same goes for `theme.css?v=` and `content.js?v=` in `index.html`. |
| `i.php` | The page a guest opens: `/i/<family token>`, `/i/p-<invitation token>` (couple's preview) and `/i/sample`. Sinhala, Tamil and English text is here. Never indexed. |
| `theme.css` | **The look** (January 2027 "wedding stationery" design): colours, fonts, paper texture, buttons, cards, the trust line and the poruwa-to-homecoming journey. Loaded after the styles inside `index.html`, so its rules win. Change the look here first, not in `index.html`. |
| `content.js` | **Site words in one place** (`window.WT`): home hero lines, the trust line, the journey title and the five stages with their categories. Change words here; `home()` in `index.html` reads them. |
| `robots.txt`, `img/` | Crawler rules (points to the sitemap) and the site photos. `img/paper.webp` is the paper texture. |
| `og-image.png`, `favicon.*`, `apple-touch-icon.png` | Share preview and site icons. |
| `config.sample.php` | Template for the server settings file. |

Data tables (all prefixed `wt_`): `wt_users` (role customer, vendor or admin), `wt_vendors`
(status pending, approved or rejected; `logo`, `cover`, `fbok`), `wt_reviews` (one per couple
per vendor, four 1–5 scores), `wt_photos` (vendor album, max 12; `stage` = part of the wedding day: preshoot, setting, poruwa, wedding, homecoming or empty), `wt_ext` (Facebook reviews,
max 10 per vendor, need admin approval), `wt_home` (files picked for the home slideshow, max 12), `wt_hits` (rate limiting), `wt_inv` (one invitation per couple; `plan` free, plus or full; `spent` counts deleted links that were already used), `wt_fam` (invited families, one link and reply each), `wt_slips` (payment slips), `wt_events` (site stats: daily totals per event, page, vendor and source; no personal data).

Uploaded photos go to `public_html/uploads/v<vendorId>/` on the server. That folder is not in
git and must never be deleted by a deploy.

### Front-end notes
- Site stats: `tk(ev,{vid})` in index.html posts to `/api/?a=track` (events `view`, `wa`, `web`, `share`; links carry `data-tk`). The first view in a browser session also records where the visit came from. Sign-ups and reviews are counted on the server. The admin page shows the last 30 days; vendors see their own numbers on the dashboard. `CF_BEACON_TOKEN` turns on Cloudflare Web Analytics.
- WedTrust Protect is off (`PROTECT_ON=false`): its pages show a "not open yet" panel. Do not turn it on until bookings and payments really exist.
- In JS, `V` is the approved vendor list (array records: `[name, category, district, price, 0, 0, verified, styles, about, whatsapp, photos[], id, fb, logo, cover]`), `VID[i]` the vendor id, `IX[id]` the index, `L[i]` WedTrust reviews, `EXT[i]` Facebook reviews, `ME` the logged-in user, `MV` the logged-in vendor. `load()` fetches `vendors` and `me` from the API, then pages render.
- Every value from the API is untrusted text: always pass it through `esc()` before putting it in HTML.
- The site supports light and dark mode (CSS variables in `:root`) and must fit every device, not only phones:
  check 320, 360, 768, 1024, 1366, 1920 and 2560 px wide after any UI change.
- Home slideshow (the cover, first thing on the home page): `covers()` shows vendor photos picked on the admin page ("Show on home", `HS`), in a new random order on every visit, taking turns between
  vendors. With none picked it shows one photo per vendor. Tall photos are shown whole over a blurred copy.
- **Never rewrite `index.html` whole.** It is 2 MB of mostly base64. Make targeted edits (exact string replacements) and run `node --check` on the extracted `<script>` afterwards.

## Deploying (how changes go live)

1. Commit to `main` on GitHub (`wedtrustdoc-maker/wedtrust`). From a branch, open a PR and Jay merges it.
2. Jay opens cPanel → Git Version Control → `wedtrust` → Manage → Pull or Deploy → **Update from Remote**, then **Deploy HEAD Commit**.
3. When you finish, tell Jay these two steps and the short commit SHA to look for.

**Any new file that must be on the live site has to be added to `.cpanel.yml`**, or it will not be deployed.

## Server settings (secret)

The real settings file is `/home/wedtrust/wedtrust_config.php` on the server, outside
`public_html` and outside git. It holds the MySQL name, user and password, `site_url`,
`mail_from` (`noreply@wedtrust.lk`) and `admin_email`. Never put real passwords, tokens or that
file in the repo, and never ask Jay to paste a password into chat.

## Digital invitations

- Limits and prices are in `INV_PLANS` in `api/index.php` (50 free, 150 for Rs. 990, 1000 for Rs. 1,990). The server checks the limit.
- Paid lists stay closed until `bank_details` is set in the server settings file. Couples then upload a bank slip, and Jay approves it on the admin page.
- Slip photos are private: `/home/wedtrust/wedtrust_slips/`, outside `public_html`. Never move them into `uploads/`.
- Guest names, numbers, replies and slip photos are deleted 90 days after the wedding date (`invPurge()`). The privacy policy says so; change both together.
- `/i/...` and `/invitations` need the `.htaccess` rules, so `php -S` alone does not serve them. Open `/i.php?t=sample` instead.

## Testing locally

```bash
mkdir -p /tmp/wt && cat > /tmp/wt/cfg.php <<'EOF'
<?php return ['db_dsn'=>'sqlite:/tmp/wt/db.sqlite','site_url'=>'http://127.0.0.1:8099',
'mail_from'=>'noreply@wedtrust.lk','admin_email'=>'admin@x.lk','mail_log'=>'/tmp/wt/mail.log','secure_cookie'=>false];
EOF
WT_CONFIG=/tmp/wt/cfg.php php -S 127.0.0.1:8099   # run from the repo root
```

Emails are written to `/tmp/wt/mail.log` instead of being sent, so you can open the
confirmation links from there. Register `admin@x.lk` to get the admin page. Delete the local
`uploads/` folder before committing.

## Rules for content and features

- **Reviews must stay honest.** WedTrust reviews come only from couple accounts with a confirmed email, one per vendor. Never create, import or edit reviews to look like WedTrust reviews. Facebook reviews are shown only in their own section, marked "From Facebook", with first name and initial, a link to the original, and they are not counted in the WedTrust rating.
- Do not show stock photos or made-up numbers on real vendor profiles.
- Site text says registration is free with no commission. If pricing changes, update the site text, the vendor messages and the legal page together.
- Vendor names can be in Sinhala; keep UTF-8 everywhere.
- Keep the look in `theme.css`: burgundy `#560e1b`, gold `#c9a24d` / `#8a6526`, paper `#f8f2e8` with `img/paper.webp`, Abhaya Libre headings (a Sri Lankan typeface with Sinhala), Pinyon Script for small hand-lettered touches, Jost body text, square 4 px corners, no colour gradients. Invitation designs (`invite.css`, `i.php`) keep their own Cormorant fonts.

## Admin: cover slots, photo stages, 2-step login

- **Cover slots:** `wt_home` has `ends` (0 = no end) and `note`. On the admin page, "Home cover slideshow" sets how long new covers run (7 to 90 days or no end) and a note such as who paid. `homeUrls()` leaves out ended covers, so they stop showing by themselves. Cover views and taps are counted per vendor as the `cov` and `covc` events and shown in the admin stats table.
- **Photo stages:** the admin can set the part of the day on any vendor photo (`admin_photo`).
- **2-step admin login:** an admin log in emails a 6-digit code (10 minutes, 5 tries); `login_code` finishes it. If email stops working and Jay is locked out, add `'admin_2fa' => false` to the server settings file to turn it off.

## The poruwa-to-homecoming journey (home page)

- The stages are listed in `content.js` (`WT.stages`) and, for saving, in `STAGES` in `api/index.php`. To add or rename a stage, change both lists with the same key.
- A vendor picks the part of the day for each album photo on the dashboard ("Part of the day"). `journey()` in `index.html` shows one tagged photo per stage, taking turns between vendors. A stage with no tagged photo shows an empty frame that says vendor photos will show there.
- Each stage lists categories; the number is how many live vendors are in that category, or "soon". Tapping one opens All vendors filtered to it.

## Shoot locations (Jan 2027)
- Built-in list: `LOC` in index.html. A location's key is its name in lower case with dashes (`slug()`); renaming a location breaks its tags unless you run `UPDATE wt_photos SET loc='new' WHERE loc='old'` (same for wt_locvids, wt_loccov).
- Vendors tag album photos with a location (`wt_photos.loc`), add YouTube/Facebook links (`wt_locvids`), and can add a missing location (`wt_locs`, status pending until the admin approves or merges it; key 'u'+id).
- Each location has a page: `#locations/<key>` (locDetail in index.html) with vendor photos, videos and who shot there.
- Cover order: admin pick in `wt_loccov` (only when ok=1, "Permission confirmed"), then a tagged vendor photo, then `locphotos.js` (free-licence photos in img/loc), then a line drawing.
- Never commit other photographers' photos to this public repo; upload them in the admin page after permission. List: docs/LOCATION-PHOTOS.md.
- 11 real wedding covers are in img/loc/*-wedding.webp and locphotos.js with licence "Used with permission" (Jay confirmed permission on Jan 2, 2027). Never add another photographer's photo to the repo without his confirmation; he adds the rest in admin.
- Admin → Location covers: filter (Needs a photo, Waiting for permission, Has a wedding photo), search, upload with instant preview, credit, admin-only source link (wt_loccov.src, https only), permission switch.

## Review cards (Jan 2027)
- Vendor dashboard and admin (approved vendors) open `#card` / `#card-<id>`: 4 printable A6 review cards on one A4 page, each with the vendor's own QR code to `/?utm_source=qrcard#review-<id>`. QR drawn in the browser by `qrcode.js` (MIT, Kazuhiko Arase, copied from npm qrcode-generator 1.4.4), loaded only on that page.
- Reviews from the card follow the same rules: couple account with a confirmed email, one review per vendor, every review published, vendor can reply, admin removes only rule-breaking reviews. Vendors cannot approve or hide reviews (that would let them drop bad ones).
- Profiles label the score "WedTrust rating" and show the Facebook count next to it.

## Test-site password (gate.php)
Directory Privacy (Auth*/Require) and FilesMatch/Require are ignored on this host; only RewriteRule works.
So `.htaccess` sends every request to `gate.php` when `../wedtrust_gate.php` (outside the web root) exists.
gate.php shows a password page, then serves pages, API, uploads and static files itself. Live has no gate file.
Direct requests to /gate.php are 403. Keep gate.php's route list in step with the clean-address rules in .htaccess.
