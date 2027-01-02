# Try the new site on a test address first (test.wedtrust.lk)

Do this in cPanel on your phone or computer. The live site keeps running the whole time. It takes about 30 minutes.

The test site uses a copy of your data, sends no emails to anyone and is locked with a password, so Google and visitors can't see it.

## 1. Back up everything
1. cPanel → **Backup**.
2. Press **Download a Full Account Backup**, or at least download the **Home Directory** and your **MySQL database** (wedtrust_...).
3. Keep the files on your computer or Google Drive. With these you can put the site back exactly as it is now.

## 2. Make a copy of the database
1. cPanel → **MySQL Databases** → create a new database, for example `wedtrust_test`.
2. On the same page, create a new user with a new password, and add it to `wedtrust_test` with **All privileges**.
3. cPanel → **phpMyAdmin** → open your live database → **Export** → **Go** (this downloads a .sql file).
4. Open `wedtrust_test` → **Import** → choose that file → **Go**.

## 3. Get the new site into its own folder
1. cPanel → **File Manager** → in your home folder, make a new folder `wedtrust-test`.
2. cPanel → **Git Version Control** → **Create**:
   - Clone URL: the GitHub address of the wedtrust repository
   - Repository path: `wedtrust-test/site`
   - After it finishes: **Manage** → **Pull or Deploy** → change the branch to `new-wedding-look` → **Update from Remote**.
3. **Never press "Deploy HEAD Commit" in the wedtrust-test repository.** The test site runs straight from this folder. (As a safety net, the deploy file now sends a deploy from a wedtrust-test folder into `wedtrust-test/not-deployed`, never to public_html.) Going live is always done from the live `wedtrust` repository.

## 4. Make the test address
1. cPanel → **Domains** (or **Subdomains**) → create `test.wedtrust.lk`.
2. Set its document root to `wedtrust-test/site` (untick "share document root" if you see it).
3. cPanel → **SSL/TLS Status** → run **AutoSSL** so `https://test.wedtrust.lk` works.

## 5. Settings file for the test site
1. File Manager → open `/home/wedtrust/wedtrust_config.php` → copy everything.
2. In `wedtrust-test` (not inside `site`), make a new file `wedtrust_config.php` and paste.
3. Change these lines:
   - `db_dsn`: the database name → `wedtrust_test`
   - `db_user` and `db_pass`: the new user and password from step 2
   - `site_url` → `'https://test.wedtrust.lk'`
   - add: `'mail_log' => '/home/wedtrust/wedtrust-test/mail.log',`
4. Save. Emails (like the admin login code) now go into `wedtrust-test/mail.log` instead of anyone's inbox. Open that file in File Manager to read the code.

## 6. Copy the photos
File Manager → `public_html/uploads` → **Copy** → to `wedtrust-test/site/uploads`. The test site now shows the same vendor photos.

## 7. Lock the test site with a password
On this server cPanel's Directory Privacy does not work (the site opens without a password), so the site has its own password page instead. It is off unless a file named `wedtrust_gate.php` sits in `/home/wedtrust/wedtrust-test/`. The live site never has that file, so live is not affected.

1. If you turned on Directory Privacy for `wedtrust-test` or `wedtrust-test/site`, turn it off (untick Password protect → Save). It does nothing here and it blocks updates.
2. Press **Update from Remote** on wedtrust-test, so the site has `gate.php` and the new `.htaccess`.
3. Make the password's hash (so the real password is never stored). In cPanel → **Terminal**, run this, type your new password, press Enter:
   ```
   php -r 'echo password_hash(trim(fgets(STDIN)), PASSWORD_DEFAULT), PHP_EOL;'
   ```
   Copy the line it prints (it starts with `$2y$`).
4. cPanel → File Manager → `/home/wedtrust/wedtrust-test/` (the folder **above** `site`) → + File → `wedtrust_gate.php`. Put in it, with your hash between the single quotes:
   ```php
   <?php return ['password_hash' => 'PASTE_THE_HASH_HERE'];
   ```
   No Terminal? Use `<?php return ['password' => 'your test password'];` instead. It works the same, but the password sits in the file as plain text.
5. Open https://test.wedtrust.lk in a private window. It must show "WedTrust test site – This copy is locked". Type the password. It remembers this browser for 30 days.

**Never put `wedtrust_gate.php` in `/home/wedtrust/`** (the folder above public_html): that would lock the live site.

To turn the lock off, delete `wedtrust_gate.php`.

## Updating the test site later
Git Version Control → wedtrust-test → Manage → Pull or Deploy → **Update from Remote** only (never Deploy). The password page keeps working, because it doesn't change any site file.

If it says "The system could not contact the remote repository": the repository is public, so it needs no key. Check that the Clone URL on the Manage page is `https://github.com/wedtrustdoc-maker/wedtrust`, wait a few minutes and try again. If it still fails, try Update from Remote on the live `wedtrust` repository too (it only pulls, it doesn't deploy). If both fail, the server can't reach GitHub right now, and that's a question for the hosting company.

## 8. Check on test.wedtrust.lk (phone and computer)
1. Home page and the cover slideshow.
2. All vendors → open a vendor → photos slide, reviews, packages, Call and WhatsApp buttons.
3. Log in as a vendor → upload a photo and tag the part of the day and the place.
4. Log in as admin (code is in `mail.log`) → upload a location cover → press Permission confirmed.
5. Vendor dashboard → **Review card** → print one card → scan the QR with your phone → it opens that vendor's review page (on the test address you will see test.wedtrust.lk in the link).
6. Make an invitation → add a family → open their link.
7. Tap the phone number in the footer → it starts a call.

## 9. Put it live
1. Make sure the live settings file `/home/wedtrust/wedtrust_config.php` has your real admin email in `admin_email`, because admin login now sends a code there.
2. Follow `docs/DEPLOY.md` (merge the pull request, then Update from Remote and Deploy HEAD Commit on the **live** repository).
3. Open wedtrust.lk and check items 1, 2 and 7 again.

## 10. If anything goes wrong on live
- Quick way: in GitHub, revert the merge, then Update from Remote and Deploy HEAD Commit on the live repository. Your data stays.
- Full way: cPanel → **Backup** → restore the Home Directory and the database backup from step 1.

## 11. After you're happy
You can delete `test.wedtrust.lk`, the `wedtrust-test` folder and the `wedtrust_test` database. The test copy has real names and emails in it, so don't leave it lying around.
