<?php
/*
 * WedTrust.lk API
 * One file, PHP 7.4+ with PDO (MySQL on the host, SQLite for local tests).
 * Settings live OUTSIDE public_html in /home/<user>/wedtrust_config.php (see config.sample.php).
 */
declare(strict_types=1);

$cfgFile = getenv('WT_CONFIG') ?: dirname(__DIR__, 2) . '/wedtrust_config.php';
if (!is_file($cfgFile)) { out(['error' => 'Server is not configured yet.'], 500); }
$CFG = require $cfgFile;

const CATS = ['Venue','Photography','Videography','Decor','Makeup','Music','Cars','Attire and other'];
const DIS = ['Ampara','Anuradhapura','Badulla','Batticaloa','Colombo','Galle','Gampaha','Hambantota','Jaffna','Kalutara','Kandy','Kegalle','Kilinochchi','Kurunegala','Mannar','Matale','Matara','Monaragala','Mullaitivu','Nuwara Eliya','Polonnaruwa','Puttalam','Ratnapura','Trincomalee','Vavuniya'];

session_name('wtsid');
session_set_cookie_params([
  'lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => !empty($CFG['secure_cookie']),
  'httponly' => true, 'samesite' => 'Lax',
]);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out(array $d, int $code = 200): void { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $m, int $code = 400): void { out(['error' => $m], $code); }

function db(): PDO {
  static $pdo = null; global $CFG;
  if ($pdo) return $pdo;
  $pdo = new PDO($CFG['db_dsn'], $CFG['db_user'] ?? null, $CFG['db_pass'] ?? null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ]);
  migrate($pdo);
  return $pdo;
}

