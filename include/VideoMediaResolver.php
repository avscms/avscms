<?php
defined('_VALID') or exit;
require_once __DIR__.'/importer/bootstrap.php';
final class VideoMediaResolver {
 private static array $cache=[];
 private static bool $primed=false;
 public static function prime(array $ids):void{
  $ids=array_diff(AvsImport\ids($ids),array_keys(self::$cache));
  foreach(array_chunk($ids,500) as $group){
   $list=implode(',',$group);
   foreach($group as $id)self::$cache[$id]=null;
   foreach(AvsImport\rows("SELECT i.id,i.status,i.original,i.destination,s.config FROM video_import_items i JOIN video_import_sources s ON s.id=i.source WHERE i.destination IN ($list)") as $row){
    $row['config']=AvsImport\unpacked($row['config']);self::$cache[$row['destination']]=$row;
   }
  }
 }
 public static function resolve($id){
  $id=(int)$id;
  if(!self::$primed){
   self::$primed=true;$list=[$id];
   if(isset($GLOBALS['smarty']) && method_exists($GLOBALS['smarty'],'getTemplateVars')){
    foreach($GLOBALS['smarty']->getTemplateVars() as $a)if(is_array($a)){
     foreach($a as $row)if(is_array($row)&&isset($row['VID']))$list[]=(int)$row['VID'];
    }
   }
   self::prime($list);
  }
  if(!array_key_exists($id,self::$cache))self::prime(range(max(1,$id-48),$id+48));
  return self::$cache[$id]??null;
 }
 public static function thumbs($id){
  $r=self::resolve($id);
  if(!$r)return null;
  return $r['status']==='published'?AvsImport\urlFor($r['config'],$r['original']):'/unavailable';
 }
 public static function video($id,$label,$native=null){
  $r=self::resolve($id);
  if(!$r)return $native;
  if($r['status']!=='published'){http_response_code(404);exit;}
  return AvsImport\urlFor($r['config'],$r['original'],$label);
 }
 public static function remove($vid){
  $i=AvsImport\one('SELECT id,status FROM video_import_items WHERE destination=?',[(int)$vid]);
  if(!$i)return false;
  if($i['status']!=='deleted')AvsImport\locked(fn()=>AvsImport\retire($i['id'],true,'Local video deletion'));
  return true;
 }
 public static function download($vid,$label){
  $r=self::resolve($vid);if(!$r)return;
  $v=AvsImport\one("SELECT formats FROM video WHERE VID=? AND active='1' AND type='public' AND import_item_id=?",[(int)$vid,$r['id']]);
  if($v && $r['status']==='published'){
   $f=AvsImport\renditions($v);
   foreach($f as $l=>$height)if(($label==='hd'&&$height>=720)||($label==='mobile'&&$height<=480)||$label===(string)$l){
    AvsImport\q('UPDATE video SET download_num=download_num+1 WHERE VID=?',[(int)$vid]);
    header('Location: '.self::video($vid,$l),true,302);exit;
   }
  }
  http_response_code(404);exit;
 }
}
