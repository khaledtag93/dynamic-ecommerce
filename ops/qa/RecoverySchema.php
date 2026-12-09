<?php
// Offline qualification helper. Reads the currently connected disposable database only.
final class RecoverySchema
{
    public static function capture(\Illuminate\Database\Connection|PDO $db): array
    {
        $name = $db instanceof PDO ? $db->query('SELECT DATABASE()')->fetchColumn() : $db->selectOne('SELECT DATABASE() AS db')->db;
        $testing = $db instanceof PDO ? getenv('APP_ENV') === 'testing' : app()->environment('testing');
        if (!in_array($name, ['dynamic_test','dynamic_restore_test'], true) || !$testing) {
            throw new RuntimeException('Disposable database required.');
        }
        $queries = [
            'database' => 'SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?',
            'tables' => 'SELECT TABLE_NAME,TABLE_TYPE,ENGINE,ROW_FORMAT,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME',
            'columns' => 'SELECT TABLE_NAME,ORDINAL_POSITION,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,CHARACTER_SET_NAME,COLLATION_NAME,EXTRA,GENERATION_EXPRESSION,COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,ORDINAL_POSITION',
            'indexes' => 'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
            'constraints' => 'SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,CONSTRAINT_NAME',
            'keys' => 'SELECT TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION,COLUMN_NAME,POSITION_IN_UNIQUE_CONSTRAINT,CASE WHEN REFERENCED_TABLE_SCHEMA=TABLE_SCHEMA THEN "<self>" ELSE REFERENCED_TABLE_SCHEMA END AS referenced_schema,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION',
            'references' => 'SELECT TABLE_NAME,CONSTRAINT_NAME,UNIQUE_CONSTRAINT_NAME,MATCH_OPTION,UPDATE_RULE,DELETE_RULE,REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=? ORDER BY TABLE_NAME,CONSTRAINT_NAME',
            'checks' => 'SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=? ORDER BY CONSTRAINT_NAME',
            'views' => 'SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME',
            'triggers' => 'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=? ORDER BY TRIGGER_NAME',
            'routines' => 'SELECT ROUTINE_NAME,ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=? ORDER BY ROUTINE_NAME,ROUTINE_TYPE',
            'events' => 'SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA=? ORDER BY EVENT_NAME',
        ];
        $result=[];
        foreach($queries as $key=>$sql) {
            if ($db instanceof PDO) {
                $stmt=$db->prepare($sql); $stmt->execute([$name]);
                $result[$key]=$stmt->fetchAll(PDO::FETCH_ASSOC);
            } else $result[$key]=array_map(fn($row)=>(array)$row,$db->select($sql,[$name]));
        }
        // No unqualified database objects: a different object requires explicit dump/restore proof.
        foreach(['views','triggers','routines','events'] as $key) if($result[$key]) throw new RuntimeException('Unsupported object type in this qualification: '.$key);
        return $result;
    }

