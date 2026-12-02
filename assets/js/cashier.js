/* ==========================================================================
   MotoShop - Cashier POS JavaScript
   ========================================================================== */

let cart = []; // {id, name, code, price, quantity, stock}
let discount = 0;
const TAX_RATE = 0;

function getPosSiteUrl() {
    return typeof SITE_URL !== 'undefined' ? SITE_URL : '';
}

function getPosCsrfToken() {
    return typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '';
}

function formatMoney(amount) {
    return Number(amount || 0).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}

/**
 * AJAX product search
 */
async function searchProducts(query) {
    const resultsBox = document.getElementById('searchResults') || document.querySelector('.product-search-results');
    if (!resultsBox) return;

    const trimmed = query.trim();
    if (!trimmed) {
        resultsBox.innerHTML = '';
        resultsBox.classList.add('d-none');
        return;
    }

    try {
        const url = `${getPosSiteUrl()}/cashier/transaction.php?action=search&q=${encodeURIComponent(trimmed)}`;
        const response = await fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await response.json();
        const items = Array.isArray(data) ? data : (data.products || []);

        if (!items.length) {
            resultsBox.innerHTML = '<div class="p-3 text-muted text-center">No products found</div>';
            resultsBox.classList.remove('d-none');
            return;
        }

        resultsBox.innerHTML = '';
        items.forEach(product => {
            const itemEl = document.createElement('div');
            itemEl.className = 'product-search-item';
            const imgSrc = product.image ? `${getPosSiteUrl()}/uploads/products/${product.image}` : `${getPosSiteUrl()}/assets/img/no-image.png`;
            itemEl.innerHTML = `
                <img src="${escapeHtml(imgSrc)}" alt="${escapeHtml(product.name)}" onerror="this.style.display='none'">
                <div class="item-meta">
                    <div class="fw-semibold text-truncate">${escapeHtml(product.name)}</div>
                    <small class="text-muted">${escapeHtml(product.code || '')} | Stock: ${Number(product.stock || 0)}</small>
                </div>
                <div class="item-price">&#8369;${formatMoney(product.price)}</div>
            `;
            itemEl.addEventListener('click', () => {
                addToCart({
                    id: Number(product.id),
                    name: product.name,
                    code: product.code || '',
                    price: parseFloat(product.price),
                    stock: parseInt(product.stock || 0, 10)
                });
                resultsBox.innerHTML = '';
                resultsBox.classList.add('d-none');
                const searchInput = document.getElementById('productSearch');
                if (searchInput) {
                    searchInput.value = '';
                    searchInput.focus();
                }
            });
            resultsBox.appendChild(itemEl);
        });
        resultsBox.classList.remove('d-none');
    } catch (err) {
        resultsBox.innerHTML = '<div class="p-3 text-danger text-center">Search failed</div>';
        resultsBox.classList.remove('d-none');
    }
}

/**
 * Add product to POS cart or increment quantity
 */
function addToCart(product) {
    if (!product || product.stock <= 0) {
        alert('This product is out of stock.');
        return;
    }

    const existingIndex = cart.findIndex(item => item.id === product.id);
    if (existingIndex !== -1) {
        if (cart[existingIndex].quantity + 1 > cart[existingIndex].stock) {
            alert('Cannot exceed available stock.');
            return;
        }
        cart[existingIndex].quantity += 1;
    } else {
        cart.push({
            id: product.id,
            name: product.name,
            code: product.code || '',
            price: parseFloat(product.price),
            quantity: 1,
            stock: parseInt(product.stock, 10)
        });
    }

    renderCart();
}

/**
 * Remove item from POS cart
 */
function removeFromCart(index) {
    if (index >= 0 && index < cart.length) {
        cart.splice(index, 1);
        renderCart();
    }
}

/**
 * Update quantity of item in POS cart
 */
