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
  'lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => !empty($CFG['secure_cookie']) || (($_SERVER['HTTPS'] ?? '') === 'on'),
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
  foreach (['logo' => "VARCHAR(120) NOT NULL DEFAULT ''", 'cover' => "VARCHAR(120) NOT NULL DEFAULT ''", 'fbok' => 'TINYINT NOT NULL DEFAULT 0', 'packages' => "VARCHAR(1500) NOT NULL DEFAULT ''"] as $col => $type) {
    try { $p->query("SELECT $col FROM wt_vendors LIMIT 1"); }
    catch (Throwable $e) { $p->exec("ALTER TABLE wt_vendors ADD COLUMN $col $type"); }
  }
  // Part of the wedding day for an album photo (see STAGES). Empty means not set.
  try { $p->query('SELECT stage FROM wt_photos LIMIT 1'); }
  catch (Throwable $e) { $p->exec("ALTER TABLE wt_photos ADD COLUMN stage VARCHAR(20) NOT NULL DEFAULT ''"); }
  // Shoot location an album photo was taken at: a location key (see LOC in index.html, or 'u' + wt_locs id).
  try { $p->query('SELECT loc FROM wt_photos LIMIT 1'); }
  catch (Throwable $e) { $p->exec("ALTER TABLE wt_photos ADD COLUMN loc VARCHAR(80) NOT NULL DEFAULT ''"); }
  // Shoot locations added by vendors or the admin, on top of the built-in list. Shown only when status is 'live'.
  $p->exec("CREATE TABLE IF NOT EXISTS wt_locs (id $id, name VARCHAR(120) NOT NULL, area VARCHAR(30) NOT NULL DEFAULT 'Other', town VARCHAR(60) NOT NULL DEFAULT '',
    status VARCHAR(10) NOT NULL DEFAULT 'pending', vendor_id INT NOT NULL DEFAULT 0, created INT NOT NULL)$tail");
  // Videos vendors shot at a location (YouTube or Facebook links).
  $p->exec("CREATE TABLE IF NOT EXISTS wt_locvids (id $id, vendor_id $ref NOT NULL, loc VARCHAR(80) NOT NULL, url VARCHAR(300) NOT NULL,
    title VARCHAR(80) NOT NULL DEFAULT '', created INT NOT NULL)$tail");
  // Cover photo the admin picked for a location (an uploaded file or a vendor photo). Overrides the automatic cover.
  $p->exec("CREATE TABLE IF NOT EXISTS wt_loccov (loc VARCHAR(80) NOT NULL PRIMARY KEY, file VARCHAR(120) NOT NULL, created INT NOT NULL)$tail");
  // Credit line for a cover, and whether the photographer said yes. A cover with ok=0 shows only on the admin page.
  foreach (['credit' => "VARCHAR(160) NOT NULL DEFAULT ''", 'ok' => 'TINYINT NOT NULL DEFAULT 1', 'src' => "VARCHAR(300) NOT NULL DEFAULT ''"] as $col => $type) {
    try { $p->query("SELECT $col FROM wt_loccov LIMIT 1"); }
    catch (Throwable $e) { $p->exec("ALTER TABLE wt_loccov ADD COLUMN $col $type"); }
  }
  $p->exec("CREATE TABLE IF NOT EXISTS wt_ext (id $id, vendor_id $ref NOT NULL, name VARCHAR(60) NOT NULL, rec TINYINT NOT NULL DEFAULT 0,
    body TEXT NOT NULL, url VARCHAR(300) NOT NULL, rdate VARCHAR(20) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'pending', created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_locsug (id $id, loc VARCHAR(120) NOT NULL, what VARCHAR(40) NOT NULL, body TEXT NOT NULL,
    who VARCHAR(40) NOT NULL, email VARCHAR(190) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'new', created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_hits (k VARCHAR(120) NOT NULL, t INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_ads (id $id, vendor_id $ref NOT NULL, title VARCHAR(60) NOT NULL, body VARCHAR(160) NOT NULL DEFAULT '',
    cta VARCHAR(10) NOT NULL DEFAULT 'profile', image VARCHAR(120) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending',
    ends INT NOT NULL DEFAULT 0, views INT NOT NULL DEFAULT 0, clicks INT NOT NULL DEFAULT 0, created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_inv (id $id, user_id $ref NOT NULL UNIQUE, token VARCHAR(20) NOT NULL UNIQUE, bride VARCHAR(40) NOT NULL, groom VARCHAR(40) NOT NULL,
    wdate VARCHAR(10) NOT NULL, wtime VARCHAR(5) NOT NULL, cer VARCHAR(12) NOT NULL, rtime VARCHAR(5) NOT NULL DEFAULT '', venue VARCHAR(120) NOT NULL, design VARCHAR(12) NOT NULL,
    lang VARCHAR(2) NOT NULL, vendors VARCHAR(120) NOT NULL DEFAULT '', plan VARCHAR(8) NOT NULL DEFAULT 'free', spent INT NOT NULL DEFAULT 0, seq INT NOT NULL DEFAULT 0, created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_fam (id $id, inv_id $ref NOT NULL, name VARCHAR(80) NOT NULL, phone VARCHAR(15) NOT NULL, token VARCHAR(20) NOT NULL UNIQUE,
    sent TINYINT NOT NULL DEFAULT 0, opened TINYINT NOT NULL DEFAULT 0, reply VARCHAR(3) NOT NULL DEFAULT '', people INT NOT NULL DEFAULT 0, created INT NOT NULL)$tail");
  $p->exec("CREATE TABLE IF NOT EXISTS wt_slips (id $id, inv_id $ref NOT NULL, plan VARCHAR(8) NOT NULL, price INT NOT NULL, file VARCHAR(40) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', created INT NOT NULL)$tail");
  // Home slideshow: files the admin picked (vendor album photos or covers). The first list was picked by hand on 31 Dec 2026.
  try { $p->query('SELECT file FROM wt_home LIMIT 1'); }
  catch (Throwable $e) {
    $p->exec("CREATE TABLE IF NOT EXISTS wt_home (file VARCHAR(120) NOT NULL PRIMARY KEY, created INT NOT NULL)$tail");
    foreach (['v2/7c1a26adf6a766cfa2e5', 'v2/617d949d371306a23fc8', 'v2/691a37450639f2322853', 'v6/8b944be1dbb09881cb5a', 'v6/29f6fddcf07767b4bfd5', 'v6/5dfa5370fb04773f2c4c', 'v7/5f32e636b379a09b80da'] as $k => $f) {
      try { $p->prepare('INSERT INTO wt_home (file,created) VALUES (?,?)')->execute([$f . '.jpg', time() + $k]); } catch (Throwable $x) {}
    }
  }
  // Paid cover slots: when a home slideshow photo stops showing (0 = no end) and a note for the admin (who paid, how much).
  foreach (['ends' => 'INT NOT NULL DEFAULT 0', 'note' => "VARCHAR(120) NOT NULL DEFAULT ''"] as $col => $type) {
    try { $p->query("SELECT $col FROM wt_home LIMIT 1"); }
    catch (Throwable $e) { $p->exec("ALTER TABLE wt_home ADD COLUMN $col $type"); }
  }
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
// Packages: up to 6 lines of "Name | Price | What's included". Stored as the same lines, cleaned.
function packLines(string $t): string {
  $o = [];
  foreach (preg_split('/\r?\n/', $t) as $ln) {
    $p = array_map('trim', explode('|', $ln)); if ($p[0] === '') continue;
    $name = s(str_replace('|', '', $p[0]), 60); $price = isset($p[1]) ? max(0, min(100000000, (int)preg_replace('/\D/', '', $p[1]))) : 0;
    $inc = isset($p[2]) ? s(str_replace('|', '', implode(', ', array_slice($p, 2))), 160) : '';
    $o[] = $name . ' | ' . ($price ?: '') . ' | ' . $inc; if (count($o) >= 6) break;
  }
  return implode("\n", $o);
}
function vendorFields(array $b): array {
  $f = [
    'name' => s($b['business'] ?? '', 80), 'category' => (string)($b['category'] ?? ''), 'district' => (string)($b['district'] ?? ''),
    'price' => max(0, min(100000000, (int)($b['price'] ?? 0))),
    'whatsapp' => preg_replace('/\D/', '', (string)($b['whatsapp'] ?? '')),
    'styles' => implode(',', array_slice(array_filter(array_map(function ($t) { return s(preg_replace('/[^\p{L}\p{N} \-]/u', '', $t), 30); }, explode(',', (string)($b['styles'] ?? '')))), 0, 8)),
    'about' => mb_substr(trim((string)($b['about'] ?? '')), 0, 1200),
    'fb' => s($b['fb'] ?? '', 255),
    'packages' => packLines((string)($b['packages'] ?? '')),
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
// Parts of the wedding day a vendor can tag an album photo with. Keep in step with stages in content.js.
const STAGES = ['', 'preshoot', 'setting', 'poruwa', 'wedding', 'homecoming'];
const MAX_VIDS = 20;
const LOC_AREAS = ['Colombo', 'Negombo', 'Gampaha', 'Kandy', 'South Coast', 'Bentota', 'Hill Country', 'Other'];
// A location key: a built-in location's slug (letters, numbers, dashes) or 'u' + a wt_locs id.
function locKey($v): string { $v = strtolower(trim((string)$v)); return preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $v) ? $v : ''; }
function vidUrl($v): string {
  $v = trim((string)$v);
  return preg_match('~^https://(www\.|m\.)?(youtube\.com/(watch\?v=|shorts/|live/)[A-Za-z0-9_-]{6,}|youtu\.be/[A-Za-z0-9_-]{6,}|facebook\.com/\S+|fb\.watch/\S+)~i', $v) && strlen($v) <= 300 ? $v : '';
}
function locsOf(int $vid): array { $st = db()->prepare("SELECT id,name,area,town,status FROM wt_locs WHERE vendor_id=? AND status='pending'"); $st->execute([$vid]); return $st->fetchAll(); }
function locsLive(): array { return db()->query("SELECT id,name,area,town FROM wt_locs WHERE status='live' ORDER BY name")->fetchAll(); }
function locCovers(bool $all = false): array {
  // The source link is a note for the admin (where the photo was found, for asking permission), so couples never get it.
  $o = []; foreach (db()->query('SELECT loc,file,credit,ok,src FROM wt_loccov' . ($all ? '' : ' WHERE ok=1'))->fetchAll() as $r) { $o[$r['loc']] = ['u' => upUrl() . '/' . $r['file'], 'c' => $r['credit'], 'ok' => (int)$r['ok']]; if ($all) $o[$r['loc']]['s'] = $r['src']; }
  return $o;
}
function srcUrl($u): string { $u = trim((string)$u); if ($u === '') return ''; if (strlen($u) > 300 || !preg_match('~^https://[^\s<>"\']+$~i', $u)) fail('The photo link must start with https://'); return $u; }
function locVids(bool $public): array {
  return db()->query('SELECT x.id,x.vendor_id,x.loc,x.url,x.title FROM wt_locvids x JOIN wt_vendors v ON v.id=x.vendor_id' . ($public ? " WHERE v.status='approved'" : '') . ' ORDER BY x.id DESC')->fetchAll();
}
function upDir(): string { global $CFG; return rtrim($CFG['upload_dir'] ?? (dirname(__DIR__) . '/uploads'), '/'); }
function upUrl(): string { global $CFG; return rtrim($CFG['upload_url'] ?? '/uploads', '/'); }
function myVendor(array $u): array {
  $st = db()->prepare('SELECT * FROM wt_vendors WHERE user_id=?'); $st->execute([$u['id']]);
  $v = $st->fetch(); if (!$v) fail('Vendor profile not found.', 404); return $v;
}
function photosOf(array $vendorIds): array {
  if (!$vendorIds) return [];
  $in = implode(',', array_fill(0, count($vendorIds), '?'));
  $st = db()->prepare("SELECT id,vendor_id,file,title,caption,pos,stage,loc FROM wt_photos WHERE vendor_id IN ($in) ORDER BY vendor_id,pos,id");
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
const TRACK_EVENTS = ['view', 'wa', 'call', 'web', 'share', 'pop', 'popc', 'cov', 'covc']; // cov = a vendor's photo shown in the home cover slideshow, covc = a tap on it
const POPUP_IDS = ['join', 'review', 'tools', 'season', 'ads', 'fb'];
const TRACK_PAGES = ['home','planner','vendors','vendor','review','join','protect','book','track','ext','dashboard','legal','account','admin','locations','invitations','invite','guests'];
const MAX_HOME = 12;
function homeUrls(): array { $st = db()->prepare('SELECT file FROM wt_home WHERE ends=0 OR ends>? ORDER BY created, file'); $st->execute([time()]); return array_map(fn($f) => upUrl() . '/' . $f, $st->fetchAll(PDO::FETCH_COLUMN)); }
/* All cover slots, live and ended, for the admin page. */
function homeSlots(): array { $out = []; foreach (db()->query('SELECT file, created, ends, note FROM wt_home ORDER BY created, file')->fetchAll() as $r) { $r['url'] = upUrl() . '/' . $r['file']; unset($r['file']); $out[] = $r; } return $out; }
function dropPhotoFile(string $file): void { db()->prepare('DELETE FROM wt_home WHERE file=?')->execute([$file]); db()->prepare('DELETE FROM wt_loccov WHERE file=?')->execute([$file]); $p = upDir() . '/' . $file; if (preg_match('~^v\d+/[a-f0-9]{20}\.jpg$~', $file) && is_file($p)) @unlink($p); }

/* ===== Digital invitations =====
   One invitation per couple account. Each family gets its own link (/i/<token>, served by i.php).
   Plans: links allowed and one-time price in rupees. Paid plans show only when 'bank_details' is set in the server settings. */
const INV_PLANS = ['free' => [50, 0], 'plus' => [150, 990], 'full' => [1000, 1990]];
const INV_DESIGNS = ['araliya', 'poruwa', 'muhuda'];
const INV_CER = ['poruwa', 'church', 'nikah', 'hindu', 'ceremony'];
const INV_KEEP_DAYS = 90; // guest names, numbers and replies are deleted this long after the wedding date (stated in the privacy policy)
function slipDir(): string { global $CFG; return rtrim($CFG['slip_dir'] ?? (dirname(__DIR__, 2) . '/wedtrust_slips'), '/'); }
function invOf(int $uid): ?array { $st = db()->prepare('SELECT * FROM wt_inv WHERE user_id=?'); $st->execute([$uid]); return $st->fetch() ?: null; }
function myInv(array $u): array { $i = invOf((int)$u['id']); if (!$i) fail('Create your invitation first.', 404); return $i; }
function invUsed(array $i): int { $st = db()->prepare('SELECT COUNT(*) FROM wt_fam WHERE inv_id=?'); $st->execute([$i['id']]); return (int)$st->fetchColumn() + (int)$i['spent']; }
function invPurge(): void {
  $p = db(); $d = statDay(INV_KEEP_DAYS);
  $p->prepare('DELETE FROM wt_fam WHERE inv_id IN (SELECT id FROM wt_inv WHERE wdate<?)')->execute([$d]);
  $st = $p->prepare("SELECT s.id,s.file FROM wt_slips s JOIN wt_inv i ON i.id=s.inv_id WHERE i.wdate<? AND s.file<>''"); $st->execute([$d]);
  foreach ($st->fetchAll() as $r) { dropSlip((string)$r['file']); $p->prepare("UPDATE wt_slips SET file='' WHERE id=?")->execute([$r['id']]); }
}
function dropSlip(string $f): void { if (preg_match('/^[a-f0-9]{32}\.jpg$/', $f) && is_file(slipDir() . '/' . $f)) @unlink(slipDir() . '/' . $f); }
function famFields(array $b): array {
  $n = s($b['name'] ?? '', 80); $ph = preg_replace('/\D/', '', (string)($b['phone'] ?? ''));
  if (mb_strlen($n) < 2) fail('Please enter the family name.');
  if (preg_match('/^0(7\d{8})$/', $ph, $m)) $ph = '94' . $m[1];
  if (strpos($ph, '00') === 0) $ph = substr($ph, 2);
  if (!preg_match('/^[1-9]\d{7,14}$/', $ph) || (strpos($ph, '94') === 0 && !preg_match('/^947\d{8}$/', $ph))) fail('Please check the WhatsApp number. Use 07X XXX XXXX, or the country code for a number abroad.');
  return [$n, $ph];
}
function myFam(array $i, $id): array { $st = db()->prepare('SELECT * FROM wt_fam WHERE id=? AND inv_id=?'); $st->execute([(int)$id, $i['id']]); $f = $st->fetch(); if (!$f) fail('Family not found.', 404); return $f; }
function invState(array $u): array {
  global $CFG; $i = invOf((int)$u['id']); $bank = trim((string)($CFG['bank_details'] ?? ''));
  $plans = []; foreach (INV_PLANS as $k => $v) $plans[$k] = ['max' => $v[0], 'price' => $v[1]];
  $r = ['inv' => null, 'fams' => [], 'used' => 0, 'plans' => $plans, 'bank' => $bank, 'slip' => null];
  if (!$i) return $r;
  $st = db()->prepare('SELECT id,name,phone,token,sent,opened,reply,people FROM wt_fam WHERE inv_id=? ORDER BY id DESC'); $st->execute([$i['id']]);
  $r['fams'] = $st->fetchAll(); $r['used'] = invUsed($i);
  $st = db()->prepare('SELECT plan,status FROM wt_slips WHERE inv_id=? ORDER BY id DESC LIMIT 1'); $st->execute([$i['id']]); $r['slip'] = $st->fetch() ?: null;
  unset($i['user_id'], $i['created'], $i['spent']); $r['inv'] = $i; return $r;
}
function famByToken(): array {
  global $b; $t = (string)($b['t'] ?? ''); if (!preg_match('/^[a-f0-9]{20}$/', $t)) fail('This link does not work. Ask the couple to send it again.', 404);
  $st = db()->prepare('SELECT * FROM wt_fam WHERE token=?'); $st->execute([$t]); $f = $st->fetch();
  if (!$f) fail('This link does not work. Ask the couple to send it again.', 404); return $f;
}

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
  out(['user' => $u ? ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']] : null, 'vendor' => $v, 'photos' => $v ? photosOf([$v['id']]) : [], 'vids' => $v ? array_values(array_filter(locVids(false), fn($x) => (int)$x['vendor_id'] === (int)$v['id'])) : [], 'my_locs' => $v ? locsOf((int)$v['id']) : [], 'max_photos' => MAX_PHOTOS, 'ext' => $v ? extOf([$v['id']], false) : [], 'max_ext' => MAX_EXT, 'ads' => $v ? adsOf((int)$v['id']) : [], 'max_ads' => MAX_ADS,
    'vstats' => $v ? sums('SELECT ev, SUM(n) c FROM wt_events WHERE vid=? AND day>=? GROUP BY ev', [(int)$v['id'], statDay(29)]) : []]);

case 'inv_get': $u = need('customer', 'admin'); invPurge(); out(invState($u));

case 'inv_save':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer', 'admin'); limit('inv_save', 60, 3600);
  $f = ['bride' => s($b['bride'] ?? '', 40), 'groom' => s($b['groom'] ?? '', 40), 'wdate' => (string)($b['wdate'] ?? ''), 'wtime' => (string)($b['wtime'] ?? ''),
    'cer' => (string)($b['cer'] ?? ''), 'rtime' => (string)($b['rtime'] ?? ''), 'venue' => s($b['venue'] ?? '', 120), 'design' => (string)($b['design'] ?? ''), 'lang' => (string)($b['lang'] ?? '')];
  if ($f['bride'] === '' || $f['groom'] === '') fail('Please enter both names.');
  if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $f['wdate'], $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || $m[1] < 2020 || $m[1] > 2045) fail('Please choose the wedding date.');
  if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $f['wtime'])) fail('Please choose the ceremony time.');
  if ($f['rtime'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $f['rtime'])) fail('Please check the reception time.');
  if (mb_strlen($f['venue']) < 3) fail('Please enter the venue and town.');
  if (!in_array($f['cer'], INV_CER, true) || !in_array($f['design'], INV_DESIGNS, true) || !in_array($f['lang'], ['si', 'ta', 'en'], true)) fail('Please choose a ceremony, a design and a language.');
  $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($b['vendors'] ?? []))))), 0, 10); $f['vendors'] = implode(',', $ids);
  $p = db();
  if ($i = invOf((int)$u['id'])) { $p->prepare('UPDATE wt_inv SET ' . implode(',', array_map(function ($k) { return "$k=?"; }, array_keys($f))) . ' WHERE id=?')->execute(array_merge(array_values($f), [$i['id']])); }
  else {
    $p->prepare('INSERT INTO wt_inv (user_id,token,plan,spent,created,' . implode(',', array_keys($f)) . ") VALUES (?,?,'free',0,?" . str_repeat(',?', count($f)) . ')')
      ->execute(array_merge([$u['id'], bin2hex(random_bytes(10)), time()], array_values($f)));
    if ($u['role'] !== 'admin') bump('inv_new');
  }
  out(invState($u));