    // Only normalize the observed redundant CHARACTER SET token on a column definition.
    // The actual charset and collation must independently match the catalog on both sides.
    public static function canonicalDdl(string $ddl, array $columns): string
    {
        $byName=array_column($columns,null,'COLUMN_NAME');
        $lines=explode("\n",$ddl);
        foreach($lines as &$line){
            if(!preg_match('/^  `([^`]+)` /',$line,$m))continue;
            $column=$byName[$m[1]]??null;
            if(!$column||!$column['CHARACTER_SET_NAME']||!$column['COLLATION_NAME'])continue;
            $charset=preg_quote($column['CHARACTER_SET_NAME'],'/');
            $collation=preg_quote($column['COLLATION_NAME'],'/');
            // Only the type prefix, never quoted defaults/comments or generated expressions.
            $line=preg_replace('/^(  `[^`]+` (?:char|varchar|tinytext|text|mediumtext|longtext|enum|set)(?:\([^\r\n]*?\))?) CHARACTER SET '.$charset.' COLLATE '.$collation.'(?= |,|$)/i','$1 COLLATE '.$column['COLLATION_NAME'],$line,1);
        }
        unset($line);
        return implode("\n",$lines);
    }
    // Qualification only: independent PDO, no autoload/bootstrap/provider, no application writes.
    public static function snapshot(string $expected): array
    {
        if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== $expected ||
            !in_array($expected,['dynamic_test','dynamic_restore_test'],true) ||
            !filter_var(getenv('DB_HOST'),FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) ||
            getenv('DB_PORT') !== '3306') throw new RuntimeException('Isolated capture identity rejected');
        $db=new PDO('mysql:host='.getenv('DB_HOST').';port=3306;dbname='.$expected.';charset=utf8mb4',
            getenv('DB_USERNAME'),getenv('DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_STRINGIFY_FETCHES=>true]);
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== $expected) throw new RuntimeException('Database mismatch');
        $db->exec('SET SESSION information_schema_stats_expiry=0');
        $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try {
            $catalog=self::capture($db);
            $manifest=[]; $auth=[];
            foreach ($catalog['tables'] as $table) {
                $name=$table['TABLE_NAME'];
                if ($table['TABLE_TYPE']!=='BASE TABLE'||$table['ENGINE']!=='InnoDB'||!preg_match('/^[a-zA-Z0-9_]+$/D',$name))
                    throw new RuntimeException('Unsupported table for consistent snapshot');
                $ddl=$db->query('SHOW CREATE TABLE '.chr(96).$name.chr(96))->fetch(PDO::FETCH_NUM)[1];
                $cols=array_values(array_filter($catalog['columns'],fn($c)=>$c['TABLE_NAME']===$name));
                $rows=$db->query('SELECT * FROM '.chr(96).$name.chr(96))->fetchAll(PDO::FETCH_ASSOC);
                if (in_array($name,['roles','permissions','permission_role'],true)) {
                    $auth[$name]=[];
                    foreach ($rows as $row) {
                        $id=$row['id'];
                        if (!ctype_digit($id)||isset($auth[$name][$id])) throw new RuntimeException('Invalid authorization row identity');
                        $auth[$name][$id]=$row;
                    }
                    ksort($auth[$name],SORT_NUMERIC);
                }
                $manifest[$name]=['schema'=>hash('sha256',$ddl),'canonical'=>hash('sha256',self::canonicalDdl($ddl,$cols)),
                    'ddl'=>$ddl,'rows'=>count($rows),'data'=>self::rowHash($rows)];
            }
            if(count($manifest)<80||count($auth)!==3) throw new RuntimeException('Incomplete schema');
            $pay=$db->query('SELECT r.status,e.net_pay,e.net_work_minutes FROM payroll_runs r JOIN payroll_entries e ON e.payroll_run_id=r.id')->fetchAll(PDO::FETCH_ASSOC);
            $draft=$db->query('SELECT status,rows_processed FROM import_jobs')->fetchAll(PDO::FETCH_ASSOC);
            if(count($pay)!==1||count($draft)!==1||$pay[0]['status']!=='paid'||$pay[0]['net_pay']!=='90.00'||
                $pay[0]['net_work_minutes']!=='90'||$draft[0]['status']!=='draft'||$draft[0]['rows_processed']!=='0')
                throw new RuntimeException('Synthetic business reconciliation mismatch');
            // Catalog is not MVCC-protected: require stable metadata within the capture; caller must also quiesce writers.
            if($catalog!==self::capture($db)) throw new RuntimeException('Catalog drift during capture');
            return ['catalog'=>$catalog,'tables'=>$manifest,'authorization'=>$auth,'payroll_net'=>$pay[0]['net_pay'],
                'minutes'=>(int)$pay[0]['net_work_minutes'],'draft_processed'=>(int)$draft[0]['rows_processed']];
        } finally { $db->exec('ROLLBACK'); }
    }

    private static function rowHash(array $rows): string
    {
        $encoded=array_map(fn($row)=>json_encode($row,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),$rows);
        sort($encoded,SORT_STRING);
        return hash('sha256',json_encode($encoded,JSON_THROW_ON_ERROR));
    }

    // Only redacted category/table names in errors. Never emit values, rows, DDL or credentials.
    public static function compare(array $before,array $after,string $mode): void
    {
        if(!in_array($mode,['stable','restore','upgrade'],true)) throw new RuntimeException('Unknown comparison mode');
        if($mode==='upgrade') self::validateUpgrade($before,$after);
        foreach(['payroll_net','minutes','draft_processed','authorization'] as $key)
            if($before[$key]!==$after[$key]) throw new RuntimeException('Manifest mismatch: '.$key);
        foreach(array_unique(array_merge(array_keys($before['catalog']),array_keys($after['catalog']))) as $key)
            if(($before['catalog'][$key]??null)!==($after['catalog'][$key]??null)) throw new RuntimeException('Catalog mismatch: '.$key);
        foreach(array_unique(array_merge(array_keys($before['tables']),array_keys($after['tables']))) as $name) {
            $x=$before['tables'][$name]??null; $y=$after['tables'][$name]??null;
            if(!$x||!$y) throw new RuntimeException('Table inventory mismatch: '.$name);
            foreach(['rows','data','canonical'] as $key)
                if($x[$key]!==$y[$key]) throw new RuntimeException('Table mismatch: '.$name.' '.$key);
            // Same database captures must also retain exact raw DDL. Restore keeps the already qualified narrow DDL normalization.
            if($mode!=='restore'&&$x['schema']!==$y['schema']) throw new RuntimeException('Raw DDL mismatch: '.$name);
        }
    }

