<?php
namespace AvsImport;
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('_VALID',true);
require dirname(__DIR__).'/include/config.paths.php';
require dirname(__DIR__).'/include/config.db.php';
require dirname(__DIR__).'/include/importer/bootstrap.php';
date_default_timezone_set('UTC');
try{
 $task=$argv[1]??'all';
 if($task==='revoke'){
  locked(function()use($argv){
   $i=one("SELECT * FROM video_import_items WHERE origin_uuid=? AND original=?",[$argv[2]??'',(int)($argv[3]??0)]);
   need($i,'No matching import');
   if($i['destination'])retire($i['id'],false,'Takedown');
   else q("UPDATE video_import_items SET status='rejected',error='Takedown' WHERE id=?",[$i['id']]);
   logit('takedown','Blocked',$i);
  });exit;
 }
 if($task==='status'){echo json(rows('SELECT status,COUNT(*) AS n FROM video_import_items GROUP BY status')).PHP_EOL;exit;}
 need(in_array($task,['all','worker','validator','publisher']),'Unknown task');
 if($task==='all'||$task==='publisher')locked(fn()=>tick());
 if($task==='all'||$task==='worker')locked(fn()=>bulk());
 if($task==='all'||$task==='validator'){
  foreach(rows("SELECT * FROM video_import_sources WHERE checked IS NULL OR checked<NOW()-INTERVAL 1 HOUR LIMIT 3") as $s){
   try{refresh($s);}catch(\Throwable $e){q('UPDATE video_import_sources SET checked=NOW(),health=? WHERE id=?',[problem($e),$s['id']]);}
  }
  locked(fn()=>validatePublished());
 }
}catch(\Throwable $e){fwrite(STDERR,problem($e).PHP_EOL);exit(1);}
