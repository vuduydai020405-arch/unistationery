<?php
/**
 * UC06 - Nhận IPN / Webhook thanh toán trực tuyến (Xác thực chữ ký + Idempotency + Hoàn kho)
 */
require_once 'includes/database.php';
header('Content-Type: application/json; charset=utf-8');

define('WEBHOOK_SECRET_KEY', 'UNISTATIONERY_SECRET_2026');
$sandboxSecret = getenv('GATEWAY_SANDBOX_SECRET') ?: 'UNISTATIONERY_SANDBOX_SECRET_2026';

$rawBody = file_get_contents('php://input');
$json    = json_decode($rawBody, true);

$orderId        = 0;
$receivedAmount = 0.0;
$transCode      = 'AUTO_' . time();
$txnRef         = '';
$paymentMethod  = 'BANK_TRANSFER';
$paymentResult  = 'success'; // 'success' | 'failed' | 'cancelled'
$ipnEventId     = '';
$isAuthorized   = false;

function recordWebhookOrderLog(PDO $pdo, int $orderId, ?string $oldStatus, string $newStatus, string $note): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO order_status_logs (order_id, old_status, new_status, changed_by, note)
            VALUES (?, ?, ?, NULL, ?)
        ");
        $stmt->execute([$orderId, $oldStatus, $newStatus, $note]);
    } catch (Throwable $ignore) {}
}

function updatePaymentTransactionSafe(
    PDO $pdo,
    ?string $txnRef,
    int $orderId,
    string $paymentMethod,
    float $amount,
    string $status,
    string $ipnEventId,
    string $providerCode,
    string $rawPayload
): void {
    try {
        if ($txnRef !== null && $txnRef !== '') {
            $chk = $pdo->prepare("SELECT id FROM payment_transactions WHERE txn_ref = ? LIMIT 1");
            $chk->execute([$txnRef]);
            $row = $chk->fetch();

            if ($row) {
                $upd = $pdo->prepare("
                    UPDATE payment_transactions
                    SET status = ?,
                        ipn_event_id = COALESCE(NULLIF(?, ''), ipn_event_id),
                        provider_code = ?,
                        raw_payload = ?,
                        paid_at = CASE WHEN ? = 'success' THEN NOW() ELSE paid_at END
                    WHERE id = ?
                ");
                $upd->execute([$status, $ipnEventId, $providerCode, $rawPayload, $status, (int) $row['id']]);
                return;
            }
        }

        $ins = $pdo->prepare("
            INSERT INTO payment_transactions (
                order_id, txn_ref, payment_method, amount, status, ipn_event_id, provider_code, signature_valid, raw_payload, paid_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, CASE WHEN ? = 'success' THEN NOW() ELSE NULL END)
        ");
        $refToSave = ($txnRef !== null && $txnRef !== '') ? $txnRef : ('TXN_' . $orderId . '_' . time());
        $ins->execute([
            $orderId,
            $refToSave,
            $paymentMethod,
            $amount,
            $status,
            $ipnEventId !== '' ? $ipnEventId : null,
            $providerCode,
            $rawPayload,
            $status
        ]);
    } catch (Throwable $ignore) {}
}

// Trường hợp 1: Nhận Webhook JSON thật từ SePay hoặc giả lập API bên ngoài
if (is_array($json) && (!empty($json['content']) || !empty($json['order_id']))) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $signature  = $_SERVER['HTTP_X_SIGNATURE'] ?? ($json['signature'] ?? '');

    if (!empty($authHeader) && stripos($authHeader, 'Apikey ') === 0) {
        $isAuthorized = true;
    } elseif (!empty($signature)) {
        $expectedSig = hash_hmac(
            'sha256',
            ($json['order_id'] ?? '') . '|' . ($json['transferAmount'] ?? 0) . '|' . ($json['status'] ?? 'success'),
            WEBHOOK_SECRET_KEY
        );
        if (hash_equals($expectedSig, $signature)) {
            $isAuthorized = true;
        }
    }

    if (!$isAuthorized) {
        http_response_code(401);
        echo json_encode([
            'ok'      => false,
            'success' => false,
            'message' => 'Từ chối truy cập: Sai chữ ký xác thực hoặc dữ liệu đã bị chỉnh sửa.'
        ]);
        exit;
    }

    if (!empty($json['content']) && preg_match('/DH(\d+)/i', $json['content'], $m)) {
        $orderId = (int) $m[1];
    } else {
        $orderId = (int) ($json['order_id'] ?? 0);
    }

    $receivedAmount = (float) ($json['transferAmount'] ?? 0);
    $transCode      = (string) ($json['referenceCode'] ?? $transCode);
    $paymentResult  = (string) ($json['status'] ?? 'success');
    $ipnEventId     = (string) ($json['ipn_event_id'] ?? '');
    $txnRef         = (string) ($json['txn_ref'] ?? '');

// Trường hợp 2: Nút giả lập từ giao diện Sandbox (momo_sandbox.php / vnpay_sandbox.php)
} elseif (isset($_POST['simulate_webhook'])) {
    $orderId        = (int) ($_POST['order_id'] ?? 0);
    $receivedAmount = (float) ($_POST['amount'] ?? 0);
    $txnRef         = trim((string) ($_POST['txn_ref'] ?? ''));
    $paymentMethod  = trim((string) ($_POST['payment_method'] ?? 'BANK_TRANSFER'));
    $paymentResult  = (string) ($_POST['outcome'] ?? ($_POST['result_status'] ?? 'success'));
    $ipnEventId     = trim((string) ($_POST['ipn_event_id'] ?? ''));
    $providedSig    = trim((string) ($_POST['sig'] ?? ''));

    if (!in_array($paymentResult, ['success', 'failed', 'cancelled'], true)) {
        $paymentResult = 'success';
    }

    if ($providedSig !== '') {
        $amountNorm = number_format($receivedAmount, 2, '.', '');
        $expectedSandboxSig = hash_hmac(
            'sha256',
            $orderId . '|' . $txnRef . '|' . $amountNorm . '|' . $paymentMethod,
            $sandboxSecret
        );
        $expectedAltSig = hash_hmac(
            'sha256',
            $orderId . '|' . $txnRef . '|' . $amountNorm . '|' . $paymentMethod,
            WEBHOOK_SECRET_KEY
        );

        if (!hash_equals($expectedSandboxSig, $providedSig) && !hash_equals($expectedAltSig, $providedSig)) {
            http_response_code(401);
            echo json_encode([
                'ok'      => false,
                'success' => false,
                'message' => 'Từ chối IPN: Chữ ký HMAC-SHA256 không hợp lệ.'
            ]);
            exit;
        }
    }

    $isAuthorized = true;
}

if (!$isAuthorized) {
    http_response_code(401);
    echo json_encode([
        'ok'      => false,
        'success' => false,
        'message' => 'Không được phép truy cập endpoint thanh toán.'
    ]);
    exit;
}

if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode([
        'ok'      => false,
        'success' => false,
        'message' => 'Mã đơn hàng không hợp lệ.'
    ]);
    exit;
}