    private static function validateUpgrade(array $before,array &$after): void
    {
        $defs=[
            'analytics.revenue.view'=>['group'=>'dashboard','name'=>'View financial analytics','description'=>'Access revenue, product profitability, costs and offer performance reports.'],
            'analytics.growth.view'=>['group'=>'dashboard','name'=>'View growth analytics','description'=>'Access growth analytics including commercial signals, without granting automation actions.'],
        ];
        $old=$before['authorization']; $new=$after['authorization'];
        if($old['roles']!==$new['roles']) throw new RuntimeException('Existing role definitions changed');
        $added=[];
        foreach(['permissions','permission_role'] as $table) {
            foreach($old[$table] as $id=>$row)
                if(($new[$table][$id]??null)!==$row) throw new RuntimeException('Existing authorization row changed: '.$table);
            $added[$table]=array_diff_key($new[$table],$old[$table]);
        }
        $ids=[]; $roles=[];
        foreach($old['roles'] as $id=>$row) $roles[$row['slug']]=$row;
        if(count($added['permissions'])!==2||count($added['permission_role'])!==3) throw new RuntimeException('Unexpected authorization delta count');
        foreach($added['permissions'] as $id=>$row) {
            $slug=$row['slug']; $def=$defs[$slug]??null;
            if(!$def||isset($ids[$slug])) throw new RuntimeException('Unexpected permission addition');
            foreach($def as $key=>$value) if($row[$key]!==$value) throw new RuntimeException('Permission definition mismatch');
            $ids[$slug]=$row['id'];
        }
        foreach(['super_admin','finance_manager'] as $slug)
            if(!isset($roles[$slug])||$roles[$slug]['is_system']!=='1') throw new RuntimeException('Expected system role missing');
        $expected=[$roles['super_admin']['id'].':'.$ids['analytics.revenue.view'],
            $roles['super_admin']['id'].':'.$ids['analytics.growth.view'],$roles['finance_manager']['id'].':'.$ids['analytics.revenue.view']];
        $actual=[];
        foreach($added['permission_role'] as $row) $actual[]=$row['role_id'].':'.$row['permission_id'];
        sort($expected,SORT_STRING); sort($actual,SORT_STRING);
        if($actual!==$expected) throw new RuntimeException('Unexpected role permission links');
        foreach($added as $table=>$rows) {
            $oldIndex=array_search($table,array_column($before['catalog']['tables'],'TABLE_NAME'),true);
            $newIndex=array_search($table,array_column($after['catalog']['tables'],'TABLE_NAME'),true);
            if($oldIndex===false||$newIndex===false) throw new RuntimeException('Authorization catalog missing');
            $start=$before['catalog']['tables'][$oldIndex]['AUTO_INCREMENT'];
            $end=$after['catalog']['tables'][$newIndex]['AUTO_INCREMENT'];
            if(!ctype_digit((string)$start)||!ctype_digit((string)$end)) throw new RuntimeException('Missing auto increment evidence');
            $expectedIds=range((int)$start,(int)$start+count($rows)-1);
            $actualIds=array_map('intval',array_keys($rows));sort($actualIds,SORT_NUMERIC);
            if($actualIds!==$expectedIds||(int)$end!==(int)$start+count($rows)) throw new RuntimeException('Unexpected authorization allocator delta');
            foreach($rows as $row) {
                foreach(['created_at','updated_at'] as $field)
                    if(!is_string($row[$field])||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$row[$field]))
                        throw new RuntimeException('Invalid new authorization timestamp');
                if($row['created_at']!==$row['updated_at']) throw new RuntimeException('Unexpected new authorization timestamp drift');
            }
            // Validate the actual DDL differs only by the already verified allocator increment.
            $x=$before['tables'][$table];$y=$after['tables'][$table];
            $normalized=preg_replace('/\bAUTO_INCREMENT='.preg_quote((string)$end,'/').'\b/','AUTO_INCREMENT='.$start,$y['ddl'],1,$count);
            if($count!==1||$normalized!==$x['ddl']) throw new RuntimeException('Unexpected authorization DDL change');
            if($y['rows']!==$x['rows']+count($rows)||$y['data']!==self::rowHash(array_values($new[$table])))
                throw new RuntimeException('Authorization manifest inconsistent');
            $after['catalog']['tables'][$newIndex]['AUTO_INCREMENT']=$start;
            $after['tables'][$table]=$x;
            $after['authorization'][$table]=$old[$table];
        }
    }

    public static function compareFiles(string $before,string $after,string $mode): void
    {
        $a=json_decode(file_get_contents($before),true,512,JSON_THROW_ON_ERROR);
        $b=json_decode(file_get_contents($after),true,512,JSON_THROW_ON_ERROR);
        self::compare($a,$b,$mode);
    }

}
