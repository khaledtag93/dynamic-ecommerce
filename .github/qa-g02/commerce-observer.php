<?php
declare(strict_types=1);
require_once __DIR__.'/commerce-snapshot.php';
function ck(bool $ok,string $code):void{if(!$ok)throw new RuntimeException('G02_STOP:'.$code);}
function money(mixed $v):int{ck(is_numeric($v),'MONEY');return (int)round((float)$v*100);}
function rows(array $s,string $t):array{ck(isset($s['tables'][$t]),'TABLE_'.$t);return $s['tables'][$t]['semantic'];}
function nr(array $s,string $t):int{ck(isset($s['tables'][$t]),'TABLE_'.$t);return $s['tables'][$t]['count'];}
function one(array $s,string $t,array $where):array{
 $r=array_values(array_filter(rows($s,$t),function($r)use($where){foreach($where as $k=>$v)if(!array_key_exists($k,$r)||($v===null?$r[$k]!==null:(string)$r[$k]!== (string)$v))return false;return true;}));
 ck(count($r)===1,'SOLE_'.$t);return $r[0];
}
function freshRows(array $a,array $b,string $t):array{return array_values(array_filter(rows($b,$t),fn($r)=>!isset($a['tables'][$t]['rows'][$r['_key']])));}
function conn(string $actor):PDO{
 $u=match($actor){'writer'=>'qa_g02','observer'=>'qa_g02_observer',default=>throw new RuntimeException('G02_STOP:DB_ACTOR')};
 $pw=(string)getenv($actor==='writer'?'DB_PASSWORD':'QA_OBSERVER_PASSWORD');ck($pw!=='','DB_CREDENTIAL');
 $p=new PDO('mysql:host=mysql;port=3306;dbname='.getenv('DB_DATABASE').';charset=utf8mb4',$u,$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 ck($p->query('SELECT DATABASE()')->fetchColumn()===getenv('DB_DATABASE'),'DB_IDENTITY');return $p;
}
function gateLock(PDO $p,string $t,int $id):void{
 ck(in_array($t,['products','orders'],true)&&$id>0,'LOCK_TARGET');$p->beginTransaction();$q=$p->prepare('SELECT id FROM '.g02Identifier($t).' WHERE id=? FOR UPDATE');$q->execute([$id]);ck((int)$q->fetchColumn()===$id,'LOCKED_ROW');$q->closeCursor();
}
function waiters(PDO $p,string $t,int $id,int $blocker):array{
 $q=$p->prepare("SELECT DISTINCT w.REQUESTING_ENGINE_TRANSACTION_ID trx,th.PROCESSLIST_ID cid,l.LOCK_DATA record_key FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks l ON l.ENGINE=w.ENGINE AND l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID JOIN performance_schema.threads th ON th.THREAD_ID=w.REQUESTING_THREAD_ID JOIN performance_schema.threads b ON b.THREAD_ID=w.BLOCKING_THREAD_ID WHERE l.OBJECT_SCHEMA=? AND l.OBJECT_NAME=? AND l.INDEX_NAME='PRIMARY' AND l.LOCK_TYPE='RECORD' AND l.LOCK_STATUS='WAITING' AND b.PROCESSLIST_ID=? AND th.PROCESSLIST_USER='qa_g02'");
 $q->execute([getenv('DB_DATABASE'),$t,$blocker]);return array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($r)=>trim((string)$r['record_key'])===(string)$id&&(int)$r['cid']>0&&(string)$r['trx']!=='0'));
}
function overlapProof(array $r):bool{return count(array_unique(array_column($r,'cid')))===2&&count(array_unique(array_column($r,'trx')))===2;}
function probeObserver(int $id):void{
 $o=conn('observer');$w=conn('writer');
 ck($o->query("SELECT ENABLED FROM performance_schema.setup_consumers WHERE NAME='events_statements_history_long'")->fetchColumn()==='YES','STATEMENT_CONSUMER');
 ck((int)$o->query("SELECT COUNT(*) FROM performance_schema.setup_instruments WHERE NAME IN ('statement/sql/insert','statement/sql/update','statement/sql/delete') AND ENABLED='YES'")->fetchColumn()===3,'STATEMENT_INSTRUMENTS');
 $w->exec('SET SESSION innodb_lock_wait_timeout=15');$cid=(int)$w->query('SELECT CONNECTION_ID()')->fetchColumn();$children=[];$ok=false;gateLock($w,'products',$id);
 try{
  for($i=0;$i<2;$i++){$pipes=[];$child=proc_open([PHP_BINARY,__DIR__.'/commerce-runtime.php','lock-probe',(string)$id],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);ck(is_resource($child),'PROBE_PROCESS');fclose($pipes[0]);$children[]=[$child,$pipes];}
  $end=microtime(true)+8;do{$r=waiters($o,'products',$id,$cid);if(overlapProof($r)){$ok=true;break;}usleep(30000);}while(microtime(true)<$end);
 }finally{if($w->inTransaction())$w->rollBack();foreach($children as [$child,$pipes]){stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($child)!==0)$ok=false;}}
 ck($ok,'READONLY_LOCK_WAIT_PROBE');echo "OBSERVER_LOCK_WAIT_PROBE=PASS two_distinct_transactions=2\n";
}
function mutationNames():string{return "'statement/sql/insert','statement/sql/insert_select','statement/sql/update','statement/sql/update_multi','statement/sql/delete','statement/sql/delete_multi','statement/sql/replace','statement/sql/replace_select','statement/sql/create_table','statement/sql/alter_table','statement/sql/drop_table','statement/sql/truncate','statement/sql/rename_table'";}
function mutationHistory(PDO $p):array{
 $q=$p->prepare("SELECT THREAD_ID,EVENT_ID,EVENT_NAME,ROWS_AFFECTED,MYSQL_ERRNO,DIGEST_TEXT,SQL_TEXT FROM performance_schema.events_statements_history_long WHERE CURRENT_SCHEMA=? AND EVENT_NAME IN (".mutationNames().")");
 $q->execute([getenv('DB_DATABASE')]);$out=[];
 while($r=$q->fetch(PDO::FETCH_ASSOC)){
  $sql=(string)($r['DIGEST_TEXT']?:$r['SQL_TEXT']);$t=null;
  if(preg_match('/^\s*(?:INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+[\x60"]?([a-zA-Z0-9_]+)[\x60"]?(?:\s|[(]|$)/i',$sql,$m))$t=strtolower($m[1]);
  $out[$r['THREAD_ID'].':'.$r['EVENT_ID']]=['table'=>$t,'verb'=>basename($r['EVENT_NAME']),'affected'=>(int)$r['ROWS_AFFECTED'],'errno'=>(int)$r['MYSQL_ERRNO']];
 }return $out;
}
function mutationCounters(PDO $p):array{
 $q=$p->query("SELECT EVENT_NAME,SUM(COUNT_STAR) n FROM performance_schema.events_statements_summary_by_account_by_event_name WHERE USER='qa_g02' AND EVENT_NAME IN (".mutationNames().") GROUP BY EVENT_NAME");
 $a=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$a[basename($r['EVENT_NAME'])]=(int)$r['n'];ksort($a);return $a;
}
// Aggregate-only diagnostic. Never serialize statement text, digest text, credentials or row data.
function statementVisibilityDiagnostics(PDO $p): array {
 $db=(string)getenv('DB_DATABASE');
 $names=array_merge(explode(',',str_replace("'",'',mutationNames())),['statement/com/Prepare','statement/com/Execute','statement/sql/prepare_sql','statement/sql/execute_sql','statement/com/Query','statement/sql/select']);
 $allowed=array_fill_keys($names,true);
 $summary=$p->query("SELECT USER,EVENT_NAME,SUM(COUNT_STAR) AS n,SUM(SUM_ROWS_AFFECTED) AS affected,SUM(SUM_ERRORS) AS errors FROM performance_schema.events_statements_summary_by_account_by_event_name WHERE USER IN ('qa_g02','qa_g02_reader','qa_g02_observer') AND COUNT_STAR>0 GROUP BY USER,EVENT_NAME")->fetchAll(PDO::FETCH_ASSOC);
 $accounts=[];
 foreach($summary as $r){if(!isset($allowed[$r['EVENT_NAME']]))continue;$accounts[$r['USER']][$r['EVENT_NAME']]=['count'=>(int)$r['n'],'affected'=>(int)$r['affected'],'errors'=>(int)$r['errors']];}
 $q=$p->prepare("SELECT EVENT_NAME,CASE WHEN CURRENT_SCHEMA=? THEN 'TARGET' WHEN CURRENT_SCHEMA IS NULL THEN 'NULL' ELSE 'OTHER' END AS schema_class,COUNT(*) AS n,SUM(ROWS_AFFECTED) AS affected,SUM(CASE WHEN ROWS_AFFECTED=1 THEN 1 ELSE 0 END) AS one_row,SUM(CASE WHEN MYSQL_ERRNO<>0 THEN 1 ELSE 0 END) AS errors,SUM(CASE WHEN SQL_TEXT IS NULL OR SQL_TEXT='' THEN 1 ELSE 0 END) AS missing_sql,SUM(CASE WHEN DIGEST_TEXT IS NULL OR DIGEST_TEXT='' THEN 1 ELSE 0 END) AS missing_digest FROM performance_schema.events_statements_history_long GROUP BY EVENT_NAME,schema_class");
 $q->execute([$db]);$history=[];
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){if(!isset($allowed[$r['EVENT_NAME']]))continue;$history[$r['EVENT_NAME']][$r['schema_class']]=array_map('intval',array_intersect_key($r,array_flip(['n','affected','one_row','errors','missing_sql','missing_digest'])));}
 // Compare the original parser/filter against an independent normalized classifier.
 // Identifiers are converted to fixed categories; never print SQL or unknown identifiers.
 $q=$p->prepare("SELECT EVENT_NAME,CURRENT_SCHEMA,ROWS_AFFECTED,MYSQL_ERRNO,SQL_TEXT,DIGEST_TEXT FROM performance_schema.events_statements_history_long WHERE EVENT_NAME IN (".mutationNames().",'statement/com/Execute','statement/sql/execute_sql','statement/com/Prepare','statement/sql/prepare_sql')");
 $q->execute();$parsed=[];$productCandidates=[];
 $oldPattern='/^\s*(?:INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+[\x60"]?([a-zA-Z0-9_]+)[\x60"]?(?:\s|[(]|$)/i';
 $newPattern='/^\s*INSERT(?:\s+IGNORE)?\s+INTO\s+(?:[\x60"]?([a-zA-Z0-9_]+)[\x60"]?\s*\.\s*)?[\x60"]?([a-zA-Z0-9_]+)[\x60"]?(?:\s|[(]|$)/i';
 while($r=$q->fetch(PDO::FETCH_ASSOC)){
  $ev=$r['EVENT_NAME'];$schema=$r['CURRENT_SCHEMA']===$db?'TARGET':($r['CURRENT_SCHEMA']===null?'NULL':'OTHER');
  $old='UNPARSED';if(preg_match($oldPattern,(string)($r['DIGEST_TEXT']?:$r['SQL_TEXT']),$m))$old=strtolower($m[1])==='products'?'PRODUCTS':'OTHER_TABLE';
  $new='UNPARSED';$targets=[];
  foreach(['DIGEST_TEXT','SQL_TEXT'] as $field){if(preg_match($newPattern,(string)$r[$field],$m)){if(($m[1]===''||$m[1]===$db)&&strtolower($m[2])==='products')$targets[]='PRODUCTS';else $targets[]='OTHER_TABLE';}}
  if($targets)$new=count(array_unique($targets))===1?$targets[0]:'CONFLICT';
  $affected=(int)$r['ROWS_AFFECTED'];$bucket=$affected===0?'ZERO':($affected===1?'ONE':'MULTIPLE');
  $key=$ev.'|'.$schema.'|'.$old.'|'.$new.'|'.$bucket.'|'.((int)$r['MYSQL_ERRNO']===0?'OK':'ERROR');
  $parsed[$key]=($parsed[$key]??0)+1;
  if($new==='PRODUCTS'&&$schema==='TARGET'&&$affected===1&&(int)$r['MYSQL_ERRNO']===0)$productCandidates[$ev]=($productCandidates[$ev]??0)+1;
 }
 $consumers=$p->query("SELECT NAME,ENABLED FROM performance_schema.setup_consumers WHERE NAME IN ('events_statements_current','events_statements_history','events_statements_history_long','statements_digest')")->fetchAll(PDO::FETCH_KEY_PAIR);
 $instruments=$p->query("SELECT NAME,ENABLED FROM performance_schema.setup_instruments WHERE NAME IN ('statement/com/Prepare','statement/com/Execute','statement/sql/prepare_sql','statement/sql/execute_sql','statement/sql/insert','statement/sql/update','statement/sql/delete')")->fetchAll(PDO::FETCH_KEY_PAIR);
 $lost=[];foreach($p->query("SHOW GLOBAL STATUS LIKE 'Performance_schema%lost'")->fetchAll(PDO::FETCH_NUM) as $r){if(preg_match('/^Performance_schema_[a-z_]+_lost$/i',$r[0]))$lost[$r[0]]=(int)$r[1];}
 $out=['accounts'=>$accounts,'history'=>$history,'parsed_buckets'=>$parsed,'product_insert_candidates'=>$productCandidates,'consumers'=>$consumers,'instruments'=>$instruments,'lost'=>$lost];
 echo 'STATEMENT_VISIBILITY_DIAGNOSTICS='.json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
 return $out;
}
function snapshotDelta(array $a,array $b):array{
 ck($a['identity']['server_fingerprint']===$b['identity']['server_fingerprint']&&$a['identity']['stat_date']===$b['identity']['stat_date'],'SERVER_DATE_CHANGE');
 ck(array_keys($a['tables'])===array_keys($b['tables']),'TABLE_LIST_CHANGED');$d=[];
 foreach($a['tables'] as $t=>$x){$y=$b['tables'][$t];ck($x['schema_fingerprint']===$y['schema_fingerprint'],'SCHEMA_CHANGED_'.$t);
  $i=array_diff_key($y['rows'],$x['rows']);$de=array_diff_key($x['rows'],$y['rows']);$u=[];foreach(array_intersect_key($y['rows'],$x['rows']) as $k=>$v)if($v!==$x['rows'][$k])$u[$k]=$v;
  if($i||$de||$u)$d[$t]=['i'=>count($i),'d'=>count($de),'u'=>count($u),'insert'=>$i,'delete'=>$de,'change'=>$u];
 }return $d;
}
function safeUuid():string{$b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));}
