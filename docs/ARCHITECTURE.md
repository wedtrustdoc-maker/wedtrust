# How WedTrust.lk is put together (short map for Claude and people)

- **Front end:** `index.html` (one page, hash routes like `#vendors`, `#vendor-6`). Page functions: `home()`, `vendors()`, `vendor(i)`, `draw()` (planner), `locations()`, `review(i)`, `join()`, `dash()` (vendor dashboard), `account()`, `admin()`, `legal()`. Invitations are in `invite.js`.
- **Look:** `theme.css` (colours, fonts, components). Older style layers inside `index.html` still exist underneath; `theme.css` wins.
- **Words:** `content.js` (`window.WT`): hero, trust line, journey stages.
- **Back end:** `api/index.php`, one JSON API (`/api/?a=<action>`), creates and updates its own tables.
- **Server pages:** `page.php` (clean addresses, share previews, sitemap), `i.php` (guest invitation page).
- **Deploy:** `.cpanel.yml`, see `docs/DEPLOY.md`. **Security notes:** `docs/SECURITY.md`.

## Where to change common things

| Want to change | Edit |
| --- | --- |
| Colours, fonts, button shape | `theme.css` (top two `:root` blocks) |
| Home page headline, Sinhala line, trust line | `content.js` |
| Journey stages and their categories | `content.js` `stages` and `STAGES` in `api/index.php` (same keys) |
| Budget split percentages | `CATS` in `index.html` |
| Invitation prices and limits | `INV_PLANS` in `api/index.php` |