case 'inv_delete':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer', 'admin'); $i = myInv($u); $p = db();
  // The record of links used and the plan stays, so deleting does not reset the free limit. Everything about the wedding and guests goes.
  $p->beginTransaction();
  $p->prepare('UPDATE wt_inv SET spent=spent+(SELECT COUNT(*) FROM wt_fam WHERE inv_id=? AND (sent=1 OR opened=1 OR reply<>\'\')) WHERE id=?')->execute([$i['id'], $i['id']]);
  $p->prepare('DELETE FROM wt_fam WHERE inv_id=?')->execute([$i['id']]);
  $p->prepare("UPDATE wt_inv SET bride='',groom='',venue='',vendors='',token=? WHERE id=?")->execute([bin2hex(random_bytes(10)), $i['id']]);
  $p->commit(); out(invState($u));

case 'fam_add':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer', 'admin'); limit('fam', 600, 3600); [$n, $ph] = famFields($b); $i = myInv($u); $p = db();
  if ($i['bride'] === '') fail('Create your invitation first.');
  $p->beginTransaction();
  $p->prepare('UPDATE wt_inv SET seq=seq+1 WHERE id=?')->execute([$i['id']]); // locks the row, so two quick taps cannot pass the limit
  $i = invOf((int)$u['id']); $max = INV_PLANS[$i['plan']][0] ?? 50;
  if (invUsed($i) >= $max) { $p->rollBack(); fail("You have used all $max links."); }
  $st = $p->prepare('SELECT id FROM wt_fam WHERE inv_id=? AND phone=? AND name=?'); $st->execute([$i['id'], $ph, $n]);
  if ($st->fetch()) { $p->rollBack(); fail('This family is already on your list.'); }
  $p->prepare("INSERT INTO wt_fam (inv_id,name,phone,token,sent,opened,reply,people,created) VALUES (?,?,?,?,0,0,'',0,?)")->execute([$i['id'], $n, $ph, bin2hex(random_bytes(10)), time()]);
  $p->commit(); out(invState($u));

