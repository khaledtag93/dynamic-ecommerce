<?php
declare(strict_types=1);
// Disposable runtime only. Raw log arguments never leave this process or the MySQL volume.
function auditDiff(array $a,array $b):array {
 $d=[];foreach(array_unique(array_merge(array_keys($a),array_keys($b))) as $k){
  $x=$a[$k]??[0,0,0];$y=$b[$k]??[0,0,0];$v=[$y[0]-$x[0],$y[1]-$x[1],$y[2]-$x[2]];
  ck(min($v)>=0,'AUDIT_COUNTER_REGRESSION');if($v!==[0,0,0])$d[$k]=$v;
 }ksort($d);return $d;
}
function auditEventClass(string $name):?string {
 if($name==='statement/com/Prepare')return 'P';
 if($name==='statement/com/Execute')return 'E';
 if(str_starts_with($name,'statement/sql/')||$name==='statement/com/Query')return 'Q';
 return null;
}
function auditSafeProtocol(string $name):bool {
 return in_array($name,['statement/com/Close stmt','statement/com/Quit','statement/com/Connect','statement/com/Ping','statement/com/Init DB','statement/com/Set option','statement/com/Statistics'],true);
}
// Lex only outside literals, reject comments and multi-statements; no values returned.
function auditLex(string $sql):string {
 ck(strlen($sql)>0&&strlen($sql)<=1048576,'AUDIT_SQL_LENGTH');
 $out='';$n=strlen($sql);$quote=null;
 for($i=0;$i<$n;$i++){
  $ch=$sql[$i];
  if($quote!==null){
   if($ch==='\\'&&$quote!==chr(96)){ck($i+1<$n,'AUDIT_ESCAPE');$i++;continue;}
   if($ch===$quote){if($i+1<$n&&$sql[$i+1]===$quote){$i++;continue;}$quote=null;$out.='?';}
   continue;
  }
  if($ch==="'"||$ch==='"'){$quote=$ch;continue;}
  if($ch===chr(96)){
   $end=strpos($sql,chr(96),$i+1);ck($end!==false,'AUDIT_IDENTIFIER_QUOTE');
   $ident=substr($sql,$i+1,$end-$i-1);ck((bool)preg_match('/^[a-zA-Z0-9_]+$/D',$ident),'AUDIT_IDENTIFIER');
   $out.=$ident;$i=$end;continue;
  }
  ck(!($ch==='#'||substr($sql,$i,2)==='/*'||substr($sql,$i,2)==='--'),'AUDIT_SQL_COMMENT');
  $out.=$ch;
 }
 ck($quote===null,'AUDIT_UNTERMINATED_LITERAL');
 $out=trim($out);if(str_ends_with($out,';'))$out=rtrim(substr($out,0,-1));
 ck(!str_contains($out,';'),'AUDIT_MULTI_STATEMENT');
 return $out;
}
function auditIdentity(string $sql,string $db,array $tables):array {
 $s=auditLex($sql);
 if(preg_match('/^(INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(?:([a-zA-Z0-9_]+)\s*\.\s*)?([a-zA-Z0-9_]+)(?=\s|\(|$)/i',$s,$m)){
  $verb=strtolower(explode(' ',preg_replace('/\s+/',' ',trim($m[1])))[0]);$table=strtolower($m[3]);
  ck(($m[2]===''||$m[2]===$db)&&isset($tables[$table]),'AUDIT_DML_TARGET');
  $tail=ltrim(substr($s,strlen($m[0])));
  if($verb==='update')ck((bool)preg_match('/^SET\s/i',$tail),'AUDIT_UPDATE_SHAPE');
  if($verb==='delete')ck((bool)preg_match('/^(WHERE|ORDER\s+BY|LIMIT)\s/i',$tail),'AUDIT_DELETE_SHAPE');
  if(in_array($verb,['insert','replace'],true))ck((bool)preg_match('/^(?:\([^)]*\)\s*)?(?:VALUES?\s*\(|SET\s)/i',$tail),'AUDIT_INSERT_SHAPE');
  return ['verb'=>$verb,'table'=>$table];
 }
 if(preg_match('/^SELECT\b/i',$s)){ck(!preg_match('/\b(?:INTO|PROCEDURE)\b/i',$s),'AUDIT_SELECT_SIDE_EFFECT');return ['verb'=>'read','table'=>null];}
 if(preg_match('/^(SHOW|DESCRIBE|DESC)\b/i',$s))return ['verb'=>'read','table'=>null];
 if(preg_match('/^(?:BEGIN(?:\s+WORK)?|START\s+TRANSACTION(?:\s+READ\s+(?:ONLY|WRITE))?|COMMIT(?:\s+WORK)?|ROLLBACK(?:\s+WORK)?|SAVEPOINT\s+[a-zA-Z0-9_]+|ROLLBACK\s+TO(?:\s+SAVEPOINT)?\s+[a-zA-Z0-9_]+|RELEASE\s+SAVEPOINT\s+[a-zA-Z0-9_]+)$/i',$s))return ['verb'=>'transaction','table'=>null];
 // Strict complete SET grammar. Lexer replaces string literals with '?'.
 $v='(?:\?|[a-zA-Z0-9_]+|[+-]?[0-9]+)';
 $assignment='(?:(?:SESSION\s+|@@session\.)?(?:sql_mode|time_zone|innodb_lock_wait_timeout|autocommit|character_set_client|character_set_connection|character_set_results|collation_connection)\s*=\s*'.$v.')';
 $names='NAMES\s+'.$v.'(?:\s+COLLATE\s+'.$v.')?';
 $isolation='(?:SESSION\s+)?TRANSACTION\s+(?:ISOLATION\s+LEVEL\s+(?:REPEATABLE\s+READ|READ\s+COMMITTED|READ\s+UNCOMMITTED|SERIALIZABLE)|READ\s+(?:ONLY|WRITE))';
 if(preg_match('/^SET\s+(?:'.$names.'(?:\s*,\s*'.$assignment.')*|'.$assignment.'(?:\s*,\s*'.$assignment.')*|'.$isolation.')$/iD',$s)){
  ck(!preg_match('/\b(?:GLOBAL|PERSIST|general_log|log_output|sql_log_off|performance_schema|FOREIGN_KEY_CHECKS|unique_checks)\b/i',$s),'AUDIT_SET_FORBIDDEN');
  // The only permitted sql_mode value is the pinned strict framework literal or a subset
  // that does not change lexical semantics. Never accept ANSI_QUOTES/NO_BACKSLASH_ESCAPES.
  ck(!preg_match('/\b(?:ANSI_QUOTES|NO_BACKSLASH_ESCAPES|ANSI)\b/i',$sql),'AUDIT_SQL_MODE_LEXICAL');
  return ['verb'=>'session','table'=>null];
 }
 $family='OTHER';foreach(['SET','SELECT','SHOW','INSERT','UPDATE','DELETE','REPLACE','START','BEGIN','COMMIT','ROLLBACK','SAVEPOINT','RELEASE','CALL','WITH','USE','ALTER','CREATE','DROP','TRUNCATE','EXPLAIN','DESCRIBE'] as $f)if(preg_match('/^'.$f.'\b/i',$s)){$family=$f;break;}
 echo 'AUDIT_UNKNOWN_FAMILY='.$family.PHP_EOL;
 throw new RuntimeException('G02_STOP:AUDIT_UNCLASSIFIED_SQL');
}
function auditSchema():string{
 $s=(string)getenv('QA_AUDIT_SCHEMA');
 ck($s==='qa_g02_audit_'.getenv('QA_RUN_ID').'_'.getenv('QA_RUN_ATTEMPT')&&preg_match('/^qa_g02_audit_[0-9]+_1$/D',$s)===1,'AUDIT_SCHEMA_IDENTITY');return $s;
}
function auditHookBody(string $s):string{
 return "INSERT INTO ".$s.".connection_map (connection_id,ps_thread_id,actor) SELECT CONNECTION_ID(),PS_CURRENT_THREAD_ID(),CASE SUBSTRING_INDEX(USER(),'@',1) WHEN 'qa_g02' THEN 'writer' WHEN 'qa_g02_reader' THEN 'reader' WHEN 'qa_g02_observer' THEN 'observer' WHEN 'qa_g02_probe' THEN 'probe' ELSE NULL END";
}
function auditCanon(string $s):string{return rtrim(trim($s),";");}
function auditPrivateHash(string $s):string{return hash_hmac('sha256',$s,(string)getenv('QA_SNAPSHOT_HMAC'));}
function auditCount(array &$out,string $actor,array $r):void{
 $key=$actor.'|'.$r['event'];$out[$key]??=[0,0,0];$out[$key][0]++;$out[$key][1]+=$r['affected'];$out[$key][2]+=$r['errors'];
}
function auditSnapshot(PDO $p):array{
 $s=auditSchema();
 // A single read-only statement captures all sources. Its own log entry is the only
 // in-flight observer tail; prove exact identity and defer it to next completed snapshot.
 $sql="SELECT 'meta' k,JSON_OBJECT('cid',CONNECTION_ID(),'server',SHA2(@@server_uuid,256),'autocommit',@@autocommit,'log',@@GLOBAL.general_log,'output',@@GLOBAL.log_output,'hook',@@GLOBAL.init_connect,'capacity',@@GLOBAL.performance_schema_events_statements_history_long_size,'textcap',@@GLOBAL.performance_schema_max_sql_text_length,'history_count',(SELECT COUNT(*) FROM performance_schema.events_statements_history_long),'consumers',(SELECT COUNT(*) FROM performance_schema.setup_consumers WHERE NAME IN ('events_statements_current','events_statements_history_long') AND ENABLED='YES')) j"
 ." UNION ALL SELECT 'map',JSON_OBJECT('cid',connection_id,'tid',ps_thread_id,'actor',actor) FROM ".$s.".connection_map"
 ." UNION ALL SELECT 'probe',JSON_OBJECT('id',id,'value',value) FROM ".$s.".probe_rows"
 ." UNION ALL SELECT 'log',JSON_OBJECT('cid',l.thread_id,'time',CAST(l.event_time AS CHAR),'command',l.command_type,'text',HEX(l.argument)) FROM mysql.general_log l WHERE l.thread_id IN (SELECT connection_id FROM ".$s.".connection_map) OR l.user_host REGEXP '^qa_g02(_reader|_observer|_probe)?\\\\['"
 ." UNION ALL SELECT 'history',JSON_OBJECT('tid',h.THREAD_ID,'id',h.EVENT_ID,'event',h.EVENT_NAME,'affected',h.ROWS_AFFECTED,'errno',h.MYSQL_ERRNO,'errors',h.ERRORS,'schema',h.CURRENT_SCHEMA,'object_schema',h.OBJECT_SCHEMA,'object_name',h.OBJECT_NAME,'nest_type',h.NESTING_EVENT_TYPE,'nest_id',h.NESTING_EVENT_ID,'text',HEX(h.SQL_TEXT)) FROM performance_schema.events_statements_history_long h JOIN ".$s.".connection_map m ON m.ps_thread_id=h.THREAD_ID"
 ." UNION ALL SELECT 'summary',JSON_OBJECT('user',USER,'event',EVENT_NAME,'count',SUM(COUNT_STAR),'affected',SUM(SUM_ROWS_AFFECTED),'errors',SUM(SUM_ERRORS)) FROM performance_schema.events_statements_summary_by_account_by_event_name WHERE USER IN ('qa_g02','qa_g02_reader','qa_g02_observer','qa_g02_probe') GROUP BY USER,EVENT_NAME HAVING SUM(COUNT_STAR)>0"
 ." UNION ALL SELECT 'live',JSON_OBJECT('cid',PROCESSLIST_ID,'tid',THREAD_ID,'user',PROCESSLIST_USER,'instrumented',INSTRUMENTED,'history',HISTORY) FROM performance_schema.threads WHERE PROCESSLIST_USER IN ('qa_g02','qa_g02_reader','qa_g02_observer','qa_g02_probe')";
 $out=[];$q=$p->query($sql);$n=0;
 while($r=$q->fetch(PDO::FETCH_NUM)){ck(++$n<100000,'AUDIT_SNAPSHOT_CAP');$out[$r[0]][]=json_decode($r[1],true,512,JSON_THROW_ON_ERROR);}
 ck(count($out['meta']??[])===1,'AUDIT_META');$out['query']=$sql;return $out;
}
function auditActor(string $user):string{return match($user){'qa_g02'=>'writer','qa_g02_reader'=>'reader','qa_g02_observer'=>'observer','qa_g02_probe'=>'probe',default=>throw new RuntimeException('G02_STOP:AUDIT_ACTOR')};}
function auditProtocolClass(string $cmd):?string{return match($cmd){'Prepare'=>'P','Execute'=>'E','Query'=>'Q',default=>null};}
function auditEventText(array $r):string{return $r['text']===null?'':(string)hex2bin($r['text']);}
function auditProbeConnections():array{
 $s=auditSchema();$pw=(string)getenv('QA_PROBE_PASSWORD');ck(strlen($pw)>=32,'AUDIT_PROBE_PASSWORD');
 $make=fn()=>new PDO('mysql:host=mysql;port=3306;dbname='.$s.';charset=utf8mb4','qa_g02_probe',$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $a=$make();$b=$make();$ids=[];
 foreach([$a,$b] as $p){$r=$p->query('SELECT CONNECTION_ID() cid, PS_CURRENT_THREAD_ID() tid, LAST_INSERT_ID() li, @@autocommit ac, DATABASE() db')->fetch(PDO::FETCH_ASSOC);ck((int)$r['li']===0&&(int)$r['ac']===1&&$r['db']===$s&&!$p->inTransaction(),'AUDIT_HOOK_SESSION_STATE');$ids[]=[(int)$r['cid'],(int)$r['tid']];$p->beginTransaction();}
 ck($ids[0][0]!==$ids[1][0]&&$ids[0][1]!==$ids[1][1],'AUDIT_PROBE_DISTINCT');
 $sql='UPDATE probe_rows SET value=? WHERE id=?';$q1=$a->prepare($sql);$q2=$b->prepare($sql);
 try{$q1->execute([1,1]);ck($q1->rowCount()===1,'AUDIT_PROBE_AFFECTED');$failed=false;try{$q2->execute([2,2]);}catch(PDOException $e){$failed=(int)($e->errorInfo[1]??0)===3819;}ck($failed,'AUDIT_PROBE_CONSTRAINT');}
 finally{if($a->inTransaction())$a->rollBack();if($b->inTransaction())$b->rollBack();}
 unset($q1,$q2,$p,$a,$b);
 $p=$make();$r=$p->query('SELECT CONNECTION_ID() cid, PS_CURRENT_THREAD_ID() tid')->fetch(PDO::FETCH_ASSOC);$failedId=[(int)$r['cid'],(int)$r['tid']];
 $failed=false;try{$p->prepare('SELECT g02_nonexistent_column FROM probe_rows WHERE id=?');}catch(PDOException $e){$failed=(int)($e->errorInfo[1]??0)===1054;}
 ck($failed,'AUDIT_SYNTHETIC_FAILED_PREPARE');unset($p);
 echo "AUDIT_SYNTHETIC_PROBE_EXECUTION=PASS affected_then_rollback=1 constraint_failure=1 failed_readonly_prepare=1\n";
 return ['success'=>$ids[0],'failure'=>$ids[1],'failed_prepare'=>$failedId];
}
function auditComplete(PDO $p,array $base,array $tables):array {
 $db=(string)getenv('DB_DATABASE');$s=auditSchema();$hook='CALL '.$s.'.register_connection()';$body=auditHookBody($s);
 $x=auditSnapshot($p);$meta=$x['meta'][0];$self=(string)$meta['cid'];
 ck($meta['server']===$base['server']&&(int)$meta['autocommit']===1&&(int)$meta['log']===1&&$meta['output']==='TABLE'&&$meta['hook']===$hook,'AUDIT_EFFECTIVE_SERVER');
 ck((int)$meta['capacity']===100000&&(int)$meta['history_count']<100000&&(int)$meta['consumers']===2,'AUDIT_HISTORY_CAPACITY');
 $map=[];$tids=[];foreach($x['map']??[] as $r){$cid=(string)$r['cid'];$tid=(string)$r['tid'];ck((int)$cid>$base['anchor']&&(int)$cid<=$base['anchor']+512&&(int)$tid>0&&!isset($map[$cid])&&!isset($tids[$tid])&&in_array($r['actor'],['writer','reader','observer','probe'],true),'AUDIT_REGISTRY');$map[$cid]=['tid'=>$tid,'actor'=>$r['actor']];$tids[$tid]=$cid;}
 ck(count($map)>0&&count($map)<=512&&($map[$self]['actor']??null)==='observer','AUDIT_REGISTRY_CAP');
 foreach($x['live']??[] as $r){$id=(string)$r['cid'];ck(isset($map[$id])&&$map[$id]['tid']===(string)$r['tid']&&$map[$id]['actor']===auditActor($r['user'])&&$r['instrumented']==='YES'&&$r['history']==='YES','AUDIT_LIVE_MAPPING');}
 $logs=[];foreach($x['log']??[] as $r){$cid=(string)$r['cid'];ck(isset($map[$cid]),'AUDIT_UNREGISTERED_LOG_CONNECTION');$logs[$cid][]=$r;}
 $hist=[];$actual=[];foreach($x['history']??[] as $r){$cid=$tids[(string)$r['tid']]??null;ck($cid!==null,'AUDIT_UNMAPPED_HISTORY');foreach(['id','affected','errno','errors'] as $k)$r[$k]=(int)$r[$k];$hist[$cid][]=$r;auditCount($actual,$map[$cid]['actor'],$r);}
 $summary=[];foreach($x['summary']??[] as $r)$summary[auditActor($r['user']).'|'.$r['event']]=[(int)$r['count'],(int)$r['affected'],(int)$r['errors']];
 $expected=auditDiff($base['summary'],$summary);ksort($actual);
 if($actual!==$expected){echo 'AUDIT_ACCOUNT_COVERAGE_MISMATCH='.json_encode(['expected'=>$expected,'matched'=>$actual],JSON_THROW_ON_ERROR).PHP_EOL;ck(false,'AUDIT_ACCOUNT_COVERAGE');}
 $mut=[];$seen=[];$probeOut=[];$failedPrepare=0;$total=0;$commands=[];
 $probeIds=$base['probes']??[];$probeFailed=(string)($probeIds['failed_prepare'][0]??'');
 foreach($map as $cid=>$m){
  $l=$logs[$cid]??[];$h=$hist[$cid]??[];ck(count($l)>0,'AUDIT_REGISTRY_LOG_MISSING');
  usort($l,fn($a,$b)=>strcmp($a['time'],$b['time']));usort($h,fn($a,$b)=>$a['id']<=>$b['id']);
  $qlog=[];$calls=0;$bodies=0;$connects=0;$quits=0;$prev=null;$selfTail=0;
  foreach($l as $r){
   $cmd=$r['command'];$commands[$cmd]=($commands[$cmd]??0)+1;$raw=auditEventText($r);$c=auditProtocolClass($cmd);
   if($cmd==='Connect'){ck(++$connects===1&&$calls===0,'AUDIT_CONNECT_ORDER');continue;}
   if($cmd==='Quit'){ck(++$quits===1,'AUDIT_QUIT_DUPLICATE');continue;}
   ck($quits===0,'AUDIT_AFTER_QUIT');
   if($cmd==='Close stmt'||$cmd==='Ping'||$cmd==='Statistics')continue;
   // Reset / Change user / arbitrary schema changes would invalidate the registry.
   if($cmd==='Init DB'){ck($raw===($m['actor']==='probe'?$s:$db),'AUDIT_DB_SWITCH');continue;}
   ck($c!==null,'AUDIT_LOG_PROTOCOL');
   ck($prev!==$r['time'],'AUDIT_LOG_ORDER_TIE');$prev=$r['time'];
   if($c==='Q'&&auditCanon($raw)===$hook){ck(++$calls===1&&$bodies===0&&count($qlog)===0,'AUDIT_HOOK_CALL_ORDER');continue;}
   if($c==='Q'&&auditCanon($raw)===$body){ck($calls===1&&++$bodies===1&&count($qlog)===0,'AUDIT_HOOK_BODY_ORDER');continue;}
   ck($calls===1&&$bodies===1,'AUDIT_HOOK_LOG_MISSING');
   if((string)$cid===$self&&$c==='Q'&&$raw===$x['query']&&$r===$l[array_key_last($l)]){ck(++$selfTail===1,'AUDIT_SELF_TAIL');continue;}
   $qlog[]=['class'=>$c,'raw'=>$raw,'time'=>$r['time']];
  }
  ck($connects===1&&$calls===1&&$bodies===1&&((string)$cid!==$self||$selfTail===1),'AUDIT_HOOK_LOG_COUNT');
  $events=[];$hookCount=0;$callCount=0;
  foreach($h as $r){
   $raw=auditEventText($r);$name=$r['event'];$cl=auditEventClass($name);
   if(auditCanon($raw)===$hook&&$name==='statement/sql/call_procedure'){ck(++$callCount===1&&$r['errno']===0&&$r['errors']===0&&$r['affected']<=1,'AUDIT_HOOK_CALL_OUTCOME');continue;}
   // Exact routine/body only, never discard arbitrary nested events.
   if(($name==='statement/sp/stmt'||$name==='statement/sql/insert')&&$r['object_schema']===$s&&$r['object_name']==='register_connection'&&auditCanon($raw)===$body){
    ck(++$hookCount===1&&$r['affected']===1&&$r['errno']===0&&$r['errors']===0,'AUDIT_HOOK_INSERT_OUTCOME');continue;
   }
   if($cl===null){ck(auditSafeProtocol($name)&&!in_array($name,['statement/com/Reset stmt','statement/com/Reset Connection'],true)&&$r['affected']===0&&$r['errors']===0&&$r['errno']===0,'AUDIT_UNEXPECTED_PROTOCOL_EVENT');continue;}
   ck($r['nest_type']!=='STATEMENT'&&$r['object_schema']===null,'AUDIT_UNEXPECTED_NESTED_EVENT');
   $r['class']=$cl;$events[]=$r;
  }
  ck($hookCount===1,'AUDIT_HOOK_HISTORY_MISSING');
  $j=0;$prepared=[];$rollback=0;
  foreach($events as $r){
   $eventKey=$cid.':'.$r['id'];$cl=$r['class'];$expectedDb=$m['actor']==='probe'?$s:$db;
   if($cl==='P'&&($r['errno']!==0||$r['errors']!==0)){
    // Deliberately scoped one known synthetic, read-only failed PREPARE only.
    ck((string)$cid===$probeFailed&&(string)$m['tid']===(string)($probeIds['failed_prepare'][1]??'')&&$r['errno']===1054&&$r['affected']===0&&$r['errors']===1&&++$failedPrepare===1,'AUDIT_FAILED_PREPARE_MANDATORY_STOP');
    ck($r['schema']===$expectedDb,'AUDIT_FAILED_PREPARE_SCHEMA');
    $seen[$eventKey]=auditPrivateHash('SYNTHETIC_FAILED_PREPARE:'.$r['errno']);continue;
   }
   $row=$qlog[$j++]??null;ck($row!==null&&$row['class']===$cl,'AUDIT_EVENT_ORDER');
   $raw=$row['raw'];ck($r['schema']===$expectedDb||($r['schema']===null&&$cl==='Q'),'AUDIT_EVENT_SCHEMA');
   if($cl==='Q'){ck(strlen($raw)<(int)$meta['textcap']&&auditCanon(auditEventText($r))===auditCanon($raw),'AUDIT_DIRECT_QUERY_IDENTITY');}
   $id=auditIdentity($raw,$expectedDb,$m['actor']==='probe'?['probe_rows'=>true]:$tables);
   $target=$id['table'];$verb=$id['verb'];$ident=$verb.':'.($target??'NONE');
   if($cl==='P'){ck($r['affected']===0&&$r['errno']===0&&$r['errors']===0,'AUDIT_PREPARE_OUTCOME');$prepared[$ident]=true;}
   elseif($cl==='E')ck(isset($prepared[$ident]),'AUDIT_EXECUTE_WITHOUT_PREPARE');
   if($verb==='transaction'&&strtoupper(auditCanon($raw))==='ROLLBACK')$rollback++;
   if($target!==null&&$cl!=='P'){
    ck(in_array($m['actor'],['writer','probe'],true),'AUDIT_READONLY_ACTOR_DML');
    $v=['table'=>$target,'verb'=>$verb,'affected'=>$r['affected'],'errno'=>$r['errno']];
    if($m['actor']==='probe'){$probeOut[$cid][]=$v;}else{$mut[$eventKey]=$v;}
   }else ck($r['affected']===0,'AUDIT_NON_DML_AFFECTED');
   $seen[$eventKey]=auditPrivateHash(json_encode([$row['time'],auditPrivateHash($raw),$id,$r['affected'],$r['errno'],$r['errors']],JSON_THROW_ON_ERROR));$total++;
  }
  ck($j===count($qlog),'AUDIT_UNMATCHED_LOG');
  if($m['actor']==='probe'&&(string)$cid!==$probeFailed){ck($rollback===1&&$quits===1,'AUDIT_PROBE_ROLLBACK_CLOSED');}
 }
 ck($failedPrepare===1,'AUDIT_FAILED_PREPARE_DETECTION');
 $success=(string)$probeIds['success'][0];$failure=(string)$probeIds['failure'][0];
 ck(count($probeOut)===2&&($map[$success]['tid']??null)===(string)$probeIds['success'][1]&&($map[$failure]['tid']??null)===(string)$probeIds['failure'][1],'AUDIT_PROBE_IDENTITY');
 ck(($probeOut[$success]??[])===[['table'=>'probe_rows','verb'=>'update','affected'=>1,'errno'=>0]]&&($probeOut[$failure]??[])===[['table'=>'probe_rows','verb'=>'update','affected'=>0,'errno'=>3819]],'AUDIT_PROBE_OUTCOMES');
 $pr=array_map(fn($r)=>['id'=>(int)$r['id'],'value'=>(int)$r['value']],$x['probe']??[]);usort($pr,fn($a,$b)=>$a['id']<=>$b['id']);ck($pr===[['id'=>1,'value'=>0],['id'=>2,'value'=>0]],'AUDIT_PROBE_COMMITTED_STATE');
 foreach($p->query("SHOW GLOBAL STATUS LIKE 'Performance_schema%lost'")->fetchAll(PDO::FETCH_NUM) as $r)ck((int)$r[1]===0,'AUDIT_INSTRUMENTATION_LOST');
 echo 'DETERMINISTIC_STATEMENT_COVERAGE=PASS registry_rows='.count($map).' events='.$total.' executed_dml='.count($mut).' synthetic_failed_prepare_detected='.$failedPrepare.' probe_rollback_and_error=PASS'.PHP_EOL;
 return ['mutations'=>$mut,'events'=>$seen,'summary'=>$actual,'commands'=>$commands];
}
function auditNegativeProbes(int $id):void {
 // No committed or transient business row change: read-only rejection and zero-row rolled-back DML.
 $w=conn('writer');
 foreach(['TRIGGERS'=>'TRIGGER_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA'] as $table=>$col){$q=$w->prepare('SELECT COUNT(*) FROM information_schema.'.$table.' WHERE '.$col.'=DATABASE()');$q->execute();ck((int)$q->fetchColumn()===0,'AUDIT_HIDDEN_SERVER_EXECUTION');}
 $w->exec('SET TRANSACTION READ ONLY');$w->beginTransaction();$failed=false;
 try{$q=$w->prepare('UPDATE products SET quantity=quantity WHERE id=?');$q->execute([$id]);}
 catch(PDOException $e){$failed=(int)($e->errorInfo[1]??0)===1792;}
 finally{if($w->inTransaction())$w->rollBack();}
 ck($failed,'AUDIT_READONLY_DML_REJECTION');
 $w->beginTransaction();try{$q=$w->prepare('UPDATE products SET quantity=quantity WHERE id=? AND 1=0');$q->execute([$id]);ck($q->rowCount()===0,'AUDIT_ZERO_ROW_PROBE');}finally{$w->rollBack();}
 echo "AUDIT_NEGATIVE_PROBES=PASS failed_write=1 rolled_back_zero_row_attempt=1\n";
}

function auditSelfTest():void {
 $t=['products'=>true,'orders'=>true];$db='dynamic_g02_1_1';
 foreach(["insert into products (name) values ('synthetic; -- #')"=>'insert',"update ".$db.".products set quantity = 1 where id = 1"=>'update',"delete from orders where id = 1"=>'delete',"select * from products where id = 1 for update"=>'read',"rollback"=>'transaction',"SET SESSION sql_mode = 'STRICT_TRANS_TABLES'"=>'session'] as $sql=>$verb)ck(auditIdentity($sql,$db,$t)['verb']===$verb,'AUDIT_SELFTEST_ACCEPT');
 foreach(['update other.products set quantity=1','update products p join orders o on p.id=o.id set p.quantity=1','select 1; delete from products where id=1','select 1 into outfile \'x\'','SET GLOBAL general_log=0','create table rogue(id int)','call rogue()','SET NAMES utf8mb4, arbitrary_variable=1','SET SESSION sql_mode = \'ANSI_QUOTES\''] as $sql){$denied=false;try{auditIdentity($sql,$db,$t);}catch(RuntimeException $e){$denied=true;}ck($denied,'AUDIT_SELFTEST_DENY');}
 echo "AUDIT_CLASSIFIER_SELFTEST=PASS\n";
}