function migrate(PDO $p): void {
  $my = $p->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
  $id = $my ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
  $ref = $my ? 'INT UNSIGNED' : 'INTEGER';
  $tail = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
  $p->exec("CREATE TABLE IF NOT EXISTS wt_users (id $id, email VARCHAR(190) NOT NULL UNIQUE, pass VARCHAR(255) NOT NULL,
    name VARCHAR(80) NOT NULL, role VARCHAR(10) NOT NULL, verified TINYINT NOT NULL DEFAULT 0, vtoken VARCHAR(64) NULL,
    rtoken VARCHAR(64) NULL, rexp INT NULL, created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_vendors (id $id, user_id $ref NOT NULL UNIQUE, name VARCHAR(80) NOT NULL,
    category VARCHAR(30) NOT NULL, district VARCHAR(30) NOT NULL, price INT NOT NULL DEFAULT 0, whatsapp VARCHAR(15) NOT NULL,
    styles VARCHAR(200) NOT NULL DEFAULT '', about TEXT NULL, fb VARCHAR(255) NOT NULL DEFAULT '',
    status VARCHAR(10) NOT NULL DEFAULT 'pending', created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_reviews (id $id, vendor_id $ref NOT NULL, user_id $ref NOT NULL,
    rating DECIMAL(3,2) NOT NULL, s1 TINYINT NOT NULL, s2 TINYINT NOT NULL, s3 TINYINT NOT NULL, s4 TINYINT NOT NULL,
    body TEXT NOT NULL, reply TEXT NULL, created INT NOT NULL, UNIQUE (vendor_id, user_id))$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_photos (id $id, vendor_id $ref NOT NULL, file VARCHAR(120) NOT NULL,
    title VARCHAR(80) NOT NULL DEFAULT '', caption VARCHAR(200) NOT NULL DEFAULT '', pos INT NOT NULL DEFAULT 0, created INT NOT NULL)$tail");
  foreach (['logo' => "VARCHAR(120) NOT NULL DEFAULT ''", 'cover' => "VARCHAR(120) NOT NULL DEFAULT ''", 'fbok' => 'TINYINT NOT NULL DEFAULT 0'] as $col => $type) {
    try { $p->query("SELECT $col FROM wt_vendors LIMIT 1"); }
    catch (Throwable $e) { $p->exec("ALTER TABLE wt_vendors ADD COLUMN $col $type"); }
  }
  $p->exec("CREATE TABLE IF NOT EXISTS wt_ext (id $id, vendor_id $ref NOT NULL, name VARCHAR(60) NOT NULL, rec TINYINT NOT NULL DEFAULT 0,
    body TEXT NOT NULL, url VARCHAR(300) NOT NULL, rdate VARCHAR(20) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'pending', created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_locsug (id $id, loc VARCHAR(120) NOT NULL, what VARCHAR(40) NOT NULL, body TEXT NOT NULL,
    who VARCHAR(40) NOT NULL, email VARCHAR(190) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'new', created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_hits (k VARCHAR(120) NOT NULL, t INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_ads (id $id, vendor_id $ref NOT NULL, title VARCHAR(60) NOT NULL, body VARCHAR(160) NOT NULL DEFAULT '',
    cta VARCHAR(10) NOT NULL DEFAULT 'profile', image VARCHAR(120) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending',
    ends INT NOT NULL DEFAULT 0, views INT NOT NULL DEFAULT 0, clicks INT NOT NULL DEFAULT 0, created INT NOT NULL)$tail");
  // Site stats: daily counts only (no names, emails or IP addresses). One row per day + event + page + vendor + source.
  $p->exec("CREATE TABLE IF NOT EXISTS wt_events (day VARCHAR(10) NOT NULL, ev VARCHAR(20) NOT NULL, page VARCHAR(20) NOT NULL DEFAULT '',
    vid INT NOT NULL DEFAULT 0, src VARCHAR(40) NOT NULL DEFAULT '', n INT NOT NULL DEFAULT 0)$tail");
}

function body(): array { $j = json_decode(file_get_contents('php://input') ?: '{}', true); return is_array($j) ? $j : []; }
function s($v, int $max): string { $v = trim(preg_replace('/\s+/u', ' ', (string)$v)); return mb_substr($v, 0, $max); }
function me(): ?array {
  if (empty($_SESSION['uid'])) return null;
  $st = db()->prepare('SELECT id,email,name,role,verified FROM wt_users WHERE id=?'); $st->execute([$_SESSION['uid']]);
  return $st->fetch() ?: null;
}
function need(string ...$roles): array { $u = me(); if (!$u) fail('Please log in first.', 401); if ($roles && !in_array($u['role'], $roles, true)) fail('Not allowed.', 403); return $u; }
function limit(string $what, int $max, int $win = 900): void {
  $ip = $_SERVER['REMOTE_ADDR'] ?? '?'; $k = $what . ':' . $ip; $t = time(); $p = db();
  $p->prepare('DELETE FROM wt_hits WHERE t < ?')->execute([$t - 86400]);
  $st = $p->prepare('SELECT COUNT(*) FROM wt_hits WHERE k=? AND t>?'); $st->execute([$k, $t - $win]);
  if ((int)$st->fetchColumn() >= $max) fail('Too many tries. Please wait 15 minutes and try again.', 429);
  $p->prepare('INSERT INTO wt_hits (k,t) VALUES (?,?)')->execute([$k, $t]);
}
function site(): string { global $CFG; return rtrim($CFG['site_url'], '/'); }
function mailto(string $to, string $subj, string $text): bool {
  global $CFG;
  if (!empty($CFG['mail_log'])) { file_put_contents($CFG['mail_log'], "TO: $to\nSUBJECT: $subj\n$text\n----\n", FILE_APPEND); return true; }
  $from = $CFG['mail_from'];
  $h = "From: WedTrust.lk <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
  return mail($to, '=?UTF-8?B?' . base64_encode($subj) . '?=', $text, $h, '-f' . $from);
}
function sendVerify(string $email, string $name, string $tok): void {
  mailto($email, 'Confirm your WedTrust.lk email', "Hi $name,\n\nPlease confirm your email to finish creating your WedTrust.lk account:\n\n" . site() . "/api/?a=verify&t=$tok\n\nIf you did not sign up, ignore this email.\n\nWedTrust.lk");
}
function vendorFields(array $b): array {
  $f = [
    'name' => s($b['business'] ?? '', 80), 'category' => (string)($b['category'] ?? ''), 'district' => (string)($b['district'] ?? ''),
    'price' => max(0, min(100000000, (int)($b['price'] ?? 0))),
    'whatsapp' => preg_replace('/\D/', '', (string)($b['whatsapp'] ?? '')),
    'styles' => implode(',', array_slice(array_filter(array_map(function ($t) { return s(preg_replace('/[^\p{L}\p{N} \-]/u', '', $t), 30); }, explode(',', (string)($b['styles'] ?? '')))), 0, 8)),
    'about' => mb_substr(trim((string)($b['about'] ?? '')), 0, 1200),
    'fb' => s($b['fb'] ?? '', 255),
  ];
  if (mb_strlen($f['name']) < 2) fail('Please enter your business name.');
  if (!in_array($f['category'], CATS, true)) fail('Please choose a category.');
  if (!in_array($f['district'], DIS, true)) fail('Please choose a district.');
  if (preg_match('/^0(7\d{8})$/', $f['whatsapp'], $m)) $f['whatsapp'] = '94' . $m[1];
  if (!preg_match('/^947\d{8}$/', $f['whatsapp'])) fail('Please enter a valid WhatsApp number (07X XXX XXXX).');
  if ($f['fb'] !== '' && !preg_match('~^https?://\S+\.\S+~', $f['fb'])) fail('Facebook or portfolio link must start with https://');
  return $f;
}

const MAX_PHOTOS = 12;
function upDir(): string { global $CFG; return rtrim($CFG['upload_dir'] ?? (dirname(__DIR__) . '/uploads'), '/'); }
function upUrl(): string { global $CFG; return rtrim($CFG['upload_url'] ?? '/uploads', '/'); }
function myVendor(array $u): array {
  $st = db()->prepare('SELECT * FROM wt_vendors WHERE user_id=?'); $st->execute([$u['id']]);
  $v = $st->fetch(); if (!$v) fail('Vendor profile not found.', 404); return $v;
}
function photosOf(array $vendorIds): array {
  if (!$vendorIds) return [];
  $in = implode(',', array_fill(0, count($vendorIds), '?'));
  $st = db()->prepare("SELECT id,vendor_id,file,title,caption,pos FROM wt_photos WHERE vendor_id IN ($in) ORDER BY vendor_id,pos,id");
  $st->execute(array_values($vendorIds)); $out = [];
  foreach ($st->fetchAll() as $r) { $r['url'] = upUrl() . '/' . $r['file']; unset($r['file']); $out[] = $r; }
  return $out;
}
function ensureUploadDir(string $dir): void {
  if (!is_dir($dir) && !mkdir($dir, 0755, true)) fail('Could not create the photo folder on the server.', 500);
  $root = upDir();
  if (!is_file("$root/.htaccess")) {
    file_put_contents("$root/.htaccess", "Options -Indexes -ExecCGI\n<FilesMatch \"(?i)\\.(php\\d?|phtml|phar|pl|py|cgi|sh|shtml|htaccess)$\">\nRequire all denied\n</FilesMatch>\n");
  }
}
/* Checks the upload is a real image and saves it as a JPEG of at most 2000px. Returns the stored file name. */
function saveImage(array $f, int $vendorId, int $max = 2000): string {
  if (($f['error'] ?? 1) !== UPLOAD_ERR_OK) fail(($f['error'] ?? 0) == UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) == UPLOAD_ERR_FORM_SIZE ? 'That photo is too large.' : 'The photo did not upload. Please try again.');
  if ($f['size'] > 12 * 1024 * 1024) fail('That photo is larger than 12 MB.');
  $info = @getimagesize($f['tmp_name']);
  if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) fail('Please upload a JPG, PNG or WEBP photo.');
  if ($info[0] * $info[1] > 50000000) fail('That photo has too many pixels.');
  $dir = upDir() . '/v' . $vendorId; ensureUploadDir($dir);
  $name = 'v' . $vendorId . '/' . bin2hex(random_bytes(10)) . '.jpg';
  $dest = upDir() . '/' . $name;
  if (function_exists('imagecreatefromjpeg')) {
    $src = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : ($info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($f['tmp_name']) : (function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false));
    if (!$src) fail('Could not read that photo. Please try another file.');
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
      $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
      if ($o === 3) $src = imagerotate($src, 180, 0); elseif ($o === 6) $src = imagerotate($src, -90, 0); elseif ($o === 8) $src = imagerotate($src, 90, 0);
    }
    $w = imagesx($src); $h = imagesy($src); $k = min(1, $max / max($w, $h));
    $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $out = imagecreatetruecolor($nw, $nh); imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    if (!imagejpeg($out, $dest, 82)) fail('Could not save the photo on the server.', 500);
    imagedestroy($src); imagedestroy($out);
  } else {
    if ($info[2] !== IMAGETYPE_JPEG) fail('Please upload a JPG photo.');
    if (!move_uploaded_file($f['tmp_name'], $dest)) fail('Could not save the photo on the server.', 500);
  }
  @chmod($dest, 0644);
  return $name;
}
function brandUrls(array $v): array { foreach (['logo', 'cover'] as $c) { $v[$c] = !empty($v[$c]) ? upUrl() . '/' . $v[$c] : ''; } return $v; }
const MAX_EXT = 10;
function shortName(string $n): string { $p = preg_split('/\s+/u', trim($n)); return $p[0] . (isset($p[1]) ? ' ' . mb_substr($p[1], 0, 1) . '.' : ''); }
function extOf(array $vendorIds, bool $public): array {
  if (!$vendorIds) return [];
  $in = implode(',', array_fill(0, count($vendorIds), '?'));
  $st = db()->prepare("SELECT id,vendor_id,name,rec,body,url,rdate,status FROM wt_ext WHERE vendor_id IN ($in)" . ($public ? " AND status='approved'" : '') . ' ORDER BY id');
  $st->execute(array_values($vendorIds)); $r = $st->fetchAll();
  if ($public) foreach ($r as &$x) { $x['name'] = shortName($x['name']); unset($x['status']); }
  return $r;
}
const MAX_ADS = 3;
/* Live ads: approved, not ended, from approved vendors. Shown on the public site marked "Sponsored". */
function liveAds(): array {
  $st = db()->prepare("SELECT a.id,a.vendor_id,a.title,a.body,a.cta,a.image FROM wt_ads a JOIN wt_vendors v ON v.id=a.vendor_id WHERE a.status='approved' AND v.status='approved' AND (a.ends=0 OR a.ends>?)");
  $st->execute([time()]); $r = $st->fetchAll();
  foreach ($r as &$x) { $x['url'] = upUrl() . '/' . $x['image']; unset($x['image']); } unset($x);
  shuffle($r); return $r;
}
function adsOf(?int $vendorId): array {
  $sql = 'SELECT a.*, v.name AS vendor, v.category FROM wt_ads a JOIN wt_vendors v ON v.id=a.vendor_id' . ($vendorId ? ' WHERE a.vendor_id=?' : '') . ' ORDER BY (a.status=\'pending\') DESC, a.created DESC';
  $st = db()->prepare($sql); $st->execute($vendorId ? [$vendorId] : []); $r = $st->fetchAll();
  foreach ($r as &$x) { $x['url'] = upUrl() . '/' . $x['image']; unset($x['image']); } unset($x);
  return $r;
}
function adFields(array $b): array {
  $f = ['title' => s($b['title'] ?? '', 60), 'body' => s($b['body'] ?? '', 160), 'cta' => ($b['cta'] ?? '') === 'whatsapp' ? 'whatsapp' : 'profile'];
  if (mb_strlen($f['title']) < 3) fail('Please write a short headline for your ad.');
  return $f;
}
/* Site stats. Days are Sri Lanka days (UTC+5:30). */
function statDay(int $daysAgo = 0): string { return gmdate('Y-m-d', time() + 19800 - $daysAgo * 86400); }
function bump(string $ev, string $page = '', int $vid = 0, string $src = ''): void {
  try {
    $p = db(); $k = [statDay(), $ev, $page, $vid, $src];
    $st = $p->prepare('UPDATE wt_events SET n=n+1 WHERE day=? AND ev=? AND page=? AND vid=? AND src=?'); $st->execute($k);
    if (!$st->rowCount()) $p->prepare('INSERT INTO wt_events (day,ev,page,vid,src,n) VALUES (?,?,?,?,?,1)')->execute($k);
  } catch (Throwable $e) { error_log('WedTrust stats: ' . $e->getMessage()); }
}
function sums(string $sql, array $args): array { $st = db()->prepare($sql); $st->execute($args); return $st->fetchAll(); }
const TRACK_EVENTS = ['view', 'wa', 'web', 'share', 'pop', 'popc'];
const POPUP_IDS = ['join', 'review', 'tools', 'season', 'ads', 'fb'];
const TRACK_PAGES = ['home','planner','vendors','vendor','review','join','protect','book','track','ext','dashboard','legal','account','admin','locations'];
function dropPhotoFile(string $file): void { $p = upDir() . '/' . $file; if (preg_match('~^v\d+/[a-f0-9]{20}\.jpg$~', $file) && is_file($p)) @unlink($p); }

$a = $_GET['a'] ?? '';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
// Simple CSRF guard: every write must come from our own page with our header.
if ($isPost && ($_SERVER['HTTP_X_WEDTRUST'] ?? '') !== '1') fail('Bad request.', 403);
$b = $isPost ? (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/') === 0 ? $_POST : body()) : [];

try {
switch ($a) {

case 'me':
  $u = me(); $v = null;
  if ($u && $u['role'] === 'vendor') { $st = db()->prepare('SELECT * FROM wt_vendors WHERE user_id=?'); $st->execute([$u['id']]); $v = $st->fetch() ?: null; if ($v) $v = brandUrls($v); }
  out(['user' => $u ? ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']] : null, 'vendor' => $v, 'photos' => $v ? photosOf([$v['id']]) : [], 'max_photos' => MAX_PHOTOS, 'ext' => $v ? extOf([$v['id']], false) : [], 'max_ext' => MAX_EXT, 'ads' => $v ? adsOf((int)$v['id']) : [], 'max_ads' => MAX_ADS,
    'vstats' => $v ? sums('SELECT ev, SUM(n) c FROM wt_events WHERE vid=? AND day>=? GROUP BY ev', [(int)$v['id'], statDay(29)]) : []]);

case 'vendors':
  $p = db();
  $vs = array_map('brandUrls', $p->query("SELECT id,name,category,district,price,whatsapp,styles,about,fb,logo,cover FROM wt_vendors WHERE status='approved' ORDER BY id")->fetchAll());
  $rs = $p->query("SELECT r.id,r.vendor_id,r.rating,r.s1,r.s2,r.s3,r.s4,r.body,r.reply,r.created,u.name FROM wt_reviews r JOIN wt_users u ON u.id=r.user_id JOIN wt_vendors v ON v.id=r.vendor_id WHERE v.status='approved' ORDER BY r.created DESC")->fetchAll();
  foreach ($rs as &$r) { $r['name'] = explode(' ', trim($r['name']))[0]; } unset($r);
  out(['vendors' => $vs, 'reviews' => $rs, 'photos' => photosOf(array_column($vs, 'id')), 'ext' => extOf(array_column($vs, 'id'), true), 'ads' => liveAds()]);

case 'register':
  if (!$isPost) fail('Bad request.', 405);
  limit('register', 8, 3600);
  $role = ($b['role'] ?? '') === 'vendor' ? 'vendor' : 'customer';
  $email = strtolower(s($b['email'] ?? '', 190)); $name = s($b['name'] ?? '', 80); $pass = (string)($b['password'] ?? '');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email address.');
  if (mb_strlen($name) < 2) fail('Please enter your name.');
  if (strlen($pass) < 8) fail('Password must be at least 8 characters.');
  $vf = $role === 'vendor' ? vendorFields($b) : null;
  if ($role === 'vendor' && empty($b['agree'])) fail('Please accept both vendor agreements.');
  $p = db(); $st = $p->prepare('SELECT id FROM wt_users WHERE email=?'); $st->execute([$email]);
  if ($st->fetch()) fail('This email is already registered. Please log in, or reset your password.');
  $isAdmin = strtolower($CFG['admin_email'] ?? '') === $email;
  $tok = bin2hex(random_bytes(24));
  $p->beginTransaction();
  $p->prepare('INSERT INTO wt_users (email,pass,name,role,verified,vtoken,created) VALUES (?,?,?,?,0,?,?)')
    ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), $name, $isAdmin ? 'admin' : $role, $tok, time()]);
  $uid = (int)$p->lastInsertId();
  if ($vf && !$isAdmin) {
    $p->prepare('INSERT INTO wt_vendors (user_id,name,category,district,price,whatsapp,styles,about,fb,status,created) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
      ->execute([$uid, $vf['name'], $vf['category'], $vf['district'], $vf['price'], $vf['whatsapp'], $vf['styles'], $vf['about'], $vf['fb'], 'pending', time()]);
  }
  $p->commit();
  sendVerify($email, $name, $tok);
  if (!$isAdmin) bump($vf ? 'signup_vendor' : 'signup_couple');
  if ($vf && !empty($CFG['admin_email'])) mailto($CFG['admin_email'], 'New vendor waiting for approval: ' . $vf['name'], "{$vf['name']} ({$vf['category']}, {$vf['district']}) registered with $email.\n\nApprove it in the admin page: " . site() . "/#admin");
  out(['ok' => true, 'message' => 'Account created. We sent a confirmation link to ' . $email . '. Open it, then log in.']);

case 'verify':
  $t = (string)($_GET['t'] ?? '');
  $ok = false;
  if (preg_match('/^[a-f0-9]{48}$/', $t)) {
    $st = db()->prepare('UPDATE wt_users SET verified=1, vtoken=NULL WHERE vtoken=?'); $st->execute([$t]); $ok = $st->rowCount() > 0;
  }
  header('Content-Type: text/html; charset=utf-8');
  header('Location: ' . site() . '/?v=' . ($ok ? 'ok' : 'bad') . '#account', true, 302); exit;

case 'resend':
  if (!$isPost) fail('Bad request.', 405);
  limit('resend', 4, 3600);
  $email = strtolower(s($b['email'] ?? '', 190));
  $st = db()->prepare('SELECT name,vtoken FROM wt_users WHERE email=? AND verified=0'); $st->execute([$email]);
  if ($r = $st->fetch()) sendVerify($email, $r['name'], $r['vtoken']);
  out(['ok' => true, 'message' => 'If that email is waiting for confirmation, we sent the link again.']);

case 'login':
  if (!$isPost) fail('Bad request.', 405);
  limit('login', 10);
  $email = strtolower(s($b['email'] ?? '', 190));
  $st = db()->prepare('SELECT * FROM wt_users WHERE email=?'); $st->execute([$email]); $u = $st->fetch();
  if (!$u || !password_verify((string)($b['password'] ?? ''), $u['pass'])) fail('Email or password is wrong.', 401);
  if (!(int)$u['verified']) fail('Please confirm your email first. Check your inbox (and spam folder) for the link.', 403);
  if (password_needs_rehash($u['pass'], PASSWORD_DEFAULT)) db()->prepare('UPDATE wt_users SET pass=? WHERE id=?')->execute([password_hash((string)$b['password'], PASSWORD_DEFAULT), $u['id']]);
  session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
  out(['ok' => true, 'user' => ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]]);

case 'logout':
  if (!$isPost) fail('Bad request.', 405);
  $_SESSION = []; session_destroy(); out(['ok' => true]);

case 'forgot':
  if (!$isPost) fail('Bad request.', 405);
  limit('forgot', 5, 3600);
  $email = strtolower(s($b['email'] ?? '', 190));
  $st = db()->prepare('SELECT id,name FROM wt_users WHERE email=?'); $st->execute([$email]);
  if ($u = $st->fetch()) {
    $tok = bin2hex(random_bytes(24));
    db()->prepare('UPDATE wt_users SET rtoken=?, rexp=? WHERE id=?')->execute([hash('sha256', $tok), time() + 3600, $u['id']]);
    mailto($email, 'Reset your WedTrust.lk password', "Hi {$u['name']},\n\nUse this link within 1 hour to set a new password:\n\n" . site() . "/?rt=$tok#account\n\nIf you did not ask for this, ignore this email.\n\nWedTrust.lk");
  }
  out(['ok' => true, 'message' => 'If that email has an account, we sent a reset link. It works for 1 hour.']);

case 'reset':
  if (!$isPost) fail('Bad request.', 405);
  limit('reset', 10);
  $tok = (string)($b['token'] ?? ''); $pass = (string)($b['password'] ?? '');
  if (strlen($pass) < 8) fail('Password must be at least 8 characters.');
  $st = db()->prepare('SELECT id FROM wt_users WHERE rtoken=? AND rexp>?'); $st->execute([hash('sha256', $tok), time()]);
  $u = $st->fetch(); if (!$u) fail('This reset link is old or already used. Please ask for a new one.');
  db()->prepare('UPDATE wt_users SET pass=?, rtoken=NULL, rexp=NULL, verified=1 WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
  out(['ok' => true, 'message' => 'Password changed. You can log in now.']);

case 'vendor_save':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $f = vendorFields($b);
  db()->prepare('UPDATE wt_vendors SET name=?,category=?,district=?,price=?,whatsapp=?,styles=?,about=?,fb=? WHERE user_id=?')
    ->execute([$f['name'], $f['category'], $f['district'], $f['price'], $f['whatsapp'], $f['styles'], $f['about'], $f['fb'], $u['id']]);
  out(['ok' => true, 'message' => 'Profile saved.']);

case 'review_add':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer'); limit('review', 10, 3600);
  $vid = (int)($b['vendor'] ?? 0); $sc = array_map('intval', (array)($b['scores'] ?? []));
  $text = mb_substr(trim((string)($b['text'] ?? '')), 0, 1000);
  if (count($sc) !== 4 || min($sc) < 1 || max($sc) > 5) fail('Please rate all four parts from 1 to 5.');
  if (mb_strlen($text) < 10) fail('Please write a few words of review.');
  $st = db()->prepare("SELECT id FROM wt_vendors WHERE id=? AND status='approved'"); $st->execute([$vid]);
  if (!$st->fetch()) fail('Vendor not found.', 404);
  $st = db()->prepare('SELECT id FROM wt_reviews WHERE vendor_id=? AND user_id=?'); $st->execute([$vid, $u['id']]);
  if ($st->fetch()) fail('You have already reviewed this vendor.');
  db()->prepare('INSERT INTO wt_reviews (vendor_id,user_id,rating,s1,s2,s3,s4,body,created) VALUES (?,?,?,?,?,?,?,?,?)')
    ->execute([$vid, $u['id'], array_sum($sc) / 4, $sc[0], $sc[1], $sc[2], $sc[3], $text, time()]);
  bump('review', '', $vid);
  out(['ok' => true, 'message' => 'Thank you. Your review is published.']);

case 'review_reply':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $text = mb_substr(trim((string)($b['text'] ?? '')), 0, 800);
  if (mb_strlen($text) < 2) fail('Please write your reply.');
  $st = db()->prepare('UPDATE wt_reviews SET reply=? WHERE id=? AND reply IS NULL AND vendor_id=(SELECT id FROM wt_vendors WHERE user_id=?)');
  $st->execute([$text, (int)($b['id'] ?? 0), $u['id']]);
  if (!$st->rowCount()) fail('Could not save this reply.');
  out(['ok' => true]);

case 'admin':
  need('admin'); $p = db();
  $vs = $p->query("SELECT v.*, u.email, u.verified FROM wt_vendors v JOIN wt_users u ON u.id=v.user_id ORDER BY (v.status='pending') DESC, v.created DESC")->fetchAll(); $vs = array_map('brandUrls', $vs);
  $rs = $p->query('SELECT r.id,r.rating,r.body,r.created,u.name,u.email,v.name AS vendor FROM wt_reviews r JOIN wt_users u ON u.id=r.user_id JOIN wt_vendors v ON v.id=r.vendor_id ORDER BY r.created DESC LIMIT 200')->fetchAll();
  $n = $p->query('SELECT role, COUNT(*) c FROM wt_users GROUP BY role')->fetchAll();
  $ls = $p->query('SELECT * FROM wt_locsug ORDER BY (status=\'new\') DESC, created DESC LIMIT 200')->fetchAll();
  $since = [statDay(29)];
  $stats = [
    'since' => $since[0],
    'totals' => sums('SELECT ev, SUM(n) c FROM wt_events WHERE day>=? GROUP BY ev', $since),
    'days' => sums("SELECT day, SUM(n) c FROM wt_events WHERE day>=? AND ev='visit' GROUP BY day ORDER BY day", $since),
    'sources' => sums("SELECT src, SUM(n) c FROM wt_events WHERE day>=? AND ev='visit' GROUP BY src ORDER BY c DESC LIMIT 12", $since),
    'pages' => sums("SELECT page, SUM(n) c FROM wt_events WHERE day>=? AND ev='view' GROUP BY page ORDER BY c DESC", $since),
    'popups' => sums("SELECT page, ev, SUM(n) c FROM wt_events WHERE day>=? AND ev IN ('pop','popc') GROUP BY page, ev", $since),
    'vendors' => sums('SELECT vid, ev, SUM(n) c FROM wt_events WHERE day>=? AND vid>0 GROUP BY vid, ev', $since),
  ];
  out(['stats' => $stats, 'locsug' => $ls, 'vendors' => $vs, 'reviews' => $rs, 'users' => $n, 'photos' => photosOf(array_column($vs, 'id')), 'ext' => extOf(array_column($vs, 'id'), false), 'ads' => adsOf(null)]);

case 'admin_vendor':
  if (!$isPost) fail('Bad request.', 405);
  need('admin'); $st = (string)($b['status'] ?? '');
  if (!in_array($st, ['approved', 'rejected', 'pending'], true)) fail('Bad status.');
  db()->prepare('UPDATE wt_vendors SET status=? WHERE id=?')->execute([$st, (int)($b['id'] ?? 0)]);
  out(['ok' => true]);

case 'admin_review_delete':
  if (!$isPost) fail('Bad request.', 405);
  need('admin');
  db()->prepare('DELETE FROM wt_reviews WHERE id=?')->execute([(int)($b['id'] ?? 0)]);
  out(['ok' => true]);

case 'photo_add':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u); limit('photo', 60, 3600);
  if (empty($b['own'])) fail('Please confirm these photos are your own work.');
  $st = db()->prepare('SELECT COUNT(*), MAX(pos) FROM wt_photos WHERE vendor_id=?'); $st->execute([$v['id']]); [$n, $mx] = $st->fetch(PDO::FETCH_NUM);
  if ((int)$n >= MAX_PHOTOS) fail('Your album is full (' . MAX_PHOTOS . ' pages). Delete a page to add another.');
  if (empty($_FILES['photo'])) fail('Please choose a photo.');
  $file = saveImage($_FILES['photo'], (int)$v['id']);
  db()->prepare('INSERT INTO wt_photos (vendor_id,file,title,caption,pos,created) VALUES (?,?,?,?,?,?)')
    ->execute([$v['id'], $file, s($b['title'] ?? '', 80), s($b['caption'] ?? '', 200), (int)$mx + 1, time()]);
  out(['ok' => true]);

case 'brand_upload':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u); limit('photo', 60, 3600);
  $kind = ($b['kind'] ?? '') === 'cover' ? 'cover' : 'logo';
  if (empty($_FILES['photo'])) fail('Please choose a photo.');
  $file = saveImage($_FILES['photo'], (int)$v['id'], $kind === 'cover' ? 2000 : 600);
  db()->prepare("UPDATE wt_vendors SET $kind=? WHERE id=?")->execute([$file, $v['id']]);
  if (!empty($v[$kind])) dropPhotoFile($v[$kind]);
  out(['ok' => true]);

case 'brand_delete':
  if (!$isPost) fail('Bad request.', 405);
  $u = me(); if (!$u) fail('Please log in first.', 401);
  $kind = ($b['kind'] ?? '') === 'cover' ? 'cover' : 'logo';
  if ($u['role'] === 'admin') { $st = db()->prepare('SELECT * FROM wt_vendors WHERE id=?'); $st->execute([(int)($b['vendor'] ?? 0)]); $v = $st->fetch(); if (!$v) fail('Vendor not found.', 404); }
  elseif ($u['role'] === 'vendor') $v = myVendor($u);
  else fail('Not allowed.', 403);
  db()->prepare("UPDATE wt_vendors SET $kind='' WHERE id=?")->execute([$v['id']]);
  if (!empty($v[$kind])) dropPhotoFile($v[$kind]);
  out(['ok' => true]);

case 'ext_add':
  if (!$isPost) fail('Bad request.', 405);
  $u = me(); if (!$u) fail('Please log in first.', 401);
  if ($u['role'] === 'admin') { $st = db()->prepare('SELECT * FROM wt_vendors WHERE id=?'); $st->execute([(int)($b['vendor'] ?? 0)]); $v = $st->fetch(); if (!$v) fail('Vendor not found.', 404); }
  elseif ($u['role'] === 'vendor') { $v = myVendor($u); if (!(int)$v['fbok']) fail('Facebook reviews are not turned on for your profile yet.', 403); limit('ext', 40, 3600); }
  else fail('Not allowed.', 403);
  $st = db()->prepare('SELECT COUNT(*) FROM wt_ext WHERE vendor_id=?'); $st->execute([$v['id']]);
  if ((int)$st->fetchColumn() >= MAX_EXT) fail('You can add up to ' . MAX_EXT . ' Facebook reviews. Delete one to add another.');
  $name = s($b['name'] ?? '', 60); $body = mb_substr(trim((string)($b['text'] ?? '')), 0, 1500); $url = s($b['url'] ?? '', 300);
  $rec = max(0, min(5, (int)($b['rec'] ?? 0))); $rdate = s($b['date'] ?? '', 20);
  if (mb_strlen($name) < 2) fail("Please enter the reviewer's name.");
  if (mb_strlen($body) < 5) fail('Please paste the review text.');
  if (!preg_match('~^https://([a-z]+\.)?facebook\.com/\S+$~i', $url)) fail('Please paste the link to the review on Facebook (it starts with https://www.facebook.com/).');
  db()->prepare('INSERT INTO wt_ext (vendor_id,name,rec,body,url,rdate,status,created) VALUES (?,?,?,?,?,?,?,?)')
    ->execute([$v['id'], $name, $rec, $body, $url, $rdate, $u['role'] === 'admin' ? 'approved' : 'pending', time()]);
  if ($u['role'] === 'vendor' && !empty($CFG['admin_email'])) mailto($CFG['admin_email'], 'Facebook review to check: ' . $v['name'], "{$v['name']} added a Facebook review by $name.\nOriginal: $url\n\nApprove it in the admin page: " . site() . "/#admin");
  out(['ok' => true, 'message' => $u['role'] === 'admin' ? 'Added.' : 'Added. It shows on your page after WedTrust checks it against Facebook.']);

case 'ext_delete':
  if (!$isPost) fail('Bad request.', 405);
  $u = me(); if (!$u) fail('Please log in first.', 401);
  if ($u['role'] === 'admin') db()->prepare('DELETE FROM wt_ext WHERE id=?')->execute([(int)($b['id'] ?? 0)]);
  elseif ($u['role'] === 'vendor') { $v = myVendor($u); db()->prepare('DELETE FROM wt_ext WHERE id=? AND vendor_id=?')->execute([(int)($b['id'] ?? 0), $v['id']]); }
  else fail('Not allowed.', 403);
  out(['ok' => true]);

case 'admin_ext':
  if (!$isPost) fail('Bad request.', 405);
  need('admin'); $st = (string)($b['status'] ?? '');
  if (!in_array($st, ['approved', 'pending'], true)) fail('Bad status.');
  db()->prepare('UPDATE wt_ext SET status=? WHERE id=?')->execute([$st, (int)($b['id'] ?? 0)]);
  out(['ok' => true]);

case 'admin_fbok':
  if (!$isPost) fail('Bad request.', 405);
  need('admin');
  db()->prepare('UPDATE wt_vendors SET fbok=? WHERE id=?')->execute([empty($b['on']) ? 0 : 1, (int)($b['id'] ?? 0)]);
  out(['ok' => true]);

case 'photo_save':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u);
  db()->prepare('UPDATE wt_photos SET title=?, caption=? WHERE id=? AND vendor_id=?')
    ->execute([s($b['title'] ?? '', 80), s($b['caption'] ?? '', 200), (int)($b['id'] ?? 0), $v['id']]);
  out(['ok' => true, 'message' => 'Saved.']);

