<?php
declare(strict_types=1);
require_once '/app/vendor/autoload.php';
require_once __DIR__.'/commerce-observer.php';
require_once __DIR__.'/commerce-statement-audit.php';
require_once __DIR__.'/commerce-scenarios.php';

function g02Stage(string $stage): void {
    $GLOBALS['g02_stage']=$stage;
    echo 'G02_STAGE='.$stage.PHP_EOL;
}
function g02ReadJson(string $path,string $label): array {
    ck(is_file($path)&&is_readable($path),$label.'_READABLE');
    $raw=file_get_contents($path);
    ck(is_string($raw)&&strlen($raw)>0&&strlen($raw)<=131072,$label.'_READ');
    $value=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    ck(is_array($value),$label.'_JSON_ARRAY');
    echo $label.'_READABILITY=PASS'.PHP_EOL;
    return $value;
}

final class G02Runtime {
    use G02Scenarios;
    public array $plan,$manifest,$s,$baseline;
    private PDO $observer;
    private array $handles=[],$budgets=[],$caseStart=[],$caseDelta=[],$hist=[],$counters=[],$auditBase=[],$auditEvents=[];
    private int $total=0;private string $case='AUTH';
    public function __construct(array $p,array $m){
        $this->plan=$p;$this->manifest=$m;
        ck($p['status']==='PREPARED_NOT_AUTHORIZED_TO_EXECUTE'&&$p['application_sha']==='461eb103aca28ff12e3f2a7f9c7093fad49ece84'&&$p['origin']==='http://app:8080','PLAN_IDENTITY');
        ck(getenv('QA_G02_EXECUTION_APPROVED')==='true'&&getenv('QA_APPROVAL_CHECKPOINT')==='7360218925'&&getenv('QA_RUN_ATTEMPT')==='1','OWNER_SCOPE');
        ck(strlen((string)getenv('QA_FIXTURE_PASSWORD_KEY'))>=48,'FIXTURE_KEY');
        g02Stage('OBSERVER_CONNECT');
        $this->observer=conn('observer');
        g02Stage('BASELINE_SNAPSHOT');
        $this->s=g02ReadOnlySnapshot();$this->baseline=$this->s;$this->validateBaseline();
        g02Stage('OBSERVER_LOCK_PROBE');
        probeObserver((int)$m['products']['S']['product_id']);
        g02Stage('OBSERVER_POST_PROBE_SNAPSHOT');
        $after=g02ReadOnlySnapshot();ck(snapshotDelta($this->s,$after)===[],'PROBE_MUTATED_DB');$this->s=$after;
        g02Stage('STATEMENT_VISIBILITY');
        $this->auditBase=g02ReadJson('/run-statement-baseline.json','STATEMENT_BASELINE');
        ck(isset($this->auditBase['server'],$this->auditBase['anchor'],$this->auditBase['summary'])&&is_int($this->auditBase['anchor']),'AUDIT_BASELINE_FIELDS');
        auditSelfTest();
        $this->auditBase['probes']=auditProbeConnections();
        // Preflight-only attempted writes: one rejected read-only UPDATE and one zero-row UPDATE
        // rolled back; neither changes any row, creates a fixture, nor invokes a commercial route.
        auditNegativeProbes((int)$m['products']['S']['product_id']);
        $after=g02ReadOnlySnapshot();ck(snapshotDelta($this->s,$after)===[],'AUDIT_PROBE_MUTATED_DB');$this->s=$after;
        $evidence=auditComplete($this->observer,$this->auditBase,$this->s['tables']);
        $this->hist=$evidence['mutations'];$this->auditEvents=$evidence['events'];$this->counters=$evidence['summary'];
        $inserts=count(array_filter($this->hist,fn($r)=>$r['table']==='products'&&$r['verb']==='insert'&&$r['affected']===1&&$r['errno']===0));
        $failed=count(array_filter($this->hist,fn($r)=>$r['table']==='products'&&$r['verb']==='update'&&$r['affected']===0&&$r['errno']===1792));
        $zero=count(array_filter($this->hist,fn($r)=>$r['table']==='products'&&$r['verb']==='update'&&$r['affected']===0&&$r['errno']===0));
        echo 'AUDIT_PREFLIGHT_COUNTS product_inserts='.$inserts.' rejected_updates='.$failed.' zero_row_updates='.$zero.PHP_EOL;
        ck($inserts===5&&$failed===1&&$zero>=1,'AUDIT_FIXTURE_AND_NEGATIVE_EVIDENCE');
        echo 'STATEMENT_VISIBILITY_PREFLIGHT=PASS'.PHP_EOL;
        g02Stage('HTTP_HANDLES');
        foreach(['A','B','O'] as $a){$h=curl_init();ck($h!==false,'CURL_HANDLE');curl_setopt_array($h,[CURLOPT_COOKIEFILE=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>25,CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTP,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTP]);$this->handles[$a]=$h;}
        echo "COMMERCE_PREFLIGHT=PASS snapshot_identity_and_statement_visibility=PASS\n";
    }
    private function validateBaseline(): void {
        $b=$this->s;$m=$this->manifest;
        $counts=['categories'=>1,'products'=>5,'product_variants'=>1,'inventory_lots'=>5,'inventory_movements'=>5,'inventory_lot_movements'=>5,'coupons'=>1,'users'=>3,'customer_addresses'=>2,'shipping_zones'=>1,'shipping_zone_cities'=>1,'shipping_rates'=>1,'migrations'=>146,'sessions'=>0,'orders'=>0,'order_items'=>0,'payments'=>0,'order_refunds'=>0,'cart_items'=>0,'return_requests'=>0,'return_request_items'=>0,'pos_carts'=>0,'pos_cart_items'=>0,'pos_return_items'=>0,'pos_cash_shifts'=>0,'notifications'=>0,'notification_dispatch_logs'=>0,'analytics_events'=>0,'user_behaviors'=>0,'admin_activity_logs'=>0,'analytics_daily_stats'=>0];
        foreach($counts as $t=>$n)ck(nr($b,$t)===$n,'BASELINE_'.$t);
        foreach($this->plan['global_invariants']['zero_tables'] as $t)ck(nr($b,$t)===0,'BASELINE_'.$t);
        $spec=['S'=>[1,5000,2000],'V'=>[1,7525,3000],'C'=>[2,4000,1500],'D'=>[1,12000,5000],'P'=>[2,8000,3500]];
        foreach($spec as $k=>[$qty,$price,$cost]){$x=$m['products'][$k];$p=one($b,'products',['id'=>$x['product_id']]);$v=$k==='V'?one($b,'product_variants',['id'=>$x['variant_id'],'product_id'=>$x['product_id']]):null;$l=one($b,'inventory_lots',['id'=>$x['lot_id'],'product_id'=>$x['product_id'],'product_variant_id'=>$x['variant_id']]);ck((int)($v?$v['stock']:$p['quantity'])===$qty&&money($v?$v['price']:$p['base_price'])===$price&&money($v?$v['inventory_cost_price']:$p['inventory_cost_price'])===$cost&&(int)$l['quantity_on_hand']===$qty&&money($l['unit_cost'])===$cost,'MANIFEST_'.$k);}
        foreach(['A','B','O'] as $a){$u=one($b,'users',['id'=>$m['users'][$a]]);ck((int)$u['role_as']===($a==='O'?1:0)&&$u['email_verified_at']!==null,'ACTOR_'.$a);}
        $c=one($b,'coupons',['id'=>$m['coupon']]);ck((int)$c['used_count']===0&&(int)$c['usage_limit']===1&&money($c['value'])===500,'COUPON_BASELINE');
    }
    public function beginCase(string $c): void {g02Stage('CASE_'.$c);$this->case=$c;$this->caseStart=$this->s;$this->caseDelta=[];echo 'G02_CASE_START='.$c.PHP_EOL;}
    private function owner(string $actor): int{return (int)$this->manifest['users'][$actor];}
    private function session(string $a):array{return one($this->s,'sessions',['user_id'=>$this->owner($a)]);}
    private function assertActor(string $a): void {if($this->case==='AUTH')return;ck($this->session($a)['credential_bound'],'SESSION_BINDING_'.$a);}
    private function path(string $action,string $actor,array $bind,array $body): array {
        $a=$this->plan['actions'][$action]??[];$cap=$this->plan['cases'][$this->case]['actions'][$action]??0;
        ck($cap>0&&in_array($actor,$a['actors']??[],true),'ROUTE_ACTOR');
        $key=$this->case.':'.$action;$used=$this->budgets[$key]??0;
        ck($used<$cap&&$this->total<75,'REQUEST_CAP');
        preg_match_all('/\{([A-Za-z]+)\}/',$a['path'],$m);ck(count($bind)===count($m[1]),'BIND_COUNT');
        foreach($m[1] as $name)ck(isset($bind[$name])&&is_int($bind[$name])&&$bind[$name]>0,'BIND_ID');
        ck(!array_diff(array_keys($body),$a['fields']??[])&&!array_diff($a['required']??[],array_keys($body)),'PAYLOAD_FIELDS');
        $this->assertActor($actor);
        foreach($bind as $k=>$v){
            if($k==='product')ck(in_array($v,array_column($this->manifest['products'],'product_id'),true),'FIXTURE_PRODUCT');
            elseif($k==='cartItem')one($this->s,'cart_items',['id'=>$v,'user_id'=>$this->owner($actor)]);
            elseif($k==='order'){ $o=one($this->s,'orders',['id'=>$v]);if($actor!=='O')ck((int)$o['user_id']===$this->owner($actor),'ORDER_OWNER'); }
            elseif($k==='returnRequest')one($this->s,'return_requests',['id'=>$v]);
            elseif($k==='posCart')one($this->s,'pos_carts',['id'=>$v,'cashier_user_id'=>$this->owner('O'),'status'=>'open']);
            elseif($k==='posCashShift')one($this->s,'pos_cash_shifts',['id'=>$v,'cashier_user_id'=>$this->owner('O'),'closed_at'=>null]);
            elseif($k==='user')ck(in_array($v,[$this->owner('A'),$this->owner('B')],true),'POS_CUSTOMER');
            else ck(false,'UNKNOWN_BIND');
        }
        if(in_array($action,['cart_add','cart_patch'],true)){ck(in_array($body['quantity'],[1,2],true)&&($this->case==='A04'||$body['quantity']===1),'QUANTITY');if(isset($body['variant_id']))ck($body['variant_id']===$this->manifest['products']['V']['variant_id'],'VARIANT_ID');}
        if(in_array($action,['quote','checkout'],true))ck($body['delivery_method']===($this->case==='D'?'standard_shipping':'store_pickup')&&$body['shipping_city']==='QA G02 City'&&$body['shipping_country']==='Egypt','DELIVERY');
        if($action==='checkout')ck($body['payment_method']==='cash_on_delivery'&&$body['billing_same_as_shipping']===true&&$body['customer_email']===$this->email($actor)&&$body['customer_phone']==='00000000000'&&strlen($body['quote_reference'])<=2048&&strlen($body['quote_reference'])>0,'CHECKOUT_PAYLOAD');
        if($action==='coupon_apply')ck($body['coupon_code']===$this->prefix(),'COUPON_CODE');
        if($action==='status')ck($body['status']==='processing','STATUS_VALUE');
        if($action==='delivery')ck($body['delivery_status']===['shipped','out_for_delivery','delivered'][$used],'DELIVERY_SEQUENCE');
        if($action==='rma_create'){ck(count($body['items'])===1,'RMA_ONE_ITEM');$i=$body['items'][0];one($this->s,'order_items',['id'=>$i['order_item_id'],'order_id'=>$bind['order']]);ck($i['quantity']===1&&$i['reason_code']==='changed_mind'&&$i['requested_resolution']==='refund','RMA_ITEM');}
        if(in_array($action,['rma_approve','rma_receive'],true)){foreach($action==='rma_approve'?['approved_quantities']:['received_quantities','restock_quantities'] as $f){ck(count($body[$f])===1&&reset($body[$f])===1,'RMA_QTY');one($this->s,'return_request_items',['id'=>array_key_first($body[$f]),'return_request_id'=>$bind['returnRequest']]);}}
        if($action==='rma_complete')ck($body['refund_amount']===($this->case==='D'?'120.00':'80.00'),'RMA_REFUND');
        if($action==='pos_checkout')ck($body['payment_method']==='pos_cash'&&$body['cash_received']==='80.00','POS_CASH');
        if($action==='pos_return'){ck(count($body['items'])===1&&reset($body['items'])===1,'POS_RETURN_QTY');one($this->s,'order_items',['id'=>array_key_first($body['items']),'order_id'=>$bind['order']]);ck((bool)preg_match('/^[0-9a-f-]{36}$/D',$body['pos_return_idempotency_key']),'RETURN_UUID');}
        if($action==='shift_open')ck($body['opening_cash']==='100.00','SHIFT_OPEN');
        if($action==='shift_close')ck(in_array($body['closing_cash_counted'],['100.00','180.00'],true),'SHIFT_CLOSE');
        $path=preg_replace_callback('/\{([A-Za-z]+)\}/',fn($m)=>(string)$bind[$m[1]],$a['path']);
        $this->budgets[$key]=$used+1;$this->total++;return [$a['method'],$path];
    }
    private function prefix(): string{return 'QA-G02-'.getenv('QA_RUN_ID').'-'.getenv('QA_RUN_ATTEMPT');}
    private function email(string $a): string{return strtolower($this->prefix().'-'.$a).'@example.invalid';}
    private function csrfCookie(string $a): string {
        foreach(curl_getinfo($this->handles[$a],CURLINFO_COOKIELIST)?:[] as $c){$parts=explode("\t",$c);if(count($parts)===7&&$parts[5]==='XSRF-TOKEN')return rawurldecode($parts[6]);}
        throw new RuntimeException('G02_STOP:CSRF_COOKIE_'.$a);
    }
    private function configure(string $action,string $actor,array $bind,array $body,bool $json): CurlHandle {
        [$method,$path]=$this->path($action,$actor,$bind,$body);$h=$this->handles[$actor];$headers=['Accept: '.($json?'application/json':'text/html'),'Origin: http://app:8080','Referer: http://app:8080/login'];
        if($method!=='GET'&&$action!=='login_post')$headers[]='X-XSRF-TOKEN: '.$this->csrfCookie($actor);
        $payload=$method==='GET'?null:($action==='login_post'?http_build_query($body):json_encode($body?:new stdClass,JSON_THROW_ON_ERROR));
        if($method!=='GET')$headers[]='Content-Type: '.($action==='login_post'?'application/x-www-form-urlencoded':'application/json');
        curl_setopt_array($h,[CURLOPT_URL=>'http://app:8080'.$path,CURLOPT_HTTPHEADER=>$headers,CURLOPT_HEADER=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_NOBODY=>false]);
        return $h;
    }
    private function response(CurlHandle $h,string|false $raw): array {
        ck($raw!==false&&curl_errno($h)===0,'TRANSPORT');$status=(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE);$size=(int)curl_getinfo($h,CURLINFO_HEADER_SIZE);
        ck($status>=200&&$status<500&&!in_array($status,[401,403,404,419,429],true),'HTTP_STATUS_'.$status);
        $headers=substr($raw,0,$size);$body=substr($raw,$size);$location=null;
        if(preg_match('/^location:\s*(.*?)\r?$/mi',$headers,$m)){$url=parse_url(trim($m[1]));ck($url!==false&&(!isset($url['host'])||($url['host']==='app'&&($url['port']??80)===8080&&($url['scheme']??'http')==='http'))&&!isset($url['user']),'REDIRECT_ORIGIN');$location=$url['path']??'/';}
        $data=json_decode($body,true);return ['status'=>$status,'location'=>$location,'data'=>is_array($data)?$data:[],'body'=>$body];
    }
    private function allow(string $action,bool $rejected=false): array {
        $common=['sessions'];if($rejected)return $common;
        $a=match($action){
            'login_get','login_post','coupon_apply','coupon_remove','quote'=>[],
            'cart_add','cart_delete'=>['cart_items','user_behaviors','analytics_events'],
            'cart_patch'=>['cart_items'],
            'checkout_get'=>['user_behaviors','analytics_events'],
            'checkout'=>['cart_items','orders','order_items','payments','products','product_variants','inventory_lots','inventory_movements','inventory_lot_movements','coupons','user_behaviors','analytics_events','notifications'],
            'cancel'=>['orders','order_items','payments','products','product_variants','inventory_lots','inventory_movements','inventory_lot_movements','coupons','notifications','notification_dispatch_logs','analytics_events','analytics_daily_stats'],
            'status','delivery'=>['orders','order_items','payments','notifications','notification_dispatch_logs','admin_activity_logs','analytics_events','analytics_daily_stats'],
            'rma_create'=>['return_requests','return_request_items','admin_activity_logs'],
            'rma_approve'=>['return_requests','return_request_items','admin_activity_logs'],
            'rma_receive'=>['return_requests','return_request_items','orders','order_items','products','inventory_lots','inventory_movements','inventory_lot_movements','admin_activity_logs','analytics_events','analytics_daily_stats'],
            'rma_complete'=>['return_requests','orders','order_items','payments','order_refunds','admin_activity_logs','notifications','notification_dispatch_logs','analytics_events','analytics_daily_stats'],
            'pos_index'=>['pos_carts'],
            'shift_open','shift_close'=>['pos_cash_shifts','admin_activity_logs'],
            'pos_attach'=>['pos_carts','admin_activity_logs'],
            'pos_add'=>['pos_cart_items'],
            'pos_checkout'=>['pos_carts','pos_cart_items','orders','order_items','payments','products','inventory_lots','inventory_movements','inventory_lot_movements','analytics_events','analytics_daily_stats','admin_activity_logs'],
            'pos_return'=>['orders','order_items','payments','order_refunds','pos_return_items','products','inventory_lots','inventory_movements','inventory_lot_movements','analytics_events','analytics_daily_stats','admin_activity_logs'],
            default=>throw new RuntimeException('G02_STOP:UNKNOWN_ACTION')};
        return array_merge($common,$a);
    }
    private function verifyDelta(array $allowed,array $attemptAllowed,string $label): array {
        $new=g02ReadOnlySnapshot();$d=snapshotDelta($this->s,$new);
        foreach($d as $t=>$v){
            ck(in_array($t,$allowed,true),'UNEXPECTED_COMMITTED_TABLE_'.$t);
            foreach(['i','d','u'] as $op)$this->caseDelta[$t][$op]=($this->caseDelta[$t][$op]??0)+$v[$op];
            foreach(array_keys($v['change']) as $k)$this->caseDelta[$t]['touched'][$k]=true;
        }
        $evidence=auditComplete($this->observer,$this->auditBase,$new['tables']);
        $hist=$evidence['mutations'];$cnt=$evidence['summary'];
        foreach($this->auditEvents as $key=>$fingerprint)ck(isset($evidence['events'][$key])&&hash_equals($fingerprint,$evidence['events'][$key]),'AUDIT_PRIOR_EVENT_CHANGED');
        foreach($this->hist as $key=>$prior)ck(isset($hist[$key])&&$hist[$key]===$prior,'AUDIT_PRIOR_MUTATION_CHANGED');
        auditDiff($this->counters,$cnt);
        foreach(array_diff_key($hist,$this->hist) as $r){
            $v=$r['verb'];ck($r['table']!==null&&in_array($r['table'],$attemptAllowed,true),'UNEXPECTED_DML_'.$v.'_'.($r['table']??'UNKNOWN'));
            ck($r['affected']<=($r['table']==='sessions'?3:1),'STATEMENT_ROW_CAP_'.$r['table']);
        }
        $this->hist=$hist;$this->counters=$cnt;$this->auditEvents=$evidence['events'];$this->s=$new;$this->caps();
        echo 'ACTION_RECONCILIATION=PASS case='.$this->case.' action='.$label.' requests='.$this->total.PHP_EOL;
        return $d;
    }
    private function caps(): void {
        $s=$this->s;$p=$this->plan;$c=$p['cases'][$this->case]['dependent'];$d=$this->caseDelta;$e=$p['cases'][$this->case]['expected']??[];
        ck(nr($s,'orders')<=6&&nr($s,'order_items')<=6&&nr($s,'payments')<=6&&nr($s,'order_refunds')<=3&&nr($s,'return_requests')<=2&&nr($s,'pos_cash_shifts')<=1,'GLOBAL_ROWS');
        $gross=array_sum(array_map(fn($o)=>money($o['grand_total']),rows($s,'orders')));$paid=array_sum(array_map(fn($x)=>$x['paid_at']!==null?money($x['amount']):0,rows($s,'payments')));$refund=array_sum(array_map(fn($x)=>money($x['amount']),rows($s,'order_refunds')));
        ck($gross<=50000&&$paid<=33000&&$refund<=33000&&$refund<=$paid,'GLOBAL_FINANCE');
        foreach($p['global_invariants']['zero_tables'] as $t)ck(nr($s,$t)===0,'ZERO_TABLE_'.$t);
        ck(nr($s,'sessions')<=3&&nr($s,'inventory_lots')===5&&nr($s,'products')===5&&nr($s,'product_variants')===1,'PROTECTED_COUNTS');
        foreach($c as $key=>$limit){
            if(!is_int($limit))continue;
            if(preg_match('/^(.+)_(insert|delete|updates)$/',$key,$m)){
                $t=$m[1]==='coupon_counter'?'coupons':$m[1];$op=match($m[2]){'insert'=>'i','delete'=>'d',default=>'u'};
                ck(($d[$t][$op]??0)<=$limit,'DEPENDENT_CAP_'.$key);
            }
        }
        foreach($c['existing_commerce_rows_touched_max']??[] as $t=>$limit)ck(count($d[$t]['touched']??[])<=$limit,'TOUCHED_CAP_'.$t);
        foreach(['orders'=>'order_count','order_items'=>'order_count','payments'=>'order_count','inventory_movements'=>'inventory_movements','inventory_lot_movements'=>'lot_movements'] as $t=>$k)ck(($d[$t]['i']??0)<=($e[$k]??0),'CASE_INSERT_CAP_'.$t);
        ck(($d['order_refunds']['i']??0)<=($this->case==='D'?1:($this->case==='P'?2:0)),'CASE_REFUND_CAP');
        ck(($d['return_requests']['i']??0)<= (in_array($this->case,['D','P'],true)?1:0)&&($d['return_request_items']['i']??0)<= (in_array($this->case,['D','P'],true)?1:0),'CASE_RMA_CAP');
        ck(($d['pos_return_items']['i']??0)<=($this->case==='P'?2:0),'CASE_POS_RETURN_CAP');
        foreach(rows($s,'notification_dispatch_logs') as $r)ck($r['retry_of_id']===null&&$r['channel']!=='whatsapp'&&($r['channel']!=='email'||$r['sent_at']===null),'OUTBOUND_OR_RETRY');
        foreach(rows($s,'inventory_lots') as $r)ck((int)$r['quantity_on_hand']>=0,'NEGATIVE_LOT');
    }
    public function request(string $action,string $actor,array $bind=[],array $body=[],bool $json=true,int $status=200,?string $error=null): array {
        g02Stage('CASE_'.$this->case.'_'.strtoupper($action));
        $h=$this->configure($action,$actor,$bind,$body,$json);$r=$this->response($h,curl_exec($h));
        $allow=$this->allow($action,$error!==null);$this->verifyDelta($allow,$allow,$action);
        ck($r['status']===$status,'EXPECTED_HTTP_'.$action.'_'.$r['status']);if($error!==null)ck(isset($r['data']['errors'][$error]),'EXPECTED_VALIDATION_'.$action);return $r;
    }
    public function pair(array $a,array $b,string $table,int $id): array {
        g02Stage('CASE_'.$this->case.'_PAIR');
        ck($a[1]!==$b[1],'PAIR_ACTORS');$h1=$this->configure(...$a);$h2=$this->configure(...$b);
        $gate=conn('writer');$gate->exec('SET SESSION innodb_lock_wait_timeout=15');$cid=(int)$gate->query('SELECT CONNECTION_ID()')->fetchColumn();gateLock($gate,$table,$id);
        $multi=curl_multi_init();curl_multi_add_handle($multi,$h1);curl_multi_add_handle($multi,$h2);$proved=false;$running=0;
        try{$end=microtime(true)+8;do{$rc=curl_multi_exec($multi,$running);ck($rc===CURLM_OK,'MULTI_START');$w=waiters($this->observer,$table,$id,$cid);if(overlapProof($w)){$proved=true;break;}if($running<2)break;curl_multi_select($multi,0.03);}while(microtime(true)<$end);}
        finally{if($gate->inTransaction())$gate->rollBack();do{$rc=curl_multi_exec($multi,$running);if($rc!==CURLM_OK)break;if($running)curl_multi_select($multi,0.1);}while($running);$raw1=curl_multi_getcontent($h1);$raw2=curl_multi_getcontent($h2);curl_multi_remove_handle($multi,$h1);curl_multi_remove_handle($multi,$h2);curl_multi_close($multi);}
        $allow=array_values(array_unique(array_merge($this->allow($a[0]),$this->allow($b[0]))));$this->verifyDelta($allow,$allow,'pair');ck($proved,'REAL_OVERLAP_'.$this->case);
        echo 'REAL_TRANSACTION_OVERLAP=PASS case='.$this->case.' two_distinct_waiting_transactions=2'.PHP_EOL;
        return [$this->response($h1,$raw1),$this->response($h2,$raw2)];
    }
    public function finishCase(): void {
        $c=$this->case;$e=$this->plan['cases'][$c]['expected']??[];$d=$this->caseDelta;
        foreach($this->plan['cases'][$c]['actions'] as $a=>$n){$used=$this->budgets[$c.':'.$a]??0;$optional=$c==='P'&&in_array($a,['rma_approve','rma_receive','rma_complete'],true);ck($used===$n||($optional&&$used===0),'CASE_ACTION_COUNT_'.$c.'_'.$a);}
        foreach(['orders'=>'order_count','order_items'=>'order_count','payments'=>'order_count','inventory_movements'=>'inventory_movements','inventory_lot_movements'=>'lot_movements'] as $t=>$k)ck(($d[$t]['i']??0)===($e[$k]??0),'CASE_EXACT_'.$t);
        ck(nr($this->s,'cart_items')===0,'CASE_CART_CLEAN');echo 'G02_CASE_ACCEPTED='.$c.' requests_total='.$this->total.PHP_EOL;
    }
}