case 'fam_save':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer', 'admin'); $f = myFam(myInv($u), $b['id'] ?? 0); [$n, $ph] = famFields($b);
  db()->prepare('UPDATE wt_fam SET name=?,phone=? WHERE id=?')->execute([$n, $ph, $f['id']]); out(invState($u));

case 'fam_sent':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer', 'admin'); $f = myFam(myInv($u), $b['id'] ?? 0);
  db()->prepare('UPDATE wt_fam SET sent=1 WHERE id=?')->execute([$f['id']]); out(['ok' => true]);

case 'fam_delete':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer', 'admin'); $i = myInv($u); $f = myFam($i, $b['id'] ?? 0); $p = db(); $p->beginTransaction();
  if ((int)$f['sent'] || (int)$f['opened'] || $f['reply'] !== '') $p->prepare('UPDATE wt_inv SET spent=spent+1 WHERE id=?')->execute([$i['id']]);
  $p->prepare('DELETE FROM wt_fam WHERE id=?')->execute([$f['id']]); $p->commit(); out(invState($u));

case 'inv_open': // sent by the guest page's script, so link previews made by WhatsApp do not count as opened
  if (!$isPost) fail('Bad request.', 405);
  $f = famByToken(); db()->prepare('UPDATE wt_fam SET opened=1 WHERE id=?')->execute([$f['id']]); out(['ok' => true]);