case 'photo_move':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u);
  $st = db()->prepare('SELECT id FROM wt_photos WHERE vendor_id=? ORDER BY pos,id'); $st->execute([$v['id']]);
  $ids = array_map('intval', array_column($st->fetchAll(), 'id'));
  $k = array_search((int)($b['id'] ?? 0), $ids, true); $d = (int)($b['dir'] ?? 0) < 0 ? -1 : 1;
  if ($k !== false && isset($ids[$k + $d])) { [$ids[$k], $ids[$k + $d]] = [$ids[$k + $d], $ids[$k]]; }
  $up = db()->prepare('UPDATE wt_photos SET pos=? WHERE id=? AND vendor_id=?');
  foreach ($ids as $i => $pid) $up->execute([$i + 1, $pid, $v['id']]);
  out(['ok' => true]);

case 'photo_delete':
  if (!$isPost) fail('Bad request.', 405);
  $u = me(); if (!$u) fail('Please log in first.', 401);
  $pid = (int)($b['id'] ?? 0);
  if ($u['role'] === 'admin') { $st = db()->prepare('SELECT * FROM wt_photos WHERE id=?'); $st->execute([$pid]); }
  elseif ($u['role'] === 'vendor') { $v = myVendor($u); $st = db()->prepare('SELECT * FROM wt_photos WHERE id=? AND vendor_id=?'); $st->execute([$pid, $v['id']]); }
  else fail('Not allowed.', 403);
  $ph = $st->fetch(); if (!$ph) fail('Photo not found.', 404);
  db()->prepare('DELETE FROM wt_photos WHERE id=?')->execute([$pid]); dropPhotoFile($ph['file']);
  out(['ok' => true]);

