<?php
// Offline qualification helper. Reads the currently connected disposable database only.
final class RecoverySchema
{
    public static function capture(\Illuminate\Database\Connection $db): array
    {
        $name = $db->selectOne('SELECT DATABASE() AS db')->db;
        if (!in_array($name, ['dynamic_test','dynamic_restore_test'], true) || !app()->environment('testing')) {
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
        foreach($queries as $key=>$sql) $result[$key]=array_map(fn($row)=>(array)$row,$db->select($sql,[$name]));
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
}