case 'inv_rsvp':
  if (!$isPost) fail('Bad request.', 405);
  limit('rsvp', 200); $f = famByToken(); $rp = (string)($b['reply'] ?? ''); $n = max(1, min(20, (int)($b['people'] ?? 1)));
  if ($rp !== 'yes' && $rp !== 'no') fail('Please choose an answer.');
  db()->prepare('UPDATE wt_fam SET opened=1,reply=?,people=? WHERE id=?')->execute([$rp, $rp === 'yes' ? $n : 0, $f['id']]); out(['ok' => true]);

case 'inv_slip_add':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('customer', 'admin'); $i = myInv($u); $plan = (string)($b['plan'] ?? '');
  if (trim((string)($CFG['bank_details'] ?? '')) === '') fail('Larger guest lists are not open yet.');
  if (!isset(INV_PLANS[$plan]) || INV_PLANS[$plan][0] <= INV_PLANS[$i['plan']][0]) fail('Please choose a bigger list.');
  $st = db()->prepare("SELECT id FROM wt_slips WHERE inv_id=? AND status='pending'"); $st->execute([$i['id']]); if ($st->fetch()) fail('We are already checking your slip.');
  limit('slip', 6, 3600); $f = $_FILES['slip'] ?? [];
  if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 12 * 1024 * 1024) fail('The slip did not upload. Use a photo smaller than 12 MB.');
  $info = @getimagesize($f['tmp_name']);
  if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 50000000) fail('Please upload a JPG, PNG or WEBP photo of the slip.');
  $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name'])); if (!$im) fail('Could not read that photo. Please try another one.');
  if (!is_dir(slipDir()) && !mkdir(slipDir(), 0700, true)) fail('Could not save the slip on the server.', 500);
  if (imagesx($im) > 1600) $im = imagescale($im, 1600);
  $w = imagesx($im); $h = imagesy($im); $o = imagecreatetruecolor($w, $h); imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255)); imagecopy($o, $im, 0, 0, 0, 0, $w, $h);
  $name = bin2hex(random_bytes(16)) . '.jpg'; if (!imagejpeg($o, slipDir() . '/' . $name, 82)) fail('Could not save the slip on the server.', 500);
  db()->prepare("INSERT INTO wt_slips (inv_id,plan,price,file,status,created) VALUES (?,?,?,?,'pending',?)")->execute([$i['id'], $plan, INV_PLANS[$plan][1], $name, time()]);
  if (!empty($CFG['admin_email'])) mailto($CFG['admin_email'], 'New payment slip to check', "{$u['name']} ({$u['email']}) sent a slip for the $plan guest list, Rs. " . INV_PLANS[$plan][1] . ".\n\nCheck it in the admin page: " . site() . '/#admin');
  out(invState($u));

