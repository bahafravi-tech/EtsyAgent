<?php
// api/import_video_plan.php — ورود «برنامه‌ی انتشار ویدیو» (plan.json) بدون هوش مصنوعی
// POST {items:[{ref, shop, platform:'youtube'|'pinterest', title, caption, hashtags, link, scheduled_at:'YYYY-MM-DD HH:MM'}]}
// برای هر ویدیو و هر شبکه یک آیتم جدا ساخته می‌شود (تا هر شبکه روز و ساعت خودش را داشته باشد).
// ref یکتاست (شناسه‌ی ویدیو + شبکه)؛ ورود دوباره‌ی همان برنامه آیتم تکراری نمی‌سازد و فقط متن و زمانِ موارد منتشرنشده را به‌روز می‌کند.
// آیتم‌ها با وضعیت «review» ساخته می‌شوند؛ برنامه بعد از آپلود ویدیو/عکس آن‌ها را «approved» می‌کند تا Cron سر ساعت منتشر کند.
require __DIR__.'/../db.php';
allowCors();
requireAuthOrAgentSecret();

$pdo = db();
foreach(['plan_ref'=>'VARCHAR(96) NULL', 'link_url'=>'VARCHAR(500) NULL', 'video_path'=>'VARCHAR(255) NULL'] as $col=>$def){
  try{ $pdo->query("SELECT $col FROM content_items LIMIT 1"); }
  catch(PDOException $e){
    try{ $pdo->exec("ALTER TABLE content_items ADD COLUMN $col $def"); }
    catch(PDOException $e2){ jsonResponse(['error'=>"ستون $col اضافه نشد — در phpMyAdmin اجرا کن: ALTER TABLE content_items ADD COLUMN $col $def;"], 500); }
  }
}

$in = jsonInput();
$items = (array)($in['items'] ?? []);
if(!$items) jsonResponse(['error'=>'فهرست خالی است'], 400);
if(count($items) > 60) jsonResponse(['error'=>'در هر درخواست حداکثر ۶۰ آیتم'], 400);

$find = $pdo->prepare('SELECT id, status, video_path, hero_image_path FROM content_items WHERE plan_ref=? LIMIT 1');
$ins = $pdo->prepare('INSERT INTO content_items (shop, language, title, tag, keyword, source_content, caption, hashtags, link_url, plan_ref, scheduled_at, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,"review")');
$upd = $pdo->prepare('UPDATE content_items SET shop=?, title=?, source_content=?, caption=?, hashtags=?, link_url=?, scheduled_at=?, updated_at=NOW() WHERE id=?');
$plat = $pdo->prepare('INSERT INTO content_platforms (content_id, platform, status) VALUES (?,?,"pending") ON DUPLICATE KEY UPDATE error_text=error_text');
$pubd = $pdo->prepare('SELECT COUNT(*) c FROM content_platforms WHERE content_id=? AND status="published"');

$out = [];
foreach($items as $it){
  $ref = mb_substr(trim((string)($it['ref'] ?? '')), 0, 96);
  $platform = (string)($it['platform'] ?? '');
  if($ref === '' || !in_array($platform, ['youtube','pinterest'], true)){ $out[] = ['ref'=>$ref, 'error'=>'ref یا شبکه نامعتبر']; continue; }
  $shop = mb_substr(trim((string)($it['shop'] ?? '')), 0, 190);
  $title = mb_substr(trim((string)($it['title'] ?? '')), 0, 250);
  $caption = trim((string)($it['caption'] ?? ''));
  $hashtags = mb_substr(trim((string)($it['hashtags'] ?? '')), 0, 1000);
  $link = trim((string)($it['link'] ?? ''));
  if($link !== '' && !preg_match('~^https://(www\.)?etsy\.com/~i', $link)) $link = '';
  $sched = trim(str_replace('T', ' ', (string)($it['scheduled_at'] ?? '')));
  if($sched !== '' && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $sched)) $sched = '';
  if(strlen($sched) === 16) $sched .= ':00';
  $sched = $sched === '' ? null : $sched;
  if($title === ''){ $out[] = ['ref'=>$ref, 'error'=>'عنوان خالی است']; continue; }

  $find->execute([$ref]); $row = $find->fetch();
  if($row){
    $id = (int)$row['id'];
    $pubd->execute([$id]); $isPub = (int)$pubd->fetch()['c'] > 0;
    if(!$isPub && $row['status'] !== 'published'){
      $upd->execute([$shop, $title, $caption, $caption, $hashtags, $link ?: null, $sched, $id]);
    }
    $plat->execute([$id, $platform]);
    $out[] = ['ref'=>$ref, 'id'=>$id, 'existing'=>true, 'published'=>$isPub || $row['status']==='published', 'status'=>$row['status'],
              'has_video'=>!empty($row['video_path']), 'has_image'=>!empty($row['hero_image_path'])];
  }else{
    $ins->execute([$shop, 'en', $title, 'video', '', $caption, $caption, $hashtags, $link ?: null, $ref, $sched]);
    $id = (int)$pdo->lastInsertId();
    $plat->execute([$id, $platform]);
    $out[] = ['ref'=>$ref, 'id'=>$id, 'existing'=>false, 'published'=>false, 'status'=>'review', 'has_video'=>false, 'has_image'=>false];
  }
}
jsonResponse(['ok'=>true, 'items'=>$out]);
