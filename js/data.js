const MENU_CATEGORIES = ['Food', 'Beverage', 'Special', 'Add on'];
let menuItems = [];
let cart = [];
let liveOrders = [];
let currentUser = null;
let currentRole = 'customer';
let selectedPaymentMethod = 'Cash';
let selectedPickupOption = 'Standard';

async function api(action, payload = {}) {
    const response = await fetch(`api.php?action=${encodeURIComponent(action)}`, {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify(payload), credentials: 'same-origin'
    });
    const result = await response.json();
    if (!response.ok || result.success === false) throw new Error(result.message || 'Request failed.');
    return result;
}
async function loadMenu() {
    const result = await api('menu');
    menuItems = result.items.map(m => ({...m, id:Number(m.id), price:Number(m.price), available:Number(m.available)===1, hidden:Number(m.hidden)===1}));
}
