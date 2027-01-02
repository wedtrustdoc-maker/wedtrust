<?php
/*
 * WedTrust.lk server settings.
 * Copy this file to /home/wedtrust/wedtrust_config.php (OUTSIDE public_html)
 * and fill in the database details from cPanel > MySQL Databases.
 * Never put the real file in GitHub.
 */
return [
  'db_dsn'        => 'mysql:host=localhost;dbname=wedtrust_DBNAME;charset=utf8mb4',
  'db_user'       => 'wedtrust_DBUSER',
  'db_pass'       => 'DB_PASSWORD_HERE',
  'site_url'      => 'https://wedtrust.lk',
  'mail_from'     => 'noreply@wedtrust.lk',
  'admin_email'   => 'YOUR_ADMIN_EMAIL_HERE', // register with this email to get the admin page (#admin)
  'secure_cookie' => true,
  // Bank account shown to couples who want more than 50 invitation links. Leave '' to keep paid lists closed.
  'bank_details'  => '',
  // Test site only: write every email to this file instead of sending it, so real vendors and couples get nothing.
  // 'mail_log'   => '/home/wedtrust/wedtrust-test/mail.log',
  // If you can't get the admin login code: 'admin_2fa' => false,
];