case 'admin_inv':
  need('admin'); $p = db();
  out(['n' => (int)$p->query("SELECT COUNT(*) FROM wt_inv WHERE bride<>''")->fetchColumn(), 'links' => (int)$p->query('SELECT COUNT(*) FROM wt_fam')->fetchColumn(),
    'slips' => $p->query("SELECT s.id,s.plan,s.price,s.status,s.created,s.file<>'' AS pic,u.name,u.email FROM wt_slips s JOIN wt_inv i ON i.id=s.inv_id JOIN wt_users u ON u.id=i.user_id ORDER BY (s.status='pending') DESC, s.id DESC LIMIT 100")->fetchAll()]);

case 'admin_slip_pic':
  need('admin'); $st = db()->prepare('SELECT file FROM wt_slips WHERE id=?'); $st->execute([(int)($_GET['id'] ?? 0)]); $f = (string)$st->fetchColumn();
  if (!preg_match('/^[a-f0-9]{32}\.jpg$/', $f) || !is_file(slipDir() . '/' . $f)) fail('Slip not found.', 404);
  header('Content-Type: image/jpeg'); readfile(slipDir() . '/' . $f); exit;

case 'admin_slip':
  if (!$isPost) fail('Bad request.', 405);
  need('admin'); $ns = (string)($b['status'] ?? ''); if ($ns !== 'approved' && $ns !== 'rejected') fail('Bad request.');
  $p = db(); $st = $p->prepare("SELECT s.*,u.email,u.name FROM wt_slips s JOIN wt_inv i ON i.id=s.inv_id JOIN wt_users u ON u.id=i.user_id WHERE s.id=? AND s.status='pending'"); $st->execute([(int)($b['id'] ?? 0)]); $r = $st->fetch();
  if (!$r) fail('This slip was already checked.');
  $p->beginTransaction(); $p->prepare('UPDATE wt_slips SET status=? WHERE id=?')->execute([$ns, $r['id']]);
  if ($ns === 'approved') $p->prepare('UPDATE wt_inv SET plan=? WHERE id=?')->execute([$r['plan'], $r['inv_id']]);
  $p->commit();
  mailto($r['email'], $ns === 'approved' ? 'Your bigger guest list is ready' : 'We could not confirm your payment slip', "Hi {$r['name']},\n\n" . ($ns === 'approved' ? 'We confirmed your payment. You can add more families now: ' : 'We could not match your slip to a payment. Please check it and upload it again, or reply to wedtrustdoc@gmail.com: ') . site() . "/#guests\n\nWedTrust.lk");
  out(['ok' => true]);

