<?php
namespace AvsImport;
defined('_VALID') or exit;
use PDO, RuntimeException, Throwable, DateTimeImmutable, DateTimeZone;
class Issue extends RuntimeException {}
class Removed extends Issue {}
function need($ok,$message='Invalid selection'){if(!$ok)throw new Issue($message);}
function json($x){return json_encode($x,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);}
function unpacked($s){return json_decode($s,true,64,JSON_THROW_ON_ERROR);}
function ids($a){return array_values(array_unique(array_filter(array_map('intval',(array)$a),fn($i)=>$i>0)));}
function db(){
 global $config;
 static $d;
 if(!$d){
  $d=new PDO('mysql:host='.$config['db_host'].';dbname='.$config['db_name'].';charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $d->exec("SET time_zone='+00:00'");
 }
 return $d;
}
function q($sql,$a=[],$d=null){$s=($d??db())->prepare($sql);$s->execute(array_values($a));return $s;}
function rows($sql,$a=[]){return q($sql,$a)->fetchAll();}
function one($sql,$a=[]){return q($sql,$a)->fetch()?:[];}
function val($sql,$a=[]){return q($sql,$a)->fetchColumn();}
function tx($fn){$d=db();$d->beginTransaction();try{$r=$fn();$d->commit();return $r;}catch(Throwable $e){$d->rollBack();throw $e;}}
function locked($fn){
 $k='avs-import-'.val('SELECT DATABASE()');
 need(val("SELECT GET_LOCK(?,2)",[$k])==1,'Worker busy. Try again shortly.');
 try{return $fn();}finally{val("SELECT RELEASE_LOCK(?)",[$k]);}
}
function settings(){return one('SELECT * FROM video_import_settings WHERE id=1');}
function logit($act,$msg,$i=[]){
 q('INSERT INTO video_import_logs(source,original,destination,schedule,actor,action,result) VALUES(?,?,?,?,?,?,?)',[$i['source']??null,$i['original']??null,$i['destination']??null,$i['schedule']??null,$GLOBALS['vi_actor']??0,$act,mb_substr($msg,0,245)]);
}
function problem($e){return $e instanceof Issue?$e->getMessage():'Operation failed ('.get_class($e).' '.intval($e->getCode()).')';}
function source($id){$s=one('SELECT * FROM video_import_sources WHERE id=?',[$id]);need($s,'Unknown source');return $s;}
function registry(){
 if(defined('VI_FIXTURE') && PHP_SAPI==='cli')return VI_FIXTURE;
 $f=dirname(__DIR__,3).'/importer/connections.json';
 return is_file($f)?unpacked(file_get_contents($f)):[];
}
function registryEntry($key){
 $r=registry()[$key]??null;
 need($r && preg_match('/^[a-zA-Z0-9_]+$/D',$r['database']) && preg_match('/^[a-zA-Z0-9_]*$/D',$r['prefix']??'') && preg_match('/^[a-f0-9-]{36}$/Di',$r['uuid']),'Invalid private connection profile');
 need($r['database']!==val('SELECT DATABASE()') && strtolower($r['uuid'])!==strtolower(settings()['uuid']),'Circular source');
 return $r;
}
function mediaConfig($r){
 $site=rtrim($r['site'],'/');
 $c=['site'=>$site,'video'=>rtrim($r['video']??$site.'/media/videos','/'),'thumb'=>rtrim($r['thumb']??$site.'/media/videos/tmb','/'),'folders'=>max(1,(int)($r['folders']??32000))];
 foreach(['site','video','thumb'] as $k)need(preg_match('~^https://[a-z0-9.-]+(?:/[a-zA-Z0-9_./-]*)?$~D',$c[$k]),'HTTPS media domain required');
 return $c;
}
function urlFor($c,$id,$label=null){
 $id=(int)$id;
 if($label===null){$n=intdiv($id-1,$c['folders']);return $c['thumb'].($n?:'').'/'.$id;}
 need(preg_match('/^[a-z0-9_-]+$/iD',$label),'Invalid media label');
 return $c['video'].'/h264/'.$id.'_'.$label.'.mp4';
}
function renditions($v){
 $out=[];
 foreach(explode(',',(string)$v['formats']) as $f){
  need(preg_match('/^([0-9]+)\.([a-z0-9_-]+)\.mp4$/iD',$f,$m),'Unsupported MP4 metadata');
  $out[$m[2]]=(int)$m[1];
 }
 return $out;
}
function probe($url,$video=true){
 if(defined('VI_FIXTURE') && PHP_SAPI==='cli' && str_starts_with($url,'https://fixture.invalid/'))return;
 $p=proc_open(['/usr/bin/curl','-q','--proto','=https','--noproxy','*','--silent','--max-time','7','--connect-timeout','3','--max-filesize','16384','-r','0-1023','-o','/dev/null','-w','%{http_code} %{content_type} %{size_download}',$url],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
 $s=stream_get_contents($pipes[1]);fclose($pipes[1]);
 need(proc_close($p)===0 && preg_match($video?'~^206 (video/|application/octet-stream)~':'~^20[06] image/~',$s) && !str_ends_with($s,' 0'),'Remote file unavailable or range unsupported');
}
function verifyFiles($s,$v){
 $c=unpacked($s['config']);
 probe(urlFor($c,$v['VID']).'/'.(int)$v['thumb'].'.jpg',false);
 probe(urlFor($c,$v['VID']).'/default.jpg',false);
 foreach(renditions($v) as $label=>$h)probe(urlFor($c,$v['VID'],$label));
}
function mapping($s,$v,$override=[]){
 static $cache=[];
 $id=$s['id'];$key=$id.':'.($GLOBALS['vi_revision']??0);
 if(!isset($cache[$key]))$cache[$key]=array_column(rows('SELECT * FROM video_import_category_maps WHERE source=?',[$id]),null,'category');
 $out=[];$review=false;
 foreach(ids(preg_split('/\D+/',(string)$v['channel']))?:[0] as $cat){
  $m=$cache[$key][$cat]??null;$act=$m['action']??$s['policy'];
  if($act==='skip')return [[], 'excluded'];
  if($act==='map')$out=array_merge($out,unpacked($m['targets']));
  if($act==='fallback')$out[]=$s['fallback'];
  if($act==='review')$review=true;
 }
 if($override){$out=$override;$review=false;}
 $out=ids($out);return [$out,$out&&!$review?'ready':'review'];
}
function checkCats($cats){
 need($cats && count($cats)==val('SELECT COUNT(*) FROM channel WHERE registered_users_only=0 AND CHID IN ('.implode(',',ids($cats)).')'),'Choose valid public destination categories');
}
function filters($p){
 $keys=['cat','dest','q','tag','duration','maximum','resolution','since','until','views','rating','uploader','state','mapped','media','fresh','unrejected'];
 return array_intersect_key(array_filter($p,'is_string'),array_flip($keys))+['state'=>''];
}
