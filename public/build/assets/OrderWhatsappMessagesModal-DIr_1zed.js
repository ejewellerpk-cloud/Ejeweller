import{o as E,$ as c,_ as v,c as x,a as _}from"./globalState-CHvUduul.js";import{a as A}from"./addressTypeEnum-B8tmtoFX.js";import{k as d,l as h,n as a,A as r,F as C,t as N,v as f,q as D}from"./vendor-toast-Cm1YhRwr.js";function g(e="",t=""){const n=`${e||""}${t||""}`.replace(/\D+/g,"");return n?n.startsWith("0")&&n.length>=11?`92${n.slice(1)}`:n:""}function F(e){var t,n,o;return(((t=e==null?void 0:e.user)==null?void 0:t.name)||((o=(n=e==null?void 0:e.order_address)==null?void 0:n[0])==null?void 0:o.full_name)||"Customer").trim()}function W(e){var o;const t=(e==null?void 0:e.order_address)||[],n=t.find(i=>Number(i.address_type)===Number(A.SHIPPING))||t[0]||null;return n!=null&&n.phone?g(n.country_code,n.phone):(o=e==null?void 0:e.user)!=null&&o.phone?g(e.user.country_code,e.user.phone):""}function O(e={},t={}){return e.company_name||t.site_name||"our store"}function M(e){return`#${(e==null?void 0:e.order_serial_no)||(e==null?void 0:e.id)||""}`}function I(e){return(e==null?void 0:e.total_currency_price)||(e==null?void 0:e.total_amount_price)||""}function T(e){return e!=null&&e.postex_tracking_number?`
Tracking: ${e.postex_tracking_number}`:""}function S(e){const t=(e==null?void 0:e.order_products)||(e==null?void 0:e.products)||[];return t.length?`
Items:
${t.slice(0,6).map(o=>`• ${o.quantity} x ${o.product_name}${o.variation_names?` (${o.variation_names})`:""}`).join(`
`)}${t.length>6?`
• …`:""}`:""}function P(e){const t=Array.isArray(e==null?void 0:e.order_timeline)?e.order_timeline:[],n=new Set(t.map(i=>Number(i.status))),o=Number((e==null?void 0:e.status)||0);return o&&n.add(o),t.length===0&&(o===c.CANCELED||o===c.REJECTED?(n.add(c.PENDING),n.add(o)):[c.PENDING,c.CONFIRMED,c.ON_THE_WAY,c.DELIVERED].forEach(i=>{i<=o&&n.add(i)})),n}function R(e,{company:t={},setting:n={}}={}){Number((e==null?void 0:e.status)||0);const o=Number(e==null?void 0:e.order_type)===E.PICK_UP,i=F(e),l=O(t,n),s=M(e),u=I(e),b=W(e),y=S(e),k=T(e),$=P(e),p=[{key:"pending",status:c.PENDING,title:"Order received",description:"Thank you / we received your order",message:`Assalam o Alaikum ${i},

We have received your order ${s} at ${l}.
`+(u?`Amount: ${u}
`:"")+`${y}

We will confirm it shortly. Thank you!`},{key:"confirmed",status:c.CONFIRMED,title:"Order confirmed",description:"Confirm order to the customer",message:`Assalam o Alaikum ${i},

Your order ${s} has been *confirmed* ✅
`+(u?`Amount: ${u}
`:"")+`${y}

`+(o?`You can collect it from our store when ready.
`:`We are preparing it for delivery.
`)+`Thank you for shopping at ${l}!`}];return o||p.push({key:"on_the_way",status:c.ON_THE_WAY,title:"Out for delivery",description:"Order is on the way",message:`Assalam o Alaikum ${i},

Good news! Your order ${s} is *out for delivery* 🚚
`+(u?`Please keep ${u} ready (if COD).
`:"")+`${k}

Our rider will contact you soon. — ${l}`}),p.push({key:"delivered",status:c.DELIVERED,title:o?"Ready / completed":"Delivered",description:o?"Order completed / handed over":"Order delivered successfully",message:o?`Assalam o Alaikum ${i},

Your order ${s} is ready/completed.
Thank you for choosing ${l}! 💎`:`Assalam o Alaikum ${i},

Your order ${s} has been *delivered* successfully ✅
We hope you love it!

Thank you for shopping at ${l}.`}),e!=null&&e.postex_tracking_number&&p.push({key:"tracking",status:null,title:"Tracking update",description:"Share courier tracking number",forceEnabled:!0,message:`Assalam o Alaikum ${i},

Your order ${s} tracking update:
Tracking No: *${e.postex_tracking_number}*
`+(e.postex_status?`Status: ${e.postex_status}
`:"")+`
— ${l}`}),p.push({key:"canceled",status:c.CANCELED,title:"Order canceled",description:"Inform customer about cancellation",message:`Assalam o Alaikum ${i},

Your order ${s} has been *canceled*.
`+(e!=null&&e.reason?`Reason: ${e.reason}
`:"")+`
If you have any questions, reply on WhatsApp. — ${l}`},{key:"rejected",status:c.REJECTED,title:"Order rejected",description:"Inform customer order was rejected",message:`Assalam o Alaikum ${i},

Unfortunately we could not process order ${s}.
`+(e!=null&&e.reason?`Reason: ${e.reason}
`:"")+`
Please contact us for help. — ${l}`}),p.map(m=>{const w=!!m.forceEnabled||m.status!=null&&$.has(Number(m.status));return{...m,enabled:w,phone:b,waUrl:b?`https://wa.me/${b}?text=${encodeURIComponent(m.message)}`:""}})}const Y={name:"OrderWhatsappMessagesModal",data(){return{stages:[],phone:""}},computed:{company(){return this.$store.getters["company/lists"]||{}},setting(){return this.$store.getters["frontendSetting/lists"]||{}}},methods:{open(e){var n;if(!(e!=null&&e.id))return;this.$store.dispatch("company/lists").catch(()=>{});const t=R(e,{company:this.company,setting:this.setting});this.stages=t,this.phone=((n=t[0])==null?void 0:n.phone)||"",_.modalShow("#orderWhatsappMessagesModal")},close(){_.modalHide("#orderWhatsappMessagesModal")},async copyMessage(e){if(!(!(e!=null&&e.enabled)||!e.message))try{await navigator.clipboard.writeText(e.message),x.success("Message copied")}catch{prompt("Copy message",e.message)}},openWhatsapp(e){if(!(e!=null&&e.enabled)||!e.waUrl){x.error("Customer phone missing");return}window.open(e.waUrl,"_blank")}}},L={class:"modal-dialog !max-w-2xl overflow-hidden"},U={class:"modal-header !border-0 !pb-0 items-start"},j={class:"flex items-start gap-3 min-w-0"},B={class:"min-w-0"},G={key:0,class:"mt-1 text-xs text-heading font-medium",dir:"ltr"},H={key:1,class:"mt-1 text-xs text-amber-600 font-medium"},q={class:"modal-body space-y-3 max-h-[70vh] overflow-y-auto"},V={class:"flex flex-wrap items-start justify-between gap-3"},J={class:"min-w-0"},z={class:"flex items-center gap-2"},K={class:"text-sm font-semibold text-heading"},Q={class:"text-xs text-[#6E7191] mt-0.5"},X={class:"flex flex-wrap gap-2"},Z=["disabled","onClick"],ee=["disabled","onClick"],te={class:"modal-footer !border-[#EFF0F6]"};function se(e,t,n,o,i,l){return d(),h("div",{id:"orderWhatsappMessagesModal",class:"modal",onClick:t[2]||(t[2]=D((...s)=>l.close&&l.close(...s),["self"]))},[a("div",L,[a("div",U,[a("div",j,[t[5]||(t[5]=a("span",{class:"inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#25D366]/15 text-[#128C7E]"},[a("i",{class:"fa-brands fa-whatsapp text-xl"})],-1)),a("div",B,[t[3]||(t[3]=a("h3",{class:"modal-title !normal-case !text-[20px] !leading-7 font-semibold text-heading"}," WhatsApp messages ",-1)),t[4]||(t[4]=a("p",{class:"mt-1 text-sm text-[#6E7191]"}," Completed stages are enabled. Copy message or open WhatsApp chat. ",-1)),i.phone?(d(),h("p",G," Customer: "+r(i.phone),1)):(d(),h("p",H," No customer phone on this order — Copy still works; Open WhatsApp needs a number. "))])]),a("button",{type:"button",class:"modal-close",onClick:t[0]||(t[0]=(...s)=>l.close&&l.close(...s))},[...t[6]||(t[6]=[a("i",{class:"fa-solid fa-xmark"},null,-1)])])]),a("div",q,[(d(!0),h(C,null,N(i.stages,s=>(d(),h("div",{key:s.key,class:f(["rounded-xl border px-3.5 py-3 transition",s.enabled?"border-[#D1FADF] bg-[#F6FEF9]":"border-[#EFF0F6] bg-[#F7F7FC] opacity-70"])},[a("div",V,[a("div",J,[a("div",z,[a("h4",K,r(s.title),1),a("span",{class:f(["text-[10px] uppercase tracking-wide font-semibold px-1.5 py-0.5 rounded",s.enabled?"bg-emerald-100 text-emerald-700":"bg-gray-200 text-gray-500"])},r(s.enabled?"Ready":"Locked"),3)]),a("p",Q,r(s.description),1)]),a("div",X,[a("button",{type:"button",class:f(["db-btn h-8 px-3 text-xs",s.enabled?"bg-white border border-[#D9DBE9] text-heading":"bg-gray-100 text-gray-400 cursor-not-allowed"]),disabled:!s.enabled,onClick:u=>l.copyMessage(s)},[...t[7]||(t[7]=[a("i",{class:"fa-regular fa-copy"},null,-1),a("span",null,"Copy",-1)])],10,Z),a("button",{type:"button",class:f(["db-btn h-8 px-3 text-xs text-white",s.enabled&&s.waUrl?"bg-[#25D366]":"bg-gray-300 cursor-not-allowed"]),disabled:!s.enabled||!s.waUrl,onClick:u=>l.openWhatsapp(s)},[...t[8]||(t[8]=[a("i",{class:"fa-brands fa-whatsapp"},null,-1),a("span",null,"WhatsApp",-1)])],10,ee)])]),a("pre",{class:f(["mt-3 whitespace-pre-wrap break-words rounded-lg bg-white/80 border border-[#EFF0F6] p-3 text-xs text-[#4E4B66] leading-5",{"opacity-50":!s.enabled}])},r(s.message),3)],2))),128))]),a("div",te,[a("button",{type:"button",class:"modal-btn-outline",onClick:t[1]||(t[1]=(...s)=>l.close&&l.close(...s))},r(e.$t("button.close")),1)])])])}const ie=v(Y,[["render",se]]);export{ie as O};
