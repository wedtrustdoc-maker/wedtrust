<?php
/*
 * WedTrust.lk clean page addresses.
 * .htaccess sends /vendor/12-name, /vendors, /planner, /locations, /invitations, /coordination, /join, /legal and /sitemap.xml here.
 * For pages it serves index.html with the right title, description and share preview for that page,
 * so Google and Facebook see each page on its own. The front end then shows the page as usual.
 */
declare(strict_types=1);

const BASE = 'https://wedtrust.lk';
const PAGES = [
  'vendors' => ['All wedding vendors in Sri Lanka – WedTrust.lk', 'Browse Sri Lankan wedding photographers, videographers and other vendors. Compare prices and read reviews from registered couples.'],
  'planner' => ['Wedding budget planner – WedTrust.lk', 'Enter your wedding budget and see how to split it across venue, photography, videography, decor and more, with vendors that fit each part.'],
  'locations' => ['Wedding photo shoot locations in Sri Lanka – WedTrust.lk', 'A free guide to pre-shoot and wedding photo locations across Sri Lanka, with access notes and what each place is like.'],
  'invitations' => ['Free digital wedding invitations – WedTrust.lk', 'Make a digital wedding invitation in Sinhala, Tamil or English, send each family its own WhatsApp link and see who is coming. Free for 50 families.'],
  'coordination' => ['Wedding day coordinator in Sri Lanka – WedTrust.lk', 'A WedTrust coordinator keeps your wedding timeline, vendors and families on track on the day. Send a free request and we will call you with a price.'],
  'join' => ['For wedding vendors: free profile – WedTrust.lk', 'List your wedding business on WedTrust.lk for free, with no commission. Show your work and collect reviews from couples.'],
  'legal' => ['Privacy, terms and review rules – WedTrust.lk', 'How WedTrust.lk handles your data, the terms of use and the rules for reviews.'],
];