try{
    g02Stage('APPROVAL_GUARDS');
    ck(getenv('QA_G02_EXECUTION_APPROVED')==='true'&&getenv('QA_APPROVAL_CHECKPOINT')==='7360218925'&&getenv('QA_RUN_ATTEMPT')==='1','EXECUTION_APPROVAL');
    ck((bool)preg_match('/^dynamic_g02_[0-9]+_1$/D',(string)getenv('DB_DATABASE'))&&getenv('DB_DATABASE')==='dynamic_g02_'.getenv('QA_RUN_ID').'_1','EXACT_DISPOSABLE_DB');
    if(($argv[1]??'')==='lock-probe'){$p=conn('writer');$p->exec('SET SESSION innodb_lock_wait_timeout=15');gateLock($p,'products',(int)$argv[2]);$p->rollBack();exit(0);}
    ck(($argv[1]??'')==='execute','MODE');
    g02Stage('PLAN_READ');
    $plan=g02ReadJson(__DIR__.'/commerce-plan.json','PLAN');
    g02Stage('MANIFEST_READ');
    $manifest=g02ReadJson('/run-manifest.json','MANIFEST');
    g02Stage('RUNTIME_INIT');
    (new G02Runtime($plan,$manifest))->run();echo "G02_COMMERCE_EXECUTION=PASS\n";
}catch(Throwable $e){
    $m=$e->getMessage();
    $safe=preg_match('/^G02_(?:STOP|OBSERVER_STOP):[A-Z0-9_a-z]+$/D',$m)?$m:'G02_STOP:UNCLASSIFIED_'.str_replace('\\','_',get_class($e));
    $file=basename($e->getFile());
    $allow=['commerce-runtime.php','commerce-snapshot.php','commerce-observer.php','commerce-scenarios.php','commerce-statement-audit.php'];
    $stage=$GLOBALS['g02_stage']??'UNKNOWN';
    if(!preg_match('/^[A-Z0-9_]+$/D',$stage))$stage='UNKNOWN';
    fwrite(STDERR,$safe.' stage='.$stage.' file='.(in_array($file,$allow,true)?$file:'OTHER').' line='.(in_array($file,$allow,true)?$e->getLine():0).PHP_EOL);
    exit(1);
}
