# Security check, 2 January 2027

What was checked in `api/index.php`, `index.html`, `page.php`, `i.php` and `.htaccess`, and what it found.

## Already good

- Passwords are stored as hashes (`password_hash`). Reset links expire after an hour and are stored hashed.
- Every form that changes something (POST) must carry the `X-WedTrust` header, so other websites can't post to the API for a signed-in user.
- Session cookie is `HttpOnly` and `SameSite=Lax`; the session id changes at log in.
- Every admin action checks the admin role on the server (11 of 11). Vendor actions only touch that vendor's own rows.
- Log in, sign-up, password reset, reviews, uploads, ads, location ideas and stats all have rate limits.
- Uploads are checked as real JPG, PNG or WEBP images and saved again as new JPEG files with random names. The uploads folder blocks scripts from running.
- Payment slip photos are kept outside the public folder.
- All text from the database goes through `esc()` before it is put in a page.
- No passwords or keys are in the repository; the server settings file lives outside `public_html` and is in `.gitignore`.

## Fixed in this pull request

- **Security headers on every page** (`.htaccess`): `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options` (stops other sites from framing WedTrust to trick clicks), `Permissions-Policy`, and `Strict-Transport-Security` (browsers always use https).
- **Sensitive file types blocked** (`.htaccess`): database, log, backup and settings files are refused even if one is copied into `public_html` by mistake.
- **Session cookie marked Secure** whenever the site runs on https, even if `secure_cookie` is missing from the server settings.
- The new photo stage value is checked against a fixed list (`STAGES`) before it is saved.
- **2-step admin login:** admin accounts get a 6-digit code by email after the password, valid 10 minutes with 5 tries, rate limited. It can be turned off in the server settings if email fails.

## Suggested next (not done here)

- A Content-Security-Policy header. It needs the inline scripts in `index.html` moved to files first, so it is a bigger change.
- A hidden "honeypot" field on vendor sign-up and the location idea form, to catch spam bots without a captcha.
- Check in cPanel that PHP is a supported version (8.1 or newer) and that the server settings file is readable only by its owner (permissions 600).
