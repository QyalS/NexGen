function renderCustomerCatalog(filterText = '') {
    const container = document.getElementById('customer-menu-container');
    container.innerHTML = '';

    MENU_CATEGORIES.forEach(cat => {
        const items = menuItems.filter(m =>
            !m.hidden &&
            m.category === cat &&
            m.name.toLowerCase().includes(filterText.toLowerCase())
        );

        const gridClass = cat === 'Special' ? 'items-grid special-grid' : 'items-grid';
        const cardsHTML = items.map(item => `
            <div class="food-card">
                <div class="food-top-bar">
                    <span class="food-category-tag">${escapeHtml(item.category)}</span>
                </div>
                <div class="food-info">
                    <div>
                        <div class="food-title">${escapeHtml(item.name)}</div>
                        <div class="food-price">RM ${item.price.toFixed(2)}</div>
                    </div>
                    ${item.available
                        ? `<button class="btn-add-mini" onclick="addToCart(${item.id})">+ Add</button>`
                        : `<span class="sold-out-badge">Sold Out</span>`
                    }
                </div>
            </div>
        `).join('');

        container.innerHTML += `
            <div class="category-block">
                <h4>${cat}</h4>
                <div class="${gridClass}">${cardsHTML || '<p class="empty-msg">No visible items.</p>'}</div>
            </div>
        `;
    });
}

function addToCart(itemId) {
    const item = menuItems.find(m => m.id === itemId && !m.hidden);
    if (!item || !item.available) return;

    const existing = cart.find(c => c.id === itemId);
    if (existing) {
        existing.qty++;
    } else {
        cart.push({ id: item.id, name: item.name, price: item.price, qty: 1 });
    }
    renderCart();
}

function updateCartQty(itemId, delta) {
    const index = cart.findIndex(c => c.id === itemId);
    if (index === -1) return;

    cart[index].qty += delta;
    if (cart[index].qty <= 0) {
        cart.splice(index, 1);
    }
    renderCart();
}

function getCartTotal() {
    return cart.reduce((sum, item) => sum + (item.price * item.qty), 0);
}

function renderCart() {
    const listEl = document.getElementById('cart-items-list');
    const checkoutGrid = document.getElementById('checkout-grid');
    const total = getCartTotal();

    if (cart.length === 0) {
        listEl.innerHTML = `<p class="empty-msg">Your cart is empty.</p>`;
        checkoutGrid.innerHTML = `<p class="empty-msg">No items selected.</p>`;
    } else {
        listEl.innerHTML = cart.map(item => `
            <div>
                <div class="cart-item-pill">
                    <span>${escapeHtml(item.name)}</span>
                    <span>RM ${(item.price * item.qty).toFixed(2)}</span>
                </div>
                <div class="qty-control">
                    <button onclick="updateCartQty(${item.id}, 1)">+</button>
                    <span>${item.qty}</span>
                    <button onclick="updateCartQty(${item.id}, -1)">-</button>
                </div>
            </div>
        `).join('');

        checkoutGrid.innerHTML = cart.map(item => `
            <div class="checkout-mini-card">
                <div>
                    <strong>${escapeHtml(item.name)}</strong>
                    <p style="font-size:12px; color:#6B7280;">RM ${(item.price * item.qty).toFixed(2)}</p>
                </div>
                <div class="qty-control" style="align-self:flex-start;">
                    <button onclick="updateCartQty(${item.id}, 1)">+</button>
                    <span>${item.qty}</span>
                    <button onclick="updateCartQty(${item.id}, -1)">-</button>
                </div>
            </div>
        `).join('');
    }

    document.getElementById('cart-sidebar-total').textContent = total.toFixed(2);
    document.getElementById('checkout-total').textContent = total.toFixed(2);
    updateQrCodeDisplay();
}