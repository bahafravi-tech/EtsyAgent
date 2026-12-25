<?php
// api/social_main.php — کدام فروشگاه «فروشگاه اصلی» حساب‌های سوشال است + خلاصه‌ی اتصال‌های هر فروشگاه
// GET  → {main_shop, shops:[{shop, is_main, youtube, instagram, pinterest, facebook, telegram}]}
// POST {main:"نام فروشگاه"} → فروشگاه اصلی عوض می‌شود. حساب‌های بدون پسوند (اتصال‌های قدیمی) از این به بعد مال همین فروشگاه‌اند.
require_once __DIR__.'/../db.php';
require_once __DIR__.'/../cron_lib.php';
allowCors();
requireAuthOrAgentSecret();

if(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'){
  $in = jsonInput();
  $m = trim((string)($in['main'] ?? ''));
  if($m === '' || mb_strlen($m) > 190) jsonResponse(['error'=>'نام فروشگاه نامعتبر است'], 400);
  setSetting('SOCIAL_MAIN_SHOP', $m);
  jsonResponse(['ok'=>true, 'main_shop'=>$m]);
}

$pdo = db();
$shops = [];
foreach($pdo->query("SELECT DISTINCT shop FROM content_items WHERE shop IS NOT NULL AND shop!=''")->fetchAll() as $r) $shops[$r['shop']] = 1;
foreach($pdo->query("SELECT setting_key FROM app_settings WHERE setting_key LIKE '%@%'")->fetchAll() as $r){
  $p = strpos($r['setting_key'], '@'); $s = substr($r['setting_key'], $p + 1); if($s !== '') $shops[$s] = 1;
}
$main = socialMainShop(); if($main !== '') $shops[$main] = 1;
$out = [];
foreach(array_keys($shops) as $sh){
  socialUseShop($sh);
  $ytConnected = sGet('YT_REFRESH_TOKEN', '') !== '';
  $pinRss = getSetting('PINTEREST_MODE', cfg()['PINTEREST_MODE'] ?? 'api') === 'rss';
  $out[] = [
    'shop'=>$sh, 'is_main'=>socialIsMain($sh),
    'youtube'=>$ytConnected ? (sGet('YT_CHANNEL_TITLE', '') ?: 'وصل') : '',
    'instagram'=>sCfg('IG_BUSINESS_ACCOUNT_ID') !== '' ? (sGet('IG_USERNAME', '') ?: 'وصل') : '',
    'pinterest'=>$pinRss ? 'RSS' : (sCfg('PINTEREST_ACCESS_TOKEN') !== '' ? 'وصل' : ''),
    'facebook'=>sGet('FB_PAGE_ID', '') !== '' ? (sGet('FB_PAGE_NAME', '') ?: 'وصل') : '',
    'telegram'=>sCfg('TELEGRAM_CHAT_ID') !== '' ? 'وصل' : '',
  ];
}
socialUseShop('');
usort($out, fn($a, $b) => ($b['is_main'] <=> $a['is_main']) ?: strcasecmp($a['shop'], $b['shop']));
jsonResponse(['main_shop'=>$main, 'shops'=>$out]);
