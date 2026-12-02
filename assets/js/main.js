/* ==========================================================================
   MotoShop - Public Website JavaScript
   Note: SITE_URL and CSRF_TOKEN are injected globally by header.php.
   ========================================================================== */

function getSiteUrl() {
    return typeof SITE_URL !== 'undefined' ? SITE_URL : '';
}

function getCsrfToken() {
    return typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '';
}

/**
 * Cart AJAX - Add item to cart
 */
function addToCart(productId, quantity = 1) {
    const body = new URLSearchParams({
        action: 'add',
        product_id: productId,
        quantity: quantity,
        csrf_token: getCsrfToken()
    });

    fetch(getSiteUrl() + '/cart.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: body.toString()
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            if (typeof data.cart_count !== 'undefined') {
                updateCartBadge(data.cart_count);
            }
            showToast(data.message || 'Product added to cart!', 'success');
        } else if (data.require_login && data.redirect) {
            showToast(data.message || 'Please register or log in first.', 'warning');
            setTimeout(() => {
                window.location.href = data.redirect;
            }, 900);
        } else {
            showToast(data.message || 'Error adding to cart', 'danger');
        }
    })
    .catch(() => {
        showToast('Network error. Please try again.', 'danger');
    });
}

/**
 * Update cart badge count across the page
 */
function updateCartBadge(count) {
    document.querySelectorAll('.cart-count').forEach(el => {
        el.textContent = count;
    });

    // Header cart icon uses a badge rather than .cart-count.
    const cartLink = document.querySelector('a[title="Cart"]');
    if (!cartLink) return;

    let badge = cartLink.querySelector('.badge');
    if (!badge && count > 0) {
        badge = document.createElement('span');
        badge.className = 'badge rounded-pill';
        cartLink.appendChild(badge);
    }
    if (badge) {
        badge.textContent = count;
        if (count <= 0) badge.remove();
    }
}

/**
 * Show fixed bottom-right toast notification
 */
function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container-custom';
        document.body.appendChild(container);
    }

    const iconMap = {
        success: 'fa-check-circle text-success',
        danger: 'fa-exclamation-circle text-danger',
        warning: 'fa-exclamation-triangle text-warning',
        info: 'fa-info-circle text-info'
    };
    const iconClass = iconMap[type] || iconMap.info;

    const toast = document.createElement('div');
    toast.className = `motoshop-toast toast-${type}`;
    toast.setAttribute('role', 'alert');

    const content = document.createElement('div');
    content.className = 'd-flex align-items-center gap-2';
    content.innerHTML = `<i class="fas ${iconClass}"></i>`;

    const textSpan = document.createElement('span');
    textSpan.textContent = message;
    content.appendChild(textSpan);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn-close btn-close-white btn-sm ms-2';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.addEventListener('click', () => toast.remove());

    toast.appendChild(content);
    toast.appendChild(closeBtn);
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.25s ease';
        setTimeout(() => toast.remove(), 250);
    }, 3500);
}

/**
 * Quantity increment/decrement controls
 */
function initQtyButtons() {
    document.querySelectorAll('.qty-control').forEach(control => {
        const input = control.querySelector('.qty-input, input[type="number"]');
        const minusBtn = control.querySelector('.qty-minus, [data-qty="minus"]');
        const plusBtn = control.querySelector('.qty-plus, [data-qty="plus"]');

        if (!input) return;

        const min = parseInt(input.getAttribute('min') || '1', 10);
        const max = parseInt(input.getAttribute('max') || '9999', 10);

        if (minusBtn) {
            minusBtn.addEventListener('click', () => {
                const current = parseInt(input.value || min, 10);
                if (current > min) {
                    input.value = current - 1;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        }

        if (plusBtn) {
            plusBtn.addEventListener('click', () => {
                const current = parseInt(input.value || min, 10);
                if (current < max) {
                    input.value = current + 1;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        }

        input.addEventListener('change', () => {
            let val = parseInt(input.value, 10);
            if (isNaN(val) || val < min) val = min;
            if (val > max) val = max;
            input.value = val;
        });
    });
}

/**
 * Payment method toggle in checkout
 */
function initPaymentToggle() {
    const paymentRadios = document.querySelectorAll('input[name="payment_method"]');
    const paymentPanels = document.querySelectorAll('[data-payment-panel]');

    if (!paymentRadios.length) return;

    function updatePanels() {
        const selected = document.querySelector('input[name="payment_method"]:checked');
        const value = selected ? selected.value : '';

        paymentPanels.forEach(panel => {
            const target = panel.getAttribute('data-payment-panel');
            if (target === value) {
                panel.classList.remove('d-none');
            } else {
                panel.classList.add('d-none');
            }
        });
    }

    paymentRadios.forEach(radio => {
        radio.addEventListener('change', updatePanels);
    });

    updatePanels();
}

/**
 * Image preview for file inputs
 */
function initImagePreview() {
    document.querySelectorAll('input[type="file"][data-preview]').forEach(input => {
        input.addEventListener('change', function () {
            const targetSelector = this.getAttribute('data-preview');
            const previewEl = document.querySelector(targetSelector);
            if (!previewEl || !this.files || !this.files[0]) return;

            const file = this.files[0];
            if (!file.type.startsWith('image/')) {
                showToast('Please select a valid image file.', 'warning');
                return;
            }

            const reader = new FileReader();
            reader.onload = e => {
                previewEl.src = e.target.result;
                previewEl.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        });
    });
}

/**
 * Debounce helper
 */
function debounce(fn, delay = 300) {
    let timer;
    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), delay);
    };
}

/**
 * Product gallery thumbnails
 */
function initGallery() {
    const mainImg = document.getElementById('mainProductImage') || document.querySelector('.product-gallery-main img');
    const thumbs = document.querySelectorAll('.product-gallery-thumb');

    if (!mainImg || !thumbs.length) return;

    thumbs.forEach(thumb => {
        thumb.addEventListener('click', function () {
            const img = this.querySelector('img');
            const fullSrc = this.getAttribute('data-src') || (img ? img.src : '');
            if (fullSrc) {
                mainImg.src = fullSrc;
            }
            thumbs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
        });
    });
}

/**
 * Initialize all handlers on DOM ready
 */
document.addEventListener('DOMContentLoaded', function () {
    initQtyButtons();
    initPaymentToggle();
    initImagePreview();
    initGallery();

    // Bind add-to-cart buttons using data attributes
    document.querySelectorAll('.btn-add-cart[data-product-id]').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const productId = this.getAttribute('data-product-id');
            const qtySelector = this.getAttribute('data-qty-input');
            let qty = 1;
            if (qtySelector) {
                const qtyEl = document.querySelector(qtySelector);
                if (qtyEl) qty = parseInt(qtyEl.value || '1', 10);
            }
            addToCart(productId, qty);
        });
    });
});
