<?php
declare(strict_types=1);
// Disposable runtime only. Raw log arguments never leave this process or the MySQL volume.
function auditSummary(PDO $p):array {
 $r=$p->query("SELECT EVENT_NAME,SUM(COUNT_STAR) n,SUM(SUM_ROWS_AFFECTED) a,SUM(SUM_ERRORS) e FROM performance_schema.events_statements_summary_by_account_by_event_name WHERE USER='qa_g02' GROUP BY EVENT_NAME")->fetchAll(PDO::FETCH_ASSOC);
 $out=[];foreach($r as $x)$out[$x['EVENT_NAME']]=[(int)$x['n'],(int)$x['a'],(int)$x['e']];ksort($out);return $out;
}
function auditBaseline(PDO $p):array {
 $max=[];foreach($p->query('SELECT THREAD_ID,MAX(EVENT_ID) AS max_event FROM performance_schema.events_statements_history_long GROUP BY THREAD_ID')->fetchAll(PDO::FETCH_ASSOC) as $r)$max[$r['THREAD_ID']]=(int)$r['max_event'];
 return ['max'=>$max,'summary'=>auditSummary($p)];
}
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
 return in_array($name,['statement/com/Close stmt','statement/com/Quit','statement/com/Connect','statement/com/Ping','statement/com/Init DB','statement/com/Set option','statement/com/Reset stmt','statement/com/Reset Connection','statement/com/Statistics'],true);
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
 if(preg_match('/^SET\s+(?:NAMES\b|(?:SESSION\s+)?TRANSACTION\s+(?:ISOLATION\s+LEVEL|READ\s+(?:ONLY|WRITE))\b|(?:SESSION\s+)?(?:sql_mode|time_zone|innodb_lock_wait_timeout|autocommit|character_set_client|character_set_connection|character_set_results|collation_connection)\s*=)/i',$s)){
  ck(!preg_match('/\b(?:GLOBAL|PERSIST|general_log|log_output|sql_log_off|performance_schema|FOREIGN_KEY_CHECKS|unique_checks)\b/i',$s),'AUDIT_SET_FORBIDDEN');
  return ['verb'=>'session','table'=>null];
 }
 throw new RuntimeException('G02_STOP:AUDIT_UNCLASSIFIED_SQL');
}
function auditSig(array $events):string {
 // Exact protocol order; direct SQL identities also compared using a private HMAC.
 return hash('sha256',json_encode(array_column($events,'token'),JSON_THROW_ON_ERROR));
}
function auditProtocolEvents(PDO $p,array $base):array {
 $h=[];$key=(string)getenv('QA_SNAPSHOT_HMAC');ck(strlen($key)>=32,'AUDIT_KEY');
 $q=$p->query("SELECT THREAD_ID,EVENT_ID,EVENT_NAME,ROWS_AFFECTED,MYSQL_ERRNO,ERRORS,SQL_TEXT,CURRENT_SCHEMA,NESTING_EVENT_TYPE FROM performance_schema.events_statements_history_long ORDER BY THREAD_ID,EVENT_ID");
 while($r=$q->fetch(PDO::FETCH_ASSOC)){
  $tid=(string)$r['THREAD_ID'];$id=(int)$r['EVENT_ID'];if($id<=($base['max'][$tid]??0))continue;
  $c=auditEventClass($r['EVENT_NAME']);if($c===null)continue;
  // Native execute/prepare are opaque on pinned server. Direct queries must have exact matching text.
  $token=$c;if($c==='Q')$token.=':'.hash_hmac('sha256',trim((string)$r['SQL_TEXT']),$key);
  $h[$tid][]=['token'=>$token,'event'=>$r['EVENT_NAME'],'affected'=>(int)$r['ROWS_AFFECTED'],'errno'=>(int)$r['MYSQL_ERRNO'],'errors'=>(int)$r['ERRORS'],'schema'=>$r['CURRENT_SCHEMA'],'id'=>$id,'nested'=>$r['NESTING_EVENT_TYPE']==='STATEMENT'];
 }return $h;
}
function auditLogEvents(PDO $p,array $tables):array {
 $db=(string)getenv('DB_DATABASE');$key=(string)getenv('QA_SNAPSHOT_HMAC');
 ck((int)$p->query('SELECT @@GLOBAL.general_log')->fetchColumn()===1,'AUDIT_LOG_DISABLED');
 ck(strtoupper((string)$p->query('SELECT @@GLOBAL.log_output')->fetchColumn())==='TABLE','AUDIT_LOG_OUTPUT');
 $q=$p->query("SELECT thread_id,event_time,command_type,argument FROM mysql.general_log WHERE user_host LIKE 'qa_g02[qa_g02] @%' ORDER BY thread_id,event_time");
 $out=[];$counts=[];$times=[];$prepared=[];$commands=0;
 while($r=$q->fetch(PDO::FETCH_ASSOC)){
  ck(++$commands<=100000,'AUDIT_LOG_CAP');$id=(string)$r['thread_id'];$cmd=$r['command_type'];$counts[$cmd]=($counts[$cmd]??0)+1;
  if(in_array($cmd,['Connect','Quit','Close stmt','Ping','Init DB','Set option','Reset stmt','Reset Connection','Statistics'],true)){
   if($cmd==='Init DB')ck((string)$r['argument']===$db,'AUDIT_DB_SWITCH');
   continue;
  }
  $c=match($cmd){'Prepare'=>'P','Execute'=>'E','Query'=>'Q',default=>null};ck($c!==null,'AUDIT_LOG_COMMAND');
  ck(($times[$id]??null)!==$r['event_time'],'AUDIT_LOG_ORDER_TIE');$times[$id]=$r['event_time'];
  $sql=(string)$r['argument'];$identity=auditIdentity($sql,$db,$tables);$token=$c;
  $identityKey=$identity['verb'].':'.($identity['table']??'NONE');
  if($c==='P')$prepared[$id][$identityKey]=true;
  if($c==='E')ck(isset($prepared[$id][$identityKey]),'AUDIT_EXECUTE_WITHOUT_PREPARE_IDENTITY');
  if($c==='Q')$token.=':'.hash_hmac('sha256',trim($sql),$key);
  $out[$id][]=['token'=>$token,'identity'=>$identity,'time'=>$r['event_time'],'fingerprint'=>hash_hmac('sha256',$sql,$key)];
 }
 ck(count($out)>0,'AUDIT_NO_WRITER_LOG');
 return [$out,$counts];
}
function auditOutcome(array $rows):string {
 return hash('sha256',json_encode(array_map(fn($r)=>[$r['event'],$r['affected'],$r['errno'],$r['errors'],$r['schema'],$r['nested']],$rows),JSON_THROW_ON_ERROR));
}
function auditComplete(PDO $p,array $base,array $tables):array {
 $db=(string)getenv('DB_DATABASE');
 [$logs,$commands]=auditLogEvents($p,$tables);
 echo 'AUDIT_LOG_COMMAND_COUNTS='.json_encode($commands,JSON_THROW_ON_ERROR).PHP_EOL;
 $capacity=(int)$p->query('SELECT @@GLOBAL.performance_schema_events_statements_history_long_size')->fetchColumn();
 ck($capacity===100000&&(int)$p->query('SELECT COUNT(*) FROM performance_schema.events_statements_history_long')->fetchColumn()<$capacity,'AUDIT_HISTORY_CAPACITY');
 $hist=auditProtocolEvents($p,$base);
 $summary=auditDiff($base['summary'],auditSummary($p));$expected=[];
 foreach($summary as $name=>$v){if(auditEventClass($name)!==null)$expected[$name]=$v;else ck(auditSafeProtocol($name),'AUDIT_UNKNOWN_ACCOUNT_EVENT');}
 $bySig=[];foreach($hist as $tid=>$events)$bySig[auditSig($events)][$tid]=$events;
 $live=[];foreach($p->query("SELECT PROCESSLIST_ID,THREAD_ID FROM performance_schema.threads WHERE PROCESSLIST_USER='qa_g02'")->fetchAll(PDO::FETCH_ASSOC) as $r)$live[(string)$r['PROCESSLIST_ID']]=(string)$r['THREAD_ID'];
 $groups=[];foreach($logs as $cid=>$events)$groups[auditSig($events)][$cid]=$events;
 $actual=[];$mut=[];$seen=[];$equiv=0;$total=0;$rollback=0;
 foreach($groups as $sig=>$group){
  $candidates=$bySig[$sig]??[];
  // Resolve actual connection-id mappings while available, then match closed connections.
  $assigned=[];
  foreach($group as $cid=>$events)if(isset($live[$cid])){
   $tid=$live[$cid];ck(isset($candidates[$tid]),'AUDIT_LIVE_THREAD_MISMATCH');
   $assigned[$cid]=$candidates[$tid];unset($candidates[$tid]);
  }
  $unmatched=array_diff_key($group,$assigned);
  if($unmatched){
   if(count($candidates)!==count($unmatched))echo 'AUDIT_THREAD_CARDINALITY expected='.count($unmatched).' candidates='.count($candidates).' events_per_connection='.count(reset($unmatched)).PHP_EOL;
   ck(count($candidates)===count($unmatched),'AUDIT_CLOSED_THREAD_CARDINALITY');
   $hasDml=false;foreach($unmatched as $events)foreach($events as $r)if($r['identity']['table']!==null)$hasDml=true;
   if(count($unmatched)>1){
    // Multiple indistinguishable read-only probe connections may be compared as a class.
    // DML-bearing connection identity must be unique, even if outcomes happen to be identical.
    ck(!$hasDml&&count(array_unique(array_map('auditOutcome',array_values($candidates))))===1,'AUDIT_AMBIGUOUS_CLOSED_THREAD');
    foreach($candidates as $events)foreach($events as $r)ck($r['affected']===0&&$r['errors']===0,'AUDIT_AMBIGUOUS_READ_OUTCOME');
    $equiv+=count($unmatched);
   }
   foreach(array_keys($unmatched) as $cid){$tid=array_key_first($candidates);$assigned[$cid]=$candidates[$tid];unset($candidates[$tid]);}
  }
  foreach($group as $cid=>$events){
   $matched=$assigned[$cid];ck(count($matched)===count($events),'AUDIT_EVENT_COUNT');
   foreach($events as $i=>$row){
    $ps=$matched[$i];ck($row['token']===$ps['token']&&!$ps['nested']&&($ps['schema']===$db||($ps['schema']===null&&$row['identity']['table']===null)),'AUDIT_EVENT_CORRELATION');
    $name=$ps['event'];$actual[$name]??=[0,0,0];$actual[$name][0]++;$actual[$name][1]+=$ps['affected'];$actual[$name][2]+=$ps['errors'];$total++;
    $id=$row['identity'];$eventKey=$cid.':'.$i;
    $seen[$eventKey]=hash('sha256',json_encode([$row['time'],$row['token'],$row['fingerprint'],$id,$ps['affected'],$ps['errno'],$ps['errors']],JSON_THROW_ON_ERROR));
    if($id['verb']==='transaction')$rollback++;
    if($id['table']!==null){
     // Retain all executed DML and failed preparations, including zero-row and rolled-back attempts.
     if($row['token']==='P'&&$ps['errno']===0){ck($ps['affected']===0,'AUDIT_PREPARE_AFFECTED');continue;}
     $mut[$eventKey]=['table'=>$id['table'],'verb'=>$id['verb'],'affected'=>$ps['affected'],'errno'=>$ps['errno']];
    }else ck($ps['affected']===0,'AUDIT_NON_DML_AFFECTED');
   }
  }
 }
 ksort($actual);ksort($expected);
 if($actual!==$expected){echo 'AUDIT_ACCOUNT_COVERAGE_MISMATCH='.json_encode(['expected'=>$expected,'matched'=>$actual],JSON_THROW_ON_ERROR).PHP_EOL;ck(false,'AUDIT_ACCOUNT_COVERAGE');}
 ck((int)$p->query("SELECT COUNT(*) FROM performance_schema.setup_consumers WHERE NAME IN ('events_statements_current','events_statements_history_long') AND ENABLED='YES'")->fetchColumn()===2,'AUDIT_CONSUMERS');
 $lost=$p->query("SHOW GLOBAL STATUS LIKE 'Performance_schema%lost'")->fetchAll(PDO::FETCH_NUM);
 foreach($lost as $r)ck((int)$r[1]===0,'AUDIT_INSTRUMENTATION_LOST');
 echo 'COMPLETE_STATEMENT_IDENTITY=PASS events='.$total.' writer_connections='.count($logs).' read_only_equivalent_connections='.$equiv.' mutation_attempts='.count($mut).' transaction_events='.$rollback.PHP_EOL;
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
 foreach(['update other.products set quantity=1','update products p join orders o on p.id=o.id set p.quantity=1','select 1; delete from products where id=1','select 1 into outfile \'x\'','SET GLOBAL general_log=0','create table rogue(id int)','call rogue()'] as $sql){$denied=false;try{auditIdentity($sql,$db,$t);}catch(RuntimeException $e){$denied=true;}ck($denied,'AUDIT_SELFTEST_DENY');}
 echo "AUDIT_CLASSIFIER_SELFTEST=PASS\n";
}
