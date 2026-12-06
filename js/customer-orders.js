function switchOrderSubTab(tabName, btn) {
    document.querySelectorAll('.sub-tab-btn').forEach(b=>b.classList.remove('active')); 
    if(btn)btn.classList.add('active');
    ['my-orders','history'].forEach(t=>document.getElementById(`subtab-${t}`).classList.add('hidden'));
    document.getElementById(`subtab-${tabName}`).classList.remove('hidden');
    if(tabName==='history') renderCustomerOrders();
}

function selectPaymentMethod(btn,method){
    selectedPaymentMethod=method;
    btn.parentElement.querySelectorAll('.opt-btn').forEach(b=>b.classList.remove('active'));
    btn.classList.add('active');const box=document.getElementById('qr-generator-box');
    if(method==='QR'){box.classList.remove('hidden');updateQrCodeDisplay();    
    }else box.classList.add('hidden');
}

function selectPickupOption(btn,option){selectedPickupOption=option;
    btn.parentElement.querySelectorAll('.opt-btn').forEach(b=>b.classList.remove('active'));
    btn.classList.add('active');
}

function clearOrderNote(){document.getElementById('order-note').value='';
}

function updateQrCodeDisplay(){
    const box=document.getElementById('qr-generator-box'),render=document.getElementById('qr-code-render');
    if(!box||!render)return;const total=getCartTotal();
    document.getElementById('qr-amount-badge').textContent=`RM ${total.toFixed(2)}`;
    document.getElementById('qr-ref-text').textContent='Demo QR only – not a real payment QR';
    render.innerHTML=buildQrSvg('NEXGEN DEMO QR',148);
}

function hashString(s){
    let h=2166136261;for(let i=0;i<s.length;i++){h^=s.charCodeAt(i);
    h=Math.imul(h,16777619);}return h;
}

function buildQrSvg(text,size=148){
    const grid=15,cell=Math.floor(size/grid),seed=Math.abs(hashString(text));let rects='';
    for(let r=0;r<grid;r++)for(let c=0;c<grid;c++)if(((seed>>(r+c)%31)^(r*7+c*13))&1)rects+=`<rect x="${c*cell}" y="${r*cell}" width="${cell}" height="${cell}" fill="#111827"/>`;
    return `<svg width="${grid*cell}" height="${grid*cell}" viewBox="0 0 ${grid*cell} ${grid*cell}" xmlns="http://www.w3.org/2000/svg"><rect width="100%" height="100%" fill="#fff"/>${rects}</svg>`;
}

async function placeOrder(){
    if(!cart.length){alert('Please add items to your cart first!');
        return;
    }try{const r=await api('place_order',{items:cart.map(x=>({id:x.id,qty:x.qty})),payment:selectedPaymentMethod,pickup:selectedPickupOption,note:document.getElementById('order-note').value.trim()});cart=[];
    clearOrderNote();renderCart();await renderCustomerOrders();alert(`Order ${r.order_number} placed! Total: RM ${Number(r.total).toFixed(2)}`);
}catch(err){alert(err.message); 
}
}

async function renderCustomerOrders(){
    const el=document.getElementById('subtab-history');try{const r=await api('orders');
        if(!r.orders.length){el.innerHTML='<p class="empty-msg">No order history yet.</p>';
            return;
        }el.innerHTML=r.orders.map(o=>`<div class="receipt-card"><h3>${o.order_number}</h3>
            <p>Status: ${o.order_status}</p><hr class="dashed-line">
            <ul class="receipt-list">${o.items.map(i=>`
                <li><span>${escapeHtml(i.name)}</span>
                <span>x${i.qty} · RM ${Number(i.line_total).toFixed(2)}</span>
                </li>`).join('')}
                </ul>
                <hr class="dashed-line"><div class="receipt-total">
                <span>Total</span>
                <strong>RM ${Number(o.total_amount).toFixed(2)}</strong>
                </div><small>${o.ordered_at}</small>
                </div>`).join('');}catch(e){el.innerHTML=`<p>${escapeHtml(e.message)}</p>`;
            }
        }
function escapeHtml(v){return String(v??'').replace(/[&<>"']/g,
    c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function reorderSample(){
    alert('Please select items again from the Catalog.');
}