<?php
/**
 * POS Receipt (Print-Friendly)
 * cashier/receipt.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$txn_id = (int)($_GET['transaction_id'] ?? ($_GET['id'] ?? 0));
if ($txn_id <= 0) {
    die('Invalid transaction ID.');
}

try {
    $stmt = $pdo->prepare(
        "SELECT t.*, u.name AS cashier_name
           FROM transactions t
           LEFT JOIN users u ON u.id = t.cashier_id
          WHERE t.id = :id
          LIMIT 1"
    );
    $stmt->execute([':id' => $txn_id]);
    $txn = $stmt->fetch();

    if (!$txn) {
        die('Transaction not found.');
    }

    $itemStmt = $pdo->prepare("SELECT * FROM transaction_items WHERE transaction_id = :tid ORDER BY id ASC");
    $itemStmt->execute([':tid' => $txn_id]);
    $items = $itemStmt->fetchAll();

    $settings = getSettings($pdo);
} catch (PDOException $e) {
    die('Error loading receipt.');
}

$shopName    = $settings['shop_name'] ?? SITE_NAME;
$shopAddress = $settings['shop_address'] ?? '123 Motorcycle Ave, Makati City, Metro Manila';
$shopPhone   = $settings['shop_phone'] ?? '';
$receiptFooter = $settings['receipt_footer'] ?? 'Thank you for your purchase!';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - <?= htmlspecialchars($txn['transaction_number']) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 13px;
            color: #000;
            background: #f4f4f4;
            padding: 20px;
        }
        .receipt-actions {
            max-width: 340px;
            margin: 0 auto 12px;
            display: flex;
            gap: 8px;
        }
        .receipt-actions button {
            flex: 1;
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-family: sans-serif;
            font-weight: 600;
            font-size: 13px;
        }
        .btn-print { background: #dc2626; color: #fff; }
        .btn-close { background: #374151; color: #fff; }

        .receipt {
            max-width: 340px;
            margin: 0 auto;
            background: #fff;
            padding: 18px 16px;
            box-shadow: 0 2px 10px rgba(0,0,0,.15);
        }
        .center { text-align: center; }
        .shop-name { font-size: 17px; font-weight: bold; text-transform: uppercase; margin-bottom: 4px; }
        .shop-meta { font-size: 11px; line-height: 1.4; margin-bottom: 8px; }
        .sep { border-top: 1px dashed #000; margin: 10px 0; }
        .meta-row { display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 3px; }
        .item-row { margin-bottom: 6px; }
        .item-name { font-weight: bold; }
        .item-detail { display: flex; justify-content: space-between; font-size: 12px; padding-left: 8px; }
        .total-row { display: flex; justify-content: space-between; margin-bottom: 3px; }
        .grand-total { font-size: 15px; font-weight: bold; margin: 5px 0; }
        .footer { text-align: center; font-size: 12px; margin-top: 12px; line-height: 1.5; }

        @media print {
            body { background: #fff; padding: 0; }
            .receipt-actions { display: none !important; }
            .receipt { box-shadow: none; max-width: 100%; width: 80mm; padding: 6px; }
        }
    </style>
</head>
<body onload="window.print()">

<div class="receipt-actions">
    <button type="button" class="btn-print" onclick="window.print()">Print Receipt</button>
    <button type="button" class="btn-close" onclick="window.close()">Close</button>
</div>

<div class="receipt">
    <div class="center">
        <div class="shop-name"><?= htmlspecialchars($shopName) ?></div>
        <div class="shop-meta">
            <?= htmlspecialchars($shopAddress) ?><br>
            <?php if ($shopPhone !== ''): ?>Tel: <?= htmlspecialchars($shopPhone) ?><?php endif; ?>
        </div>
    </div>

    <div class="sep"></div>

    <div class="meta-row"><span>TXN #:</span><span><?= htmlspecialchars($txn['transaction_number']) ?></span></div>
    <div class="meta-row"><span>Date:</span><span><?= date('M d, Y h:i A', strtotime($txn['created_at'])) ?></span></div>
    <div class="meta-row"><span>Cashier:</span><span><?= htmlspecialchars($txn['cashier_name'] ?? 'Cashier') ?></span></div>
    <div class="meta-row"><span>Customer:</span><span><?= htmlspecialchars($txn['customer_name'] ?: 'Walk-in Customer') ?></span></div>

    <div class="sep"></div>

    <?php foreach ($items as $item): ?>
    <div class="item-row">
        <div class="item-name"><?= htmlspecialchars($item['product_name']) ?></div>
        <div class="item-detail">
            <span><?= (int)$item['quantity'] ?> x <?= formatPrice((float)$item['price']) ?></span>
            <span><?= formatPrice((float)$item['subtotal']) ?></span>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="sep"></div>

    <div class="total-row"><span>Subtotal:</span><span><?= formatPrice((float)$txn['subtotal']) ?></span></div>
    <?php if ((float)$txn['discount'] > 0): ?>
    <div class="total-row"><span>Discount:</span><span>-<?= formatPrice((float)$txn['discount']) ?></span></div>
    <?php endif; ?>
    <?php if ((float)$txn['tax'] > 0): ?>
    <div class="total-row"><span>Tax:</span><span><?= formatPrice((float)$txn['tax']) ?></span></div>
    <?php endif; ?>
    <div class="total-row grand-total"><span>TOTAL:</span><span><?= formatPrice((float)$txn['total']) ?></span></div>

    <div class="sep"></div>

    <div class="total-row"><span>Amount Paid (<?= htmlspecialchars(ucfirst($txn['payment_method'])) ?>):</span><span><?= formatPrice((float)$txn['amount_paid']) ?></span></div>
    <div class="total-row"><span>Change:</span><span><?= formatPrice((float)$txn['change_amount']) ?></span></div>

    <div class="sep"></div>

    <div class="footer">
        <p><?= htmlspecialchars($receiptFooter) ?></p>
        <p style="font-size:10px; margin-top:4px;">Please keep this receipt for your reference.</p>
    </div>
</div>

</body>
</html>