case 'ad_add':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u); limit('ad', 20, 3600);
  $f = adFields($b);
  if (empty($b['own'])) fail('Please confirm the photo is your own work.');
  $st = db()->prepare('SELECT COUNT(*) FROM wt_ads WHERE vendor_id=?'); $st->execute([$v['id']]);
  if ((int)$st->fetchColumn() >= MAX_ADS) fail('You can have up to ' . MAX_ADS . ' ads. Delete one to add another.');
  if (empty($_FILES['photo'])) fail('Please choose a photo for your ad.');
  $file = saveImage($_FILES['photo'], (int)$v['id'], 1200);
  db()->prepare('INSERT INTO wt_ads (vendor_id,title,body,cta,image,status,created) VALUES (?,?,?,?,?,?,?)')
    ->execute([$v['id'], $f['title'], $f['body'], $f['cta'], $file, 'pending', time()]);
  if (!empty($CFG['admin_email'])) mailto($CFG['admin_email'], 'New ad to check: ' . $v['name'], "{$v['name']} sent a new ad: {$f['title']}\n\nApprove it in the admin page: " . site() . "/#admin");
  out(['ok' => true, 'message' => 'Ad sent. It shows on WedTrust after we check it.']);

case 'ad_save':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u); $f = adFields($b);
  $st = db()->prepare("UPDATE wt_ads SET title=?, body=?, cta=?, status='pending' WHERE id=? AND vendor_id=?");
  $st->execute([$f['title'], $f['body'], $f['cta'], (int)($b['id'] ?? 0), $v['id']]);
  if (!$st->rowCount()) fail('Ad not found.', 404);
  out(['ok' => true, 'message' => 'Saved. WedTrust checks the change before it shows again.']);