function updateQty(index, qty) {
    if (index < 0 || index >= cart.length) return;

    const parsed = parseInt(qty, 10);
    if (isNaN(parsed) || parsed <= 0) {
        removeFromCart(index);
        return;
    }

    if (parsed > cart[index].stock) {
        alert(`Only ${cart[index].stock} unit(s) available in stock.`);
        cart[index].quantity = cart[index].stock;
    } else {
        cart[index].quantity = parsed;
    }

    renderCart();
}

/**
 * Calculate subtotal, discount, tax, and total
 */
function calculateTotals() {
    const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    const discountInput = document.getElementById('discountInput');
    if (discountInput) {
        discount = Math.max(0, parseFloat(discountInput.value) || 0);
    }
    const appliedDiscount = Math.min(discount, subtotal);
    const taxable = subtotal - appliedDiscount;
    const tax = taxable * TAX_RATE;
    const total = Math.max(0, taxable + tax);

    return {
        subtotal,
        discount: appliedDiscount,
        tax,
        total
    };
}

/**
 * Render POS cart table and summary totals
 */
function renderCart() {
    const tbody = document.getElementById('cartTableBody') || document.querySelector('.pos-cart-table tbody');
    if (tbody) {
        tbody.innerHTML = '';
        if (!cart.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Cart is empty. Search and add products.</td></tr>';
        } else {
            cart.forEach((item, index) => {
                const lineTotal = item.price * item.quantity;
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>
                        <div class="fw-semibold">${escapeHtml(item.name)}</div>
                        <small class="text-muted">${escapeHtml(item.code)}</small>
                    </td>
                    <td>&#8369;${formatMoney(item.price)}</td>
                    <td>
                        <div class="d-inline-flex align-items-center gap-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm qty-btn" data-action="dec" data-index="${index}">-</button>
                            <input type="number" class="form-control form-control-sm pos-qty-input" min="1" max="${item.stock}" value="${item.quantity}" data-index="${index}">
                            <button type="button" class="btn btn-outline-secondary btn-sm qty-btn" data-action="inc" data-index="${index}">+</button>
                        </div>
                    </td>
                    <td class="fw-bold">&#8369;${formatMoney(lineTotal)}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-danger btn-sm" data-action="remove" data-index="${index}">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }
    }

    const totals = calculateTotals();
    const subtotalEl = document.getElementById('subtotalDisplay');
    const discountEl = document.getElementById('discountDisplay');
    const taxEl = document.getElementById('taxDisplay');
    const totalEl = document.getElementById('totalDisplay') || document.querySelector('.total-display');

    if (subtotalEl) subtotalEl.textContent = formatMoney(totals.subtotal);
    if (discountEl) discountEl.textContent = formatMoney(totals.discount);
    if (taxEl) taxEl.textContent = formatMoney(totals.tax);
    if (totalEl) totalEl.textContent = `₱${formatMoney(totals.total)}`;

    calculateChange();
}

/**
 * Calculate change from amount paid
 */
function calculateChange() {
    const amountPaidInput = document.getElementById('amountPaid');
    const changeEl = document.getElementById('changeDisplay');
    const totals = calculateTotals();

    const paid = amountPaidInput ? (parseFloat(amountPaidInput.value) || 0) : 0;
    const change = paid - totals.total;

    if (changeEl) {
        changeEl.textContent = change >= 0 ? `₱${formatMoney(change)}` : '₱0.00';
        changeEl.classList.toggle('text-danger', change < 0 && paid > 0);
        changeEl.classList.toggle('text-success', change >= 0);
    }

    return change;
}

/**
 * Process POS transaction via fetch()
 */
async function processTransaction() {
    if (!cart.length) {
        alert('Cart is empty. Please add at least one product.');
        return;
    }

    const totals = calculateTotals();
    const amountPaidEl = document.getElementById('amountPaid');
    const paymentMethodEl = document.getElementById('paymentMethod');
    const customerNameEl = document.getElementById('customerName');
    const processBtn = document.getElementById('processTransactionBtn');

    const paymentMethod = paymentMethodEl ? paymentMethodEl.value : 'cash';
    const amountPaid = amountPaidEl ? (parseFloat(amountPaidEl.value) || 0) : totals.total;

    if (paymentMethod === 'cash' && amountPaid < totals.total) {
        alert('Amount paid is less than the total amount.');
        if (amountPaidEl) amountPaidEl.focus();
        return;
    }

    if (processBtn) processBtn.disabled = true;

    try {
        const payload = {
            action: 'process',
            csrf_token: getPosCsrfToken(),
            items: cart.map(item => ({
                product_id: item.id,
                quantity: item.quantity,
                price: item.price
            })),
            subtotal: totals.subtotal,
            discount: totals.discount,
            tax: totals.tax,
            total: totals.total,
            amount_paid: amountPaid,
            change: Math.max(0, amountPaid - totals.total),
            payment_method: paymentMethod,
            customer_name: customerNameEl ? customerNameEl.value.trim() : ''
        };

        const response = await fetch(`${getPosSiteUrl()}/cashier/transaction.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        });

        const data = await response.json();
        if (data.success) {
            if (data.transaction_id) {
                printReceipt(data.transaction_id);
            }
            resetPOS();
            alert(data.message || 'Transaction completed successfully!');
        } else {
            alert(data.message || 'Transaction failed.');
        }
    } catch (err) {
        alert('Network error while processing transaction.');
    } finally {
        if (processBtn) processBtn.disabled = false;
    }
}

/**
 * Open receipt in a new window for printing
 */
function printReceipt(transactionId) {
    const url = `${getPosSiteUrl()}/cashier/receipt.php?id=${encodeURIComponent(transactionId)}`;
    const win = window.open(url, 'MotoShopReceipt', 'width=420,height=650');
    if (win) {
        win.focus();
    }
}

/**
 * Clear cart and reset POS form
 */
function resetPOS() {
    cart = [];
    discount = 0;

    const discountInput = document.getElementById('discountInput');
    const amountPaidInput = document.getElementById('amountPaid');
    const customerNameInput = document.getElementById('customerName');
    const searchInput = document.getElementById('productSearch');

    if (discountInput) discountInput.value = '0';
    if (amountPaidInput) amountPaidInput.value = '';
    if (customerNameInput) customerNameInput.value = '';
    if (searchInput) searchInput.value = '';

    renderCart();
}

document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('productSearch');
    const resultsBox = document.getElementById('searchResults') || document.querySelector('.product-search-results');
    const discountInput = document.getElementById('discountInput');
    const amountPaidInput = document.getElementById('amountPaid');
    const processBtn = document.getElementById('processTransactionBtn');
    const resetBtn = document.getElementById('resetPosBtn');
    const tbody = document.getElementById('cartTableBody') || document.querySelector('.pos-cart-table tbody');

    let searchTimer;
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimer);
            const q = this.value;
            searchTimer = setTimeout(() => searchProducts(q), 250);
        });
    }

    document.addEventListener('click', function (e) {
        if (resultsBox && searchInput && !resultsBox.contains(e.target) && e.target !== searchInput) {
            resultsBox.classList.add('d-none');
        }
    });

    if (tbody) {
        tbody.addEventListener('click', function (e) {
            const btn = e.target.closest('button[data-action]');
            if (!btn) return;
            const index = parseInt(btn.getAttribute('data-index'), 10);
            const action = btn.getAttribute('data-action');
            if (action === 'dec') updateQty(index, cart[index].quantity - 1);
            if (action === 'inc') updateQty(index, cart[index].quantity + 1);
            if (action === 'remove') removeFromCart(index);
        });

        tbody.addEventListener('change', function (e) {
            if (e.target.classList.contains('pos-qty-input')) {
                const index = parseInt(e.target.getAttribute('data-index'), 10);
                updateQty(index, e.target.value);
            }
        });
    }

    if (discountInput) {
        discountInput.addEventListener('input', renderCart);
    }

    if (amountPaidInput) {
        amountPaidInput.addEventListener('input', calculateChange);
    }

    if (processBtn) {
        processBtn.addEventListener('click', processTransaction);
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', resetPOS);
    }

    renderCart();
});
