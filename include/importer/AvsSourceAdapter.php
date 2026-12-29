<?php
namespace AvsImport;
defined('_VALID') or exit;
use PDO;
final class AvsSourceAdapter{
 private $d,$p,$where,$s;
 public function __construct($s){
  $this->s=$s;$r=registryEntry($s['connection_key']);
  need($r['uuid']===$s['uuid'],'Source identity changed');
  $this->p=$p=$r['prefix']??'';
  $this->d=new PDO('mysql:host=localhost;dbname='.$r['database'].';charset=utf8mb4',$r['user'],$r['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>4]);
  $this->d->exec('SET SESSION TRANSACTION READ ONLY');
  foreach($this->get('SHOW GRANTS') as $g){
   $grant=current($g);
   need(preg_match('/^GRANT (USAGE|SELECT) ON /i',$grant) && !str_contains($grant,'GRANT OPTION') && (!str_contains($grant,'SELECT') || in_array(explode(' TO ',substr($grant,16))[0],array_map(fn($t)=>chr(96).$r['database'].chr(96).'.'.chr(96).$p.$t.chr(96),['video','signup','channel','video_import_categories','video_import_items']),true)),'Dedicated table-level SELECT grants required');
  }
  $cols=array_column($this->get("SHOW COLUMNS FROM {$p}video"),'Field');
  $this->where="v.active='1' AND v.type='public' AND COALESCE(v.embed_code,'')='' AND COALESCE(v.server,'')='' AND v.addtime<=UNIX_TIMESTAMP() AND v.formats<>'' AND c.registered_users_only=0";
  if(in_array('import_item_id',$cols))$this->where.=' AND v.import_item_id IS NULL';
  $rights=ids($r['authorized_ids']??[]);
  $this->where.=' AND v.VID IN ('.implode(',',$rights?:[0]).')';
  if(!empty($r['expires']) && strtotime($r['expires'])<=time())$this->where.=' AND 0';
 }
 private function get($sql,$args=[]){return q($sql,$args,$this->d)->fetchAll();}
 private function from(){
  $p=$this->p;
  return " FROM {$p}video v JOIN {$p}channel c ON v.channel=c.CHID JOIN {$p}signup u ON v.UID=u.UID WHERE ".$this->where;
 }
 public function categories(){return $this->get("SELECT CHID,name FROM {$this->p}channel WHERE registered_users_only=0 ORDER BY name");}
 public function count(){return $this->get('SELECT COUNT(*) AS n'.$this->from())[0]['n'];}
 public function fetch($after=0,$f=[],$limit=60){
  $sql="SELECT v.VID,v.title,v.description,v.keyword,v.channel,v.formats,v.lformats,v.duration,v.thumb,v.thumbs,v.vthumbs,v.hd,v.width_sd,v.height_sd,v.aspect_sd,v.width_hd,v.height_hd,v.aspect_hd,v.addtime,v.viewnumber,v.rate,v.vkey,u.username".$this->from().' AND v.VID>?';
  $a=[$after];
  foreach(['id'=>'v.VID=?','cat'=>'c.CHID=?','duration'=>'v.duration>=?','maximum'=>'v.duration<=?','views'=>'v.viewnumber>=?','rating'=>'v.rate>=?','uploader'=>'u.username=?','q'=>"LOCATE(?,CONCAT_WS(' ',v.title,v.keyword))>0",'tag'=>"FIND_IN_SET(?,REPLACE(v.keyword,', ',','))>0",'resolution'=>"LOCATE(?,v.formats)>0",'since'=>'v.addtime>=UNIX_TIMESTAMP(?)','until'=>'v.addtime<UNIX_TIMESTAMP(?)+86400','ceiling'=>'v.VID<=?'] as $k=>$test){
   if(isset($f[$k]) && $f[$k]!==''){$sql.=' AND '.$test;$a[]=$f[$k];}
  }
  return $this->get($sql.' ORDER BY v.VID LIMIT '.(int)$limit,$a);
 }
 public function video($id){
  $v=$this->fetch(0,['id'=>$id],1)[0]??null;
  if(!$v)throw new Removed('No longer authorized or available');
  return $v;
 }
 public function ceiling(){return (int)$this->get('SELECT MAX(v.VID) AS n'.$this->from())[0]['n'];}
 public function batch($cursor,$f,$limit=60){
  $list=$this->fetch($cursor,$f,$limit);$out=[];
  if(!$list)return [[],0];
  $ids=implode(',',ids(array_column($list,'VID')));
  $prev=array_column(rows("SELECT original,status FROM video_import_items WHERE source=? AND original IN ($ids)",[$this->s['id']]),'status','original');
  foreach($list as $v){
   $state=$prev[$v['VID']]??'available';
   if(($f['state']??'') && $f['state']!==$state)continue;
   if(!empty($f['fresh']) && in_array($state,['published','suppressed','deleted']))continue;
   if(!empty($f['unrejected']) && $state==='rejected')continue;
   if(empty($f['state']) && in_array($state,['rejected','ignored']))continue;
   [$cats,$how]=mapping($this->s,$v);
   if(!empty($f['mapped']) && $how!=='ready')continue;
   if(!empty($f['dest']) && !in_array($f['dest'],$cats))continue;
   if(!empty($f['media'])){
    try{verifyFiles($this->s,$v);}catch(Issue){continue;}
   }
   $out[]=[$v,$cats,$how,$state];
  }
  return [$out,count($list)==$limit?(int)end($list)['VID']:0];
 }
}
function refresh($s){
 $a=new AvsSourceAdapter($s);$cats=$a->categories();$n=$a->count();$a->fetch(0,[],1);
 $c=mediaConfig(registryEntry($s['connection_key']));
 q("UPDATE video_import_sources SET config=?,categories=?,available=?,health='Connected',checked=NOW() WHERE id=?",[json($c),json($cats),$n,$s['id']]);
 return $a;
}
