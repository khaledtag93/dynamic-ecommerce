<?php
declare(strict_types=1);

// Dormant runner-only module; including this file makes no connections.
// Invoke only after separate execution approval and successful isolation preflight.
// Returns private in-memory evidence; never publish the full snapshot.
function g02Assert(bool $condition, string $code): void {
    if (!$condition) throw new RuntimeException('G02_OBSERVER_STOP:'.$code);
}
function g02Identifier(string $name): string {
    g02Assert((bool)preg_match('/^[a-zA-Z0-9_]+$/D',$name),'IDENTIFIER');
    return chr(96).$name.chr(96);
}
function g02Digest(array $row, string $key): string {
    ksort($row);
    return hash_hmac('sha256',serialize($row),$key);
}
function g02ReadOnlySnapshot(): array {
    g02Assert(getenv('QA_G02_EXECUTION_APPROVED')==='true','EXECUTION_NOT_APPROVED');
    $db=(string)getenv('DB_DATABASE');
    g02Assert((bool)preg_match('/^dynamic_g02_[0-9]+_[0-9]+$/D',$db),'DISPOSABLE_DB');
    g02Assert($db==='dynamic_g02_'.getenv('QA_RUN_ID').'_'.getenv('QA_RUN_ATTEMPT'),'RUN_ID');
    $key=(string)getenv('QA_SNAPSHOT_HMAC');
    g02Assert(strlen($key)>=32,'EPHEMERAL_DIGEST_KEY');
    g02Assert((string)getenv('QA_READER_PASSWORD')!=='','READER_CREDENTIAL');
    $pdo=new PDO('mysql:host=mysql;port=3306;dbname='.$db.';charset=utf8mb4','qa_g02_reader',(string)getenv('QA_READER_PASSWORD'),[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES=>false,
        PDO::ATTR_STRINGIFY_FETCHES=>true,
    ]);
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->exec('SET TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    try {
        $identity=$pdo->query('SELECT DATABASE() db, CONNECTION_ID() cid, @@server_uuid sid, CURRENT_DATE() stat_date, CURRENT_USER() actor')->fetch(PDO::FETCH_ASSOC);
        g02Assert($identity['db']===$db&&$identity['actor']==='qa_g02_reader@%','READER_DB_IDENTITY');
        $tables=$pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
        g02Assert(count($tables)>0&&count($tables)<500,'TABLE_COUNT');
        $pkStmt=$pdo->prepare("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME='PRIMARY' ORDER BY ORDINAL_POSITION");
        $colStmt=$pdo->prepare("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION");
        $indexStmt=$pdo->prepare("SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX");
        $projection=[
            'products'=>['id','category_id','quantity','base_price','cost_price','inventory_cost_price','status','has_variants'],
            'product_variants'=>['id','product_id','stock','price','cost_price','inventory_cost_price','status'],
            'inventory_lots'=>['id','product_id','product_variant_id','source_inventory_movement_id','initial_quantity','quantity_on_hand','unit_cost'],
            'inventory_movements'=>['id','product_id','product_variant_id','order_id','type','quantity_change','balance_after','unit_cost'],
            'inventory_lot_movements'=>['id','inventory_lot_id','inventory_movement_id','order_id','order_item_id','quantity_change','balance_after'],
            'cart_items'=>['id','user_id','product_id','product_variant_id','quantity','unit_price'],
            'orders'=>['id','user_id','status','payment_status','payment_method','delivery_status','delivery_method','sales_channel','currency','subtotal','discount_total','shipping_total','tax_total','grand_total','refund_total','commercial_refund_total','cost_total','profit_total','shipped_at','delivered_at'],
            'order_items'=>['id','order_id','product_id','product_variant_id','quantity','unit_price','unit_cost','line_total','profit_amount'],
            'payments'=>['id','order_id','method','provider','status','amount','currency','paid_at','failed_at','refunded_at'],
            'order_refunds'=>['id','order_id','amount','processed_by'],
            'coupons'=>['id','value','min_order_amount','usage_limit','used_count','is_active'],
            'return_requests'=>['id','order_id','user_id','status'],
            'return_request_items'=>['id','return_request_id','order_id','order_item_id','requested_quantity','approved_quantity','received_quantity','restock_quantity','requested_resolution'],
            'pos_carts'=>['id','cashier_user_id','customer_user_id','order_id','status'],
            'pos_cart_items'=>['id','pos_cart_id','product_id','product_variant_id','quantity','unit_price'],
            'pos_return_items'=>['id','order_refund_id','order_id','order_item_id','quantity','amount','restocked'],
            'pos_cash_shifts'=>['id','cashier_user_id','opening_cash','closing_cash_counted','expected_cash','cash_variance','closed_at'],
            'notification_dispatch_logs'=>['id','order_id','user_id','event','channel','status','sent_at','retry_of_id'],
            'notifications'=>['type','notifiable_id'],
            'analytics_daily_stats'=>['id','stat_date'],
            'analytics_events'=>['id','event_type','entity_type','entity_id','user_id'],
            'user_behaviors'=>['id','user_id','product_id','event'],
            'admin_activity_logs'=>['id','admin_user_id','type','action','subject_type','subject_id'],
            'users'=>['id','role_as','email_verified_at'],
            'customer_addresses'=>['id','user_id','is_default_shipping','is_default_billing'],
            'sessions'=>['user_id'],
        ];
        $result=['identity'=>['connection_id'=>(int)$identity['cid'],'server_fingerprint'=>hash_hmac('sha256',$identity['sid'],$key),'stat_date'=>$identity['stat_date']],'tables'=>[]];
        foreach($tables as $table) {
            $ident=g02Identifier($table);
            $pkStmt->execute([$table]);$pk=$pkStmt->fetchAll(PDO::FETCH_COLUMN);$pkStmt->closeCursor();
            $colStmt->execute([$table]);$cols=$colStmt->fetchAll(PDO::FETCH_ASSOC);$colStmt->closeCursor();
            $indexStmt->execute([$table]);$indexes=$indexStmt->fetchAll(PDO::FETCH_ASSOC);$indexStmt->closeCursor();
            if(isset($projection[$table]))foreach($projection[$table] as $column)g02Assert(in_array($column,array_column($cols,'COLUMN_NAME'),true),'SCHEMA_PROJECTION_'.$table.'_'.$column);
            $count=(int)$pdo->query('SELECT COUNT(*) FROM '.$ident)->fetchColumn();
            g02Assert($count<=5000,'TABLE_ROW_CAP_'.$table);
            $rowDigests=[];$semantic=[];
            $stmt=$pdo->query('SELECT * FROM '.$ident);
            while($row=$stmt->fetch(PDO::FETCH_ASSOC)) {
                $digest=g02Digest($row,$key);
                $rowKey=$pk?g02Digest(array_intersect_key($row,array_fill_keys($pk,true)),$key):$digest;
                $rowDigests[$rowKey][]=$digest;
                if(isset($projection[$table])) {
                    $safe=array_intersect_key($row,array_fill_keys($projection[$table],true));
                    foreach($projection[$table] as $column)g02Assert(array_key_exists($column,$safe),'PROJECTION_'.$table.'_'.$column);
                    $safe['_key']=$rowKey;
                    $meta=isset($row['meta'])?json_decode($row['meta'],true):[];
                    $immutable=match($table){'products'=>['quantity','updated_at'],'product_variants'=>['stock','updated_at'],'inventory_lots'=>['quantity_on_hand','updated_at'],'coupons'=>['used_count','updated_at'],default=>null};
                    if($immutable!==null)$safe['immutable_fingerprint']=g02Digest(array_diff_key($row,array_flip($immutable)),$key);
                    if($table==='notifications'){
                        $data=json_decode((string)$row['data'],true,512,JSON_THROW_ON_ERROR);
                        $safe['order_id']=$data['order_id']??null;$safe['notification_type']=$data['type']??null;
                    }
                    if($table==='admin_activity_logs'){$safe['audit_user_id']=$meta['user_id']??null;$safe['audit_order_id']=$meta['order_id']??null;}
                    if($table==='orders') {
                        $safe['shift_id']=$meta['pos_cash_shift_id']??null;
                        $safe['cashier_id']=$meta['cashier_user_id']??null;
                        $safe['coupon_counted']=isset($meta['coupon_usage']['counted_at']);
                        $safe['coupon_released']=isset($meta['coupon_usage']['released_at']);
                    }
                    if($table==='sessions') {
                        $decoded=base64_decode((string)$row['payload'],true);
                        g02Assert($decoded!==false,'SESSION_PAYLOAD_ENCODING');
                        $session=@unserialize($decoded,['allowed_classes'=>[Illuminate\Support\ViewErrorBag::class,Illuminate\Support\MessageBag::class]]);
                        g02Assert(is_array($session),'SESSION_PAYLOAD_FORMAT');
                        $errors=$session['errors']??null;
                        $safe['error_keys']=$errors instanceof Illuminate\Support\ViewErrorBag?$errors->getBag('default')->keys():[];
                        $safe['coupon_present']=isset($session['cart_coupon_code']);
                        $safe['credential_bound']=isset($session['flowra_web_credential_binding']);
                    }
                    if($table==='payments') $safe['cod_closure_reason']=$meta['cod_closure_reason']??null;
                    if($table==='order_items') $safe['lot_allocations']=$meta['inventory_lot_allocations']??[];
                    if($table==='analytics_events') $safe['economic_meta']=array_intersect_key($meta,array_flip(['grand_total','original_grand_total','refund_total','realized_cogs','profit_total','counts_as_purchase','order_id']));
                    if($table==='order_refunds') {
                        $allocation=isset($row['allocation'])?json_decode($row['allocation'],true):[];
                        $safe['shift_id']=$allocation['pos_cash_shift_id']??null;
                        $safe['allocation']=$allocation;
                    }
                    if($table==='notification_dispatch_logs') {
                        $safe['occurrence_fingerprint']=isset($meta['occurrence_key'])?hash_hmac('sha256',(string)$meta['occurrence_key'],$key):null;
                        $safe['outcome']=$meta['outcome']??null;
                    }
                    $semantic[]=$safe;
                }
            }
            $stmt->closeCursor();
            foreach($rowDigests as &$digests) sort($digests);unset($digests);ksort($rowDigests);
            $result['tables'][$table]=['count'=>$count,'schema_fingerprint'=>g02Digest(['columns'=>$cols,'indexes'=>$indexes,'pk'=>$pk],$key),'rows'=>$rowDigests,'semantic'=>$semantic];
        }
        $pdo->commit();
        return $result;
    } catch(Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        if($e instanceof RuntimeException&&str_starts_with($e->getMessage(),'G02_OBSERVER_STOP:'))throw $e;
        throw new RuntimeException('G02_OBSERVER_STOP:QUERY_OR_SNAPSHOT_FAILURE');
    }
}
