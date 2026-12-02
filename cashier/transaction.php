<?php
/**
 * POS Transaction Page
 * cashier/transaction.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$cashier_id = (int)$_SESSION['user_id'];

// ─── AJAX Handler ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Every POST to this endpoint must carry a valid CSRF token.
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Invalid security token. Please refresh the page.']);
        exit;
    }

    $action = $_POST['action'];

    // ── Search products ──────────────────────────────────────────────────
    if ($action === 'search_product') {
        $q = '%' . trim($_POST['q'] ?? '') . '%';
        try {
            $stmt = $pdo->prepare(
                "SELECT id, product_code, name, price, sale_price, stock, image
                   FROM products
                  WHERE status = 'active' AND stock > 0
                    AND (name LIKE :q OR product_code LIKE :q2)
                  LIMIT 20"
            );
            $stmt->execute([':q' => $q, ':q2' => $q]);
            $products = $stmt->fetchAll();
            foreach ($products as &$p) {
                $p['effective_price'] = $p['sale_price'] > 0 ? $p['sale_price'] : $p['price'];
                $p['image_url'] = $p['image'] ? UPLOAD_URL . 'products/' . $p['image'] : '';
            }
            echo json_encode(['success' => true, 'products' => $products]);
        } catch (PDOException $e) {
            error_log('POS search failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Unable to search products right now.']);
        }
        exit;
    }

    // ── Get single product ───────────────────────────────────────────────
    if ($action === 'get_product') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare("SELECT id, product_code, name, price, sale_price, stock, image FROM products WHERE id = :id AND status = 'active' LIMIT 1");
            $stmt->execute([':id' => $id]);
            $product = $stmt->fetch();
            if ($product) {
                $product['effective_price'] = $product['sale_price'] > 0 ? $product['sale_price'] : $product['price'];
                echo json_encode(['success' => true, 'product' => $product]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Product not found']);
            }
        } catch (PDOException $e) {
            error_log('POS get_product failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Unable to load product.']);
        }
        exit;
    }

    // ── Process transaction ──────────────────────────────────────────────
    if ($action === 'process_transaction') {
        $items         = json_decode($_POST['items'] ?? ($_POST['cart'] ?? '[]'), true);
        // Store the raw name (escaped only on output), trimmed and length-capped.
        $customer_name = trim(strip_tags((string)($_POST['customer_name'] ?? '')));
        $customer_name = $customer_name === '' ? 'Walk-in Customer' : mb_substr($customer_name, 0, 100);
        $discount      = (float)($_POST['discount'] ?? ($_POST['discount_amount'] ?? 0));
        $discount_type = $_POST['discount_type'] ?? 'fixed'; // 'fixed' or 'percent'
        $amount_paid   = (float)($_POST['amount_paid'] ?? 0);
        $tax_rate      = (float)getSetting($pdo, 'tax_rate', '0');

        if (empty($items)) {
            echo json_encode(['success' => false, 'error' => 'No items in transaction.']);
            exit;
        }

        try {
            $pdo->beginTransaction();

            // Validate stock for all items
            $subtotal = 0;
            foreach ($items as &$item) {
                $stmt = $pdo->prepare("SELECT id, name, product_code, price, sale_price, stock FROM products WHERE id = :id AND status = 'active' FOR UPDATE");
                $stmt->execute([':id' => (int)$item['product_id']]);
                $p = $stmt->fetch();
                if (!$p) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'error' => "Product ID {$item['product_id']} not found."]);
                    exit;
                }
                $qty = (int)($item['qty'] ?? ($item['quantity'] ?? 0));
                if ($qty <= 0) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'error' => 'Invalid item quantity.', 'message' => 'Invalid item quantity.']);
                    exit;
                }
                if ($p['stock'] < $qty) {
                    $pdo->rollBack();
                    $msg = "Insufficient stock for \"{$p['name']}\". Available: {$p['stock']}.";
                    echo json_encode(['success' => false, 'error' => $msg, 'message' => $msg]);
                    exit;
                }
                $item['qty']          = $qty;
                $item['before_stock'] = (int)$p['stock'];
                $item['product_name'] = $p['name'];
                $item['product_code'] = $p['product_code'];
                $item['unit_price']   = $p['sale_price'] > 0 ? (float)$p['sale_price'] : (float)$p['price'];
                $item['subtotal']     = $item['unit_price'] * $qty;
                $subtotal += $item['subtotal'];
            }
            unset($item);

            // Calculate discount (clamp to sane ranges so totals never go negative)
            $discount_amount = 0;
            if ($discount > 0) {
                if ($discount_type === 'percent') {
                    $discount = min(100, $discount);
                    $discount_amount = $subtotal * ($discount / 100);
                } else {
                    $discount_amount = min($discount, $subtotal);
                }
            }
            $discount_amount = max(0, $discount_amount);
            $taxable = $subtotal - $discount_amount;
            $tax     = $tax_rate > 0 ? $taxable * ($tax_rate / 100) : 0;
            $total   = $taxable + $tax;
            $change  = $amount_paid - $total;

            if ($amount_paid < $total) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Amount paid is insufficient.']);
                exit;
            }

            // Create transaction
            $txn_number = generateTransactionNumber();
            $stmt = $pdo->prepare(
                "INSERT INTO transactions (transaction_number, cashier_id, customer_name, subtotal, discount, tax, total, amount_paid, change_amount, payment_method, status, created_at)
                 VALUES (:txn_num, :cid, :cname, :subtotal, :discount, :tax, :total, :paid, :change, 'cash', 'completed', NOW())"
            );
            $stmt->execute([
                ':txn_num'  => $txn_number,
                ':cid'      => $cashier_id,
                ':cname'    => $customer_name,
                ':subtotal' => $subtotal,
                ':discount' => $discount_amount,
                ':tax'      => $tax,
                ':total'    => $total,
                ':paid'     => $amount_paid,
                ':change'   => max(0, $change),
            ]);
            $txn_id = (int)$pdo->lastInsertId();

            // Insert items & update inventory
            foreach ($items as $item) {
                $pdo->prepare(
                    "INSERT INTO transaction_items (transaction_id, product_id, product_name, product_code, quantity, price, subtotal)
                     VALUES (:tid, :pid, :pname, :pcode, :qty, :price, :subtotal)"
                )->execute([
                    ':tid'     => $txn_id,
                    ':pid'     => (int)$item['product_id'],
                    ':pname'   => $item['product_name'],
                    ':pcode'   => $item['product_code'],
                    ':qty'     => (int)$item['qty'],
                    ':price'   => $item['unit_price'],
                    ':subtotal'=> $item['subtotal'],
                ]);

                // Update product stock and log inventory change within the active transaction
                $beforeStock = $item['before_stock'];
                $afterStock  = max(0, $beforeStock - (int)$item['qty']);
                $pdo->prepare("UPDATE products SET stock = :stock, updated_at = NOW() WHERE id = :id")
                    ->execute([':stock' => $afterStock, ':id' => (int)$item['product_id']]);

                $pdo->prepare(
                    "INSERT INTO inventory_logs
                        (product_id, type, quantity, before_stock, after_stock, reference_type, reference_id, notes, created_by, created_at)
                     VALUES (:pid, 'out', :qty, :before, :after, 'transaction', :rid, 'POS Sale', :uid, NOW())"
                )->execute([
                    ':pid'    => (int)$item['product_id'],
                    ':qty'    => (int)$item['qty'],
                    ':before' => $beforeStock,
                    ':after'  => $afterStock,
                    ':rid'    => $txn_id,
                    ':uid'    => $cashier_id,
                ]);
            }

            $pdo->commit();

            logActivity($pdo, $cashier_id, 'transaction', "Processed transaction #{$txn_number}, Total: " . formatPrice($total));

            echo json_encode([
                'success'            => true,
                'transaction_id'     => $txn_id,
                'transaction_number' => $txn_number,
                'total'              => $total,
                'change'             => max(0, $change),
            ]);

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('POS transaction failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Transaction failed. Please try again.']);
        }
        exit;
    }

    // ── Print receipt data ───────────────────────────────────────────────
    if ($action === 'print_receipt') {
        $txn_id = (int)($_POST['transaction_id'] ?? 0);
        try {
            $stmt = $pdo->prepare(
                "SELECT t.*, u.name AS cashier_name
                   FROM transactions t
                   LEFT JOIN users u ON u.id = t.cashier_id
                  WHERE t.id = :id LIMIT 1"
            );
            $stmt->execute([':id' => $txn_id]);
            $txn = $stmt->fetch();
            if (!$txn) {
                echo json_encode(['success' => false, 'error' => 'Transaction not found']);
                exit;
            }
            $items_stmt = $pdo->prepare("SELECT * FROM transaction_items WHERE transaction_id = :tid");
            $items_stmt->execute([':tid' => $txn_id]);
            $txn['items'] = $items_stmt->fetchAll();
            echo json_encode(['success' => true, 'transaction' => $txn]);
        } catch (PDOException $e) {
            error_log('POS print_receipt failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Unable to load receipt data.']);
        }
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action']);
    exit;
}

// ─── Load settings for tax rate ───────────────────────────────────────────
$tax_rate = (float)getSetting($pdo, 'tax_rate', '0');

$pageTitle  = 'New Transaction (POS)';
$extraHead  = '<style>
/* POS-specific styles */
#pos-layout { display: grid; grid-template-columns: 1fr 380px; gap: 1rem; height: calc(100vh - 130px); }
#product-panel { display: flex; flex-direction: column; overflow: hidden; }
#payment-panel { display: flex; flex-direction: column; overflow: hidden; }
.search-box { position: relative; }
.search-box input { padding-right: 2.5rem; }
.search-box .search-icon { position: absolute; right: .75rem; top: 50%; transform: translateY(-50%); color: #5a7090; }
#search-results {
    position: absolute; top: 100%; left: 0; right: 0; z-index: 200;
    background: #1e2a45; border: 1px solid var(--border-color);
    border-radius: 0 0 8px 8px; max-height: 320px; overflow-y: auto;
}
.search-result-item {
    padding: .6rem 1rem; cursor: pointer; display: flex; align-items: center; gap: .8rem;
    border-bottom: 1px solid var(--border-color); transition: background .15s;
}
.search-result-item:hover { background: rgba(233,69,96,.12); }
.search-result-item img { width: 40px; height: 40px; object-fit: cover; border-radius: 6px; }
.search-result-item .no-img { width: 40px; height: 40px; background: #2a3f5f; border-radius: 6px; display: flex; align-items: center; justify-content: center; color: #4a6080; font-size: .8rem; }
.search-result-item .prod-name { font-weight: 600; font-size: .88rem; }
.search-result-item .prod-meta { font-size: .75rem; color: var(--text-muted-custom); }
.cart-table-wrapper { flex: 1; overflow-y: auto; }
#cart-table input[type=number] { width: 65px; background: #1a2840; border: 1px solid var(--border-color); color: #e0e6f0; border-radius: 4px; padding: 2px 6px; text-align: center; }
.cart-total-row td { font-weight: 700; color: #fff; border-top: 2px solid var(--border-color) !important; }
.payment-panel-inner { flex: 1; overflow-y: auto; display: flex; flex-direction: column; gap: .8rem; padding: 1rem; }
.summary-line { display: flex; justify-content: space-between; padding: .3rem 0; font-size: .9rem; }
.summary-line.total-line { font-size: 1.3rem; font-weight: 800; color: #fff; border-top: 2px solid var(--border-color); padding-top: .8rem; margin-top: .4rem; }
.change-display { background: rgba(40,167,69,.12); border: 1px solid rgba(40,167,69,.3); border-radius: 8px; padding: 1rem; text-align: center; }
.change-display .change-label { font-size: .78rem; text-transform: uppercase; letter-spacing: .8px; color: var(--text-muted-custom); }
.change-display .change-value { font-size: 2rem; font-weight: 800; color: #5cb85c; }
.change-display.insufficient { background: rgba(233,69,96,.12); border-color: rgba(233,69,96,.3); }
.change-display.insufficient .change-value { color: var(--accent); }
.btn-process { background: var(--accent); color: #fff; border: none; padding: .8rem; font-size: 1rem; font-weight: 700; border-radius: 8px; width: 100%; transition: background .2s; }
.btn-process:hover:not(:disabled) { background: var(--accent-hover); }
.btn-process:disabled { opacity: .5; cursor: not-allowed; }
.sold-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.7); z-index: 2000; align-items: center; justify-content: center; }
.sold-overlay.show { display: flex; }
.sold-card { background: #1e2a45; border-radius: 16px; padding: 2.5rem; text-align: center; border: 2px solid #5cb85c; max-width: 380px; width: 90%; }
.sold-icon { font-size: 4rem; color: #5cb85c; margin-bottom: 1rem; }
</style>';
require_once __DIR__ . '/includes/header.php';
?>

<div id="pos-layout">
    <!-- LEFT: Product Selection + Cart -->
    <div id="product-panel" class="card-dark" style="overflow:hidden; display:flex; flex-direction:column;">
        <div class="card-header">
            <i class="fas fa-shopping-cart me-2" style="color:var(--accent)"></i>Transaction Items
        </div>

        <!-- Search -->
        <div class="p-3 border-bottom" style="border-color:var(--border-color)!important;">
            <div class="search-box" style="position:relative;">
                <input type="text" id="product-search" class="form-control"
                       placeholder="Search product by name or code..." autocomplete="off">
                <i class="fas fa-search search-icon"></i>
                <div id="search-results" style="display:none;"></div>
            </div>
        </div>

        <!-- Cart Table -->
        <div class="cart-table-wrapper">
            <table class="table table-dark-custom mb-0" id="cart-table">
                <thead>
                    <tr>
                        <th style="width:40px"></th>
                        <th>Product</th>
                        <th style="width:80px" class="text-center">Qty</th>
                        <th style="width:100px" class="text-end">Price</th>
                        <th style="width:110px" class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody id="cart-body">
                    <tr id="empty-cart-row">
                        <td colspan="5" class="text-center py-5" style="color:var(--text-muted-custom)">
                            <i class="fas fa-shopping-basket fa-3x mb-3 d-block opacity-25"></i>
                            Search for products to add to the transaction
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="cart-total-row" id="cart-total-row" style="display:none">
                        <td colspan="4" class="text-end pe-3">Subtotal:</td>
                        <td class="text-end pe-3" id="cart-subtotal">₱0.00</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- RIGHT: Payment Panel -->
    <div id="payment-panel" class="card-dark" style="overflow:hidden; display:flex; flex-direction:column;">
        <div class="card-header">
            <i class="fas fa-dollar-sign me-2" style="color:var(--accent)"></i>Payment
        </div>
        <div class="payment-panel-inner">
            <!-- Customer -->
            <div>
                <label class="form-label">Customer Name <small class="text-muted">(optional)</small></label>
                <input type="text" id="customer-name" class="form-control" placeholder="Walk-in Customer">
            </div>

            <!-- Payment Method -->
            <div>
                <label class="form-label">Payment Method</label>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm flex-fill pay-method-btn active" data-method="cash"
                            style="background:rgba(40,167,69,.18); border:1px solid #5cb85c; color:#5cb85c;">
                        <i class="fas fa-money-bill-wave me-1"></i>Cash
                    </button>
                </div>
            </div>

            <!-- Discount -->
            <div>
                <label class="form-label">Discount</label>
                <div class="input-group">
                    <input type="number" id="discount-amount" class="form-control" value="0" min="0" step="0.01" placeholder="0">
                    <select id="discount-type" class="form-select" style="max-width:100px;">
                        <option value="fixed">Fixed (₱)</option>
                        <option value="percent">Percent (%)</option>
                    </select>
                </div>
            </div>

            <!-- Summary -->
            <div class="card-dark p-3" style="border-radius:8px;">
                <div class="summary-line">
                    <span style="color:var(--text-muted-custom)">Subtotal</span>
                    <span id="sum-subtotal">₱0.00</span>
                </div>
                <div class="summary-line">
                    <span style="color:var(--text-muted-custom)">Discount</span>
                    <span id="sum-discount" style="color:#ffc107">-₱0.00</span>
                </div>
                <?php if ($tax_rate > 0): ?>
                <div class="summary-line">
                    <span style="color:var(--text-muted-custom)">Tax (<?= $tax_rate ?>%)</span>
                    <span id="sum-tax">₱0.00</span>
                </div>
                <?php endif; ?>
                <div class="summary-line total-line">
                    <span>TOTAL</span>
                    <span id="sum-total" style="color:var(--accent)">₱0.00</span>
                </div>
            </div>

            <!-- Amount Tendered -->
            <div>
                <label class="form-label">Amount Tendered (₱)</label>
                <input type="number" id="amount-paid" class="form-control form-control-lg"
                       style="font-size:1.3rem; font-weight:700; text-align:right;"
                       placeholder="0.00" min="0" step="0.01">
                <div class="mt-2 d-flex flex-wrap gap-1" id="quick-cash-btns">
                    <!-- Quick cash buttons rendered by JS -->
                </div>
            </div>

            <!-- Change Display -->
            <div class="change-display" id="change-display">
                <div class="change-label">Change</div>
                <div class="change-value" id="change-value">₱0.00</div>
            </div>

            <!-- Action Buttons -->
            <div class="d-flex flex-column gap-2 mt-auto">
                <button class="btn-process" id="btn-process" disabled>
                    <i class="fas fa-check-circle me-2"></i>Process Transaction
                </button>
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-info btn-sm flex-fill" id="btn-print-last" disabled>
                        <i class="fas fa-print me-1"></i>Print Last Receipt
                    </button>
                    <button class="btn btn-outline-warning btn-sm flex-fill" id="btn-clear">
                        <i class="fas fa-times me-1"></i>Clear All
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Success Overlay -->
<div class="sold-overlay" id="sold-overlay">
    <div class="sold-card">
        <div class="sold-icon"><i class="fas fa-check-circle"></i></div>
        <h4 style="color:#5cb85c; margin-bottom:.5rem">Transaction Complete!</h4>
        <p id="sold-txn-num" style="color:#90e0ff; font-family:monospace; font-size:1.1rem;"></p>
        <div class="d-flex flex-column gap-2 mt-3">
            <button class="btn btn-success" id="btn-print-receipt">
                <i class="fas fa-print me-2"></i>Print Receipt
            </button>
            <button class="btn btn-outline-light" id="btn-new-txn">
                <i class="fas fa-plus me-2"></i>New Transaction
            </button>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
(function () {
const POS_TAX_RATE = ' . $tax_rate . ';
const POS_SITE_URL = "' . SITE_URL . '";
const POS_CSRF = "' . generateCSRFToken() . '";
let posCart = [];
let lastTransactionId = null;
let searchResultsCache = [];
let debounceTimer = null;

// ─── Cart Management ────────────────────────────────────────────────────────
function posAddToCart(product) {
    const existing = posCart.find(i => i.product_id === product.id);
    if (existing) {
        if (existing.qty < product.stock) {
            existing.qty++;
            renderCart();
        } else {
            alert("Maximum stock (" + product.stock + ") reached for this item.");
        }
        return;
    }
    posCart.push({
        product_id: product.id,
        name: product.name,
        product_code: product.product_code,
        price: parseFloat(product.effective_price),
        qty: 1,
        stock: parseInt(product.stock)
    });
    renderCart();
}
window.posAddToCart = posAddToCart;

window.posRemoveFromCart = function (idx) {
    posCart.splice(idx, 1);
    renderCart();
};

window.posUpdateQty = function (idx, val) {
    const item = posCart[idx];
    const qty = parseInt(val);
    if (isNaN(qty) || qty < 1) { posCart[idx].qty = 1; }
    else if (qty > item.stock) { posCart[idx].qty = item.stock; alert("Max stock: " + item.stock); }
    else { posCart[idx].qty = qty; }
    renderCart();
};

function renderCart() {
    const tbody = document.getElementById("cart-body");
    const totalRow = document.getElementById("cart-total-row");
    tbody.innerHTML = "";

    if (posCart.length === 0) {
        tbody.innerHTML = `<tr id="empty-cart-row"><td colspan="5" class="text-center py-5" style="color:var(--text-muted-custom)"><i class="fas fa-shopping-basket fa-3x mb-3 d-block opacity-25"></i>Search for products to add to the transaction</td></tr>`;
        totalRow.style.display = "none";
        updateTotals();
        return;
    }

    totalRow.style.display = "";
    posCart.forEach((item, idx) => {
        const sub = item.price * item.qty;
        const tr = document.createElement("tr");
        tr.innerHTML = `
            <td><button class="btn btn-sm btn-outline-danger p-0 px-1" onclick="posRemoveFromCart(${idx})"><i class="fas fa-times fa-xs"></i></button></td>
            <td>
                <div style="font-weight:600; font-size:.88rem">${escHtml(item.name)}</div>
                <div style="font-size:.73rem; color:var(--text-muted-custom)">${escHtml(item.product_code)}</div>
            </td>
            <td class="text-center">
                <input type="number" value="${item.qty}" min="1" max="${item.stock}"
                    onchange="posUpdateQty(${idx}, this.value)" class="form-control form-control-sm text-center"
                    style="width:65px; display:inline-block;">
            </td>
            <td class="text-end" style="font-size:.88rem">₱${fmt(item.price)}</td>
            <td class="text-end" style="font-weight:600;">₱${fmt(sub)}</td>`;
        tbody.appendChild(tr);
    });

    updateTotals();
}

// ─── Totals ─────────────────────────────────────────────────────────────────
function updateTotals() {
    let subtotal = posCart.reduce((s, i) => s + i.price * i.qty, 0);
    let discountVal = parseFloat(document.getElementById("discount-amount").value) || 0;
    let discountType = document.getElementById("discount-type").value;
    let discountAmount = discountType === "percent" ? subtotal * (discountVal / 100) : Math.min(discountVal, subtotal);
    discountAmount = Math.max(0, discountAmount);
    let taxable = subtotal - discountAmount;
    let tax = POS_TAX_RATE > 0 ? taxable * (POS_TAX_RATE / 100) : 0;
    let total = taxable + tax;
    let paid = parseFloat(document.getElementById("amount-paid").value) || 0;
    let change = paid - total;

    document.getElementById("sum-subtotal").textContent = "₱" + fmt(subtotal);
    document.getElementById("sum-discount").textContent = "-₱" + fmt(discountAmount);
    const sumTax = document.getElementById("sum-tax");
    if (sumTax) sumTax.textContent = "₱" + fmt(tax);
    document.getElementById("sum-total").textContent = "₱" + fmt(total);
    document.getElementById("cart-subtotal").textContent = "₱" + fmt(subtotal);

    const changeEl = document.getElementById("change-value");
    const changeBox = document.getElementById("change-display");
    if (paid > 0 && change < 0) {
        changeEl.textContent = "-₱" + fmt(Math.abs(change));
        changeBox.classList.add("insufficient");
    } else {
        changeEl.textContent = "₱" + fmt(Math.max(0, change));
        changeBox.classList.remove("insufficient");
    }

    // Enable process button
    const btnProcess = document.getElementById("btn-process");
    btnProcess.disabled = !(posCart.length > 0 && paid >= total && total > 0);

    // Quick cash buttons
    renderQuickCash(total);
}

function renderQuickCash(total) {
    const container = document.getElementById("quick-cash-btns");
    container.innerHTML = "";
    const amounts = [total, Math.ceil(total / 50) * 50, Math.ceil(total / 100) * 100, Math.ceil(total / 500) * 500, Math.ceil(total / 1000) * 1000];
    const unique = [...new Set(amounts.filter(a => a >= total))].slice(0, 4);
    unique.forEach(a => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "btn btn-sm btn-outline-secondary";
        btn.textContent = "₱" + fmt(a);
        btn.style.fontSize = ".75rem";
        btn.onclick = () => { document.getElementById("amount-paid").value = a.toFixed(2); updateTotals(); };
        container.appendChild(btn);
    });
}

// ─── Product Search ──────────────────────────────────────────────────────────
document.getElementById("product-search").addEventListener("input", function () {
    clearTimeout(debounceTimer);
    const q = this.value.trim();
    if (q.length < 1) { document.getElementById("search-results").style.display = "none"; return; }
    debounceTimer = setTimeout(() => searchProducts(q), 300);
});

document.addEventListener("click", function(e) {
    if (!e.target.closest(".search-box")) {
        document.getElementById("search-results").style.display = "none";
    }
});

function searchProducts(q) {
    fetch(POS_SITE_URL + "/cashier/transaction.php", {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: "action=search_product&q=" + encodeURIComponent(q) + "&csrf_token=" + encodeURIComponent(POS_CSRF)
    })
    .then(r => r.json())
    .then(data => {
        const box = document.getElementById("search-results");
        if (!data.success || data.products.length === 0) {
            box.innerHTML = `<div class="p-3 text-center" style="color:var(--text-muted-custom); font-size:.85rem">No products found</div>`;
            box.style.display = "block";
            return;
        }
        searchResultsCache = data.products;
        box.innerHTML = data.products.map((p, i) => `
            <div class="search-result-item" data-idx="${i}">
                ${p.image_url ? `<img src="${escHtml(p.image_url)}" alt="">` : `<div class="no-img"><i class="fas fa-image"></i></div>`}
                <div>
                    <div class="prod-name">${escHtml(p.name)}</div>
                    <div class="prod-meta">${escHtml(p.product_code)} &bull; ₱${fmt(p.effective_price)} &bull; Stock: ${p.stock}</div>
                </div>
            </div>
        `).join("");
        box.querySelectorAll(".search-result-item").forEach(el => {
            el.addEventListener("click", function () {
                const prod = searchResultsCache[parseInt(this.dataset.idx, 10)];
                if (prod) {
                    posAddToCart(prod);
                    box.style.display = "none";
                    document.getElementById("product-search").value = "";
                    document.getElementById("product-search").focus();
                }
            });
        });
        box.style.display = "block";
    })
    .catch(() => {});
}

// ─── Discount / Amount events ────────────────────────────────────────────────
document.getElementById("discount-amount").addEventListener("input", updateTotals);
document.getElementById("discount-type").addEventListener("change", updateTotals);
document.getElementById("amount-paid").addEventListener("input", updateTotals);

// ─── Process Transaction ─────────────────────────────────────────────────────
document.getElementById("btn-process").addEventListener("click", function () {
    if (posCart.length === 0) return;
    this.disabled = true;
    this.innerHTML = `<i class="fas fa-spinner fa-spin me-2"></i>Processing...`;

    const discountType = document.getElementById("discount-type").value;
    const discountAmt  = parseFloat(document.getElementById("discount-amount").value) || 0;
    const amountPaid   = parseFloat(document.getElementById("amount-paid").value) || 0;

    const payload = new URLSearchParams({
        action: "process_transaction",
        csrf_token: POS_CSRF,
        items: JSON.stringify(posCart.map(i => ({ product_id: i.product_id, qty: i.qty }))),
        customer_name: document.getElementById("customer-name").value,
        discount: discountAmt,
        discount_type: discountType,
        amount_paid: amountPaid
    });

    fetch(POS_SITE_URL + "/cashier/transaction.php", { method: "POST", body: payload })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            lastTransactionId = data.transaction_id;
            document.getElementById("btn-print-last").disabled = false;
            document.getElementById("sold-txn-num").textContent = data.transaction_number;
            document.getElementById("sold-overlay").classList.add("show");
        } else {
            alert("Error: " + (data.error || data.message || "Unknown error"));
            this.disabled = false;
            this.innerHTML = `<i class="fas fa-check-circle me-2"></i>Process Transaction`;
        }
    })
    .catch(() => {
        alert("Network error. Please try again.");
        this.disabled = false;
        this.innerHTML = `<i class="fas fa-check-circle me-2"></i>Process Transaction`;
    });
});

// ─── Clear ───────────────────────────────────────────────────────────────────
document.getElementById("btn-clear").addEventListener("click", function () {
    if (posCart.length > 0 && !confirm("Clear all items and reset the transaction?")) return;
    posCart = [];
    document.getElementById("customer-name").value = "";
    document.getElementById("discount-amount").value = "0";
    document.getElementById("amount-paid").value = "";
    renderCart();
});

// ─── After-sale actions ──────────────────────────────────────────────────────
function openReceipt(id) {
    if (id) {
        window.open(POS_SITE_URL + "/cashier/receipt.php?id=" + id, "_blank", "width=400,height=700");
    }
}

document.getElementById("btn-print-receipt").addEventListener("click", function () {
    openReceipt(lastTransactionId);
});

document.getElementById("btn-print-last").addEventListener("click", function () {
    openReceipt(lastTransactionId);
});

document.getElementById("btn-new-txn").addEventListener("click", function () {
    document.getElementById("sold-overlay").classList.remove("show");
    posCart = [];
    document.getElementById("customer-name").value = "";
    document.getElementById("discount-amount").value = "0";
    document.getElementById("amount-paid").value = "";
    document.getElementById("product-search").value = "";
    document.getElementById("btn-process").innerHTML = `<i class="fas fa-check-circle me-2"></i>Process Transaction`;
    renderCart();
});

// ─── Helpers ─────────────────────────────────────────────────────────────────
function fmt(n) { return parseFloat(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ","); }
function escHtml(s) { return String(s).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;"); }

// Init
renderCart();
})();
</script>';
require_once __DIR__ . '/includes/footer.php';
?>
