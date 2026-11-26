<?php
require_once 'includes/database.php';
header('Content-Type: application/json; charset=utf-8');

$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
if ($orderId <= 0) {
    echo json_encode(['paid' => false]);
    exit;
}

// 1. Kiểm tra trạng thái đơn hàng trong CSDL
$stmt = $pdo->prepare("SELECT id, total_amount, payment_method, status FROM orders WHERE id = ?");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    echo json_encode(['paid' => false]);
    exit;
}

// Nếu đơn đã được xác nhận hoặc đã thanh toán trước đó
if (in_array($order['status'], ['confirmed', 'shipping', 'completed'])) {
    echo json_encode(['paid' => true]);
    exit;
}

// 2. Gọi API SePay kiểm tra 20 giao dịch ngân hàng gần nhất
$sepayApiToken = 'OZNS1TEB23V5E491L0ZKHYPIJWAXVBMPOHLQTQADLJHOQJ9FWDUGBFAMG8VTNYXM';

if ($sepayApiToken !== '' && function_exists('curl_init')) {
    $ch = curl_init('https://my.sepay.vn/userapi/transactions/list?limit=20');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_SSL_VERIFYPEER => false, // Đảm bảo chạy ổn định trên XAMPP Windows
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $sepayApiToken,
            'Content-Type: application/json'
        ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    if ($response) {
        $data = json_decode($response, true);
        if (!empty($data['transactions']) && is_array($data['transactions'])) {
            foreach ($data['transactions'] as $tx) {
                $content  = (string)($tx['transaction_content'] ?? '');
                $amountIn = (float)($tx['amount_in'] ?? 0);
                $refCode  = (string)($tx['reference_number'] ?? ('SEPAY_' . ($tx['id'] ?? time())));

                // Khớp chính xác mã đơn hàng DH{orderId} và kiểm tra đủ số tiền thanh toán
                if (preg_match('/DH' . $orderId . '(?!\d)/i', $content) && $amountIn >= (float)$order['total_amount']) {
                    $pdo->beginTransaction();
                    try {
                        $upd = $pdo->prepare("
                            UPDATE orders 
                            SET status = 'confirmed', 
                                note = CONCAT(IFNULL(note, ''), ' [Đã thanh toán tự động qua SePay - Mã GD: ', ?, ']') 
                            WHERE id = ? AND status = 'pending'
                        ");
                        $upd->execute([$refCode, $orderId]);

                        // Ghi nhận lịch sử vào bảng transactions (nếu có)
                        try {
                            $ins = $pdo->prepare("INSERT INTO transactions (order_id, payment_method, gateway_trans_id, amount, status) VALUES (?, ?, ?, ?, 'completed')");
                            $ins->execute([$orderId, $order['payment_method'], $refCode, $amountIn]);
                        } catch (Throwable $ignore) {}

                        $pdo->commit();
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                    }

                    echo json_encode(['paid' => true]);
                    exit;
                }
            }
        }
    }
}

echo json_encode(['paid' => false]);