function cfg(): ?array {
  $f = getenv('WT_CONFIG') ?: dirname(__DIR__) . '/wedtrust_config.php';
  return is_file($f) ? require $f : null;
}
function pdo(array $c): PDO {
  return new PDO($c['db_dsn'], $c['db_user'] ?? null, $c['db_pass'] ?? null,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
/* Same rule as slug() in index.html: ASCII letters and digits, joined by dashes. Sinhala names give an empty slug. */
function slug(string $n): string { return substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($n)), '-'), 0, 60); }
function vpath(int $id, string $name): string { $s = slug($name); return '/vendor/' . $id . ($s !== '' ? '-' . $s : ''); }
function h(string $t): string { return htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function approved(): array {
  $c = cfg(); if (!$c) return [];
  try { return pdo($c)->query("SELECT id,name,created FROM wt_vendors WHERE status='approved' ORDER BY id")->fetchAll(); }
  catch (Throwable $e) { error_log('WedTrust page: ' . $e->getMessage()); return []; }
}

/* ---------- sitemap.xml ---------- */
if (isset($_GET['sitemap'])) {
  header('Content-Type: application/xml; charset=utf-8');
  header('Cache-Control: public, max-age=3600');
  $u = ['/'];
  foreach (array_keys(PAGES) as $p) $u[] = '/' . $p;
  foreach (approved() as $v) $u[] = vpath((int)$v['id'], (string)$v['name']);
  echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
  foreach ($u as $x) echo '  <url><loc>' . h(BASE . $x) . "</loc></url>\n";
  echo "</urlset>\n";
  exit;
}

/* ---------- pages ---------- */
$html = @file_get_contents(__DIR__ . '/index.html');
if ($html === false) { http_response_code(500); exit('Page not found.'); }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=300');

$title = null; $desc = null; $path = null; $img = null; $ld = null; $found = false;
$vid = (int)($_GET['v'] ?? 0); $pg = (string)($_GET['p'] ?? '');

if ($vid > 0 && ($c = cfg())) {
  try {
    $db = pdo($c);
    $st = $db->prepare("SELECT id,name,category,district,price,about,logo,cover FROM wt_vendors WHERE id=? AND status='approved'");
    $st->execute([$vid]); $v = $st->fetch();
    if ($v) {
      $found = true;
      $path = vpath((int)$v['id'], (string)$v['name']);
      // Old or missing name part in the address: send people and Google to the current address.
      $req = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
      if ($req !== '' && $req !== $path) {
        $q = (string)($_SERVER['QUERY_STRING'] ?? '');
        $q = preg_replace('/(^|&)v=\d+(&|$)/', '$1', $q); $q = trim((string)$q, '&');
        header('Location: ' . $path . ($q !== '' ? '?' . $q : ''), true, 301); exit;
      }
      $st = $db->prepare('SELECT COUNT(*) n, AVG(rating) r FROM wt_reviews WHERE vendor_id=?'); $st->execute([$vid]); $rv = $st->fetch();
      $n = (int)($rv['n'] ?? 0);
      $title = $v['name'] . ' – ' . $v['category'] . ' in ' . $v['district'] . ' | WedTrust.lk';
      $about = trim(preg_replace('/\s+/u', ' ', (string)$v['about']));
      $desc = $v['name'] . ', wedding ' . strtolower((string)$v['category']) . ' in ' . $v['district'] . ', Sri Lanka.'
        . ((int)$v['price'] > 0 ? ' Packages from Rs. ' . number_format((int)$v['price']) . '.' : '')
        . ($n ? ' Rated ' . number_format((float)$rv['r'], 1) . ' from ' . $n . ' review' . ($n == 1 ? '' : 's') . ' by registered couples.' : '')
        . ($about !== '' ? ' ' . $about : '');
      if (mb_strlen($desc) > 300) $desc = rtrim(mb_substr($desc, 0, 297)) . '…';
      $up = rtrim((string)($c['upload_url'] ?? '/uploads'), '/');
      $pic = $v['cover'] ?: $v['logo'];
      if ($pic) $img = BASE . $up . '/' . $pic;
      $ld = ['@context' => 'https://schema.org', '@type' => 'LocalBusiness', 'name' => $v['name'], 'url' => BASE . $path,
        'address' => ['@type' => 'PostalAddress', 'addressRegion' => $v['district'], 'addressCountry' => 'LK']];
      if ($img) $ld['image'] = $img;
    }
  } catch (Throwable $e) { error_log('WedTrust page: ' . $e->getMessage()); $found = true; /* database trouble: serve the page as it is */ }
} elseif (isset(PAGES[$pg])) {
  $found = true; [$title, $desc] = PAGES[$pg]; $path = '/' . $pg;
}

if (!$found) {
  http_response_code(404);
  $html = str_replace('<head>', "<head>\n<meta name=\"robots\" content=\"noindex\">", $html);
}
if ($title !== null) {
  $set = function (string $re, string $val) use (&$html) { $html = preg_replace($re, '${1}' . str_replace(['\\', '$'], ['\\\\', '\\$'], $val) . '${2}', $html, 1); };
  $set('~(<title>)[^<]*(</title>)~', h($title));
  $set('~(<meta name="description" content=")[^"]*(")~', h($desc));
  $set('~(<meta property="og:title" content=")[^"]*(")~', h($title));
  $set('~(<meta property="og:description" content=")[^"]*(")~', h($desc));
  $set('~(<meta property="og:url" content=")[^"]*(")~', h(BASE . $path));
  $set('~(<link rel="canonical" href=")[^"]*(")~', h(BASE . $path));
  if ($img) {
    $set('~(<meta property="og:image" content=")[^"]*(")~', h($img));
    $html = preg_replace('~<meta property="og:image:(width|height)" content="\d+">~', '', $html);
  }
  if ($ld) $html = str_replace('</head>', '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n</head>", $html);
}
echo $html;
