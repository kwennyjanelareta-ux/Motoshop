/* ==========================================================================
   MotoShop - Admin Dashboard JavaScript
   ========================================================================== */

/**
 * Initialize DataTables on all .datatable elements
 */
function initDataTables() {
    if (typeof $ !== 'undefined' && $.fn && $.fn.DataTable) {
        $('.datatable').each(function () {
            if (!$.fn.DataTable.isDataTable(this)) {
                $(this).DataTable({
                    pageLength: 10,
                    responsive: true,
                    order: []
                });
            }
        });
    }
}

/**
 * Confirm delete dialogs
 */
function initDeleteConfirmations() {
    document.addEventListener('click', function (e) {
        const target = e.target.closest('.btn-delete, [data-confirm]');
        if (!target) return;

        const message = target.getAttribute('data-confirm') || 'Are you sure you want to delete this item? This action cannot be undone.';
        if (!window.confirm(message)) {
            e.preventDefault();
            e.stopPropagation();
        }
    });
}

/**
 * Image preview on file input change
 */
function initAdminImagePreview() {
    document.querySelectorAll('input[type="file"]').forEach(input => {
        input.addEventListener('change', function () {
            const previewSelector = this.getAttribute('data-preview') || '.img-preview';
            const preview = document.querySelector(previewSelector);
            if (!preview || !this.files || !this.files[0]) return;

            const file = this.files[0];
            if (!file.type.startsWith('image/')) return;

            const reader = new FileReader();
            reader.onload = e => {
                preview.src = e.target.result;
                preview.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        });
    });
}

/**
 * Auto-generate product code
 */
function generateProductCode(prefix = 'MOTO') {
    const timestamp = Date.now().toString().slice(-5);
    const random = Math.floor(100 + Math.random() * 900);
    return `${prefix}-${timestamp}${random}`;
}

function initProductCodeGenerator() {
    const btn = document.getElementById('generateCodeBtn');
    const codeInput = document.getElementById('productCode')
        || document.getElementById('product_code')
        || document.querySelector('input[name="product_code"], input[name="code"], input[name="sku"]');

    if (btn && codeInput) {
        btn.addEventListener('click', async function () {
            try {
                const response = await fetch('get_code.php', {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store'
                });
                if (!response.ok) throw new Error('Product code endpoint unavailable');

                const data = await response.json();
                if (!data.code) throw new Error('Invalid product code response');
                codeInput.value = data.code;
            } catch (error) {
                codeInput.value = generateProductCode('PRD');
                console.warn(error);
            }
        });
    }
}

/**
 * AJAX status updates (e.g., orders)
 */
async function updateOrderStatus(orderId, status, selectEl = null) {
    const siteUrl = typeof SITE_URL !== 'undefined' ? SITE_URL : '';
    const csrfToken = typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '';
    const endpoint = (selectEl && selectEl.getAttribute('data-url')) || (siteUrl + '/admin/orders.php');

    try {
        const body = new URLSearchParams({
            action: 'update_status',
            order_id: orderId,
            status: status,
            csrf_token: csrfToken
        });

        const response = await fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body.toString()
        });

        const data = await response.json();
        if (data.success) {
            if (selectEl) {
                const badge = document.querySelector(`[data-order-badge="${orderId}"]`);
                if (badge) {
                    badge.className = `badge badge-${status.replace(/_/g, '-')}`;
                    badge.textContent = status.replace(/_/g, ' ').toUpperCase();
                }
            }
            alert(data.message || 'Status updated successfully.');
        } else {
            alert(data.message || 'Failed to update status.');
        }
    } catch (err) {
        alert('Error updating status. Please try again.');
    }
}

function initAjaxStatusUpdates() {
    document.querySelectorAll('.order-status-select').forEach(select => {
        select.addEventListener('change', function () {
            const orderId = this.getAttribute('data-order-id');
            if (orderId) {
                updateOrderStatus(orderId, this.value, this);
            }
        });
    });
}

/**
 * Sidebar toggle for mobile
 */
function initSidebarToggle() {
    const toggleBtn = document.getElementById('sidebarToggle') || document.querySelector('.sidebar-toggle-btn');
    const sidebar = document.querySelector('.sidebar');
    let backdrop = document.querySelector('.sidebar-backdrop');

    if (!sidebar) return;

    if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.className = 'sidebar-backdrop';
        document.body.appendChild(backdrop);
    }

    function closeSidebar() {
        sidebar.classList.remove('show');
        backdrop.classList.remove('show');
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('show');
            backdrop.classList.toggle('show');
        });
    }

    backdrop.addEventListener('click', closeSidebar);
}

/**
 * Sales chart initialization helper (Chart.js)
 */
function initSalesChart(canvasId, labels = [], data = [], labelText = 'Sales') {
    const canvas = document.getElementById(canvasId);
    if (!canvas || typeof Chart === 'undefined') return null;

    return new Chart(canvas.getContext('2d'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: labelText,
                data: data,
                borderColor: '#dc3545',
                backgroundColor: 'rgba(220, 53, 69, 0.12)',
                borderWidth: 2.5,
                fill: true,
                tension: 0.35,
                pointBackgroundColor: '#dc3545',
                pointRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    initDataTables();
    initDeleteConfirmations();
    initAdminImagePreview();
    initProductCodeGenerator();
    initAjaxStatusUpdates();
    initSidebarToggle();
});