case 'vendors':
  $p = db();
  $vs = array_map('brandUrls', $p->query("SELECT id,name,category,district,price,whatsapp,styles,about,fb,logo,cover,packages FROM wt_vendors WHERE status='approved' ORDER BY id")->fetchAll());
  $rs = $p->query("SELECT r.id,r.vendor_id,r.rating,r.s1,r.s2,r.s3,r.s4,r.body,r.reply,r.created,u.name FROM wt_reviews r JOIN wt_users u ON u.id=r.user_id JOIN wt_vendors v ON v.id=r.vendor_id WHERE v.status='approved' ORDER BY r.created DESC")->fetchAll();
  foreach ($rs as &$r) { $r['name'] = explode(' ', trim($r['name']))[0]; } unset($r);
  out(['vendors' => $vs, 'reviews' => $rs, 'photos' => photosOf(array_column($vs, 'id')), 'ext' => extOf(array_column($vs, 'id'), true), 'ads' => liveAds(), 'home' => homeUrls(),
    'locs' => locsLive(), 'loccov' => locCovers(), 'vids' => locVids(true)]);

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
  // Admin accounts need a second step: a 6-digit code sent to their email. Turn off with 'admin_2fa' => false in the server settings.
  if ($u['role'] === 'admin' && ($CFG['admin_2fa'] ?? true)) {
    $code = (string)random_int(100000, 999999);
    if (!mailto($u['email'], 'Your WedTrust admin login code', "Your WedTrust.lk admin login code is $code\n\nIt works for 10 minutes. If you did not try to log in, change your password.")) fail('Could not send the login code. Please try again.', 500);
    session_regenerate_id(true); unset($_SESSION['uid']);
    $_SESSION['pend'] = ['uid' => (int)$u['id'], 'h' => hash('sha256', $code), 'exp' => time() + 600, 'tries' => 0];
    out(['ok' => true, 'code' => true, 'message' => 'We emailed a 6-digit code to ' . $u['email'] . '. Enter it to finish logging in.']);
  }
  session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
  out(['ok' => true, 'user' => ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]]);

case 'login_code':
  if (!$isPost) fail('Bad request.', 405);
  limit('login_code', 10);
  $pd = $_SESSION['pend'] ?? null;
  if (!$pd || $pd['exp'] < time() || $pd['tries'] >= 5) { unset($_SESSION['pend']); fail('This code has expired. Please log in again.', 401); }
  $code = preg_replace('/\D/', '', (string)($b['code'] ?? ''));
  if (!hash_equals($pd['h'], hash('sha256', $code))) { $_SESSION['pend']['tries']++; fail('That code is not right. Check the latest email and try again.', 401); }
  unset($_SESSION['pend']);
  $st = db()->prepare('SELECT * FROM wt_users WHERE id=?'); $st->execute([$pd['uid']]); $u = $st->fetch();
  if (!$u) fail('Please log in again.', 401);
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
  db()->prepare('UPDATE wt_vendors SET name=?,category=?,district=?,price=?,whatsapp=?,styles=?,about=?,fb=?,packages=? WHERE user_id=?')
    ->execute([$f['name'], $f['category'], $f['district'], $f['price'], $f['whatsapp'], $f['styles'], $f['about'], $f['fb'], $f['packages'], $u['id']]);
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
  out(['stats' => $stats, 'locsug' => $ls, 'vendors' => $vs, 'reviews' => $rs, 'users' => $n, 'photos' => photosOf(array_column($vs, 'id')), 'ext' => extOf(array_column($vs, 'id'), false), 'ads' => adsOf(null), 'home' => homeSlots(),
    'locs' => $p->query('SELECT l.*, v.name AS vendor FROM wt_locs l LEFT JOIN wt_vendors v ON v.id=l.vendor_id ORDER BY (l.status=\'pending\') DESC, l.name')->fetchAll(),
    'loccov' => locCovers(true), 'vids' => locVids(false)]);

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
  db()->prepare('INSERT INTO wt_photos (vendor_id,file,title,caption,pos,created,loc) VALUES (?,?,?,?,?,?,?)')
    ->execute([$v['id'], $file, s($b['title'] ?? '', 80), s($b['caption'] ?? '', 200), (int)$mx + 1, time(), locKey($b['loc'] ?? '')]);
  out(['ok' => true, 'id' => (int)db()->lastInsertId()]);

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

