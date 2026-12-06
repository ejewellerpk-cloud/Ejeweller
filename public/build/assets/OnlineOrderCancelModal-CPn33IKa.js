import{_ as v,o as T,c as g,a3 as k,a as $}from"./globalState-Db7nRKF5.js";import{k as u,l as h,E as t,B as n,D as m,C as E,P as x,Q as L,F as y,J as C,m as O,q as N,K as R,H as b,A as q,S as M,a2 as z}from"./vendor-i18n-DmJF8REU.js";import{a as B}from"./addressTypeEnum-B8tmtoFX.js";import{f as D,b as I}from"./admin-DhfRzYqP.js";import{a as P}from"./vendor-axios-BuNY4Ty6.js";import{L as U}from"./LoadingComponent-CpvevXwA.js";const H={name:"OnlineOrderShippingSlipComponent",props:{slip:{type:Object,default:null}}},W={key:0,class:"courier-slip"},j={class:"courier-slip__header"},V={class:"courier-slip__brand"},F={class:"courier-slip__barcode-block"},Y=["innerHTML"],K={class:"courier-slip__barcode-label"},Q={class:"courier-slip__barcode-block courier-slip__barcode-block--wide"},G=["innerHTML"],J={class:"courier-slip__barcode-label"},Z={class:"courier-slip__dest-code"},X={class:"courier-slip__body"},ee={class:"courier-slip__col courier-slip__col--left"},te={class:"courier-slip__section"},se={class:"courier-slip__section-title"},ie={class:"courier-slip__kv"},oe={class:"courier-slip__section"},ne={class:"courier-slip__section-title"},le={class:"courier-slip__kv"},re={class:"courier-slip__col"},ae={class:"courier-slip__section courier-slip__section--full"},ce={class:"courier-slip__section-title"},de={class:"courier-slip__kv courier-slip__kv--shipment"},ue={class:"courier-slip__remarks"},pe={class:"courier-slip__col courier-slip__col--order"},he={class:"courier-slip__section courier-slip__section--full"},_e={class:"courier-slip__section-title"},me={class:"courier-slip__qr-wrap"},fe=["src"],ge={class:"courier-slip__kv"},be={class:"courier-slip__footer"};function xe(e,s,o,i,l,r){return o.slip?(u(),h("article",W,[t("header",j,[t("div",V,n(o.slip.brandName),1),t("div",F,[t("div",{class:"courier-slip__barcode",innerHTML:o.slip.orderRefBarcodeSvg},null,8,Y),t("div",K,n(o.slip.orderRef),1)]),t("div",Q,[t("div",{class:"courier-slip__barcode",innerHTML:o.slip.trackingBarcodeSvg},null,8,G),t("div",J,n(o.slip.trackingNo),1)]),t("div",Z,n(o.slip.destinationCode),1)]),t("div",X,[t("div",ee,[t("section",te,[t("h4",se,n(e.$t("label.consignee_information")),1),t("table",ie,[t("tbody",null,[t("tr",null,[t("th",null,n(e.$t("label.name")),1),t("td",null,n(o.slip.consigneeName),1)]),t("tr",null,[t("th",null,n(e.$t("label.contact")),1),t("td",null,n(o.slip.consigneePhone),1)]),t("tr",null,[t("th",null,n(e.$t("label.delivery_address")),1),t("td",null,n(o.slip.deliveryAddress),1)])])])]),t("section",oe,[t("h4",ne,n(e.$t("label.shipper_information")),1),t("table",le,[t("tbody",null,[t("tr",null,[t("th",null,n(e.$t("label.name")),1),t("td",null,n(o.slip.shipperName),1)]),t("tr",null,[t("th",null,n(e.$t("label.contact")),1),t("td",null,n(o.slip.shipperPhone),1)]),t("tr",null,[t("th",null,n(e.$t("label.pickup_address")),1),t("td",null,n(o.slip.pickupAddress),1)]),t("tr",null,[t("th",null,n(e.$t("label.return_address")),1),t("td",null,n(o.slip.returnAddress),1)])])])])]),t("div",re,[t("section",ae,[t("h4",ce,n(e.$t("label.shipment_information")),1),t("table",de,[t("tbody",null,[t("tr",null,[t("th",null,n(e.$t("label.pieces")),1),t("td",null,n(o.slip.pieces),1)]),t("tr",null,[t("th",null,n(e.$t("label.order_ref")),1),t("td",null,n(o.slip.orderRef),1)]),t("tr",null,[t("th",null,n(e.$t("label.tracking_no")),1),t("td",null,n(o.slip.trackingNo),1)]),t("tr",null,[t("th",null,n(e.$t("label.origin")),1),t("td",null,n(o.slip.origin),1)]),t("tr",null,[t("th",null,n(e.$t("label.destination")),1),t("td",null,n(o.slip.destination),1)]),t("tr",null,[t("th",null,n(e.$t("label.return_city")),1),t("td",null,n(o.slip.returnCity),1)]),t("tr",null,[t("th",null,n(e.$t("label.remarks")),1),t("td",ue,n(o.slip.remarks),1)])])])])]),t("div",pe,[t("section",he,[t("h4",_e,n(e.$t("label.order_information")),1),t("div",me,[t("img",{class:"courier-slip__qr",src:o.slip.qrCodeUrl,alt:"QR",crossorigin:"anonymous"},null,8,fe)]),t("table",ge,[t("tbody",null,[t("tr",null,[t("th",null,n(e.$t("label.amount")),1),t("td",null,n(o.slip.amount)+"/-",1)]),t("tr",null,[t("th",null,n(e.$t("label.date")),1),t("td",null,n(o.slip.date),1)]),t("tr",null,[t("th",null,n(e.$t("label.order_type")),1),t("td",null,n(o.slip.orderTypeLabel),1)])])])])])]),t("footer",be,[t("strong",null,n(e.$t("label.order_details"))+":",1),t("span",null,n(o.slip.orderDetails),1)])])):m("",!0)}const ye=v(H,[["render",xe]]);function ve(e){if(!e)return"";const s=l=>{if(l==null)return"";const r=String(l).trim();return!r||r.toLowerCase()==="null"||r.toLowerCase()==="undefined"?"":r},o=s(e.country_code);let i=s(e.phone);return!i||(String(o).replace(/\D/g,"")==="92"&&(i=i.replace(/^0+/,"")),!i)?"":!o||i.startsWith(o)||i.startsWith(String(o).replace(/^\+/,""))?i:`${o}${i}`}function we(e){return e?[e.address,e.city,e.state,e.country,e.zip_code].filter(Boolean).join(", "):""}function ke(e){return e?e.replace(/[^a-zA-Z]/g,"").slice(0,3).toUpperCase():""}function $e(e){return String(e.id||e.order_serial_no||"").replace(/\D/g,"").padStart(14,"0").slice(-14)}function Ce(e){return!e||!e.length?"":e.map(s=>`[ ${s.quantity} x ${s.product_name}${s.variation_names?` (${s.variation_names})`:""} - ]`).join(" ")}function Pe(e){return!e||!e.length?1:e.reduce((s,o)=>s+(Number(o.quantity)||0),0)||1}function S(e,s=34){const o=String(e||"0");let i=0,l="";const r=2;for(let d=0;d<o.length;d++){const c=o.charCodeAt(d);[c>>2&1,c>>1&1,c&1].forEach(_=>{if(_){const f=r+c%2;l+=`<rect x="${i}" y="0" width="${f}" height="${s}" fill="#000"/>`,i+=f}i+=r}),i+=r}const a=Math.max(i,80);return`<svg xmlns="http://www.w3.org/2000/svg" width="${a}" height="${s}" viewBox="0 0 ${a} ${s}">${l}</svg>`}function Se(e){return`https://api.qrserver.com/v1/create-qr-code/?size=88x88&margin=0&data=${encodeURIComponent(String(e||""))}`}function Ee(e,s={}){var f,w;const o=e.order_address||[],i=o.find(A=>A.address_type===B.SHIPPING)||o[0]||null,l=e.order_products||e.products||[],r=$e(e),a=s.company_city||"",d=s.company_address||"",c=(i==null?void 0:i.full_name)||((f=e.user)==null?void 0:f.name)||"",p=i?ve(i):((w=e.user)==null?void 0:w.phone)||"",_=((i==null?void 0:i.city)||"").toUpperCase();return{brandName:s.company_name||"Courier",destinationCode:ke(i==null?void 0:i.city),orderRef:`#${e.order_serial_no}`,orderRefRaw:String(e.order_serial_no),trackingNo:r,consigneeName:c,consigneePhone:p,deliveryAddress:we(i),shipperName:s.company_name||"",shipperPhone:`${s.company_calling_code||""}${s.company_phone||""}`.trim(),pickupAddress:d,returnAddress:d,pieces:Pe(l),origin:a||"—",destination:_||"—",returnCity:a||"—",remarks:(e.note||"CALL BEFORE DELIVERY").toUpperCase(),amount:e.total_amount_price||e.total_currency_price||"",date:e.order_date||e.order_datetime||"",orderTypeLabel:e.order_type===T.PICK_UP?"Pick Up":"Normal",orderDetails:Ce(l),orderRefBarcodeSvg:S(String(e.order_serial_no)),trackingBarcodeSvg:S(r),qrCodeUrl:Se(`ORDER:${e.order_serial_no}|${r}`)}}function Oe(e,s=3){const o=[];for(let i=0;i<e.length;i+=s){const l=e.slice(i,i+s);for(;l.length<s;)l.push(null);o.push(l)}return o}function Ae(e){const s=[...new Set(e.filter(Boolean))];return Promise.all(s.map(o=>new Promise(i=>{const l=new Image;l.onload=()=>i(),l.onerror=()=>i(),l.src=o})))}const Te=`
@page { size: A4 portrait; margin: 4mm; }
* { box-sizing: border-box; }
body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
.shipping-slip-page {
  width: 100%;
  height: 287mm;
  page-break-after: always;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 1.5mm;
}
.shipping-slip-page:last-child { page-break-after: auto; }
.shipping-slip-slot {
  flex: 0 0 32%;
  min-height: 32%;
  max-height: 32%;
  overflow: hidden;
  display: flex;
}
.shipping-slip-slot--empty { visibility: hidden; pointer-events: none; }
.courier-slip {
  width: 100%;
  height: 100%;
  border: 1px solid #000;
  font-size: 10px;
  line-height: 1.32;
  background: #fff;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.courier-slip__header {
  display: grid;
  grid-template-columns: 1fr 1.1fr 1.4fr auto;
  align-items: center;
  gap: 3px;
  padding: 3px 5px;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
}
.courier-slip__brand { font-size: 19px; font-weight: 700; line-height: 1.1; }
.courier-slip__barcode-block { text-align: center; }
.courier-slip__barcode { display: flex; justify-content: center; min-height: 30px; }
.courier-slip__barcode svg { max-width: 100%; height: 30px; }
.courier-slip__barcode-label { font-size: 9px; font-weight: 700; margin-top: 1px; line-height: 1.2; }
.courier-slip__dest-code { font-size: 17px; font-weight: 700; padding: 0 3px; text-align: center; line-height: 1; }
.courier-slip__body {
  display: grid;
  grid-template-columns: 1.35fr 0.95fr 0.85fr;
  flex: 1 1 auto;
  min-height: 0;
}
.courier-slip__col {
  border-right: 1px solid #000;
  display: flex;
  flex-direction: column;
  min-height: 0;
}
.courier-slip__col:last-child { border-right: none; }
.courier-slip__col--left {
  display: grid;
  grid-template-rows: minmax(0, 1.05fr) minmax(0, 0.95fr);
}
.courier-slip__section {
  border-bottom: 1px solid #000;
  display: flex;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
}
.courier-slip__section--full {
  flex: 1 1 auto;
  display: flex;
  flex-direction: column;
  border-bottom: none;
  min-height: 0;
}
.courier-slip__section-title {
  margin: 0;
  padding: 3px 5px;
  background: #d3d3d3;
  font-size: 10px;
  font-weight: 700;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
  line-height: 1.2;
}
.courier-slip__kv {
  width: 100%;
  border-collapse: collapse;
  table-layout: fixed;
  flex: 1 1 auto;
}
.courier-slip__kv th, .courier-slip__kv td {
  border-bottom: 1px solid #000;
  padding: 3px 5px;
  vertical-align: top;
  text-align: left;
  line-height: 1.28;
}
.courier-slip__kv th { font-weight: 400; width: 36%; white-space: nowrap; font-size: 9.5px; }
.courier-slip__kv td { font-weight: 700; font-size: 10px; word-break: break-word; }
.courier-slip__kv--shipment th { width: 40%; }
.courier-slip__kv tr:last-child th, .courier-slip__kv tr:last-child td { border-bottom: none; }
.courier-slip__remarks { text-transform: uppercase; font-size: 9.5px; line-height: 1.25; }
.courier-slip__qr-wrap {
  display: flex;
  justify-content: center;
  align-items: center;
  padding: 2px 4px;
  border-bottom: 1px solid #000;
  flex: 0 0 auto;
}
.courier-slip__qr { width: 64px; height: 64px; object-fit: contain; display: block; }
.courier-slip__footer {
  border-top: 1px solid #000;
  padding: 4px 6px;
  font-size: 9.5px;
  line-height: 1.35;
  flex: 0 0 auto;
}
.courier-slip__footer strong { margin-right: 4px; }
`;function Le(e,s="Print",o=null){const i=window.open("","_blank");if(!i)return null;const l=o||Te;i.document.open(),i.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${s}</title><style>${l}</style></head><body>${e}</body></html>`),i.document.close();const r=()=>{i.focus(),i.print(),i.close()},a=i.document.images;if(!a.length)return setTimeout(r,200),i;let d=0;const c=()=>{d+=1,d>=a.length&&r()};return Array.from(a).forEach(p=>{p.complete?c():(p.onload=c,p.onerror=c)}),setTimeout(r,2500),i}const Ne={name:"OnlineOrderShippingSlipPrintComponent",components:{OnlineOrderShippingSlipComponent:ye},data(){return{slipPages:[]}},mounted(){this.$store.dispatch("company/lists").catch(()=>{})},computed:{company(){return this.$store.getters["company/lists"]||{}}},methods:{async printOrders(e){var p;const s=[...new Set((e||[]).filter(Boolean))];if(!s.length)return!1;const o=await D(!0),i=o.apply_shipping_slip?Math.max(1,Math.min(6,Number(o.labels_per_page)||1)):3,l=[];for(const _ of s){const f=await this.$store.dispatch("onlineOrder/show",_);l.push(Ee(f.data.data,this.company))}if(!l.length)return g.error(this.$t("message.no_data_found")),!1;await Ae(l.map(_=>_.qrCodeUrl)),this.slipPages=Oe(l,i),await this.$nextTick(),await new Promise(_=>setTimeout(_,350));const r=this.$refs.printRoot,a=(p=r==null?void 0:r.innerHTML)==null?void 0:p.trim();if(!a)return g.error(this.$t("message.something_wrong")),!1;const d=I(o);return Le(a,this.$t("menu.online_orders"),d)?!0:(g.error("Please allow pop-ups to print shipping slips."),!1)},clear(){this.slipPages=[]}}},Re={ref:"printRoot",class:"shipping-slip-print-root"};function qe(e,s,o,i,l,r){const a=E("OnlineOrderShippingSlipComponent");return x((u(),h("div",Re,[(u(!0),h(y,null,C(l.slipPages,(d,c)=>(u(),h("div",{key:"page-"+c,class:"shipping-slip-page"},[(u(!0),h(y,null,C(d,(p,_)=>(u(),h("div",{key:"slot-"+c+"-"+_,class:O(["shipping-slip-slot",{"shipping-slip-slot--empty":!p}])},[p?(u(),N(a,{key:0,slip:p},null,8,["slip"])):m("",!0)],2))),128))]))),128))],512)),[[L,l.slipPages.length>0]])}const _t=v(Ne,[["render",qe],["__scopeId","data-v-a384d608"]]),Me={name:"OnlineOrderCancelModal",components:{LoadingComponent:U},emits:["done"],data(){return{loading:{isActive:!1},order:null,form:{reason:"",cancelPostEx:!0},error:""}},computed:{hasPostEx(){var e;return!!((e=this.order)!=null&&e.postex_tracking_number)},isOnTheWay(){var e;return Number((e=this.order)==null?void 0:e.status)===k.ON_THE_WAY},postexLooksInTransit(){var s;const e=String(((s=this.order)==null?void 0:s.postex_status)||"").toLowerCase();return e?e.includes("out for")||e.includes("transit")||e.includes("deliver")||e.includes("picked")||e.includes("warehouse")||e.includes("en-route")||e.includes("en route"):!1},showDeliveryWarning(){return this.isOnTheWay||this.hasPostEx||this.postexLooksInTransit}},methods:{open(e){this.order=e||null,this.form.reason="",this.form.cancelPostEx=!!this.hasPostEx,this.error="",$.modalShow("#orderCancelModal")},close(){$.modalHide("#orderCancelModal"),this.error="",this.form.reason="",this.order=null},async cancelPostExApi(e){await P.put(`admin/online-order/${e}/postex/cancel`)},async submitCancelPostExOnly(){var e,s,o;if(!(!((e=this.order)!=null&&e.id)||!this.hasPostEx))try{this.loading.isActive=!0,await this.cancelPostExApi(this.order.id),g.success(this.$t("button.cancel_postex")||"PostEx cancelled"),this.$emit("done",{orderId:this.order.id,canceledOrder:!1,canceledPostEx:!0}),this.close()}catch(i){g.error(((o=(s=i==null?void 0:i.response)==null?void 0:s.data)==null?void 0:o.message)||(i==null?void 0:i.message)||this.$t("message.something_wrong"))}finally{this.loading.isActive=!1}},async submitCancelOrder(){var s,o,i,l,r;if(!((s=this.order)!=null&&s.id))return;const e=String(this.form.reason||"").trim();if(!e){this.error=this.$t("message.reason_required")||"Reason is required.";return}this.error="";try{this.loading.isActive=!0,await P.post(`admin/online-order/change-status/${this.order.id}`,{status:k.CANCELED,reason:e});let a=!1;if(this.form.cancelPostEx&&this.hasPostEx)try{await this.cancelPostExApi(this.order.id),a=!0}catch(d){g.error((this.$t("message.postex_cancel_failed_order_canceled")||"Order canceled, but PostEx cancel failed: ")+(((i=(o=d==null?void 0:d.response)==null?void 0:o.data)==null?void 0:i.message)||(d==null?void 0:d.message)||""))}g.successFlip(1,this.$t("label.status")),this.$emit("done",{orderId:this.order.id,canceledOrder:!0,canceledPostEx:a}),this.close()}catch(a){this.error=((r=(l=a==null?void 0:a.response)==null?void 0:l.data)==null?void 0:r.message)||(a==null?void 0:a.message)||this.$t("message.something_wrong")}finally{this.loading.isActive=!1}}}},ze={id:"orderCancelModal",class:"modal"},Be={class:"modal-dialog"},De={class:"modal-header"},Ie={class:"modal-title"},Ue={class:"modal-body"},He={key:0,class:"mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"},We={class:"font-semibold mb-1"},je={class:"leading-relaxed"},Ve={key:0,class:"mt-2 text-xs font-medium"},Fe={key:0},Ye={class:"form-row"},Ke={class:"form-col-12"},Qe={for:"cancel_reason",class:"db-field-title required"},Ge=["placeholder"],Je={key:0,class:"db-field-alert"},Ze={key:0,class:"form-col-12"},Xe={class:"flex items-start gap-2 cursor-pointer select-none"},et={class:"text-sm leading-5"},tt={class:"font-semibold text-heading"},st={class:"block text-xs text-slate-500 mt-0.5"},it={class:"form-col-12"},ot={class:"modal-btns flex flex-wrap gap-2 justify-end"},nt=["disabled"],lt=["disabled"];function rt(e,s,o,i,l,r){var d;const a=E("LoadingComponent");return u(),h(y,null,[R(a,{props:l.loading},null,8,["props"]),t("div",ze,[t("div",Be,[t("div",De,[t("h3",Ie,n(e.$t("label.canceled")||"Cancel Order"),1),t("button",{type:"button",class:"modal-close fa-solid fa-xmark text-xl text-slate-400 hover:text-red-500",onClick:s[0]||(s[0]=b((...c)=>r.close&&r.close(...c),["prevent"]))})]),t("div",Ue,[r.showDeliveryWarning?(u(),h("div",He,[t("p",We,n(e.$t("message.cancel_delivery_warning_title")||"This order may already be out for delivery"),1),t("p",je,n(e.$t("message.cancel_delivery_warning_body")||"Cancelling here only updates the shop order. The PostEx parcel can still move with the courier unless you also cancel PostEx."),1),(d=l.order)!=null&&d.postex_tracking_number?(u(),h("p",Ve,[q(n(e.$t("label.tracking_no")||"Tracking")+": "+n(l.order.postex_tracking_number)+" ",1),l.order.postex_status?(u(),h("span",Fe," · "+n(l.order.postex_status),1)):m("",!0)])):m("",!0)])):m("",!0),t("form",{onSubmit:s[5]||(s[5]=b((...c)=>r.submitCancelOrder&&r.submitCancelOrder(...c),["prevent"])),class:"w-full block"},[t("div",Ye,[t("div",Ke,[t("label",Qe,n(e.$t("label.reason")),1),x(t("input",{id:"cancel_reason","onUpdate:modelValue":s[1]||(s[1]=c=>l.form.reason=c),type:"text",class:O(["db-field-control",l.error?"invalid":""]),placeholder:e.$t("label.reason")||"Reason"},null,10,Ge),[[M,l.form.reason]]),l.error?(u(),h("small",Je,n(l.error),1)):m("",!0)]),r.hasPostEx?(u(),h("div",Ze,[t("label",Xe,[x(t("input",{type:"checkbox","onUpdate:modelValue":s[2]||(s[2]=c=>l.form.cancelPostEx=c),class:"mt-1 cs-custom-checkbox"},null,512),[[z,l.form.cancelPostEx]]),t("span",et,[t("span",tt,n(e.$t("button.cancel_postex")||"Cancel PostEx"),1),t("span",st,n(e.$t("message.cancel_postex_with_order_hint")||"Also call PostEx cancel for this tracking number when saving."),1)])])])):m("",!0),t("div",it,[t("div",ot,[t("button",{type:"button",class:"modal-btn-outline modal-close",onClick:s[3]||(s[3]=b((...c)=>r.close&&r.close(...c),["prevent"]))},[s[6]||(s[6]=t("i",{class:"lab lab-fill-close-circle"},null,-1)),t("span",null,n(e.$t("button.close")),1)]),r.hasPostEx?(u(),h("button",{key:0,type:"button",class:"db-btn py-2 text-white bg-rose-600",disabled:l.loading.isActive,onClick:s[4]||(s[4]=b((...c)=>r.submitCancelPostExOnly&&r.submitCancelPostExOnly(...c),["prevent"]))},[s[7]||(s[7]=t("i",{class:"fa-solid fa-truck"},null,-1)),t("span",null,n(e.$t("button.cancel_postex")||"Cancel PostEx"),1)],8,nt)):m("",!0),t("button",{type:"submit",class:"db-btn py-2 text-white bg-[#FB4E4E]",disabled:l.loading.isActive},[s[8]||(s[8]=t("i",{class:"lab lab-fill-close-circle"},null,-1)),t("span",null,n(e.$t("button.cancel_order")||e.$t("label.canceled")||"Cancel Order"),1)],8,lt)])])])],32)])])])],64)}const mt=v(Me,[["render",rt]]);export{mt as O,_t as a};
