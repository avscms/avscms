<?php
namespace AvsImport;
defined('_ADMIN') or exit;
if(!function_exists(__NAMESPACE__.'\\e')){
function e($x){return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function hidden($k,$v){echo '<input type=hidden name="'.e($k).'" value="'.e($v).'">';}
function field($k,$label,$v='',$type='text'){
 echo '<label>'.e($label).'<input type="'.e($type).'" name="'.e($k).'" value="'.e($v).'"></label>';
}
function box($k,$label,$yes=false,$value=1){echo '<label class="vi-check"><input type=checkbox name="'.e($k).'" value="'.e($value).'" '.($yes?'checked':'').'> '.e($label).'</label>';}
function sel($k,$label,$opts,$v='',$multi=false){
 echo '<label>'.e($label).'<select name="'.e($k).($multi?'[]" multiple size="4"':'"').'>';
 foreach($opts as $key=>$name)echo '<option value="'.e($key).'" '.(in_array((string)$key,array_map('strval',(array)$v),true)?'selected':'').'>'.e($name).'</option>';
 echo '</select></label>';
}
function btn($op,$label){echo '<button name="op" value="'.e($op).'">'.e($label).'</button>';}
function form($sid=0,$id=0){
 echo '<form method=post>';hidden('token',$_SESSION['vi_token']);if(($GLOBALS['page']??'')!=='schedules')hidden('source',$sid);hidden('id',$id);
}
function endform(){echo '</form>';}
function linkTo($label,$p,$args=[]){echo '<a href="?'.e(http_build_query(['page'=>$p]+$args)).'">'.e($label).'</a> ';}
function grid($rs){
 if(!$rs){echo '<p>No records yet.</p>';return;}
 echo '<div class="vi-scroll"><table><thead><tr>';
 foreach(array_keys(reset($rs)) as $k)echo '<th>'.e($k).'</th>';
 echo '</tr></thead><tbody>';
 foreach($rs as $r){echo '<tr>';foreach($r as $v)echo '<td>'.e($v).'</td>';echo '</tr>';}
 echo '</tbody></table></div>';
}
function normalize($s){return preg_replace('/[^\pL\pN]/u','',mb_strtolower($s));}
function editItem($s,$v,$o,$c,$priority,$schedule){
 global $dest,$scheduleList;
 form($s['id'],$v['VID']);
 field('title','Title (120 characters)',$o['title']??$v['title']);
 field('keyword','Tags',$o['keyword']??$v['keyword']);
 echo '<label>Description<textarea name="description">'.e($o['description']??$v['description']).'</textarea></label>';
 sel('cats','Categories · Ctrl / Cmd to select multiple',$dest,$c,true);
 field('priority','Priority',$priority,'number');sel('schedule','Schedule',$scheduleList,$schedule);
 btn('approve','Save & approve');btn('now','Import now');btn('reject','Reject');btn('ignore','Ignore');endform();
}
}
?>
<style>
#vi{color:#25354a;font-size:14px;line-height:1.55;padding-bottom:80px}
#vi nav,#vi form,#vi .vi-row{display:flex;align-items:end;flex-wrap:wrap;gap:10px;margin:12px 0}
#vi a,#vi button{display:inline-block;padding:8px 12px;border-radius:5px;border:1px solid #ced9de;background:white;color:#155865;font:inherit;cursor:pointer}
#vi button,#vi nav .on a{background:#086859;color:white;border-color:#086859}
#vi section,#vi article{padding:16px;margin:12px 0;border:1px solid #dde4e8;border-radius:8px;background:white;overflow-wrap:anywhere}
#vi label{display:grid;gap:4px;color:#384c62;font-size:13px;flex:1 1 162px;min-width:0;margin:0}
#vi input:not([type=checkbox]),#vi select,#vi textarea{box-sizing:border-box;width:100%;min-height:38px;padding:6px;border:1px solid #c4d0d7;border-radius:4px;background:white;color:#17293c;margin:0}
#vi select[multiple]{height:105px}#vi .vi-check{display:block;flex:0 1 auto}#vi input[type=checkbox]{position:static;opacity:1;margin:3px}
#vi .vi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(255px,1fr));gap:12px}
#vi img,#vi video{width:100%;max-height:250px;object-fit:contain;background:#192436}
#vi .vi-scroll{overflow:auto}#vi table{width:100%;background:white}#vi td,#vi th{padding:9px;border-bottom:1px solid #e8ecef;text-align:left}
#vi strong{font-size:22px;display:block;color:#096855}#vi aside{background:#fff1ce;padding:12px}#vi summary{cursor:pointer;color:#076b61}
</style>
<div class="page-content"><div class="content" id="vi"><h2>Video Importer</h2><nav>
<?php
foreach($pages as $k=>$name){echo '<span class="'.($k===$page?'on':'').'">';linkTo($name,$k);echo '</span>';}
echo '</nav>';
if(isset($_SESSION['vi_msg'])){echo '<aside>'.e($_SESSION['vi_msg']).'</aside>';unset($_SESSION['vi_msg']);}
try{
$sources=array_column(rows('SELECT * FROM video_import_sources ORDER BY name'),null,'id');
$names=array_column($sources,'name','id');
$sid=(int)($_GET['source']??0)?:array_key_first($sources);
$s=$sources[$sid]??[];
$dest=array_column(rows('SELECT CHID,name FROM channel WHERE registered_users_only=0 ORDER BY name'),'name','CHID');
$schedules=rows('SELECT * FROM video_import_schedules ORDER BY id');
$scheduleList=[0=>'Any eligible schedule']+array_column($schedules,'name','id');
$cfg=settings();$off=max(0,(int)($_GET['offset']??0));
if(!$dest)echo '<aside>No public destination categories. Create one in Channels before approval.</aside>';
if($cfg['paused'])echo '<aside>Scheduled publishing and bulk jobs paused.</aside>';
if($page==='dashboard'){
 $metrics=one("SELECT SUM(status='queued') AS Queued,SUM(published>=UTC_DATE()) AS Today,SUM(published>=DATE_FORMAT(UTC_DATE(),'%Y-%m-01')) AS Month,SUM(status='failed') AS Failed,SUM(status='suppressed' OR (status='published' AND error IS NOT NULL)) AS Unavailable FROM video_import_items");
 $metrics=['Connected'=>count(array_filter($sources,fn($a)=>$a['health']==='Connected')),'Available'=>array_sum(array_column($sources,'available'))]+$metrics;
 $n=0;foreach($schedules as $r)if($r['enabled']){
  $span=(strtotime($r['closes'])-strtotime($r['opens'])+86400)%86400?:86400;
  $n+=min($r['cap'],$r['qty']*ceil($span/60/$r['minutes']))*count(explode(',',$r['days']))/7;
 }
 $metrics['Next run UTC']=val('SELECT MIN(next_run) FROM video_import_schedules WHERE enabled=1')?:'Off';
 $metrics['Queue days (estimate)']=$n?round($metrics['Queued']/$n,1):'—';
 echo '<div class="vi-grid">';foreach($metrics as $key=>$x)echo '<article>'.e($key).'<strong>'.e($x??0).'</strong></article>';echo '</div>';
 if($metrics['Queued']<=$cfg['low_queue'])echo '<aside>Queue low. Review the next batch before scheduled publishing.</aside>';
 echo '<h3>Sources</h3>';grid(rows('SELECT name,enabled,health,available,checked FROM video_import_sources'));
 echo '<h3>Recent activity · UTC</h3>';grid(rows('SELECT created,action,result FROM video_import_logs ORDER BY id DESC LIMIT 12'));
}elseif($page==='sources'){
 $keys=array_keys(registry());$users=array_column(rows("SELECT UID,username FROM signup WHERE account_status='Active' ORDER BY username LIMIT 2000"),'username','UID');
 if(!$keys)echo '<aside>No named connections yet. Configure the private registry described in Settings.</aside>';
 if(!$users)echo '<aside>No active destination uploader. Sources may be tested while disabled.</aside>';
 foreach([...array_values($sources),[]] as $r){
  $id=$r['id']??0;echo '<section><h3>'.e($r['name']??'Register source').'</h3>';
  if($id){$c=unpacked($r['config']);echo e(implode(' · ',[$r['health'],$r['checked'],$c['site'],$c['video'],$c['thumb']]));
   grid(rows("SELECT status,COUNT(*) AS items FROM video_import_items WHERE source=? GROUP BY status",[$id]));}
  form($id);field('name','Display name',$r['name']??'');
  sel('key','Private connection',$id?[$r['connection_key']=>$r['connection_key']]:array_combine($keys,$keys));
  sel('uploader','Uploader',[0=>'Select uploader']+$users,$r['uploader']??0);
  sel('policy','Unmapped',['review'=>'Require review','ignore'=>'Ignore','fallback'=>'Fallback','skip'=>'Exclude'],$r['policy']??'review');
  sel('fallback','Fallback',[0=>'None']+$dest,$r['fallback']??0);box('enabled','Enabled',$r['enabled']??false);
  btn('source','Save & check');if($id){btn('test','Test & refresh');linkTo('Preview','browse',['source'=>$id]);}endform();echo '</section>';
 }
}elseif(in_array($page,['browse','mapping'])){
 need($s,'Register a source to begin.');
 $cats=array_column(unpacked($s['categories']),'name','CHID');
 echo '<section><form method=get>';hidden('page',$page);sel('source','Source',$names,$sid);echo '<button>Switch source</button></form></section>';
 if($page==='mapping'){
  $maps=array_column(rows('SELECT * FROM video_import_category_maps WHERE source=?',[$sid]),null,'category');
  foreach([0=>'Uncategorized']+$cats as $id=>$name){
   $m=$maps[$id]??null;$suggest=array_keys(array_filter($dest,fn($d)=>normalize($name)===normalize($d)));
   echo '<section><b>'.e($name).'</b> '.(!$m&&$suggest?' · Suggested match, save to accept':'');
   form($sid,$id);sel('action','Rule',['default'=>'Source default','map'=>'Map','ignore'=>'Ignore','skip'=>'Exclude video','review'=>'Require review'],$m['action']??($suggest?'map':'default'));
   sel('cats','Destination categories',$dest,$m?unpacked($m['targets']):$suggest,true);btn('map','Save rule');endform();echo '</section>';
  }
 }else{
  $f=filters($_GET);echo '<section><form method=get>';hidden('page','browse');hidden('source',$sid);
  sel('cat','Source category',[''=>'Any']+$cats,$f['cat']??'');sel('dest','Destination',[''=>'Any']+$dest,$f['dest']??'');
  foreach(['q'=>'Title or keywords','tag'=>'Tag','duration'=>'Min seconds','maximum'=>'Max seconds','resolution'=>'Resolution (720p)','since'=>'Uploaded from','until'=>'Through','views'=>'Min views','rating'=>'Min rating','uploader'=>'Source username'] as $k=>$label)field($k,$label,$f[$k]??'',in_array($k,['since','until'])?'date':'text');
  $states=['available','queued','paused','review','failed','published','rejected','ignored','suppressed','deleted'];
  sel('state','Status',[''=>'Hide rejected / ignored']+array_combine($states,$states),$f['state']);
  foreach(['mapped'=>'Valid mapping','media'=>'Verify media','fresh'=>'Never imported','unrejected'=>'Never rejected'] as $k=>$label)box($k,$label,!empty($f[$k]));
  echo '<button>Filter</button></form></section>';
  $adapter=new AvsSourceAdapter($s);[$list,$cursor]=$adapter->batch(max(0,(int)($_GET['after']??0)),$f,empty($f['media'])?24:4);
  $c=unpacked($s['config']);
  echo '<form id=viBulk method=post>';hidden('token',$_SESSION['vi_token']);hidden('source',$sid);foreach($f as $k=>$x)hidden($k,$x);
  echo '<input type=hidden name="bulkMarker" value="1">';box('all','Select all matching unreviewed');
  sel('action','Bulk action',['approve'=>'Pre-approve','now'=>'Import now','reject'=>'Reject','ignore'=>'Ignore']);sel('schedule','Schedule',$scheduleList);
  field('priority','Priority',0,'number');btn('bulk','Run background batch');endform();
  echo '<div class="vi-grid">';
  foreach($list as [$v,$targets,$how,$state]){
   $id=$v['VID'];$thumb=urlFor($c,$id).'/'.(int)$v['thumb'].'.jpg';
   echo '<article><input type=checkbox form=viBulk name="selected[]" value="'.(int)$id.'"> #'.(int)$id.' · '.e($state).' · '.e($s['name']).'<img loading=lazy referrerpolicy=no-referrer src="'.e($thumb).'"><h4>'.e($v['title']).'</h4>';
   echo e(round($v['duration']).'s · '.$v['lformats'].' · '.gmdate('Y-m-d',$v['addtime'])).'<p>'.e(($cats[$v['channel']]??'Uncategorized').' → '.implode(', ',array_intersect_key($dest,array_flip($targets))).' · '.$how).'</p>';
   try{$label=array_key_first(renditions($v));echo '<details><summary>Preview</summary><video controls preload=none src="'.e(urlFor($c,$id,$label)).'"></video></details>';}catch(Issue){echo 'Unsupported media';}
   if(!in_array($state,['published','deleted','suppressed'])){echo '<details><summary>Edit and approve</summary>';editItem($s,$v,[],$targets,0,0);echo '</details>';}
   echo '</article>';
  }
  echo '</div>';if(!$list)echo '<p>No matches in this batch.</p>';
  if($cursor)linkTo('Next batch','browse',['source'=>$sid,'after'=>$cursor]+$f);
 }
}elseif($page==='queue'){
 form();btn('shuffle','Shuffle random order');endform();
 $eta=[];
 foreach(rows("SELECT * FROM video_import_items WHERE status IN ('queued','paused','review','failed','published','suppressed') ORDER BY FIELD(status,'review','failed','queued','paused','published','suppressed'),approved LIMIT 30 OFFSET $off") as $i){
  $v=unpacked($i['snapshot']);$o=unpacked($i['overrides']);$s=source($i['source']);
  echo '<section><h4>'.e($o['title']??$v['title']).'</h4>'.e($s['name'].' #'.$i['original'].' · '.$i['status'].' · Priority '.$i['priority'].' '.$i['error']);
  if(!$i['destination']){
   foreach($schedules as $r)if($r['enabled']&&(!$i['schedule']||$i['schedule']==$r['id'])&&(!$r['source']||$i['source']==$r['source'])&&(!unpacked($r['filters'])||array_intersect(unpacked($i['categories']),unpacked($r['filters'])))){
    echo '<p>Next eligible run (UTC) '.e($r['next_run']).' · '.e($r['name']).'</p>';break;
   }
   form($i['source'],$i['id']);if($i['status']==='queued'){btn('publish','Publish now');btn('pause','Pause');btn('first','Move to first approved');btn('last','Move to last approved');}
   if(in_array($i['status'],['paused','failed']))btn('resume','Resume');
   btn('remove','Remove');endform();echo '<details><summary>Edit priority, metadata and schedule</summary>';
   editItem($s,$v,$o,unpacked($i['categories']),$i['priority'],$i['schedule']);echo '</details>';
  }else{form($i['source'],$i['id']);if($i['status']==='published')btn('suppress','Unpublish');else btn('delete','Delete local record');endform();}
  echo '</section>';
 }
 if($off)linkTo('Previous',$page,['offset'=>max(0,$off-30)]);linkTo('Next',$page,['offset'=>$off+30]);
}elseif($page==='schedules'){
 foreach([...$schedules,[]] as $r){
  echo '<section><h4>'.e($r['name']??'New schedule').'</h4>Next UTC '.e($r['next_run']??'—');
  form(0,$r['id']??0);field('name','Name',$r['name']??'');sel('source','Source',[0=>'Any']+$names,$r['source']??0);
  sel('cats','Categories (empty = all)',$dest,unpacked($r['filters']??'[]'),true);
  sel('method','Selection',['oldest'=>'First approved','newest'=>'Last approved','random'=>'Random','priority'=>'Highest priority','sources'=>'Rotate sources','categories'=>'Rotate primary categories','views'=>'Most views'],$r['method']??'oldest');
  foreach(['minutes'=>['Interval · minutes',120],'qty'=>['Batch size',1],'cap'=>['Daily limit',12],'jitter'=>['Jitter ± minutes',0]] as $k=>[$label,$default])field($k,$label,$r[$k]??$default,'number');
  field('zone','Timezone',$r['zone']??'America/New_York');field('opens','Start',substr($r['opens']??'08:00',0,5),'time');field('closes','End',substr($r['closes']??'23:00',0,5),'time');
  foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $n=>$day)box('days[]',$day,!$r||in_array($n+1,explode(',',$r['days'])),$n+1);
  box('enabled','Enabled',$r['enabled']??false);btn('schedule','Save schedule');endform();echo '</section>';
 }
}elseif($page==='history'){
 grid(rows('SELECT id,created,source,action,total,status FROM video_import_jobs ORDER BY id DESC LIMIT 15'));
 grid(rows("SELECT created,actor,source,original,destination,schedule,action,result FROM video_import_logs ORDER BY id DESC LIMIT 50 OFFSET $off"));
 if($off)linkTo('Previous',$page,['offset'=>max(0,$off-50)]);linkTo('Next',$page,['offset'=>$off+50]);
}else{
 echo '<section>Installation ID <code>'.e($cfg['uuid']).'</code><p>Private connection registry in the site home directory under importer/connections.json. Only explicitly authorized source IDs are eligible. Use a dedicated SELECT account.</p>';
 form();box('paused','Pause automated publishing',$cfg['paused']);box('review_changes','Review metadata changes',$cfg['review_changes']);field('low_queue','Low queue warning',$cfg['low_queue'],'number');btn('settings','Save settings');endform();echo '</section>';
}
}catch(\Throwable $e){echo '<aside>'.e(problem($e)).'</aside>';}
echo '</div></div>';
