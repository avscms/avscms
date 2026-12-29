<?php
namespace AvsImport;
define('_VALID',true);define('_ADMIN',true);
require '../include/config.php';
require '../include/function_global.php';
require '../include/function_admin.php';
require_once '../classes/auth.class.php';
\Auth::requireSuperAdmin();
require '../include/importer/bootstrap.php';
$GLOBALS['vi_actor']=(int)($_SESSION['AUID']??0);
if(!$GLOBALS['vi_actor']){http_response_code(403);exit;}
$_SESSION['vi_token']??=bin2hex(random_bytes(24));
$pages=['dashboard'=>'Dashboard','sources'=>'Sources','browse'=>'Browse Videos','mapping'=>'Category Mapping','queue'=>'Pre-approved Queue','schedules'=>'Publishing Schedules','history'=>'Import History','settings'=>'Settings'];
$page=isset($pages[$_GET['page']??''])?$_GET['page']:'dashboard';
function saveAction($p){
 $op=$p['op']??'';$id=(int)($p['id']??0);$sid=(int)($p['source']??0);
 if($op==='settings'){
  q('UPDATE video_import_settings SET paused=?,low_queue=?,review_changes=? WHERE id=1',[(int)isset($p['paused']),max(0,(int)$p['low_queue']),(int)isset($p['review_changes'])]);
 }elseif($op==='source'){
  $key=$p['key'];$r=registryEntry($key);$name=trim($p['name']);need($name!=='');
  $policy=$p['policy'];need(in_array($policy,['ignore','review','skip','fallback'],true));
  if($policy==='fallback')checkCats(ids([$p['fallback']]));
  $uid=(int)$p['uploader'];$enabled=(int)isset($p['enabled']);
  if($enabled)need(val("SELECT COUNT(*) FROM signup WHERE UID=? AND account_status='Active'",[$uid]),'Select a destination uploader first');
  $a=[$name,$uid,$enabled,$policy,(int)$p['fallback']?:null,json(mediaConfig($r))];
  if($sid){
   $s=source($sid);need($s['connection_key']===$key&&$s['uuid']===$r['uuid'],'Identity mismatch');
   q('UPDATE video_import_sources SET name=?,uploader=?,enabled=?,policy=?,fallback=?,config=? WHERE id=?',[...$a,$sid]);
  }else{
   q("INSERT INTO video_import_sources(name,uploader,enabled,policy,fallback,config,uuid,connection_key,categories) VALUES(?,?,?,?,?,?,?,?,'[]')",[...$a,$r['uuid'],$key]);
   $sid=(int)db()->lastInsertId();
  }
  try{refresh(source($sid));}catch(\Throwable $e){q('UPDATE video_import_sources SET enabled=0,checked=NOW(),health=? WHERE id=?',[problem($e),$sid]);throw $e;}
 }elseif($op==='test'){
  $s=source($sid);
  try{$a=refresh($s);}catch(\Throwable $e){q('UPDATE video_import_sources SET checked=NOW(),health=? WHERE id=?',[problem($e),$sid]);throw $e;}
  $sample=$a->fetch(0,[],1);if($sample)verifyFiles(source($sid),$sample[0]);
 }elseif($op==='map'){
  $act=$p['action'];need(in_array($act,['ignore','review','skip','map','default'],true));
  $cats=ids($p['cats']??[]);if($act==='map')checkCats($cats);
  need(in_array($id,array_column(unpacked(source($sid)['categories']),'CHID'))||$id===0);
  if($act==='default')q('DELETE FROM video_import_category_maps WHERE source=? AND category=?',[$sid,$id]);
  else q('REPLACE INTO video_import_category_maps VALUES(?,?,?,?)',[$sid,$id,$act,json($cats)]);
 }elseif($op==='schedule'){
  $zone=$p['zone'];need(in_array($zone,timezone_identifiers_list(),true),'Unknown timezone');
  $days=array_intersect(ids($p['days']??[]),range(1,7));need($days,'Choose active days');
  $method=$p['method'];need(in_array($method,['oldest','newest','priority','views','sources','categories','random'],true));
  $minutes=(int)$p['minutes'];$j=(int)$p['jitter'];$qty=(int)$p['qty'];$cap=(int)$p['cap'];
  need($minutes>=1&&$minutes<=43200&&$j>=0&&$j<$minutes&&$qty>=1&&$qty<=100&&$cap>=1,'Invalid schedule interval, quantity, cap or jitter');
  foreach(['opens','closes'] as $k)need(preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$p[$k]));
  if($sid)source($sid);
  $c=ids($p['cats']??[]);if($c)checkCats($c);
  $a=[$p['name'],(int)isset($p['enabled']),$sid?:null,json($c),$minutes,$qty,$method,implode(',',$days),$p['opens'],$p['closes'],$zone,$cap,$j];
  $fields='name=?,enabled=?,source=?,filters=?,minutes=?,qty=?,method=?,days=?,opens=?,closes=?,zone=?,cap=?,jitter=?,next_run=?';
  $a[]=nextSlot(['minutes'=>$minutes,'jitter'=>$j,'opens'=>$p['opens'].':00','closes'=>$p['closes'].':00','days'=>implode(',',$days)],new \DateTimeImmutable('now',new \DateTimeZone($zone)));
  if($id)q("UPDATE video_import_schedules SET $fields WHERE id=?",[...$a,$id]);else q("INSERT INTO video_import_schedules SET $fields",$a);
 }elseif($op==='bulk'){
  need(in_array($p['action'],['approve','reject','ignore','now'],true));
  $s=source($sid);$f=filters($p);$a=new AvsSourceAdapter($s);
  $sel=ids($p['selected']??[]);need($sel||isset($p['all']),'Select rows or all matches');
  $f['ceiling']=isset($p['all'])?$a->ceiling():max($sel);
  if(isset($p['all']))$sel=[];
  $payload=['filters'=>$f,'selected'=>isset($p['all'])?[]:$sel,'schedule'=>(int)$p['schedule'],'priority'=>(int)$p['priority']];
  q('INSERT INTO video_import_jobs(source,actor,action,payload) VALUES(?,?,?,?)',[$sid,$GLOBALS['vi_actor'],$p['action'],json($payload)]);
 }elseif(in_array($op,['approve','now','ignore','reject'],true)){
  $s=source($sid);$v=(new AvsSourceAdapter($s))->video($id);
  need(approve($s,$v,$op,$p),'Publication deferred. See queue and history.');
 }elseif(in_array($op,['first','last'],true)){
  $i=auditItem($id);need($i['status']==='queued');
  $dir=$op==='first'?'MIN':'MAX';$step=$op==='first'?-1:1;
  $when=val("SELECT UNIX_TIMESTAMP($dir(approved)) FROM video_import_items WHERE status='queued'")+$step;
  q("UPDATE video_import_items SET approved=FROM_UNIXTIME(?) WHERE id=?",[$when,$id]);
  logit('reorder',$op,$i);return;
 }elseif($op==='shuffle'){
  q("UPDATE video_import_items SET shuffle=RAND() WHERE status='queued'");
 }elseif($op==='suppress'){
  retire($id,false,'Admin takedown');
 }elseif($op==='delete'){
  retire($id,true,'Removed local import');
 }elseif($op==='publish'){
  need(publish(auditItem($id)),'Publication deferred. See queue and history.');
 }elseif(in_array($op,['pause','resume','remove'],true)){
  $i=auditItem($id);need(!$i['destination'] && in_array($i['status'],['queued','paused','failed','review']));
  if($op==='resume')need(in_array($i['status'],['paused','failed']));
  q('UPDATE video_import_items SET status=?,retry_at=NULL WHERE id=?',[['pause'=>'paused','resume'=>'queued','remove'=>'rejected'][$op],$id]);logit($op,'Updated',$i);return;
 }else throw new Issue('Unknown action');
 logit($op,'Saved',['source'=>$sid?:null,'original'=>$id?:null]);
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['vi_token'],(string)($_POST['token']??''))){http_response_code(403);exit;}
 try{locked(fn()=>saveAction($_POST));$_SESSION['vi_msg']='Saved.';}
 catch(\Throwable $e){$_SESSION['vi_msg']=problem($e);logit('admin error',problem($e));}
 header('Location: importer.php?page='.$page.'&source='.(int)($_POST['source']??0),true,303);exit;
}
$smarty->assign('active_menu','importer');
$smarty->assign('sub_menu','importer');
$smarty->display('header.tpl');$smarty->display('leftmenu/menu.tpl');
require '../include/importer/Panel.php';
$smarty->display('footer.tpl');