case 'admin_home':
  if (!$isPost) fail('Bad request.', 405);
  need('admin');
  if (!preg_match('~v\d+/[a-f0-9]{20}\.jpg$~', (string)($b['file'] ?? ''), $m)) fail('Photo not found.', 404);
  $p = db(); $p->prepare('DELETE FROM wt_home WHERE file=?')->execute([$m[0]]);
  if (!empty($b['on'])) {
    $st = $p->prepare("SELECT (SELECT COUNT(*) FROM wt_photos ph JOIN wt_vendors v ON v.id=ph.vendor_id WHERE ph.file=? AND v.status='approved') + (SELECT COUNT(*) FROM wt_vendors WHERE cover=? AND status='approved')");
    $st->execute([$m[0], $m[0]]); if (!(int)$st->fetchColumn()) fail('Photo not found.', 404);
    $live = (int)$p->query("SELECT COUNT(*) FROM wt_home h WHERE (h.ends=0 OR h.ends>" . time() . ") AND (EXISTS (SELECT 1 FROM wt_photos ph JOIN wt_vendors v ON v.id=ph.vendor_id WHERE ph.file=h.file AND v.status='approved') OR EXISTS (SELECT 1 FROM wt_vendors v WHERE v.cover=h.file AND v.status='approved'))")->fetchColumn();
    if ($live >= MAX_HOME) fail('The home slideshow can hold ' . MAX_HOME . ' photos. Take one out first.');
    $days = max(0, min(366, (int)($b['days'] ?? 0)));
    $p->prepare('INSERT INTO wt_home (file,created,ends,note) VALUES (?,?,?,?)')->execute([$m[0], time(), $days ? time() + $days * 86400 : 0, s($b['note'] ?? '', 120)]);
  }
  out(['ok' => true]);

case 'photo_save':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u);
  $stage = (string)($b['stage'] ?? '');
  if (!in_array($stage, STAGES, true)) $stage = '';
  $upd = ['title=?' => s($b['title'] ?? '', 80), 'caption=?' => s($b['caption'] ?? '', 200), 'stage=?' => $stage];
  if (array_key_exists('loc', $b)) $upd['loc=?'] = locKey($b['loc']);
  db()->prepare('UPDATE wt_photos SET ' . implode(', ', array_keys($upd)) . ' WHERE id=? AND vendor_id=?')
    ->execute(array_merge(array_values($upd), [(int)($b['id'] ?? 0), $v['id']]));
  out(['ok' => true, 'message' => 'Saved.']);

case 'admin_photo':
  // The admin sets the part of the wedding day for any vendor's album photo.
  if (!$isPost) fail('Bad request.', 405);
  need('admin');
  if (array_key_exists('loc', $b)) { db()->prepare('UPDATE wt_photos SET loc=? WHERE id=?')->execute([locKey($b['loc']), (int)($b['id'] ?? 0)]); out(['ok' => true]); }
  $stage = (string)($b['stage'] ?? '');
  if (!in_array($stage, STAGES, true)) fail('Unknown part of the day.');
  db()->prepare('UPDATE wt_photos SET stage=? WHERE id=?')->execute([$stage, (int)($b['id'] ?? 0)]);
  out(['ok' => true]);

case 'loc_add':
  // A vendor adds a shoot location that is not on the list. It shows publicly after the admin approves it.
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor', 'admin'); limit('loc_add', 20, 86400);
  $name = s($b['name'] ?? '', 120); $town = s($b['town'] ?? '', 60); $area = s($b['area'] ?? '', 30);
  if (mb_strlen($name) < 3) fail('Please enter the location name.');
  if (!in_array($area, LOC_AREAS, true)) $area = 'Other';
  $vid = $u['role'] === 'vendor' ? (int)myVendor($u)['id'] : 0;
  $st = db()->prepare('SELECT id FROM wt_locs WHERE LOWER(name)=LOWER(?)'); $st->execute([$name]); $old = $st->fetchColumn();
  if ($old) out(['ok' => true, 'key' => 'u' . $old]);
  db()->prepare('INSERT INTO wt_locs (name,area,town,status,vendor_id,created) VALUES (?,?,?,?,?,?)')->execute([$name, $area, $town, $u['role'] === 'admin' ? 'live' : 'pending', $vid, time()]);
  $id = (int)db()->lastInsertId();
  if ($u['role'] === 'vendor' && !empty($CFG['admin_email'])) mailto($CFG['admin_email'], 'New shoot location to check: ' . $name, "A vendor added a shoot location.\n\n$name\n$town ($area)\n\nApprove or merge it in the admin page: " . site() . "/#admin");
  out(['ok' => true, 'key' => 'u' . $id]);

