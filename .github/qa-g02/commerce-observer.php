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
function snapshotDelta(array $a,array $b):array{
 ck($a['identity']['server_fingerprint']===$b['identity']['server_fingerprint']&&$a['identity']['stat_date']===$b['identity']['stat_date'],'SERVER_DATE_CHANGE');
 ck(array_keys($a['tables'])===array_keys($b['tables']),'TABLE_LIST_CHANGED');$d=[];
 foreach($a['tables'] as $t=>$x){$y=$b['tables'][$t];ck($x['schema_fingerprint']===$y['schema_fingerprint'],'SCHEMA_CHANGED_'.$t);
  $i=array_diff_key($y['rows'],$x['rows']);$de=array_diff_key($x['rows'],$y['rows']);$u=[];foreach(array_intersect_key($y['rows'],$x['rows']) as $k=>$v)if($v!==$x['rows'][$k])$u[$k]=$v;
  if($i||$de||$u)$d[$t]=['i'=>count($i),'d'=>count($de),'u'=>count($u),'insert'=>$i,'delete'=>$de,'change'=>$u];
 }return $d;
}
function safeUuid():string{$b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));}
