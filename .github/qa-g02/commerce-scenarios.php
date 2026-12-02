<?php
declare(strict_types=1);
trait G02Scenarios {
 public function run():void {
    $this->beginCase('AUTH');
    foreach(['A','B','O'] as $a){
        $r=$this->request('login_get',$a,[],[],false,200);ck(preg_match('/name=["\x27]_token["\x27]\s+value=["\x27]([^"\x27]+)["\x27]/',$r['body'],$m)===1,'LOGIN_FORM_TOKEN');
        $token=html_entity_decode($m[1],ENT_QUOTES);ck(strlen($token)>=32,'LOGIN_TOKEN');
        $guest=one($this->s,'sessions',['user_id'=>null]);$r=$this->request('login_post',$a,[],['email'=>$this->email($a),'password'=>hash_hmac('sha256','g02-'.$a,(string)getenv('QA_FIXTURE_PASSWORD_KEY')),'_token'=>$token],false,302);
        ck($r['location']===($a==='O'?'/admin/dashboard':'/'),'LOGIN_REDIRECT_'.$a);
        $own=$this->session($a);ck($own['_key']!==$guest['_key']&&!isset($this->s['tables']['sessions']['rows'][$guest['_key']])&&$own['credential_bound'],'LOGIN_ROTATION_'.$a);$this->csrfCookie($a);
    }
    $this->finishCase();echo "AUTHENTICATED_SESSIONS=PASS actors=3\n";
    $this->runA04();foreach(['S','V','C'] as $c)$this->runWebPair($c);$this->runD();$this->runP();$this->finalReconcile();
 }
 private function add(string $actor,string $k,int $qty=1,int $status=200):?int {
    $f=$this->manifest['products'][$k];$body=['quantity'=>$qty,'redirect_to'=>'back'];if($f['variant_id']!==null)$body['variant_id']=(int)$f['variant_id'];
    $r=$this->request('cart_add',$actor,['product'=>(int)$f['product_id']],$body,true,$status,$status===422?'cart':null);
    if($status!==200)return null;
    $row=one($this->s,'cart_items',['user_id'=>$this->owner($actor),'product_id'=>$f['product_id'],'product_variant_id'=>$f['variant_id']]);ck((int)$row['quantity']===$qty&&(int)$r['data']['item']['id']===(int)$row['id']&&money($row['unit_price'])===$f['unit_price_cents'],'CART_ADD_ROW');return (int)$row['id'];
 }
 private function deleteLine(string $actor,int $id):void {
    $this->request('cart_delete',$actor,['cartItem'=>$id],[],false,302);ck(!array_filter(rows($this->s,'cart_items'),fn($r)=>(int)$r['id']===$id),'CART_DELETED');
 }
 private function runA04():void {
    $this->beginCase('A04');
    foreach(['A'=>'S','B'=>'V'] as $a=>$k){$this->add($a,$k,2,422);ck(nr($this->s,'cart_items')===0,'EXCESS_ADD_CREATED');$id=$this->add($a,$k);$this->request('cart_patch',$a,['cartItem'=>$id],['quantity'=>2],true,422,'cart');ck((int)one($this->s,'cart_items',['id'=>$id])['quantity']===1,'EXCESS_PATCH_CHANGED');$this->deleteLine($a,$id);}
    $this->finishCase();
 }
 private function checkoutBody(string $actor,string $case,int $total):array {
    $this->request('checkout_get',$actor,[],[],false,200);
    $shipping=['delivery_method'=>$case==='D'?'standard_shipping':'store_pickup','shipping_city'=>'QA G02 City','shipping_country'=>'Egypt'];
    $r=$this->request('quote',$actor,[],$shipping,true,200);$data=$r['data'];ck(isset($data['quote_reference'],$data['total'])&&money($data['total'])===$total&&$data['currency']==='EGP','QUOTE_AMOUNT_'.$case);
    return $shipping+['customer_name'=>$this->prefix().'-'.$actor,'customer_email'=>$this->email($actor),'customer_phone'=>'00000000000','shipping_address_line_1'=>'Non-deliverable synthetic fixture','billing_same_as_shipping'=>true,'quote_reference'=>$data['quote_reference'],'payment_method'=>'cash_on_delivery'];
 }
 private function assertOrder(array $o,string $k,int $gross,string $actor,string $state,string $payment):void {
    $f=$this->manifest['products'][$k];$id=(int)$o['id'];ck((int)$o['user_id']===$this->owner($actor)&&$o['status']===$state&&$o['payment_status']===$payment&&money($o['grand_total'])===$gross&&$o['currency']==='EGP','ORDER_STATE_'.$k);
    $i=one($this->s,'order_items',['order_id'=>$id]);ck((int)$i['product_id']===$f['product_id']&&(int)$i['quantity']===1&&($i['product_variant_id']===null?null:(int)$i['product_variant_id'])===$f['variant_id']&&money($i['unit_cost'])===$f['unit_cost_cents']&&money($i['unit_price'])===$f['unit_price_cents'],'ORDER_ITEM_'.$k);
    $p=one($this->s,'payments',['order_id'=>$id]);ck(money($p['amount'])===$gross&&$p['currency']==='EGP','PAYMENT_AMOUNT_'.$k);
    ck($o['payment_method']===($k==='P'?'pos_cash':'cash_on_delivery')&&$o['sales_channel']===($k==='P'?'pos':'storefront'),'ORDER_CHANNEL_'.$k);
    ck(count($i['lot_allocations'])===1&&(int)$i['lot_allocations'][0]['lot_id']===(int)$f['lot_id']&&(int)$i['lot_allocations'][0]['quantity']===1&&money($i['lot_allocations'][0]['unit_cost'])===$f['unit_cost_cents'],'ITEM_LOT_ALLOCATION_'.$k);
 }
 private function stock(string $k,int $qty):void {
    $f=$this->manifest['products'][$k];$r=$k==='V'?one($this->s,'product_variants',['id'=>$f['variant_id']]):one($this->s,'products',['id'=>$f['product_id']]);$l=one($this->s,'inventory_lots',['id'=>$f['lot_id']]);ck((int)$r[$k==='V'?'stock':'quantity']===$qty&&(int)$l['quantity_on_hand']===$qty&&money($l['unit_cost'])===$f['unit_cost_cents'],'STOCK_'.$k);
 }
 private function runWebPair(string $c):void {
    $this->beginCase($c);$f=$this->manifest['products'][$c];$total=match($c){'S'=>5000,'V'=>7525,'C'=>3500};
    $ids=[];foreach(['A','B'] as $a){$ids[$a]=$this->add($a,$c);if($c==='C'){$r=$this->request('coupon_apply',$a,[],['coupon_code'=>$this->prefix()]);ck(($r['data']['coupon']['code']??null)===$this->prefix()&&$this->session($a)['coupon_present'],'COUPON_APPLIED');}}
    $body=[];foreach(['A','B'] as $a)$body[$a]=$this->checkoutBody($a,$c,$total);
    $before=$this->s;[$ra,$rb]=$this->pair(['checkout','A',[],$body['A'],false],['checkout','B',[],$body['B'],false],'products',(int)$f['product_id']);
    $new=freshRows($before,$this->s,'orders');ck(count($new)===1,'PAIR_SINGLE_ORDER');$o=$new[0];$win=(int)$o['user_id']===$this->owner('A')?'A':'B';$lose=$win==='A'?'B':'A';$res=['A'=>$ra,'B'=>$rb];$oid=(int)$o['id'];
    ck($res[$win]['status']===302&&$res[$win]['location']==='/order-success/'.$oid&&$res[$lose]['status']===302&&in_array($res[$lose]['location'],['/cart','/checkout'],true),'PAIR_HTTP_WIN_LOSE');
    $errorKeys=$this->session($lose)['error_keys'];ck(count(array_intersect($errorKeys,$c==='C'?['coupon','quote_reference']:['cart']))>0,'PAIR_VALIDATION_REASON_'.$c);
    $this->assertOrder($o,$c,$total,$win,'pending','unpaid');$pay=one($this->s,'payments',['order_id'=>$oid]);ck($pay['status']==='pending'&&$pay['paid_at']===null,'COD_UNCOLLECTED');
    $loser=one($this->s,'cart_items',['id'=>$ids[$lose],'user_id'=>$this->owner($lose)]);ck($before['tables']['cart_items']['rows'][$loser['_key']]===$this->s['tables']['cart_items']['rows'][$loser['_key']]&&nr($this->s,'cart_items')===1,'LOSER_CART_PRESERVED');
    $this->stock($c,$f['quantity']-1);
    if($c==='C')ck((int)one($this->s,'coupons',['id'=>$this->manifest['coupon']])['used_count']===1&&money($o['discount_total'])===500&&$o['coupon_counted'],'COUPON_SINGLE_USE');
    $this->deleteLine($lose,$ids[$lose]);if($c==='C'){$this->request('coupon_remove',$lose);ck(!$this->session($lose)['coupon_present'],'COUPON_SESSION_CLEAR');}
    $this->request('cancel',$win,['order'=>$oid],['cancelled_reason'=>'G02 synthetic cancellation']);$o=one($this->s,'orders',['id'=>$oid]);$this->assertOrder($o,$c,$total,$win,'cancelled','unpaid');$pay=one($this->s,'payments',['order_id'=>$oid]);ck($pay['status']==='failed'&&$pay['paid_at']===null&&$pay['cod_closure_reason']==='order_cancelled_before_collection','COD_CANCEL_CLOSURE');$this->stock($c,$f['quantity']);
    if($c==='C')ck((int)one($this->s,'coupons',['id'=>$this->manifest['coupon']])['used_count']===0&&$o['coupon_released'],'COUPON_RELEASE');
    echo 'SINGLE_WINNER_AND_LOSER_NO_COMMITTED_BUSINESS_DELTA=PASS case='.$c.PHP_EOL;$this->finishCase();
 }
 private function rmaBody(int $item):array{return ['items'=>[['order_item_id'=>$item,'quantity'=>1,'reason_code'=>'changed_mind','requested_resolution'=>'refund']]];}
 private function rmaFinish(int $rid,string $refund):void {
    $ri=one($this->s,'return_request_items',['return_request_id'=>$rid]);$id=(int)$ri['id'];$this->request('rma_approve','O',['returnRequest'=>$rid],['approved_quantities'=>[$id=>1]],false,302);ck(one($this->s,'return_requests',['id'=>$rid])['status']==='approved'&&(int)one($this->s,'return_request_items',['id'=>$id])['approved_quantity']===1,'RMA_APPROVED');
    $this->request('rma_receive','O',['returnRequest'=>$rid],['received_quantities'=>[$id=>1],'restock_quantities'=>[$id=>1]],false,302);$row=one($this->s,'return_request_items',['id'=>$id]);ck(one($this->s,'return_requests',['id'=>$rid])['status']==='received'&&(int)$row['received_quantity']===1&&(int)$row['restock_quantity']===1,'RMA_RECEIVED');
    $this->request('rma_complete','O',['returnRequest'=>$rid],['refund_amount'=>$refund,'completion_notes'=>'G02 synthetic refund'],false,302);ck(one($this->s,'return_requests',['id'=>$rid])['status']==='completed','RMA_COMPLETED');
 }
 private function runD():void {
    $this->beginCase('D');$this->add('A','D');$body=$this->checkoutBody('A','D',17000);$before=$this->s;$r=$this->request('checkout','A',[],$body,false,302);$new=freshRows($before,$this->s,'orders');ck(count($new)===1,'D_ORDER');$o=$new[0];$id=(int)$o['id'];ck($r['location']==='/order-success/'.$id,'D_REDIRECT');$this->assertOrder($o,'D',17000,'A','pending','unpaid');$this->stock('D',0);
    $this->request('status','O',['order'=>$id],['status'=>'processing'],false,302);$o=one($this->s,'orders',['id'=>$id]);ck($o['status']==='processing'&&$o['delivery_status']==='preparing'&&$o['payment_status']==='unpaid','D_PROCESSING');
    foreach(['shipped','out_for_delivery','delivered'] as $state){$this->request('delivery','O',['order'=>$id],['delivery_status'=>$state],false,302);$o=one($this->s,'orders',['id'=>$id]);ck($o['delivery_status']===$state&&$o['payment_status']===($state==='delivered'?'paid':'unpaid'),'D_DELIVERY_'.$state);}
    $this->assertOrder($o,'D',17000,'A','completed','paid');$p=one($this->s,'payments',['order_id'=>$id]);ck($p['status']==='paid'&&$p['paid_at']!==null,'D_CAPTURE');
    $item=(int)one($this->s,'order_items',['order_id'=>$id])['id'];$r=$this->request('rma_create','A',['order'=>$id],$this->rmaBody($item),true,201);$rid=(int)$r['data']['return']['id'];one($this->s,'return_requests',['id'=>$rid,'order_id'=>$id,'status'=>'requested']);$this->rmaFinish($rid,'120.00');$o=one($this->s,'orders',['id'=>$id]);$this->assertOrder($o,'D',17000,'A','completed','partially_refunded');ck(money($o['refund_total'])===12000&&money($o['profit_total'])===5000&&money(one($this->s,'order_refunds',['order_id'=>$id])['amount'])===12000,'D_REFUND');$this->stock('D',1);$this->finishCase();
 }
 private function posSale():array {
    $this->request('pos_index','O',[],[],false,200);$c=one($this->s,'pos_carts',['cashier_user_id'=>$this->owner('O'),'status'=>'open']);$cid=(int)$c['id'];
    $this->request('pos_attach','O',['posCart'=>$cid,'user'=>$this->owner('A')],[],false,302);ck((int)one($this->s,'pos_carts',['id'=>$cid])['customer_user_id']===$this->owner('A'),'POS_ATTACHED');
    $this->request('pos_add','O',['posCart'=>$cid,'product'=>(int)$this->manifest['products']['P']['product_id']],[],false,302);$line=one($this->s,'pos_cart_items',['pos_cart_id'=>$cid]);ck((int)$line['quantity']===1&&money($line['unit_price'])===8000,'POS_LINE');
    $before=$this->s;$r=$this->request('pos_checkout','O',['posCart'=>$cid],['payment_method'=>'pos_cash','cash_received'=>'80.00'],false,302);$new=freshRows($before,$this->s,'orders');ck(count($new)===1,'POS_ORDER');$o=$new[0];$id=(int)$o['id'];ck($r['location']==='/admin/pos/sales/'.$id,'POS_REDIRECT');$this->assertOrder($o,'P',8000,'A','completed','paid');one($this->s,'pos_carts',['id'=>$cid,'order_id'=>$id,'status'=>'completed']);return [$id,(int)one($this->s,'order_items',['order_id'=>$id])['id']];
 }
 private function posReturnBody(int $item):array{return ['items'=>[$item=>1],'reason'=>'G02 synthetic return','pos_return_idempotency_key'=>safeUuid()];}
 private function runP():void {
    $this->beginCase('P');$this->request('shift_open','O',[],['opening_cash'=>'100.00'],false,302);$shift=one($this->s,'pos_cash_shifts',['cashier_user_id'=>$this->owner('O'),'closed_at'=>null]);$sid=(int)$shift['id'];ck(money($shift['opening_cash'])===10000,'OPENING_CASH');
    [$id,$item]=$this->posSale();$this->stock('P',1);$this->request('pos_return','O',['order'=>$id],$this->posReturnBody($item),false,302);$o=one($this->s,'orders',['id'=>$id]);$this->assertOrder($o,'P',8000,'A','completed','refunded');ck(money($o['refund_total'])===8000&&(int)one($this->s,'pos_return_items',['order_id'=>$id])['quantity']===1,'POS_NORMAL_RETURN');$this->stock('P',2);
    [$id2,$item2]=$this->posSale();$this->stock('P',1);$before=$this->s;[$rr,$pr]=$this->pair(['rma_create','A',['order'=>$id2],$this->rmaBody($item2),true],['pos_return','O',['order'=>$id2],$this->posReturnBody($item2),true],'orders',$id2);
    $rmas=freshRows($before,$this->s,'return_requests');$refunds=freshRows($before,$this->s,'order_refunds');ck(count($rmas)+count($refunds)===1,'POS_RMA_SINGLE_WINNER');
    if(count($rmas)===1){ck($rr['status']===201&&$pr['status']===422&&isset($pr['data']['errors']['items']),'RMA_WIN_HTTP');$rid=(int)$rmas[0]['id'];$this->rmaFinish($rid,'80.00');$cash='180.00';$win='RMA';}
    else{ck($rr['status']===422&&isset($rr['data']['errors']['items'])&&$pr['status']===302,'POS_WIN_HTTP');one($this->s,'pos_return_items',['order_id'=>$id2,'order_item_id'=>$item2]);$cash='100.00';$win='POS';}
    $o=one($this->s,'orders',['id'=>$id2]);$this->assertOrder($o,'P',8000,'A','completed','refunded');ck(money($o['refund_total'])===8000,'P_CONTEST_REFUND');$this->stock('P',2);
    $cashSales=0;$cashRefunds=0;$posOrderIds=[];
    foreach(rows($this->s,'orders') as $r)if($r['sales_channel']==='pos'&&$r['payment_method']==='pos_cash'){
        ck((int)$r['shift_id']===$sid&&(int)$r['cashier_id']===$this->owner('O'),'SHIFT_SALE_ATTRIBUTION');$posOrderIds[]=(int)$r['id'];$cashSales+=money($r['grand_total']);
    }
    foreach(rows($this->s,'order_refunds') as $r)if(in_array((int)$r['order_id'],$posOrderIds,true)){
        $items=array_values(array_filter(rows($this->s,'pos_return_items'),fn($x)=>(int)$x['order_refund_id']===(int)$r['id']));
        if($items){
            ck(count($items)===1&&(int)$r['processed_by']===$this->owner('O')&&(int)$r['shift_id']===$sid&&(int)$items[0]['order_id']===(int)$r['order_id']&&money($items[0]['amount'])===money($r['amount']),'SHIFT_REFUND_ATTRIBUTION');$cashRefunds+=money($r['amount']);
        }else ck($r['shift_id']===null,'RMA_SHIFT_ATTRIBUTION');
    }
    ck(count($posOrderIds)===2&&$cashSales===16000&&$cashRefunds===($win==='POS'?16000:8000)&&10000+$cashSales-$cashRefunds===money($cash),'SHIFT_RECON_BEFORE_CLOSE');
    $this->request('shift_close','O',['posCashShift'=>$sid],['closing_cash_counted'=>$cash],false,302);$shift=one($this->s,'pos_cash_shifts',['id'=>$sid]);ck($shift['closed_at']!==null&&money($shift['expected_cash'])===money($cash)&&money($shift['closing_cash_counted'])===money($cash)&&money($shift['cash_variance'])===0,'SHIFT_RECON_CLOSED');echo 'POS_RMA_SINGLE_WINNER=PASS winner='.$win.PHP_EOL;$this->finishCase();
 }
 private function finalReconcile():void {
    $s=$this->s;foreach(['S'=>1,'V'=>1,'C'=>2,'D'=>1,'P'=>2] as $k=>$n)$this->stock($k,$n);
    ck(nr($s,'orders')===6&&nr($s,'order_items')===6&&nr($s,'payments')===6&&nr($s,'order_refunds')===3&&nr($s,'inventory_movements')===17&&nr($s,'inventory_lot_movements')===17,'FINAL_EXACT_COUNTS');
    $gross=0;$paid=0;$refund=0;$profit=0;foreach(rows($s,'orders') as $o){$gross+=money($o['grand_total']);$profit+=money($o['profit_total']);}foreach(rows($s,'payments') as $p)if($p['paid_at']!==null)$paid+=money($p['amount']);foreach(rows($s,'order_refunds') as $r)$refund+=money($r['amount']);
    ck($gross===49025&&$paid===33000&&$refund===28000&&$profit===5000,'FINAL_FINANCE');ck(in_array($this->total,[72,75],true),'FINAL_REQUEST_COUNT');
    echo 'G02_COMMERCE_RECONCILIATION=PASS gross_cents='.$gross.' captured_cents='.$paid.' refunded_cents='.$refund.' stock_units=7 inventory_cost_cents=20000 requests='.$this->total.PHP_EOL;
 }
}