case 'admin_loc':
  // Approve, rename, merge into another location, or delete a location vendors added.
  if (!$isPost) fail('Bad request.', 405);
  need('admin'); $id = (int)($b['id'] ?? 0); $do = (string)($b['do'] ?? ''); $p = db();
  if ($do === 'live') $p->prepare("UPDATE wt_locs SET status='live', name=COALESCE(NULLIF(?,''),name), town=?, area=? WHERE id=?")->execute([s($b['name'] ?? '', 120), s($b['town'] ?? '', 60), in_array($b['area'] ?? '', LOC_AREAS, true) ? $b['area'] : 'Other', $id]);
  elseif ($do === 'merge' || $do === 'delete') {
    $to = $do === 'merge' ? locKey($b['into'] ?? '') : '';
    if ($do === 'merge' && ($to === '' || $to === 'u' . $id)) fail('Pick the location to merge into.');
    $p->prepare('UPDATE wt_photos SET loc=? WHERE loc=?')->execute([$to, 'u' . $id]);
    if ($to !== '') $p->prepare('UPDATE wt_locvids SET loc=? WHERE loc=?')->execute([$to, 'u' . $id]);
    else $p->prepare('DELETE FROM wt_locvids WHERE loc=?')->execute(['u' . $id]);
    $p->prepare('DELETE FROM wt_loccov WHERE loc=?')->execute(['u' . $id]);
    $p->prepare('DELETE FROM wt_locs WHERE id=?')->execute([$id]);
  } else fail('Bad request.');
  out(['ok' => true]);

case 'vid_add':
  if (!$isPost) fail('Bad request.', 405);
  $u = need('vendor'); $v = myVendor($u); limit('vid', 60, 3600);
  $url = vidUrl($b['url'] ?? ''); $loc = locKey($b['loc'] ?? '');
  if ($url === '') fail('Please paste a YouTube or Facebook video link (it starts with https://).');
  if ($loc === '') fail('Please pick where it was shot.');
  $st = db()->prepare('SELECT COUNT(*) FROM wt_locvids WHERE vendor_id=?'); $st->execute([$v['id']]);
  if ((int)$st->fetchColumn() >= MAX_VIDS) fail('You can add up to ' . MAX_VIDS . ' videos. Delete one to add another.');
  db()->prepare('INSERT INTO wt_locvids (vendor_id,loc,url,title,created) VALUES (?,?,?,?,?)')->execute([$v['id'], $loc, $url, s($b['title'] ?? '', 80), time()]);
  out(['ok' => true]);

case 'vid_delete':
  if (!$isPost) fail('Bad request.', 405);
  $u = me(); if (!$u) fail('Please log in first.', 401);
  if ($u['role'] === 'admin') db()->prepare('DELETE FROM wt_locvids WHERE id=?')->execute([(int)($b['id'] ?? 0)]);
  elseif ($u['role'] === 'vendor') { $v = myVendor($u); db()->prepare('DELETE FROM wt_locvids WHERE id=? AND vendor_id=?')->execute([(int)($b['id'] ?? 0), $v['id']]); }
  else fail('Not allowed.', 403);
  out(['ok' => true]);

case 'admin_loccov':
  // The admin sets a location's cover: upload a photo, use a vendor photo (photo id), or go back to the automatic cover.
  if (!$isPost) fail('Bad request.', 405);
  need('admin'); $loc = locKey($b['loc'] ?? ''); if ($loc === '') fail('Location not found.', 404);
  $p = db(); $st = $p->prepare('SELECT file FROM wt_loccov WHERE loc=?'); $st->execute([$loc]); $old = (string)$st->fetchColumn();
  $src = srcUrl($b['src'] ?? ''); // checked first, so a bad link never leaves an uploaded file behind
  $file = '';
  if (!empty($_FILES['photo'])) $file = saveImage($_FILES['photo'], 0, 1600);
  elseif (!empty($b['photo'])) { $st = $p->prepare('SELECT file FROM wt_photos WHERE id=?'); $st->execute([(int)$b['photo']]); $file = (string)$st->fetchColumn(); if ($file === '') fail('Photo not found.', 404); }
  if (array_key_exists('ok', $b) && empty($_FILES['photo']) && empty($b['photo'])) {
    // Only the permission switch or the credit changed.
    $p->prepare('UPDATE wt_loccov SET ok=?, credit=?, src=? WHERE loc=?')->execute([empty($b['ok']) ? 0 : 1, s($b['credit'] ?? '', 160), srcUrl($b['src'] ?? ''), $loc]);
    out(['ok' => true]);
  }
  $p->prepare('DELETE FROM wt_loccov WHERE loc=?')->execute([$loc]);
  // An uploaded photo from another photographer waits for the admin to confirm permission (ok=0) unless they tick it now.
  if ($file !== '') $p->prepare('INSERT INTO wt_loccov (loc,file,created,credit,ok,src) VALUES (?,?,?,?,?,?)')->execute([$loc, $file, time(), s($b['credit'] ?? '', 160), !empty($_FILES['photo']) ? (empty($b['ok']) ? 0 : 1) : 1, $src]);
  if ($old !== '' && strpos($old, 'v0/') === 0 && $old !== $file) { $q = upDir() . '/' . $old; if (preg_match('~^v0/[a-f0-9]{20}\.jpg$~', $old) && is_file($q)) @unlink($q); }
  out(['ok' => true]);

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