case 'ad_delete':
  if (!$isPost) fail('Bad request.', 405);
  $u = me(); if (!$u) fail('Please log in first.', 401);
  $aid = (int)($b['id'] ?? 0);
  if ($u['role'] === 'admin') { $st = db()->prepare('SELECT * FROM wt_ads WHERE id=?'); $st->execute([$aid]); }
  elseif ($u['role'] === 'vendor') { $v = myVendor($u); $st = db()->prepare('SELECT * FROM wt_ads WHERE id=? AND vendor_id=?'); $st->execute([$aid, $v['id']]); }
  else fail('Not allowed.', 403);
  $ad = $st->fetch(); if (!$ad) fail('Ad not found.', 404);
  db()->prepare('DELETE FROM wt_ads WHERE id=?')->execute([$aid]); dropPhotoFile($ad['image']);
  out(['ok' => true]);

case 'admin_ad':
  if (!$isPost) fail('Bad request.', 405);
  need('admin'); $st = (string)($b['status'] ?? '');
  if (!in_array($st, ['approved', 'rejected', 'pending'], true)) fail('Bad status.');
  $days = max(0, min(366, (int)($b['days'] ?? 0)));
  db()->prepare('UPDATE wt_ads SET status=?, ends=? WHERE id=?')->execute([$st, $st === 'approved' && $days ? time() + $days * 86400 : 0, (int)($b['id'] ?? 0)]);
  out(['ok' => true]);

