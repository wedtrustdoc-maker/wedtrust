<?php
/*
 * Password gate for the TEST site only (test.wedtrust.lk). The live site never uses it.
 * It turns on when a file named wedtrust_gate.php sits one folder above the site folder, for example
 * /home/wedtrust/wedtrust-test/wedtrust_gate.php containing:
 *     <?php return ['password_hash' => '$2y$10$...'];   (made with password_hash(); see docs/TEST-SITE.md)
 * A plain 'password' => '...' also works, if making a hash is not possible.
 * .htaccess then sends every request here. After the right password, this file serves the page,
 * the API, photos and scripts as usual. On live that file does not exist, so nothing changes.
 */
$root = __DIR__;
$gf = dirname($root) . '/wedtrust_gate.php';
if (!is_file($gf)) { http_response_code(403); exit('Forbidden'); }
$G = require $gf;
$ph = (string)($G['password_hash'] ?? '');
$pw = (string)($G['password'] ?? '');
if ($ph === '' && $pw === '') { http_response_code(403); exit('Set a password in wedtrust_gate.php.'); }
$key = hash('sha256', 'wedtrust-gate|' . $ph . '|' . $pw . '|' . $gf);
$https = ($_SERVER['HTTPS'] ?? '') === 'on';
$ok = isset($_COOKIE['wtgate']) && hash_equals(hash_hmac('sha256', 'ok', $key), (string)$_COOKIE['wtgate']);
$uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$path = rawurldecode((string)parse_url($uri, PHP_URL_PATH));

if (!$ok) {
  $err = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gate_pw'])) {
    usleep(400000); // slows down guessing
    $given = (string)$_POST['gate_pw'];
    if ($ph !== '' ? password_verify($given, $ph) : hash_equals($pw, $given)) {
      setcookie('wtgate', hash_hmac('sha256', 'ok', $key), ['expires' => time() + 60 * 60 * 24 * 30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
      header('Location: ' . (preg_match('~^/[^/\\\\]~', $uri) || $uri === '/' ? $uri : '/'), true, 303); exit;
    }
    $err = '<p style="color:#9a3b4c">That password is not right.</p>';
  }
  if (strpos($path, '/api/') === 0) { http_response_code(401); header('Content-Type: application/json'); exit('{"error":"Test site is locked."}'); }
  http_response_code(401); header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store');
  echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Test site</title>'
    . '<body style="font-family:system-ui,sans-serif;background:#f8f2e8;color:#2b1d1a;display:grid;place-items:center;min-height:100vh;margin:0">'
    . '<form method="post" style="background:#fffdf8;border:1px solid #d9c3a0;padding:28px;max-width:320px;width:90%"><h1 style="font-size:20px;margin:0 0 6px">WedTrust test site</h1><p style="margin:0 0 14px;color:#6b5650">This copy is locked.</p>' . $err
    . '<input type="password" name="gate_pw" autocomplete="current-password" aria-label="Password" required style="width:100%;box-sizing:border-box;padding:10px;font-size:16px;border:1px solid #d9c3a0">'
    . '<button style="margin-top:12px;width:100%;padding:10px;border:0;background:#560e1b;color:#fff;font-size:15px">Open</button></form></body>';
  exit;
}

// Signed in: serve what the address asks for, with the same clean addresses as .htaccess.
header('X-Robots-Tag: noindex, nofollow');
$target = null; $get = [];
$p = ltrim($path, '/');
if (preg_match('~^vendor/([0-9]+)(-[^/]*)?/?$~', $p, $m)) { $target = 'page.php'; $get = ['v' => $m[1]]; }
elseif (preg_match('~^(vendors|planner|locations|join|legal|invitations)/?$~', $p, $m)) { $target = 'page.php'; $get = ['p' => $m[1]]; }
elseif (preg_match('~^i/([a-z0-9-]+)/?$~', $p, $m)) { $target = 'i.php'; $get = ['t' => $m[1]]; }
elseif ($p === 'sitemap.xml') { $target = 'page.php'; $get = ['sitemap' => '1']; }
elseif ($p === 'api' || $p === 'api/' || $p === 'api/index.php') $target = 'api/index.php';
elseif ($p === 'page.php' || $p === 'i.php') $target = $p;
if ($p === '' || $p === 'index.html') { header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-cache'); readfile($root . '/index.html'); exit; }
if ($target !== null) {
  // Runs at the top level of this file, so the page's own global settings work as usual.
  foreach ($get as $k => $v) $_GET[$k] = $v;
  chdir(dirname($root . '/' . $target));
  unset($G, $ph, $pw, $key, $m, $get, $k, $v);
  require $root . '/' . $target;
  exit;
}
$f = realpath($root . '/' . $p);
if ($f === false || strpos($f, $root . '/') !== 0 || !is_file($f) || preg_match('~(^|/)\.|\.php$~i', substr($f, strlen($root)))) { http_response_code(404); exit('Not found'); }
$types = ['html' => 'text/html; charset=utf-8', 'css' => 'text/css', 'js' => 'application/javascript', 'json' => 'application/json', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'txt' => 'text/plain', 'xml' => 'application/xml', 'woff2' => 'font/woff2'];
$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
if (!isset($types[$ext])) { http_response_code(404); exit('Not found'); }
header('Content-Type: ' . $types[$ext]); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=300');
header('Content-Length: ' . filesize($f)); readfile($f);
