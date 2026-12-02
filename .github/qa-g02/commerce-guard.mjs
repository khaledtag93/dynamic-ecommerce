// Offline G02 contract guard. No HTTP, database, secrets, workflow trigger, or execution capability.
// Future runtime driver must be separately reviewed/authorized and prove all assertions using real evidence.
function assert(condition, code){if(!condition)throw new Error("G02_CONTRACT_STOP:"+code);}
export function validatePlan(p){
 assert(p.status==="PREPARED_NOT_AUTHORIZED_TO_EXECUTE","DORMANT_STATUS");assert(p.application_sha==="461eb103aca28ff12e3f2a7f9c7093fad49ece84","EXACT_SHA");assert(p.origin==="http://app:8080"&&p.mode==="isolated_disposable_only","ORIGIN");
 const order=["AUTH","A04","S","V","C","D","P"];assert(JSON.stringify(Object.keys(p.cases))===JSON.stringify(order),"CASE_ORDER");
 const sums={};let calls=0;let gross=0,paid=0,refund=0,orders=0,inventory=0,lots=0;
 for(const c of Object.values(p.cases)){for(const [a,n] of Object.entries(c.actions)){assert(p.actions[a]&&Number.isSafeInteger(n)&&n>0,"ACTION_CAP");sums[a]=(sums[a]||0)+n;calls+=n;}const e=c.expected||{};gross+=e.gross_cents||0;paid+=e.paid_cents||0;refund+=e.refund_cents||0;orders+=e.order_count||0;inventory+=e.inventory_movements||0;lots+=e.lot_movements||0;}
 assert(calls===75&&calls===p.limits.http_requests_planned_max,"REQUEST_TOTAL");
 assert(sums.checkout===7&&sums.pos_checkout===2&&sums.checkout+sums.pos_checkout<=p.limits.checkout_submit,"CHECKOUT_CAP");
 assert(sums.checkout_get===7&&sums.quote===7&&sums.cart_delete===5&&sums.cart_add===11&&sums.cart_patch===2,"CART_QUOTE_CAP");
 assert(sums.cart_add-2===9&&9<=p.limits.web_valid_cart_mutations&&2+sums.cart_patch===p.limits.web_rejected_excess,"EXCESS_CAP");
 assert(sums.cancel===3&&sums.coupon_apply===2&&sums.coupon_remove===1&&sums.status+sums.delivery===4&&sums.rma_create===2,"LIFECYCLE_CAP");
 assert(sums.pos_index===2&&sums.shift_open===1&&sums.shift_close===1&&sums.pos_return===2&&sums.pos_attach===2&&sums.pos_add===2,"POS_CAP");
 assert(sums.login_get===3&&sums.login_post===3&&p.auth.max_live_sessions===3,"AUTH_CAP");
 assert(orders===6&&gross===49025&&paid===33000&&refund===28000&&inventory===12&&lots===12,"ECONOMIC_INVARIANTS");
 assert(gross<=p.limits.gross_cents&&paid<=p.limits.captured_cents&&refund<=p.limits.refund_cents&&refund<=paid,"FINANCIAL_CAP");
 assert(p.limits.external_calls===0&&p.limits.queue_jobs===0&&p.limits.retries===0,"NO_EXTERNAL_OR_RETRY");
 return {calls,sums,orders,gross,paid,refund,inventory,lots};
}
export class BudgetGate{
 constructor(plan){this.plan=plan;this.totals=validatePlan(plan);this.order=Object.keys(plan.cases);this.index=0;this.used={};this.total=0;this.stopped=false;this.active=false;}
 // This offline guard is NOT an approval mechanism or network client.
 // A later reviewed runtime adapter must independently prove these facts.
 begin(proof){assert(!this.active&&!this.stopped,"ALREADY_STARTED");assert(proof?.applicationSha===this.plan.application_sha&&proof?.origin===this.plan.origin&&proof?.isolated===true&&proof?.freshManifest===true&&proof?.observerReady===true&&proof?.ownerExecutionApproval===true,"EXECUTION_GATE");this.active=true;}
 reserve(caseId,action,actor,bindings={},body={},proof={}){
  try{
   assert(this.active&&!this.stopped,"INACTIVE");assert(caseId===this.order[this.index],"CASE_SEQUENCE");
   const c=this.plan.cases[caseId],a=this.plan.actions[action],cap=c.actions[action]||0;
   assert(a&&cap>0&&a.actors.includes(actor),"ACTION_OR_ACTOR");
   assert(proof.ownedBindings===true&&proof.freshSnapshot===true&&proof.noRedirectFollow===true,"REQUEST_EVIDENCE");
   assert(a.method==="GET"||action==="login_post"||proof.csrfCurrent===true,"CSRF_CURRENT");
   const k=caseId+":"+action;assert((this.used[k]||0)<cap&&this.total<this.plan.limits.http_requests_planned_max,"BUDGET");
   let names=[...a.path.matchAll(/\{([A-Za-z]+)\}/g)].map(x=>x[1]);assert(Object.keys(bindings).length===names.length&&names.every(n=>Number.isSafeInteger(bindings[n])&&bindings[n]>0),"DYNAMIC_ID");
   const allowed=a.fields||[],required=a.required||[];assert(Object.keys(body).every(n=>allowed.includes(n))&&required.every(n=>Object.hasOwn(body,n)),"PAYLOAD_KEYS");
   if(action==="cart_add"||action==="cart_patch"){assert([1,2].includes(body.quantity),"QUANTITY");if(caseId!=="A04")assert(body.quantity===1,"CASE_QUANTITY");if(action==="cart_add")assert(body.redirect_to===undefined||body.redirect_to==="back","CART_REDIRECT");}
   if(action==="checkout"||action==="quote"){assert(body.delivery_method===(caseId==="D"?"standard_shipping":"store_pickup"),"DELIVERY_METHOD");assert(body.shipping_city==="QA G02 City"&&body.shipping_country==="Egypt","ADDRESS");}
   if(action==="checkout"){assert(body.payment_method==="cash_on_delivery"&&body.billing_same_as_shipping===true&&typeof body.quote_reference==="string"&&body.quote_reference.length>0&&body.quote_reference.length<=2048,"CHECKOUT_FIELDS");assert(typeof body.customer_email==="string"&&body.customer_email.endsWith("@example.invalid")&&body.customer_phone==="00000000000","SYNTHETIC_CONTACT");}
   if(action==="status")assert(caseId==="D"&&body.status==="processing","ORDER_STATUS");
   if(action==="delivery")assert(caseId==="D"&&body.delivery_status===["shipped","out_for_delivery","delivered"][this.used[k]||0],"DELIVERY_SEQUENCE");
   if(action==="rma_create"){assert(Array.isArray(body.items)&&body.items.length===1,"RMA_ITEMS");const item=body.items[0];assert(Number.isSafeInteger(item.order_item_id)&&item.order_item_id>0&&item.quantity===1&&item.reason_code==="changed_mind"&&item.requested_resolution==="refund","RMA_PAYLOAD");}
   if(action==="rma_approve"||action==="rma_receive"){const fields=action==="rma_approve"?["approved_quantities"]:["received_quantities","restock_quantities"];assert(fields.every(n=>Object.keys(body[n]||{}).length===1&&Object.entries(body[n]).every(([id,v])=>/^[1-9]\d*$/.test(id)&&v===1)),"RMA_QUANTITY");}
   if(action==="rma_complete")assert(body.refund_amount===(caseId==="D"?"120.00":"80.00"),"RMA_AMOUNT");
   if(action==="shift_open")assert(body.opening_cash==="100.00","OPEN_CASH");
   if(action==="pos_checkout")assert(body.payment_method==="pos_cash"&&body.cash_received==="80.00","POS_CASH");
   if(action==="pos_return"){assert(Object.keys(body.items||{}).length===1&&Object.entries(body.items).every(([id,v])=>/^[1-9]\d*$/.test(id)&&v===1)&&/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(body.pos_return_idempotency_key),"POS_RETURN_FIELDS");}
   if(action==="shift_close")assert(["100.00","180.00"].includes(body.closing_cash_counted)&&proof.shiftReconciled===true,"SHIFT_COUNT");
   const path=a.path.replace(/\{([A-Za-z]+)\}/g,(_,n)=>String(bindings[n]));
   this.used[k]=(this.used[k]||0)+1;this.total++;
   return {method:a.method,path,redirect:"manual",retry:0};
  }catch(e){this.stopped=true;throw e;}
 }
 finishCase(caseId,proof){try{assert(this.active&&!this.stopped&&caseId===this.order[this.index],"FINISH_SEQUENCE");assert(proof?.independentReconciliation===true&&proof?.expectedOutcome===true&&proof?.allRequiredActions===true&&proof?.capsRespected===true,"CASE_RECONCILIATION");if(["S","V","C","P"].includes(caseId))assert(proof.realTransactionOverlap===true,"OVERLAP_REQUIRED");this.index++;if(this.index===this.order.length)this.active=false;}catch(e){this.stopped=true;throw e;}}
}
