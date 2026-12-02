<?php
declare(strict_types=1);

// Runner-only setup; never included in the application checkout.
// No HTTP commerce action, order, cart, RMA, POS, provider or worker is invoked.
function requireCheck(bool $ok, string $marker): void {
    if (!$ok) {
        throw new RuntimeException('G02_GUARD:' . $marker);
    }
}
function cents(mixed $value): int {
    $v = (string) $value;
    requireCheck((bool) preg_match('/^\d+(?:\.\d{1,2})?$/D', $v), 'INVALID_MONEY');
    [$whole, $fraction] = array_pad(explode('.', $v, 2), 2, '');
    return ((int) $whole) * 100 + (int) str_pad($fraction, 2, '0');
}
function environmentGuard(): void {
    requireCheck(getenv('APP_ENV') === 'staging' && getenv('APP_DEBUG') === 'false', 'ENV');
    requireCheck(getenv('APP_URL') === 'http://app:8080', 'URL');
    requireCheck(getenv('DB_HOST') === 'mysql' && getenv('DB_USERNAME') === 'qa_g02', 'DB_ENDPOINT');
    requireCheck((bool) preg_match('/^dynamic_g02_[0-9]+_[0-9]+$/D', (string) getenv('DB_DATABASE')), 'DB_NAME');
    requireCheck(getenv('DB_DATABASE') === 'dynamic_g02_' . getenv('QA_RUN_ID') . '_' . getenv('QA_RUN_ATTEMPT'), 'DB_RUN_ID');
    requireCheck(!is_file('/app/.env'), 'NO_APP_ENV_FILE');
    foreach (['DATABASE_URL','PAYMOB_API_KEY','PAYMOB_SECRET_KEY','PAYMOB_PUBLIC_KEY','PAYMOB_HMAC_SECRET','PAYMOB_INTEGRATION_ID','PAYMOB_IFRAME_ID','QAS_MAILTRAP_USERNAME','QAS_MAILTRAP_PASSWORD','WHATSAPP_META_ACCESS_TOKEN','WHATSAPP_META_APP_SECRET','WHATSAPP_META_VERIFY_TOKEN','MAIL_USERNAME','MAIL_PASSWORD','AWS_ACCESS_KEY_ID','AWS_SECRET_ACCESS_KEY','GITHUB_TOKEN','GH_TOKEN','DEPLOY_REMOTE_SECRET'] as $key) {
        requireCheck((string) getenv($key) === '', 'NO_EXTERNAL_CREDENTIAL_' . $key);
    }
    requireCheck(getenv('MAIL_MAILER') === 'array' && getenv('OUTBOUND_LIVE_EMAIL_ENABLED') === 'false' && getenv('OUTBOUND_LIVE_WHATSAPP_ENABLED') === 'false' && getenv('QAS_MAILTRAP_ENABLED') === 'false', 'OUTBOUND_ENV');
    requireCheck(getenv('SESSION_DRIVER') === 'database' && getenv('QUEUE_CONNECTION') === 'database', 'SESSION_QUEUE');
}
function bootApplication(): void {
    environmentGuard();
    require '/app/vendor/autoload.php';
    $app = require '/app/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    requireCheck($app->environment('staging') && config('app.debug') === false && config('app.url') === 'http://app:8080', 'EFFECTIVE_APP');
    requireCheck(config('database.default') === 'mysql' && config('database.connections.mysql.host') === 'mysql' && config('database.connections.mysql.database') === getenv('DB_DATABASE') && config('database.connections.mysql.username') === 'qa_g02' && !config('database.connections.mysql.url'), 'EFFECTIVE_DB');
    requireCheck(config('session.driver') === 'database' && config('queue.default') === 'database' && config('cache.default') === 'file', 'EFFECTIVE_SESSION_QUEUE_CACHE');
    requireCheck(config('mail.default') === 'array' && config('outbound.live_email') === false && config('outbound.live_whatsapp') === false && config('outbound.qas_mailtrap.enabled') === false, 'EFFECTIVE_OUTBOUND');
    requireCheck(config('whatsapp.enabled') === false && config('whatsapp.queue.enabled') === false && config('deploy.enabled') === false, 'EFFECTIVE_WHATSAPP_DEPLOY');
    foreach (['api_key','secret_key','public_key','hmac_secret','integration_id','iframe_id'] as $key) {
        requireCheck(empty(config('services.paymob.' . $key)), 'EFFECTIVE_NO_PAYMOB_' . $key);
    }
    requireCheck(config('services.paymob.currency') === 'EGP', 'CURRENCY');
    $row = Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db, @@default_storage_engine AS engine, VERSION() AS version');
    requireCheck($row->db === getenv('DB_DATABASE') && $row->engine === 'InnoDB' && str_starts_with($row->version, '8.0.'), 'SERVER_IDENTITY');
    echo "EFFECTIVE_LARAVEL_ENV_DB_SESSION_QUEUE_OUTBOUND=PASS\n";
}
function commercialTables(): array {
    return ['orders','order_items','payments','order_refunds','cart_items','order_stock_reservations','return_requests','return_request_items','pos_carts','pos_cart_items','pos_cash_shifts','pos_return_items','notifications','notification_dispatch_logs','whatsapp_logs','jobs','failed_jobs','analytics_events','promotion_rules','sessions'];
}
function fixtureTables(): array {
    return ['categories','products','product_variants','inventory_lots','inventory_movements','inventory_lot_movements','coupons','users','customer_addresses','shipping_zones','shipping_zone_cities','shipping_rates'];
}
// Independent SELECT-only diagnostic; no seed is allowed if a prerequisite is absent.
function diagnoseSchema(): void {
    $db=(string)getenv('DB_DATABASE');
    requireCheck((bool)preg_match('/^dynamic_g02_[0-9]+_[0-9]+$/D',$db),'DIAG_DB_NAME');
    requireCheck($db==='dynamic_g02_'.getenv('QA_RUN_ID').'_'.getenv('QA_RUN_ATTEMPT'),'DIAG_RUN_ID');
    $pdo=new PDO('mysql:host=mysql;port=3306;dbname='.$db.';charset=utf8mb4','qa_g02_reader',(string)getenv('QA_READER_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec('SET SESSION TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    requireCheck($pdo->query('SELECT DATABASE()')->fetchColumn()===$db,'DIAG_DB_IDENTITY');
    $tables=array_values(array_unique(array_merge(commercialTables(),fixtureTables(),['migrations','roles','permissions','shipping_methods','website_settings'])));
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=? AND table_type=?');
    $missing=[];$firstFailure=null;
    foreach($tables as $table) {
        $stmt->execute([$table,'BASE TABLE']);
        $present=(int)$stmt->fetchColumn()===1;
        $stmt->closeCursor();
        echo 'TABLE_PRESENCE '.$table.'='.($present?'PRESENT':'MISSING').PHP_EOL;
        try {
            // Static allowlist only; reproduce the previous seed precheck query.
            $count=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
            if($table==='migrations') {
                requireCheck($count===146,'DIAG_MIGRATION_COUNT');
                echo 'MIGRATIONS_COUNT=146'.PHP_EOL;
            }
            if(!$present) throw new RuntimeException('G02_GUARD:DIAG_PRESENCE_MISMATCH');
        } catch(PDOException $e) {
            $state=(string)($e->errorInfo[0]??'');
            $native=(string)($e->errorInfo[1]??'');
            $state=preg_match('/^[A-Z0-9]{5}$/D',$state)?$state:'UNKNOWN';
            $native=preg_match('/^[0-9]{1,6}$/D',$native)?$native:'UNKNOWN';
            echo 'TABLE_QUERY_FAILURE table='.$table.' SQLSTATE='.$state.' MYSQL_ERRNO='.$native.PHP_EOL;
            $missing[]=$table;
            $firstFailure??=$table;
        }
    }
    if($firstFailure===null) verifySessionsSchema($pdo);
    $pdo->commit();
    if($firstFailure!==null) {
        echo 'FIRST_ALLOWLIST_QUERY_FAILURE='.$firstFailure.PHP_EOL;
        echo 'REQUIRED_TABLE_DIAGNOSTICS=FAIL'.PHP_EOL;
        throw new RuntimeException('G02_GUARD:SCHEMA_PREREQUISITE_STOP');
    }
    echo 'REQUIRED_TABLE_DIAGNOSTICS=PASS'.PHP_EOL;
}
// Owner-approved exception: framework-standard sessions table in this run's disposable DB only.
function provisionSessions(): void {
    $db=Illuminate\Support\Facades\DB::class;
    $schema=Illuminate\Support\Facades\Schema::class;
    requireCheck(config('session.driver')==='database' && config('session.table')==='sessions','SESSION_PROVISION_POLICY');
    requireCheck(!$schema::hasTable('sessions'),'FRESH_SESSIONS_ABSENT');
    $before=$db::table('migrations')->orderBy('id')->get()->toJson();
    requireCheck($db::table('migrations')->count()===146,'PROVISION_MIGRATION_COUNT_BEFORE');
    $schema::create('sessions', function (Illuminate\Database\Schema\Blueprint $table): void {
        $table->string('id')->primary();
        $table->foreignId('user_id')->nullable()->index();
        $table->string('ip_address',45)->nullable();
        $table->text('user_agent')->nullable();
        $table->longText('payload');
        $table->integer('last_activity')->index();
    });
    requireCheck($db::table('migrations')->orderBy('id')->get()->toJson()===$before,'MIGRATION_HISTORY_IMMUTABLE');
    requireCheck($db::table('sessions')->count()===0,'SESSIONS_EMPTY');
    echo 'APPLICATION_MIGRATIONS=146 HISTORY_UNCHANGED=PASS'.PHP_EOL;
    echo 'HARNESS_ONLY_SESSIONS_PROVISIONING=PASS table_count=1'.PHP_EOL;
}
function verifySessionsSchema(PDO $pdo): void {
    $columns=$pdo->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessions' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_NUM);
    $expected=[
        ['id','varchar(255)','NO',null,''],
        ['user_id','bigint unsigned','YES',null,''],
        ['ip_address','varchar(45)','YES',null,''],
        ['user_agent','text','YES',null,''],
        ['payload','longtext','NO',null,''],
        ['last_activity','int','NO',null,''],
    ];
    requireCheck($columns===$expected,'EXACT_SESSIONS_COLUMNS');
    $indexes=$pdo->query("SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessions' ORDER BY INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_NUM);
    $indexes=array_map(fn($r)=>[$r[0],(int)$r[1],(int)$r[2],$r[3]],$indexes);
    requireCheck($indexes===[['PRIMARY',0,1,'id'],['sessions_last_activity_index',1,1,'last_activity'],['sessions_user_id_index',1,1,'user_id']],'EXACT_SESSIONS_INDEXES');
    requireCheck($pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessions'")->fetchColumn()==='InnoDB','SESSION_ENGINE');
    requireCheck((int)$pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='sessions'")->fetchColumn()===0,'SESSION_NO_UNEXPECTED_FK');
    echo 'INDEPENDENT_EXACT_SESSION_SCHEMA=PASS columns=6 indexes=3 engine=InnoDB'.PHP_EOL;
}
function verifyFreshConnections(): void {
    environmentGuard();
    $db=(string)getenv('DB_DATABASE');
    $dsn='mysql:host=mysql;port=3306;dbname='.$db.';charset=utf8mb4';
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
    $connections=[new PDO($dsn,'qa_g02',(string)getenv('DB_PASSWORD'),$options),new PDO($dsn,'qa_g02',(string)getenv('DB_PASSWORD'),$options),new PDO($dsn,'qa_g02_reader',(string)getenv('QA_READER_PASSWORD'),$options)];
    $ids=[];$servers=[];
    foreach($connections as $connection) {
        $connection->exec('SET SESSION TRANSACTION READ ONLY');
        $connection->beginTransaction();
        $row=$connection->query('SELECT CONNECTION_ID() AS cid, @@server_uuid AS sid, DATABASE() AS db')->fetch(PDO::FETCH_ASSOC);
        requireCheck($row['db']===$db,'FRESH_CONNECTION_DB');
        $ids[]=$row['cid'];$servers[]=$row['sid'];
    }
    requireCheck(count(array_unique($ids))===3 && count(array_unique($servers))===1,'FRESH_DISTINCT_CONNECTIONS');
    foreach($connections as $connection) requireCheck($connection->inTransaction(),'FRESH_CONNECTION_TX');
    foreach($connections as $connection) $connection->commit();
    echo 'FRESH_INDEPENDENT_CONNECTIONS=PASS connections=3 overlapping_readonly_transactions=3'.PHP_EOL;
}
function seedFixtures(): void {
    $db = Illuminate\Support\Facades\DB::class;
    foreach (array_merge(commercialTables(), fixtureTables()) as $table) {
        echo 'SEED_PRECHECK_TABLE='.$table.PHP_EOL;
        requireCheck($db::table($table)->count() === 0, 'EMPTY_BEFORE_' . $table);
    }
    requireCheck($db::table('migrations')->count() === 146, 'MIGRATION_COUNT');
    if(getenv('QA_G02_EXECUTION_APPROVED')==='true') requireCheck(strlen((string)getenv('QA_FIXTURE_PASSWORD_KEY'))>=48,'EPHEMERAL_FIXTURE_KEY');
    $prefix = 'QA-G02-' . getenv('QA_RUN_ID') . '-' . getenv('QA_RUN_ATTEMPT');
    $manifest = $db::transaction(function () use ($db, $prefix) {
        $ids = [];
        echo 'FIXTURE_SETUP_STAGE=category'.PHP_EOL;
        $category = App\Models\Category::create([
            'name'=>$prefix,'slug'=>strtolower($prefix),'description'=>'Synthetic G02 fixture',
            'meta_title'=>$prefix,'meta_keyword'=>'g02','meta_description'=>'Synthetic fixture only','status'=>false,
        ]);
        $ids['category'] = $category->id;
        $spec = ['S'=>[1,'50.00','20.00'],'V'=>[1,'75.25','30.00'],'C'=>[2,'40.00','15.00'],'D'=>[1,'120.00','50.00'],'P'=>[2,'80.00','35.00']];
        foreach ($spec as $key=>[$qty,$price,$cost]) {
            echo 'FIXTURE_SETUP_STAGE=product'.PHP_EOL;
            $product = App\Models\Product::create([
                'name'=>$prefix.'-'.$key,'slug'=>strtolower($prefix.'-'.$key),'sku'=>$prefix.'-'.$key,
                'category_id'=>$category->id,'base_price'=>$price,'cost_price'=>$cost,'inventory_cost_price'=>$cost,
                'quantity'=>0,'has_variants'=>$key==='V','status'=>true,'stock_status'=>'in_stock','is_featured'=>false,
            ]);
            echo 'FIXTURE_SETUP_STAGE=variant'.PHP_EOL;
            $variant = $key==='V' ? App\Models\ProductVariant::create([
                'product_id'=>$product->id,'sku'=>$prefix.'-V1','price'=>$price,'cost_price'=>$cost,
                'inventory_cost_price'=>$cost,'stock'=>0,'is_default'=>true,'status'=>true,
            ]) : null;
            // Supported inventory adjustment, not a purchase or a commercial sale.
            echo 'FIXTURE_SETUP_STAGE=inventory_adjustment'.PHP_EOL;
            $movement = app(App\Services\Commerce\InventoryService::class)->increase(
                $product,$variant,$qty,App\Models\InventoryMovement::TYPE_ADJUSTMENT,
                ['unit_cost'=>$cost,'reason'=>$prefix.' initial synthetic fixture']
            );
            $lot = App\Models\InventoryLot::where('source_inventory_movement_id',$movement->id)->sole();
            requireCheck((int)$lot->quantity_on_hand===$qty && cents($lot->unit_cost)===cents($cost),'LOT_'.$key);
            $ids['products'][$key] = ['product_id'=>$product->id,'variant_id'=>$variant?->id,'lot_id'=>$lot->id,'movement_id'=>$movement->id,'quantity'=>$qty,'unit_price_cents'=>cents($price),'unit_cost_cents'=>cents($cost)];
        }
        echo 'FIXTURE_SETUP_STAGE=coupon'.PHP_EOL;
        $coupon = App\Models\Coupon::create([
            'name'=>$prefix,'code'=>$prefix,'type'=>App\Models\Coupon::TYPE_FIXED,'value'=>'5.00','usage_limit'=>1,
            'used_count'=>0,'is_active'=>true,'min_order_amount'=>'40.00',
        ]);
        requireCheck($coupon->isUsable() && cents($coupon->calculateDiscount(40))===500,'COUPON');
        $ids['coupon'] = $coupon->id;
        echo 'FIXTURE_SETUP_STAGE=roles'.PHP_EOL;
        app(App\Services\Auth\AuthorizationService::class)->syncDefaults();
        $role = App\Models\Role::where('slug','operations_manager')->sole();
        foreach (['A','B','O'] as $persona) {
            echo 'FIXTURE_SETUP_STAGE=user'.PHP_EOL;
            $user = App\Models\User::create([
                'name'=>$prefix.'-'.$persona,'email'=>strtolower($prefix.'-'.$persona).'@example.invalid',
                'password'=>getenv('QA_G02_EXECUTION_APPROVED')==='true' ? hash_hmac('sha256','g02-'.$persona,(string)getenv('QA_FIXTURE_PASSWORD_KEY')) : bin2hex(random_bytes(24)),'role_as'=>$persona==='O'?1:0,
            ]);
            $user->forceFill(['email_verified_at'=>now()])->save();
            requireCheck($user->email_verified_at !== null,'VERIFIED_'.$persona);
            if ($persona === 'O') {
                $user->roles()->sync([$role->id]);
                requireCheck($user->hasRole('operations_manager') && !$user->isSuperAdmin(),'OPERATOR_ROLE');
                foreach (['orders.manage','delivery.manage','pos.manage','pos.return','inventory.manage'] as $permission) {
                    requireCheck($user->hasPermission($permission),'OPERATOR_'.$permission);
                }
            } else {
                requireCheck(!$user->isLegacyAdmin() && $user->roles()->count()===0,'CUSTOMER_ROLE_'.$persona);
                echo 'FIXTURE_SETUP_STAGE=address'.PHP_EOL;
                $address = $user->addresses()->create([
                    'label'=>'Synthetic only','recipient_name'=>$prefix.'-'.$persona,'phone'=>'00000000000',
                    'address_line_1'=>'Non-deliverable synthetic fixture','city'=>'QA G02 City','country'=>'Egypt',
                    'is_default_shipping'=>true,'is_default_billing'=>true,
                ]);
                $ids['addresses'][$persona] = $address->id;
            }
            $ids['users'][$persona] = $user->id;
        }
        echo 'FIXTURE_SETUP_STAGE=shipping'.PHP_EOL;
        $standard = App\Models\ShippingMethod::where('code','standard_shipping')->where('is_active',true)->sole();
        $pickup = App\Models\ShippingMethod::where('code','store_pickup')->where('is_active',true)->sole();
        $zone = App\Models\ShippingZone::create(['code'=>$prefix,'name'=>'Synthetic G02 Zone','country_code'=>'EG','country_name'=>'Egypt','is_active'=>true,'priority'=>1]);
        $shipping = app(App\Services\Commerce\ShippingService::class);
        $city = App\Models\ShippingZoneCity::create(['shipping_zone_id'=>$zone->id,'country_code'=>'EG','name'=>'QA G02 City','normalized_name'=>$shipping->normalizeCity('QA G02 City')]);
        $rate = App\Models\ShippingRate::create(['shipping_method_id'=>$standard->id,'shipping_zone_id'=>$zone->id,'amount'=>'50.00','threshold_basis'=>App\Models\ShippingRate::BASIS_BEFORE_DISCOUNTS,'is_active'=>true]);
        // Isolated setup-only settings; COD is the only approved payment path.
        foreach (['payment_cod_enabled'=>'1','payment_online_enabled'=>'0','payment_bank_transfer_enabled'=>'0'] as $key=>$value) {
            App\Models\WebsiteSetting::setValue($key,$value,'payment');
        }
        echo 'FIXTURE_SETUP_STAGE=settings'.PHP_EOL;
        $settings = app(App\Services\Commerce\StoreSettingsService::class)->all();
        requireCheck((string)$settings['payment_cod_enabled']==='1' && (string)$settings['payment_online_enabled']==='0' && (string)$settings['payment_bank_transfer_enabled']==='0' && (string)$settings['whatsapp_enabled']==='0','ISOLATED_PAYMENT_SETTINGS');
        // Read-only shipping-service calculation; no cart/session/checkout route.
        echo 'FIXTURE_SETUP_STAGE=shipping_quote'.PHP_EOL;
        $quote = $shipping->quote('standard_shipping','QA G02 City','Egypt',120);
        $pick = $shipping->quote('store_pickup','QA G02 City','Egypt',50);
        requireCheck(cents($quote['amount'])===5000 && cents($pick['amount'])===0 && (int)$quote['rate_id']===$rate->id && (int)$pick['method_id']===$pickup->id,'SHIPPING_CALCULATION');
        $ids['shipping']=['method'=>$standard->id,'pickup'=>$pickup->id,'zone'=>$zone->id,'city'=>$city->id,'rate'=>$rate->id,'fee_cents'=>5000,'pickup_cents'=>0];
        $ids['operator_role'] = $role->id;
        foreach (commercialTables() as $table) {
            requireCheck($db::table($table)->count()===0,'NO_COMMERCIAL_WRITE_'.$table);
        }
        $expected = ['categories'=>1,'products'=>5,'product_variants'=>1,'inventory_lots'=>5,'inventory_movements'=>5,'inventory_lot_movements'=>5,'coupons'=>1,'users'=>3,'customer_addresses'=>2,'shipping_zones'=>1,'shipping_zone_cities'=>1,'shipping_rates'=>1];
        foreach ($expected as $table=>$count) {
            requireCheck($db::table($table)->count()===$count,'FIXTURE_CAP_'.$table);
        }
        return $ids;
    });
    echo "FIXTURE_MANIFEST=" . json_encode($manifest,JSON_THROW_ON_ERROR) . "\n";
    echo "FIXTURE_SETUP_TRANSACTION_COMMITTED=PASS\n";
}
function reconcileReadOnly(): void {
    $db=(string)getenv('DB_DATABASE');
    requireCheck((bool)preg_match('/^dynamic_g02_[0-9]+_[0-9]+$/D',$db),'RECON_DB');
    $pdo=new PDO('mysql:host=mysql;port=3306;dbname='.$db.';charset=utf8mb4','qa_g02_reader',(string)getenv('QA_READER_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec('SET SESSION TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    requireCheck($pdo->query('SELECT DATABASE()')->fetchColumn()===$db,'RECON_IDENTITY');
    $expected=['categories'=>1,'products'=>5,'product_variants'=>1,'inventory_lots'=>5,'inventory_movements'=>5,'inventory_lot_movements'=>5,'coupons'=>1,'users'=>3,'customer_addresses'=>2,'shipping_zones'=>1,'shipping_zone_cities'=>1,'shipping_rates'=>1,'migrations'=>146];
    foreach(commercialTables() as $table) $expected[$table]=0;
    $expected['sessions']=(int)(getenv('QA_EXPECTED_SESSIONS')?:0);
    requireCheck(in_array($expected['sessions'],[0,1],true),'RECON_SESSION_CAP');
    foreach($expected as $table=>$count) {
        requireCheck((int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn()===$count,'RECON_COUNT_'.$table);
    }
    $rows=$pdo->query('SELECT p.id AS product_id,p.sku,p.has_variants,p.quantity,p.base_price,p.inventory_cost_price,v.id AS variant_id,v.stock,v.price AS variant_price,v.inventory_cost_price AS variant_cost,l.id AS lot_id,l.initial_quantity,l.quantity_on_hand,l.unit_cost,m.quantity_change AS movement_qty,m.balance_after AS movement_balance,lm.quantity_change AS lot_movement_qty,lm.balance_after AS lot_movement_balance FROM products p LEFT JOIN product_variants v ON v.product_id=p.id JOIN inventory_lots l ON l.product_id=p.id AND (l.product_variant_id <=> v.id) JOIN inventory_movements m ON m.id=l.source_inventory_movement_id JOIN inventory_lot_movements lm ON lm.inventory_lot_id=l.id AND lm.inventory_movement_id=m.id ORDER BY p.id')->fetchAll(PDO::FETCH_ASSOC);
    $spec=['S'=>[1,5000,2000],'V'=>[1,7525,3000],'C'=>[2,4000,1500],'D'=>[1,12000,5000],'P'=>[2,8000,3500]];
    requireCheck(count($rows)===5,'RECON_LOT_COUNT');
    $seen=[];$units=0;$cost=0;
    foreach($rows as $r) {
        $key=substr($r['sku'],-1);
        requireCheck(isset($spec[$key])&&!isset($seen[$key]),'RECON_SKU');
        [$qty,$price,$unitCost]=$spec[$key];
        requireCheck((int)$r['has_variants']===($key==='V'?1:0),'RECON_VARIANT_'.$key);
        requireCheck(($key==='V'?(int)$r['stock']:(int)$r['quantity'])===$qty,'RECON_STOCK_'.$key);
        requireCheck(cents($key==='V'?$r['variant_price']:$r['base_price'])===$price,'RECON_PRICE_'.$key);
        requireCheck(cents($key==='V'?$r['variant_cost']:$r['inventory_cost_price'])===$unitCost && cents($r['unit_cost'])===$unitCost,'RECON_COST_'.$key);
        foreach(['initial_quantity','quantity_on_hand','movement_qty','movement_balance','lot_movement_qty','lot_movement_balance'] as $f) requireCheck((int)$r[$f]===$qty,'RECON_'.$key.'_'.$f);
        $seen[$key]=true;$units+=$qty;$cost+=$qty*$unitCost;
    }
    requireCheck($units===7&&$cost===20000,'RECON_TOTALS');
    $coupon=$pdo->query('SELECT value,usage_limit,used_count,is_active FROM coupons')->fetch(PDO::FETCH_ASSOC);
    requireCheck(cents($coupon['value'])===500&&(int)$coupon['usage_limit']===1&&(int)$coupon['used_count']===0&&(int)$coupon['is_active']===1,'RECON_COUPON');
    requireCheck((int)$pdo->query("SELECT COUNT(*) FROM users WHERE email_verified_at IS NOT NULL AND email LIKE '%@example.invalid'")->fetchColumn()===3,'RECON_USERS');
    requireCheck((int)$pdo->query('SELECT COUNT(*) FROM users WHERE role_as=1')->fetchColumn()===1,'RECON_OPERATOR_COUNT');
    requireCheck(cents($pdo->query('SELECT amount FROM shipping_rates')->fetchColumn())===5000,'RECON_SHIP');
    $pdo->commit();
    echo "INDEPENDENT_READONLY_RECONCILIATION=PASS units=7 inventory_cost_cents=20000 commerce_rows=0 session_rows=".$expected['sessions']."\n";
    echo "WRITE_CAP_BASELINE=" . json_encode($expected,JSON_THROW_ON_ERROR) . "\n";
}
$mode=$argv[1]??'';
try {
    if ($mode==='diagnose') {
        diagnoseSchema();
    } elseif ($mode==='connections') {
        verifyFreshConnections();
    } elseif ($mode==='reconcile') {
        reconcileReadOnly();
    } else {
        requireCheck(in_array($mode,['preflight','seed','provision'],true),'MODE');
        bootApplication();
        if ($mode==='provision') provisionSessions();
        if ($mode==='seed') seedFixtures();
    }
} catch (Throwable $e) {
    // Do not expose credentials, SQL bindings, contact data or stack traces.
    if($e instanceof PDOException) {
        $state=(string)($e->errorInfo[0]??'');
        $native=(string)($e->errorInfo[1]??'');
        echo 'SAFE_SQLSTATE='.(preg_match('/^[A-Z0-9]{5}$/D',$state)?$state:'UNKNOWN').' MYSQL_ERRNO='.(preg_match('/^[0-9]{1,6}$/D',$native)?$native:'UNKNOWN').PHP_EOL;
    }
    $message=$e->getMessage();
    fwrite(STDERR,'G02_SETUP_STOP mode='.$mode.' class='.get_class($e).(str_starts_with($message,'G02_GUARD:')?' '.$message:'').PHP_EOL);
    exit(1);
}
