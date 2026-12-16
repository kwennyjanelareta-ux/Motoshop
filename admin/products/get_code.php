<?php
require_once '../../config/config.php';
requireRole(['admin']);

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

$code = '';
try {
    do {
        $random = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $code   = 'PRD-' . $random;
        $stmt   = $pdo->prepare("SELECT COUNT(*) FROM products WHERE product_code = :code");
        $stmt->execute([':code' => $code]);
    } while ((int)$stmt->fetchColumn() > 0);

    echo json_encode(['code' => $code]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to generate product code']);
}
