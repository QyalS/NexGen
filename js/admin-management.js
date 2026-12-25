// ADMIN: Search, print and export report data
function handleAdminSearch(query) {
    const activeTab = document.querySelector('#app-dashboard .tab-view:not(.hidden)');
    if (!activeTab) return;

    const keyword = (query || '').trim().toLowerCase();
    activeTab.querySelectorAll('.data-table tbody tr, .receipt-card').forEach(item => {
        item.style.display = !keyword || item.textContent.toLowerCase().includes(keyword) ? '' : 'none';
    });
}

function exportAdminFeedback() {
    const table = document.querySelector('#tab-admin-feedback table');
    if (!table) return;

    const rows = Array.from(table.querySelectorAll('tr')).map(row =>
        Array.from(row.querySelectorAll('th, td')).map(cell =>
            '"' + cell.innerText.trim().replace(/"/g, '""') + '"'
        ).join(',')
    );
    const csv = rows.join('\r\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'NexGen_Feedback_Report.csv';
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

function printAdminReport() {
    window.print();
}


// ADMIN: date-filtered sales ledger and printable transaction documents
let adminSalesRows = [];
function todayForInput() {
    const now = new Date();
    const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000);
    return local.toISOString().slice(0, 10);
}
async function loadAdminSales() {
    const fromEl=document.getElementById('sales-from'), toEl=document.getElementById('sales-to'), statusEl=document.getElementById('sales-status');
    if (!fromEl || !toEl || !statusEl) return;
    if (!fromEl.value) fromEl.value=todayForInput();
    if (!toEl.value) toEl.value=todayForInput();
    const body=document.getElementById('admin-sales-tbody');
    body.innerHTML='<tr><td colspan="7">Loading transactions...</td></tr>';
    try {
        const result=await api('admin_sales',{from:fromEl.value,to:toEl.value,status:statusEl.value});
        adminSalesRows=result.orders||[];
        document.getElementById('sales-total').textContent='RM '+Number(result.summary.sales||0).toFixed(2);
        document.getElementById('sales-completed').textContent=result.summary.completed||0;
        document.getElementById('sales-count').textContent=result.summary.total||0;
        body.innerHTML=adminSalesRows.map(o=>`<tr>
            <td>${escapeHtml(o.ordered_at)}</td><td>${escapeHtml(o.order_number)}</td>
            <td>${escapeHtml(o.full_name)}</td><td>${escapeHtml(o.payment_method)}</td>
            <td>${escapeHtml(o.order_status)}</td><td>RM ${Number(o.total_amount).toFixed(2)}</td>
            <td class="sales-document-actions"><button class="btn-sm-outline" onclick="printAdminOrder(${Number(o.order_id)},'Receipt')">Receipt</button><button class="btn-sm-outline" onclick="printAdminOrder(${Number(o.order_id)},'Invoice')">Invoice</button><button class="btn-sm-outline" onclick="printAdminOrder(${Number(o.order_id)},'Delivery Order')">DO</button></td>
        </tr>`).join('') || '<tr><td colspan="7">No transactions found for this period.</td></tr>';
    } catch(error) {
        body.innerHTML=`<tr><td colspan="7">${escapeHtml(error.message)}</td></tr>`;
    }
}
function exportAdminSales() {
    const headers=['Date & Time','Order Number','Customer','Contact','Payment','Pickup','Status','Total (RM)'];
    const rows=adminSalesRows.map(o=>[o.ordered_at,o.order_number,o.full_name,o.email_phone,o.payment_method,o.pickup_option,o.order_status,Number(o.total_amount).toFixed(2)]);
    const csv=[headers,...rows].map(row=>row.map(v=>'"'+String(v??'').replace(/"/g,'""')+'"').join(',')).join('\r\n');
    const blob=new Blob(['\ufeff'+csv],{type:'text/csv;charset=utf-8;'}),url=URL.createObjectURL(blob),link=document.createElement('a');
    link.href=url;link.download='NexGen_Sales_Report.csv';document.body.appendChild(link);link.click();link.remove();URL.revokeObjectURL(url);
}
async function printAdminOrder(orderId, documentType) {
    const popup=window.open('','_blank','width=850,height=700');
    if(!popup){alert('Please allow pop-ups to print transaction documents.');return;}
    popup.document.write('<p style="font:14px Arial;padding:24px">Preparing document...</p>');
    try {
        const result=await api('admin_order_detail',{id:orderId}),o=result.order;
        const money=n=>'RM '+Number(n||0).toFixed(2);
        const esc=v=>escapeHtml(v);
        const rows=o.items.map(item=>`<tr><td>${esc(item.item_name)}</td><td>${Number(item.quantity)}</td><td>${money(item.unit_price)}</td><td>${money(item.line_total)}</td></tr>`).join('');
        const title=documentType==='Delivery Order'?'DELIVERY ORDER':documentType.toUpperCase();
        popup.document.open();
        popup.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${title} - ${esc(o.order_number)}</title><style>body{font:14px Arial,sans-serif;color:#222;margin:36px}header{display:flex;justify-content:space-between;border-bottom:2px solid #222;padding-bottom:14px}h1{font-size:25px;margin:0}h2{font-size:20px;margin:24px 0 8px}.meta{line-height:1.7;margin:20px 0}table{width:100%;border-collapse:collapse;margin-top:18px}th,td{border:1px solid #bbb;padding:10px;text-align:left}th{background:#eee}.total{text-align:right;font-size:20px;font-weight:bold;margin-top:22px}.note{margin-top:24px;border:1px solid #bbb;padding:12px}.foot{margin-top:45px;text-align:center;color:#666;font-size:12px}@media print{button{display:none}}</style></head><body><header><div><h1>NexGen</h1><div>Food Ordering System</div></div><div style="text-align:right"><h2>${title}</h2><strong>${esc(o.order_number)}</strong></div></header><div class="meta"><strong>Customer:</strong> ${esc(o.full_name)}<br><strong>Contact:</strong> ${esc(o.email_phone)}<br><strong>Date:</strong> ${esc(o.ordered_at)}<br><strong>Payment:</strong> ${esc(o.payment_method)}<br><strong>Pickup:</strong> ${esc(o.pickup_option)}<br><strong>Status:</strong> ${esc(o.order_status)}</div><table><thead><tr><th>Item</th><th>Qty</th><th>Unit Price</th><th>Amount</th></tr></thead><tbody>${rows}</tbody></table><div class="total">Total: ${money(o.total_amount)}</div>${o.order_note?`<div class="note"><strong>Order note:</strong> ${esc(o.order_note)}</div>`:''}<div class="foot">Thank you for choosing NexGen.</div><script>window.onload=()=>window.print();<\/script></body></html>`);
        popup.document.close();
    } catch(error) { popup.close(); alert(error.message); }
}