case 'loc_suggest':
  if (!$isPost) fail('Bad request.', 405);
  $loc = s($b['loc'] ?? '', 120); $body = s($b['body'] ?? '', 1000); $email = strtolower(s($b['email'] ?? '', 190));
  $what = in_array($b['what'] ?? '', ['Fee or permission changed', 'Now closed / not allowing shoots', 'Wrong map location', 'New location', 'Other'], true) ? $b['what'] : 'Other';
  $who = in_array($b['who'] ?? '', ['Couple', 'Photographer / Videographer', 'Location owner'], true) ? $b['who'] : 'Couple';
  if ($loc === '' || $body === '') fail('Please fill the location name and details.');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email.');
  limit('locsug', 5, 3600);
  db()->prepare('INSERT INTO wt_locsug (loc,what,body,who,email,created) VALUES (?,?,?,?,?,?)')->execute([$loc, $what, $body, $who, $email, time()]);
  if (!empty($CFG['admin_email'])) mailto($CFG['admin_email'], 'Location update: ' . $loc, "$what\nFrom: $who ($email)\n\n$body\n\nSee it in the admin page: " . site() . "/#admin");
  out(['ok' => true]);

case 'admin_locsug':
  if (!$isPost) fail('Bad request.', 405);
  need('admin'); $st = (string)($b['status'] ?? ''); $lid = (int)($b['id'] ?? 0);
  if ($st === 'delete') db()->prepare('DELETE FROM wt_locsug WHERE id=?')->execute([$lid]);
  elseif ($st === 'done') db()->prepare("UPDATE wt_locsug SET status='done' WHERE id=?")->execute([$lid]);
  else fail('Bad status.');
  out(['ok' => true]);

