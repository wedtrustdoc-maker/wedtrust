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
1. First press **Update from Remote** once (Git Version Control → wedtrust-test → Manage → Pull or Deploy), so the site has the newest files.
2. cPanel → **Directory Privacy** → the **`wedtrust-test/site`** folder → tick **Password protect** → give it a name → create a user and password → Save.
3. Open https://test.wedtrust.lk in a private window. It must ask for the password. If it opens without one, don't use the test site or share its link.

(On this server a lock on the parent `wedtrust-test` folder does not protect `site`, so the lock goes on `site`.)

## Updating the test site later
The lock adds a few lines to `site/.htaccess`, so Update from Remote can refuse to run when that file changed on GitHub. Then:
1. Directory Privacy → `wedtrust-test/site` → untick Password protect → Save.
2. Git Version Control → wedtrust-test → Manage → Pull or Deploy → **Update from Remote** (never Deploy).
3. Directory Privacy → `wedtrust-test/site` → tick Password protect again (same user and password) → Save, and check it asks for the password.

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