try {
    // Kiểm tra trùng lặp ipn_event_id nếu có gửi
    if ($ipnEventId !== '') {
        try {
            $dupStmt = $pdo->prepare("SELECT id, status FROM payment_transactions WHERE ipn_event_id = ? LIMIT 1");
            $dupStmt->execute([$ipnEventId]);
            $dupRow = $dupStmt->fetch();
            if ($dupRow) {
                echo json_encode([
                    'ok'           => true,
                    'success'      => true,
                    'idempotent'   => true,
                    'message'      => 'IPN trùng lặp (' . $ipnEventId . ') đã được ghi nhận trước đó, bỏ qua xử lý lặp.'
                ]);
                exit;
            }
        } catch (Throwable $ignore) {}
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT id, total_amount, status, payment_method FROM orders WHERE id = ? FOR UPDATE");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode([
            'ok'      => false,
            'success' => false,
            'message' => 'Không tìm thấy đơn hàng.'
        ]);
        exit;
    }

    $effectiveMethod = $paymentMethod !== '' ? $paymentMethod : (string) ($order['payment_method'] ?? 'BANK_TRANSFER');

    if ($order['status'] !== 'pending') {
        $pdo->commit();
        echo json_encode([
            'ok'         => true,
            'success'    => true,
            'idempotent' => true,
            'status'     => $order['status'],
            'message'    => 'Đơn hàng #' . $orderId . ' đã ở trạng thái ' . $order['status'] . '. Không trừ/cộng kho lần 2.'
        ]);
        exit;
    }

    // KỊCH BẢN A: GIAO DỊCH BỊ TỪ CHỐI (giữ đơn ở pending để khách thử lại, hoặc ghi nhận trạng thái failed trên giao dịch)
    if ($paymentResult === 'failed') {
        updatePaymentTransactionSafe(
            $pdo,
            $txnRef,
            $orderId,
            $effectiveMethod,
            $receivedAmount > 0 ? $receivedAmount : (float) $order['total_amount'],
            'failed',
            $ipnEventId,
            $transCode,
            $rawBody ?: json_encode($_POST)
        );

        recordWebhookOrderLog(
            $pdo,
            $orderId,
            'pending',
            'pending',
            'Cổng thanh toán báo giao dịch bị từ chối (' . ($txnRef ?: $transCode) . ')'
        );

        $pdo->commit();
        echo json_encode([
            'ok'      => true,
            'success' => true,
            'status'  => 'pending',
            'message' => 'Đã ghi nhận giao dịch bị từ chối. Đơn hàng giữ ở trạng thái Chờ xác nhận để có thể thanh toán lại.'
        ]);
        exit;
    }

    // KỊCH BẢN B: KHÁCH HỦY GIAO DỊCH TẠI CỔNG -> HỦY ĐƠN & HOÀN TỒN KHO
    if ($paymentResult === 'cancelled') {
        $updCancel = $pdo->prepare("
            UPDATE orders
            SET status = 'cancelled',
                note = CONCAT(IFNULL(note, ''), ' [Khách hàng đã hủy giao dịch tại cổng thanh toán]')
            WHERE id = ?
        ");
        $updCancel->execute([$orderId]);

        $itemStmt = $pdo->prepare("SELECT product_variant_id, quantity FROM order_items WHERE order_id = ?");
        $itemStmt->execute([$orderId]);
        $items = $itemStmt->fetchAll();

        $restoreStock = $pdo->prepare("UPDATE product_variants SET stock = stock + ? WHERE id = ?");
        foreach ($items as $it) {
            if (!empty($it['product_variant_id'])) {
                $restoreStock->execute([(int) $it['quantity'], (int) $it['product_variant_id']]);
            }
        }

        updatePaymentTransactionSafe(
            $pdo,
            $txnRef,
            $orderId,
            $effectiveMethod,
            $receivedAmount > 0 ? $receivedAmount : (float) $order['total_amount'],
            'cancelled',
            $ipnEventId,
            $transCode,
            $rawBody ?: json_encode($_POST)
        );

        recordWebhookOrderLog(
            $pdo,
            $orderId,
            'pending',
            'cancelled',
            'Khách hủy giao dịch tại cổng thanh toán — đã hoàn tồn kho'
        );

        $pdo->commit();
        echo json_encode([
            'ok'      => true,
            'success' => true,
            'status'  => 'cancelled',
            'message' => 'Đã ghi nhận hủy giao dịch tại cổng và hoàn trả tồn kho.'
        ]);
        exit;
    }

    // KỊCH BẢN C: THANH TOÁN THÀNH CÔNG
    if ($receivedAmount + 0.01 >= (float) $order['total_amount']) {
        $updOk = $pdo->prepare("
            UPDATE orders
            SET status = 'confirmed',
                note = CONCAT(IFNULL(note, ''), ' [Đã thanh toán trực tuyến - GD: ', ?, ']')
            WHERE id = ?
        ");
        $updOk->execute([$txnRef ?: $transCode, $orderId]);

        updatePaymentTransactionSafe(
            $pdo,
            $txnRef,
            $orderId,
            $effectiveMethod,
            $receivedAmount,
            'success',
            $ipnEventId,
            $transCode,
            $rawBody ?: json_encode($_POST)
        );

        recordWebhookOrderLog(
            $pdo,
            $orderId,
            'pending',
            'confirmed',
            'Xác nhận thanh toán thành công qua cổng (' . ($txnRef ?: $transCode) . ')'
        );

        $pdo->commit();
        echo json_encode([
            'ok'      => true,
            'success' => true,
            'status'  => 'confirmed',
            'message' => 'Xác nhận thanh toán thành công.'
        ]);
        exit;
    }

    $pdo->rollBack();
    echo json_encode([
        'ok'      => false,
        'success' => false,
        'message' => 'Số tiền thanh toán chưa đủ (' . number_format($receivedAmount, 0, ',', '.') . 'đ).'
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'success' => false,
        'message' => 'Lỗi hệ thống khi xử lý giao dịch.'
    ]);
}