# Putting a change live (cPanel)

1. Merge the pull request on GitHub (Jay does this after checking).
2. cPanel → Git Version Control → `wedtrust` → Manage → Pull or Deploy.
3. Press **Update from Remote**, then **Deploy HEAD Commit**.
4. Open https://wedtrust.lk on a phone and on a computer. Check: home page, All vendors, one vendor page, planner, invitations, log in.

Nothing to do by hand for the database: `api/index.php` adds new columns itself on the first visit (for this change, `wt_photos.stage`). Uploaded photos in `public_html/uploads/` are never touched by a deploy.

New files that must go live are listed in `.cpanel.yml`. This change added `theme.css`, `content.js` and `img/paper.webp`.

## Admin login code

After this change, logging in as admin sends a 6-digit code to the admin email (`admin_email` in the server settings file). Make sure that inbox works before deploying. If you ever can't get the code, open the server settings file in cPanel File Manager (`/home/wedtrust/wedtrust_config.php`) and add `'admin_2fa' => false,` to turn the code step off.

## Going back

If something looks wrong after a deploy: in GitHub, revert the merge commit, then repeat steps 2 and 3. The new `stage` column can stay; the old site ignores it.