case 'track':
  // Counts a page view or a tap (WhatsApp, website, share). Stores daily totals only, never who did it.
  if (!$isPost) fail('Bad request.', 405);
  $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
  if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse/i', $ua)) out(['ok' => true]);
  limit('track', 400, 3600);
  $ev = (string)($b['ev'] ?? ''); $page = (string)($b['page'] ?? ''); $vid = max(0, min(1000000000, (int)($b['vid'] ?? 0)));
  if (!in_array($ev, TRACK_EVENTS, true)) fail('Bad request.');
  if ($ev === 'pop' || $ev === 'popc') { if (in_array($page, POPUP_IDS, true)) bump($ev, $page); out(['ok' => true]); }
  if (!in_array($page, TRACK_PAGES, true)) $page = '';
  bump($ev, $ev === 'view' ? $page : '', $ev === 'view' && $page !== 'vendor' ? 0 : $vid);
  $src = strtolower(substr(preg_replace('/[^A-Za-z0-9._-]/', '', (string)($b['src'] ?? '')), 0, 40));
  if ($ev === 'view' && $src !== '') bump('visit', '', 0, $src);
  out(['ok' => true]);

case 'ad_stat':
  if (!$isPost) fail('Bad request.', 405);
  limit('adstat', 300, 3600);
  $seen = array_slice(array_unique(array_map('intval', (array)($b['seen'] ?? []))), 0, 6);
  $up = db()->prepare("UPDATE wt_ads SET views=views+1 WHERE id=? AND status='approved'");
  foreach ($seen as $sid) $up->execute([$sid]);
  if (!empty($b['click'])) db()->prepare("UPDATE wt_ads SET clicks=clicks+1 WHERE id=? AND status='approved'")->execute([(int)$b['click']]);
  out(['ok' => true]);

default:
  fail('Unknown action.', 404);
}
} catch (Throwable $e) {
  error_log('WedTrust API: ' . $e->getMessage());
  fail('Something went wrong on the server. Please try again.', 500);
}
