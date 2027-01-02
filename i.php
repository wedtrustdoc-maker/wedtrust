<?php
/*
 * WedTrust.lk guest page: /i/<family token>. Also /i/p-<invitation token> (the couple's preview) and /i/sample.
 * .htaccess sends /i/... here as ?t=. Replies go to /api/?a=inv_rsvp.
 */
declare(strict_types=1);
function h(string $t): string { return htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function slug(string $n): string { return substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($n)), '-'), 0, 60); }
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: origin'); header('X-Content-Type-Options: nosniff');

$t = (string)($_GET['t'] ?? ''); $inv = null; $fam = null; $vs = []; $live = false; $down = false;
if ($t === 'sample') {
  $inv = ['bride' => 'Nethmi', 'groom' => 'Kasun', 'wdate' => '2027-06-12', 'wtime' => '09:42', 'cer' => 'poruwa', 'rtime' => '18:30', 'venue' => 'Kandy', 'design' => 'araliya', 'lang' => 'si', 'plan' => 'free'];
  $fam = ['name' => 'Perera family', 'reply' => '', 'people' => 0];
} elseif (preg_match('/^(p-)?([a-f0-9]{20})$/', $t, $m)) {
  try {
    $f = getenv('WT_CONFIG') ?: dirname(__DIR__) . '/wedtrust_config.php'; $c = require $f;
    $db = new PDO($c['db_dsn'], $c['db_user'] ?? null, $c['db_pass'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if ($m[1]) { $st = $db->prepare("SELECT * FROM wt_inv WHERE token=? AND bride<>''"); $st->execute([$m[2]]); $inv = $st->fetch() ?: null; $fam = ['name' => 'Perera family', 'reply' => '', 'people' => 0]; }
    else {
      $st = $db->prepare('SELECT * FROM wt_fam WHERE token=?'); $st->execute([$m[2]]);
      if ($fam = $st->fetch()) { $st = $db->prepare("SELECT * FROM wt_inv WHERE id=? AND bride<>''"); $st->execute([$fam['inv_id']]); $inv = $st->fetch() ?: null; $live = true; }
    }
    if ($inv && $inv['vendors'] !== '') {
      $ids = array_map('intval', explode(',', $inv['vendors']));
      $st = $db->prepare("SELECT id,name,category FROM wt_vendors WHERE status='approved' AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id'); $st->execute($ids); $vs = $st->fetchAll();
    }
  } catch (Throwable $e) { error_log('WedTrust invitation: ' . $e->getMessage()); $inv = null; $down = true; }
}
if (!$inv) {
  http_response_code($down ? 503 : 404);
  exit('<!DOCTYPE html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Invitation | WedTrust.lk</title><body style="font:18px/1.5 system-ui,sans-serif;background:#f6efe4;color:#560e1b;padding:48px 24px;text-align:center"><h1>' . ($down ? 'Please try again in a few minutes' : 'This invitation link does not work') . '</h1><p>' . ($down ? 'We could not open the invitation just now.' : 'Ask the couple to send it to you again.') . '</p><p><a style="color:inherit" href="/">WedTrust.lk</a></p>');
}
[$y, $mo, $d] = array_map('intval', explode('-', $inv['wdate'])); $dow = (int)date('w', mktime(12, 0, 0, $mo, $d, $y));
function tm(string $v, string $l): string { if ($v === '') return ''; [$h, $m] = explode(':', $v); $h = (int)$h; $n = ($h % 12 ?: 12) . '.' . $m; return $l === 'en' ? $n . ($h < 12 ? ' am' : ' pm') : (['si' => ['පෙ.ව. ', 'ප.ව. '], 'ta' => ['மு.ப. ', 'பி.ப. ']][$l][$h < 12 ? 0 : 1]) . $n; }
$C = ['Venue' => ['ශාලාව', 'மண்டபம்'], 'Photography' => ['ඡායාරූප', 'புகைப்படம்'], 'Videography' => ['වීඩියෝ', 'காணொளி'], 'Decor' => ['සැරසිලි', 'அலங்காரம்'], 'Makeup' => ['රූපලාවණ්‍ය', 'ஒப்பனை'], 'Music' => ['සංගීතය', 'இசை'], 'Cars' => ['වාහන', 'வாகனங்கள்'], 'Attire and other' => ['ඇඳුම් සහ වෙනත්', 'ஆடைகள் மற்றும் பிற']];
$cer = ['poruwa' => ['Poruwa', 'පෝරුව', 'போருவ'], 'church' => ['Church wedding', 'දේවස්ථානයේ විවාහය', 'தேவாலயத் திருமணம்'], 'nikah' => ['Nikah', 'නිකාහ්', 'நிக்காஹ்'], 'hindu' => ['Hindu ceremony', 'හින්දු විවාහ උත්සවය', 'திருமண முகூர்த்தம்'], 'ceremony' => ['Ceremony', 'විවාහ උත්සවය', 'திருமண விழா']][$inv['cer']] ?? ['Ceremony', 'විවාහ උත්සවය', 'திருமண விழா'];
$n = (string)$fam['name'];
$T = [
 'si' => ['priv' => 'ඔබේ නම සහ අංකය මේ ආරාධනය සඳහා අපට දුන්නේ යුවළයි. ඒවා ඉන්දියාවේ server එකක තබා, විවාහයෙන් දින 90කට පසු මකනවා.', 'dear' => "ආදරණීය $n වෙත", 'invite' => 'අපගේ විවාහ මංගල්‍යයට ඔබ සැමට ආදරයෙන් ආරාධනා කරමු', 'date' => "$y " . ['ජනවාරි','පෙබරවාරි','මාර්තු','අප්‍රේල්','මැයි','ජූනි','ජූලි','අගෝස්තු','සැප්තැම්බර්','ඔක්තෝබර්','නොවැම්බර්','දෙසැම්බර්'][$mo - 1] . " $d, " . ['ඉරිදා','සඳුදා','අඟහරුවාදා','බදාදා','බ්‍රහස්පතින්දා','සිකුරාදා','සෙනසුරාදා'][$dow], 'cer' => $cer[1], 'rec' => 'පිළිගැනීමේ උත්සවය', 'map' => 'සිතියම බලන්න', 'ask' => 'ඔබ පැමිණෙනවාද?', 'yes' => 'අපි එනවා', 'no' => 'සමාවන්න, එන්න බැහැ', 'change' => 'පිළිතුර වෙනස් කරන්න', 'team' => 'අපේ විවාහ කණ්ඩායම', 'made' => 'WedTrust.lk සමඟ නොමිලේ නිර්මාණය කළා', 'fewer' => 'එක් අයෙක් අඩු කරන්න', 'more' => 'එක් අයෙක් එකතු කරන්න', 'one' => 'එක් අයෙක්', 'many' => '# දෙනෙක්', 'see' => 'එදාට හමුවෙමු!', 'miss' => 'ඔබ නැති අඩුව දැනේවි', 'saved' => 'ඔබේ පිළිතුර සටහන් කළා.', 'told' => 'දැනුම් දුන්නාට ස්තූතියි.', 'err' => 'පිළිතුර යැවුණේ නැහැ. නැවත උත්සාහ කරන්න.', 'demo' => 'මෙය නියැදියකි. පිළිතුරු සටහන් වන්නේ නැත.'],
 'ta' => ['priv' => 'உங்கள் பெயரையும் எண்ணையும் இந்த அழைப்பிற்காக மணமக்கள் எங்களுக்குத் தந்தனர். அவை இந்தியாவில் உள்ள server இல் சேமிக்கப்பட்டு, திருமணத்திற்கு 90 நாட்களுக்குப் பின் நீக்கப்படும்.', 'dear' => "அன்பான $n", 'invite' => 'எங்கள் திருமணத்திற்கு உங்களை அன்புடன் அழைக்கிறோம்', 'date' => "$y " . ['ஜனவரி','பிப்ரவரி','மார்ச்','ஏப்ரல்','மே','ஜூன்','ஜூலை','ஆகஸ்ட்','செப்டம்பர்','அக்டோபர்','நவம்பர்','டிசம்பர்'][$mo - 1] . " $d, " . ['ஞாயிற்றுக்கிழமை','திங்கட்கிழமை','செவ்வாய்க்கிழமை','புதன்கிழமை','வியாழக்கிழமை','வெள்ளிக்கிழமை','சனிக்கிழமை'][$dow], 'cer' => $cer[2], 'rec' => 'வரவேற்பு', 'map' => 'வரைபடத்தைப் பார்க்க', 'ask' => 'நீங்கள் வருவீர்களா?', 'yes' => 'நாங்கள் வருகிறோம்', 'no' => 'மன்னிக்கவும், வர இயலாது', 'change' => 'பதிலை மாற்ற', 'team' => 'எங்கள் திருமணக் குழு', 'made' => 'WedTrust.lk மூலம் இலவசமாக உருவாக்கப்பட்டது', 'fewer' => 'ஒருவரைக் குறைக்க', 'more' => 'ஒருவரைச் சேர்க்க', 'one' => '1 நபர்', 'many' => '# பேர்', 'see' => 'அன்று சந்திப்போம்!', 'miss' => 'உங்கள் பதில் கிடைத்தது', 'saved' => 'உங்கள் பதிலைச் சேமித்தோம்.', 'told' => 'தெரிவித்ததற்கு நன்றி.', 'err' => 'பதில் அனுப்பப்படவில்லை. மீண்டும் முயற்சிக்கவும்.', 'demo' => 'இது ஒரு மாதிரி. பதில்கள் சேமிக்கப்படாது.'],
 'en' => ['priv' => 'The couple gave us your name and number for this invitation. They are stored in India and deleted 90 days after the wedding.', 'dear' => "Dear $n", 'invite' => 'Together with our families, we invite you to our wedding', 'date' => date('l, j F Y', mktime(12, 0, 0, $mo, $d, $y)), 'cer' => $cer[0], 'rec' => 'Reception', 'map' => 'Open the map', 'ask' => 'Will you join us?', 'yes' => 'We are coming', 'no' => "Sorry, we can't come", 'change' => 'Change my reply', 'team' => 'Our wedding team', 'made' => 'Made free with WedTrust.lk', 'fewer' => 'One person fewer', 'more' => 'One person more', 'one' => '1 person', 'many' => '# people', 'see' => 'See you there!', 'miss' => 'We will miss you', 'saved' => 'We saved your reply.', 'told' => 'Thank you for letting us know.', 'err' => 'Your reply was not sent. Please try again.', 'demo' => 'This is a preview. Replies are not saved.'],
];
foreach ($T as $l => &$x) { $x['t1'] = tm($inv['wtime'], $l); $x['t2'] = tm($inv['rtime'], $l); foreach ($vs as $k => $v) $x["v$k"] = $l === 'en' ? $v['category'] : ($C[$v['category']][$l === 'si' ? 0 : 1] ?? $v['category']); } unset($x);
$L = $inv['lang']; $D = $T[$L]; $names = $inv['bride'] . ' & ' . $inv['groom'];
$design = in_array($inv['design'], ['araliya', 'poruwa', 'muhuda'], true) ? $inv['design'] : 'araliya';
$js = json_encode(['T' => $T, 'lang' => $L, 't' => $live ? $t : '', 'reply' => $fam['reply'], 'n' => max(1, (int)$fam['people'] ?: 2)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="<?= h($L) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title><?= h($names) ?> | WedTrust.lk</title><link rel="icon" href="/favicon.ico">
<meta property="og:type" content="website"><meta property="og:title" content="<?= h($names) ?>"><meta property="og:description" content="<?= h($D['invite']) ?>"><meta property="og:image" content="https://wedtrust.lk/img/inv-<?= $design ?>.jpg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@400;500&family=Noto+Serif+Sinhala:wght@400;600&family=Noto+Serif+Tamil:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/invite.css?v=1">
<style>
*{box-sizing:border-box}body{margin:0;background:#e9dfd0;color:#560e1b;font:17px/1.55 Jost,"Noto Serif Sinhala","Noto Serif Tamil",system-ui,sans-serif}
main{max-width:480px;margin:0 auto;background:#f6efe4;min-height:100vh}
.ivc{padding:clamp(190px,50vw,240px) 52px clamp(120px,32vw,160px)}.ivc-araliya{padding-left:28px;padding-right:28px}.nm2{font-size:clamp(50px,16vw,72px)!important}
.lg{display:flex;justify-content:center;flex-wrap:wrap;gap:6px;margin-bottom:20px}button,.b{font:inherit;cursor:pointer;color:inherit;min-height:46px;border:1px solid currentColor;border-radius:999px;background:transparent;padding:8px 18px}
.lg button{font-size:15px;min-height:44px;padding:6px 14px;border-color:currentColor}.lg button[aria-pressed=true]{background:#560e1b;color:#f6efe4;border-color:#560e1b}.ivc-poruwa .lg button[aria-pressed=true],.ivc-muhuda .lg button[aria-pressed=true]{background:#f0d9a8;color:#2b0f15;border-color:#f0d9a8}
.tm{display:flex;flex-wrap:wrap;justify-content:center;gap:14px 34px;margin:26px 0 22px}.tm b,.dt{font-weight:500}.tm b{display:block}.dt{font-size:20px}
.b{display:inline-block;text-decoration:none;margin-top:12px;line-height:28px}
h2{font:600 30px/1.2 "Cormorant Garamond","Noto Serif Sinhala","Noto Serif Tamil",Georgia,serif;margin:0 0 10px}
.rs{background:#560e1b;color:#f6efe4;text-align:center;padding:38px 28px;min-height:310px}.ct{display:flex;align-items:center;justify-content:center;gap:18px;margin:18px 0;font-size:20px}.ct button{width:48px;height:48px;padding:0;font-size:24px}.ct span{min-width:110px}
#y{display:block;width:100%;background:#f6efe4;color:#560e1b;border-color:#f6efe4;font-weight:500}.u{border:0;text-decoration:underline;margin-top:8px}.rs p{margin:8px 0}
.vn{padding:36px 28px 12px}.vn a{display:flex;justify-content:space-between;gap:16px;padding:12px 0;border-top:1px solid #d9c7b4;color:inherit;text-decoration:none}.vn a b{font-weight:500;text-align:right;overflow-wrap:anywhere}
.pv{margin:0;padding:24px 28px 0;font-size:14px;text-align:center}.pv a{color:inherit}.mk{display:block;text-align:center;padding:28px;font-size:15px;color:inherit}:focus-visible{outline:3px solid #9a3b4c;outline-offset:2px}[hidden]{display:none!important}
</style>
</head>
<body><main>
<section class="ivc ivc-<?= $design ?>">
<div class="lg" role="group" aria-label="Language"><?php foreach (['si' => 'සිංහල', 'ta' => 'தமிழ்', 'en' => 'English'] as $k => $v) echo '<button type="button" lang="' . $k . '" data-l="' . $k . '" aria-pressed="' . ($k === $L ? 'true' : 'false') . '">' . $v . '</button>'; ?></div>
<p style="font-size:20px;font-weight:500" data-t="dear"><?= h($D['dear']) ?></p><p style="margin-top:10px" data-t="invite"><?= h($D['invite']) ?></p>
<h1 class="nm2"><?= h($inv['bride']) ?><br>&amp; <?= h($inv['groom']) ?></h1>
<p class="dt" data-t="date"><?= h($D['date']) ?></p>
<div class="tm"><div><b data-t="cer"><?= h($D['cer']) ?></b><span data-t="t1"><?= h($D['t1']) ?></span></div><?php if ($inv['rtime'] !== ''): ?><div><b data-t="rec"><?= h($D['rec']) ?></b><span data-t="t2"><?= h($D['t2']) ?></span></div><?php endif ?></div>
<p><?= h($inv['venue']) ?></p><a class="b" data-t="map" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($inv['venue'] . ', Sri Lanka') ?>"><?= h($D['map']) ?></a>
</section>
<section class="rs" aria-live="polite">
<div id="ask"><h2 data-t="ask"><?= h($D['ask']) ?></h2><div class="ct"><button type="button" id="m">−</button><span id="n"></span><button type="button" id="p">+</button></div><button type="button" id="y" data-t="yes"><?= h($D['yes']) ?></button><button type="button" class="u" id="x" data-t="no"><?= h($D['no']) ?></button><p id="e" role="alert"></p></div>
<div id="ans" hidden><h2 id="a1"></h2><p id="a2"></p><p id="a3"></p><button type="button" class="u" id="c" data-t="change"><?= h($D['change']) ?></button></div>
<?php if (!$live): ?><p data-t="demo"><?= h($D['demo']) ?></p><?php endif ?>
</section>
<?php if ($vs): ?><section class="vn"><h2 data-t="team"><?= h($D['team']) ?></h2><?php foreach ($vs as $k => $v): $s = slug($v['name']); ?><a href="/vendor/<?= (int)$v['id'] . ($s !== '' ? '-' . $s : '') ?>?utm_source=invitation"><span data-t="v<?= $k ?>"><?= h($D["v$k"]) ?></span><b><?= h($v['name']) ?></b></a><?php endforeach ?></section><?php endif ?>
<p class="pv"><span data-t="priv"><?= h($D['priv']) ?></span> <a href="/legal" target="_blank" rel="noopener">Privacy Policy</a></p>
<?php if ($inv['plan'] !== 'full'): ?><a class="mk" href="/invitations?utm_source=invitation" data-t="made"><?= h($D['made']) ?></a><?php endif ?>
</main>
<script>
(function(){var S=<?= $js ?>,$=function(i){return document.getElementById(i)},busy=false;
function post(a,d){d.t=S.t;return fetch("/api/?a="+a,{method:"POST",headers:{"Content-Type":"application/json","X-WedTrust":"1"},body:JSON.stringify(d)}).then(function(r){return r.json()})}
function draw(){var t=S.T[S.lang],n=S.n==1?t.one:t.many.replace("#",S.n);document.documentElement.lang=S.lang;
document.querySelectorAll("[data-t]").forEach(function(e){e.textContent=t[e.dataset.t]});document.querySelectorAll("[data-l]").forEach(function(b){b.setAttribute("aria-pressed",b.dataset.l==S.lang)});
$("n").textContent=n;$("m").setAttribute("aria-label",t.fewer);$("p").setAttribute("aria-label",t.more);$("ask").hidden=!!S.reply;$("ans").hidden=!S.reply;
$("a1").textContent=S.reply=="yes"?t.see:t.miss;$("a2").textContent=S.reply=="yes"?n:"";$("a3").textContent=S.reply=="yes"?t.saved:t.told}
function send(r){if(busy)return;$("e").textContent="";if(!S.t){S.reply=r;draw();return}busy=true;post("inv_rsvp",{reply:r,people:S.n}).then(function(x){busy=false;if(x.error)throw 0;S.reply=r;draw()}).catch(function(){busy=false;$("e").textContent=S.T[S.lang].err})}
document.querySelector(".lg").onclick=function(e){if(e.target.dataset.l){S.lang=e.target.dataset.l;draw()}};
$("m").onclick=function(){S.n=Math.max(1,S.n-1);draw()};$("p").onclick=function(){S.n=Math.min(20,S.n+1);draw()};
$("y").onclick=function(){send("yes")};$("x").onclick=function(){send("no")};$("c").onclick=function(){S.reply="";draw()};
draw();if(S.t)post("inv_open",{}).catch(function(){})})();
</script>
</body></html>
