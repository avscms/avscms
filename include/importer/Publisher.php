<?php
namespace AvsImport;
defined('_VALID') or exit;
use Throwable,DateTimeImmutable,DateTimeZone;
function auditItem($id){$i=one('SELECT * FROM video_import_items WHERE id=?',[$id]);need($i,'Unknown item');return $i;}
function approve($s,$v,$action,$p=[]){
 need($s['enabled'],'Source disabled');
 $id=$v['VID'];$old=one('SELECT * FROM video_import_items WHERE source=? AND original=?',[$s['id'],$id]);
 need(!$old || (!$old['destination'] && !in_array($old['status'],['deleted','published','suppressed'])),'Already imported');
 if(!empty($p['bulk']) && $old) return false;
 need(($old['error']??'')!=='Takedown','Blocked by takedown');
 $status=['approve'=>'queued','now'=>'queued','ignore'=>'ignored','reject'=>'rejected'][$action]??'';
 need($status);
 $over=array_intersect_key($p,array_flip(['title','keyword','description']));
 if(!empty($p['cats']))$over['cats']=ids($p['cats']);
 [$cats,$how]=mapping($s,$v,$over['cats']??[]);
 if($status==='queued'){
  foreach(['title','description','keyword'] as $field)need(!preg_match('/[<>]/u',(string)($over[$field]??$v[$field])),'Review markup before approval');
  need($how==='ready','Review the category mapping or exclusion');checkCats($cats);
  $title=trim($over['title']??$v['title']);need($title!==''&&mb_strlen($title)<=120,'Title required, maximum 120 characters');
  renditions($v);
 }
 $schedule=(int)($p['schedule']??0)?:null;
 if($schedule)need(val('SELECT COUNT(*) FROM video_import_schedules WHERE id=? AND (source IS NULL OR source=?)',[$schedule,$s['id']]),'Incompatible schedule');
 $a=[$status,$schedule,(int)($p['priority']??0),json($v),json($over),json($cats),$v['viewnumber'],$GLOBALS['vi_actor']??0];
 $fields='status=?,schedule=?,priority=?,snapshot=?,overrides=?,categories=?,views=?,actor=?,shuffle=RAND(),approved=NOW(),retry_at=NULL,error=NULL,retries=0';
 if($old){$key=$old['id'];q("UPDATE video_import_items SET $fields WHERE id=? AND destination IS NULL",[...$a,$key]);}
 else{q("INSERT INTO video_import_items SET $fields,source=?,original=?,origin_uuid=?",[...$a,$s['id'],$id,$s['uuid']]);$key=db()->lastInsertId();}
 $i=auditItem($key);logit($action,$status,$i);
 if($action==='now')return publish($i);
 return true;
}
function counters($uid,$cats,$keywords,$delta){
 q("UPDATE signup SET total_videos=(SELECT COUNT(*) FROM video WHERE UID=? AND active='1') WHERE UID=?",[$uid,$uid]);
 foreach(ids($cats) as $cat)q("UPDATE channel SET total_videos=(SELECT COUNT(*) FROM video v WHERE v.active='1' AND (v.channel=? OR EXISTS(SELECT 1 FROM video_import_categories x WHERE x.vid=v.VID AND x.category=?))) WHERE CHID=?",[$cat,$cat,$cat]);
 foreach(array_unique(array_filter(array_map('trim',explode(',',(string)$keywords)))) as $tag){
  need(mb_strlen($tag)<=128,'Tag too long');
  $t=one('SELECT id FROM tags WHERE tag=? LIMIT 1 FOR UPDATE',[$tag]);
  if($t){q('UPDATE tags SET counter=GREATEST(0,counter+?) WHERE id=?',[$delta,$t['id']]);if($delta<0)q('DELETE FROM tags WHERE id=? AND counter=0',[$t['id']]);}
  elseif($delta>0)q('INSERT INTO tags(tag,counter) VALUES(?,1)',[$tag]);
 }
}
function publish($i,$schedule=null){
 try{
  need($i['status']==='queued' && !$i['destination'],'Item is not pending');
  $s=source($i['source']);need($s['enabled'],'Source disabled');
  $a=new AvsSourceAdapter($s);$v=$a->video($i['original']);$old=unpacked($i['snapshot']);$o=unpacked($i['overrides']);
  foreach(['vkey','title','keyword','description','channel','formats'] as $k)
   if(($k==='vkey'||settings()['review_changes'])&&$old[$k]!==$v[$k])throw new Removed('Source changed. Review again.');
  [$cats,$how]=mapping($s,$v,$o['cats']??[]);
  if($how!=='ready'||$cats!==unpacked($i['categories']))throw new Removed('Mapping changed. Review again.');
  checkCats($cats);
  need(val("SELECT COUNT(*) FROM signup WHERE UID=? AND account_status='Active'",[$s['uploader']]),'Select an active destination uploader');
  verifyFiles($s,$v);
  $last=$a->video($v['VID']);foreach(['vkey','channel','formats','title','keyword','description'] as $k)need($last[$k]===$v[$k],'Source changed during validation');
  tx(function()use($i,$v,$old,$o,$s,$cats,$schedule){
   need(val("SELECT status FROM video_import_items WHERE id=? FOR UPDATE",[$i['id']])==='queued');
   $data=array_intersect_key($v,array_flip(['formats','lformats','duration','thumb','thumbs','vthumbs','hd','width_sd','height_sd','aspect_sd','width_hd','height_hd','aspect_hd']));
   $data+=['UID'=>$s['uploader'],'channel'=>$cats[0],'import_item_id'=>$i['id'],'vdoname'=>'','vkey'=>bin2hex(random_bytes(10)),'type'=>'public','active'=>'1','addtime'=>time(),'adddate'=>gmdate('Y-m-d')];
   foreach(['title','description','keyword'] as $k)$data[$k]=trim((string)($o[$k]??$old[$k]));
   q('INSERT INTO video SET '.implode('=?,',array_keys($data)).'=?',$data);
   $vid=(int)db()->lastInsertId();
   foreach($cats as $c)q('INSERT INTO video_import_categories VALUES(?,?)',[$vid,$c]);
   counters($s['uploader'],$cats,$data['keyword'],1);
   q("UPDATE video_import_items SET destination=?,schedule=?,status='published',published=NOW(),checked=NOW(),error=NULL,retry_at=NULL WHERE id=?",[$vid,$schedule??$i['schedule'],$i['id']]);
   logit('publish','Published',auditItem($i['id']));
  });return true;
 }catch(Throwable $e){
  $state=$e instanceof Removed?'review':($i['retries']>=4?'failed':'queued');
  q("UPDATE video_import_items SET status=?,error=?,retry_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE),retries=retries+1 WHERE id=? AND status='queued'",[$state,problem($e),$i['id']]);
  logit('publish failed',problem($e),$i);return false;
 }
}
function retire($item,$delete=false,$why='Source removed'){
 return tx(function()use($item,$delete,$why){
  $i=one("SELECT * FROM video_import_items WHERE id=? FOR UPDATE",[$item]);
  need($i && $i['destination']);
  $v=one("SELECT * FROM video WHERE import_item_id=? AND VID=? FOR UPDATE",[$item,$i['destination']]);
  $id=$i['destination'];
  if($delete && $v){
   foreach(['video_comments_vote_users','video_comments_vote_ip'] as $vote){
    if(val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?",[$vote]))q("DELETE FROM $vote WHERE CID IN (SELECT CID FROM video_comments WHERE VID=?)",[$id]);
   }
   foreach(['video_comments','video_flags','video_favorites','favourite','playlist','video_rating_id','video_rating_ip'] as $table){
    if(val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name='VID'",[$table]))q("DELETE FROM $table WHERE VID=?",[$id]);
   }
   q('DELETE FROM video_import_categories WHERE vid=?',[$id]);
   q('DELETE FROM video WHERE VID=? AND import_item_id=?',[$id,$item]);
  }elseif($v)q("UPDATE video SET active='0' WHERE VID=? AND import_item_id=?",[$id,$item]);
  if($v && $v['active']==='1')counters($v['UID'],unpacked($i['categories']),$v['keyword'],-1);
  $state=$delete||!$v?'deleted':'suppressed';
  q("UPDATE video_import_items SET status=?,error=?,checked=NOW() WHERE id=?",[$state,$why,$item]);logit($state,$why,$i);
 });
}
function validatePublished($n=12){
 foreach(rows("SELECT * FROM video_import_items WHERE status='published' AND (checked IS NULL OR checked<NOW()-INTERVAL 10 MINUTE) ORDER BY checked LIMIT ".(int)$n) as $i){
  try{
   $s=source($i['source']);$a=new AvsSourceAdapter($s);$v=$a->video($i['original']);
   if(!val("SELECT COUNT(*) FROM video WHERE import_item_id=? AND active='1'",[$i['id']]))throw new Removed('Local video disabled');
   if($v['vkey']!==unpacked($i['snapshot'])['vkey']||!val('SELECT COUNT(*) FROM video WHERE import_item_id=?',[$i['id']]))throw new Removed('Origin or destination removed');
   verifyFiles($s,$v);
   q('UPDATE video SET formats=?,lformats=?,thumb=?,thumbs=?,vthumbs=?,hd=? WHERE import_item_id=?',[$v['formats'],$v['lformats'],$v['thumb'],$v['thumbs'],$v['vthumbs'],$v['hd'],$i['id']]);
   q('UPDATE video_import_items SET checked=NOW(),error=NULL,retries=0 WHERE id=?',[$i['id']]);
  }catch(Removed $e){retire($i['id'],false,problem($e));}
  catch(Throwable $e){
   q('UPDATE video_import_items SET checked=NOW(),error=?,retries=retries+1 WHERE id=?',[problem($e),$i['id']]);logit('validation retry',problem($e),$i);
  }
 }
}
function window($r,$date){
 $time=$date->format('H:i:s');$night=$r['opens']>$r['closes'];
 if($night && $time<$r['closes'])$date=$date->modify('-1 day');
 return in_array($date->format('N'),explode(',',$r['days'])) && ($r['opens']===$r['closes']||($night?($time>=$r['opens']||$time<$r['closes']):($time>=$r['opens']&&$time<$r['closes'])));
}
function nextSlot($r,$now){
 $j=(int)$r['jitter'];$date=$now->modify('+'.max(1,$r['minutes']+random_int(-$j,$j)).' minutes');
 for($i=0;$i<11520&&!window($r,$date);$i++)$date=$date->modify('+1 minute');
 return gmdate('Y-m-d H:i:00',$date->getTimestamp());
}
function pick($r){
 $sql="SELECT i.* FROM video_import_items i JOIN video_import_sources s ON i.source=s.id WHERE s.enabled=1 AND i.status='queued' AND (i.schedule IS NULL OR i.schedule=?) AND (i.retry_at IS NULL OR i.retry_at<=NOW())";
 $a=[$r['id']];
 if($r['source']){$sql.=' AND i.source=?';$a[]=$r['source'];}
 $cats=ids(unpacked($r['filters']));
 if($cats){$sql.=' AND JSON_OVERLAPS(i.categories,?)';$a[]=json($cats);}
 $cursor=(int)$r['cursor_id'];
 $order=match($r['method']){
  'oldest'=>'i.approved,i.id','newest'=>'i.approved DESC,i.id DESC','priority'=>'i.priority DESC,i.approved','views'=>'i.views DESC','random'=>'i.shuffle',
  'sources'=>"(i.source<=$cursor),i.source,i.approved",
  'categories'=>"(CAST(i.categories->>'$[0]' AS UNSIGNED)<=$cursor),CAST(i.categories->>'$[0]' AS UNSIGNED),i.approved",
  default=>throw new Issue('Invalid method')
 };
 if($r['method']==='random'){
  $i=one($sql.' AND i.shuffle>=? ORDER BY i.shuffle LIMIT 1',[...$a,random_int(0,999999)/1000000]);
  if($i)return $i;
 }
 return one($sql." ORDER BY $order,i.id LIMIT 1",$a);
}
function tick(){
 if(settings()['paused'])return;
 foreach(rows("SELECT * FROM video_import_schedules WHERE enabled=1 AND next_run<=NOW() ORDER BY next_run") as $r){
  $now=new DateTimeImmutable('now',new DateTimeZone($r['zone']));
  q('UPDATE video_import_schedules SET last_run=NOW(),next_run=? WHERE id=?',[nextSlot($r,$now),$r['id']]);
  if(!window($r,$now)||time()-strtotime($r['next_run'].' UTC')>=max(120,$r['minutes']*60))continue;
  $used=val('SELECT COUNT(*) FROM video_import_items WHERE schedule=? AND published>=?',[$r['id'],gmdate('Y-m-d H:i:s',$now->setTime(0,0)->getTimestamp())]);
  for($n=0;$n<min($r['qty'],$r['cap']-$used);$n++){
   $i=pick($r);
   if(!$i){logit('empty','No eligible videos',['schedule'=>$r['id']]);break;}
   if(publish($i,$r['id'])){
    $r['cursor_id']=$r['method']==='categories'?unpacked($i['categories'])[0]:$i['source'];
    q('UPDATE video_import_schedules SET cursor_id=? WHERE id=?',[$r['cursor_id'],$r['id']]);
   }
  }
 }
}
function bulk(){
 if(settings()['paused'])return;
 $j=one("SELECT * FROM video_import_jobs WHERE status='pending' ORDER BY id LIMIT 1");if(!$j)return;
 $GLOBALS['vi_actor']=$j['actor'];
 try{
  $s=source($j['source']);need($s['enabled'],'Source disabled');
  $a=new AvsSourceAdapter($s);$p=unpacked($j['payload']);
  [$list,$end]=$a->batch($j['cursor_id'],$p['filters'],$j['action']==='now'||!empty($p['filters']['media'])?5:100);
  $n=0;
  foreach($list as [$v]){
   if(!empty($p['selected'])&&!in_array($v['VID'],$p['selected']))continue;
   if(val('SELECT COUNT(*) FROM video_import_items WHERE source=? AND original=?',[$s['id'],$v['VID']]))continue;
   try{if(approve($s,$v,$j['action'],$p+['bulk'=>true]))$n++;}
   catch(Throwable $e){logit('bulk skipped',problem($e),['source'=>$s['id'],'original'=>$v['VID']]);}
  }
  q('UPDATE video_import_jobs SET cursor_id=?,total=total+?,status=? WHERE id=?',[$end,$n,$end?'pending':'done',$j['id']]);
 }catch(Throwable $e){q("UPDATE video_import_jobs SET status='failed' WHERE id=?",[$j['id']]);logit('bulk failed',problem($e),$j);}
}
