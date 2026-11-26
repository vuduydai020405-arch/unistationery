<?php
/**
 * UC06 - Cổng thanh toán MoMo Sandbox (VietQR + Checksum HMAC + IPN) | SCR05 / SCR06
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/database.php';

$gatewaySecret = getenv('GATEWAY_SANDBOX_SECRET') ?: 'UNISTATIONERY_SANDBOX_SECRET_2026';

$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
$amount  = filter_input(INPUT_GET, 'amount', FILTER_VALIDATE_FLOAT);
$txnRef  = trim((string) ($_GET['txn_ref'] ?? ''));
$sig     = trim((string) ($_GET['sig'] ?? ''));

if (!$orderId) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT id, total_amount, status, payment_method FROM orders WHERE id = ?");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: index.php');
    exit;
}

if ($order['status'] !== 'pending') {
    header("Location: order_success.php?order_id={$orderId}");
    exit;
}

$payAmount = ($amount !== false && $amount > 0) ? (float) $amount : (float) $order['total_amount'];
$amountStr = number_format($payAmount, 2, '.', '');

if ($txnRef === '') {
    try {
        $ptStmt = $pdo->prepare("
            SELECT txn_ref FROM payment_transactions
            WHERE order_id = ? AND payment_method = 'BANK_TRANSFER'
            ORDER BY id DESC LIMIT 1
        ");
        $ptStmt->execute([$orderId]);
        $ptRow = $ptStmt->fetch();
        $txnRef = $ptRow['txn_ref'] ?? ('UNI' . $orderId . '_MOMO');
    } catch (Throwable $ignore) {
        $txnRef = 'UNI' . $orderId . '_MOMO';
    }
}

$expectedSig = hash_hmac('sha256', $orderId . '|' . $txnRef . '|' . $amountStr . '|BANK_TRANSFER', $gatewaySecret);
$sigValid = ($sig !== '' && hash_equals($expectedSig, $sig));

$transferContent = "UNISTATIONERY DH" . $orderId;
$qrUrl = "https://img.vietqr.io/image/970422-0983461048-compact2.png?amount="
    . urlencode((string) round($payAmount))
    . "&addInfo=" . urlencode($transferContent)
    . "&accountName=VU%20DUY%20DAI";

require_once 'includes/header.php';
?>

<style>
.pay-box {
    max-width: 560px;
    margin: 35px auto;
    background: #ffffff;
    border-radius: 14px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.08);
    border: 1px solid #f3d1e4;
    overflow: hidden;
    font-family: inherit;
}
.pay-box-header {
    background: #a50064;
    color: #ffffff;
    padding: 18px;
    text-align: center;
}
.pay-box-header h3 {
    margin: 0;
    font-size: 1.25rem;
}
.pay-box-body {
    padding: 25px;
    text-align: center;
}
.amount-banner {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #92400e;
    padding: 10px 15px;
    border-radius: 8px;
    margin: 12px 0 18px;
    font-size: 1rem;
}
.amount-banner strong {
    color: #dc2626;
    font-size: 1.25rem;
}
.qr-container {
    display: inline-block;
    padding: 12px;
    background: #ffffff;
    border: 2px dashed #f472b6;
    border-radius: 12px;
    margin-bottom: 10px;
}
.qr-container img {
    width: 240px;
    max-width: 100%;
    height: auto;
    display: block;
}
.transfer-details {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 18px;
    text-align: left;
    margin: 15px 0 20px;
    line-height: 1.8;
    font-size: 0.92rem;
}
.code-highlight {
    background: #fef08a;
    padding: 2px 8px;
    border-radius: 4px;
    font-weight: 700;
    color: #1e293b;
}
.status-bar-wait {
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    padding: 14px;
    border-radius: 8px;
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}
.status-bar-ok {
    background: #dcfce7;
    color: #15803d;
    border: 1px solid #86efac;
    padding: 14px;
    border-radius: 8px;
    font-weight: 700;
}
.loader-circle {
    width: 16px;
    height: 16px;
    border: 3px solid #1d4ed8;
    border-top-color: transparent;
    border-radius: 50%;
    animation: spinQr 0.8s linear infinite;
}
@keyframes spinQr { to { transform: rotate(360deg); } }
</style>

<section class="container">
    <div class="pay-box">
        <div class="pay-box-header">
            <h3>Cổng thanh toán MoMo Sandbox (VietQR 24/7)</h3>
        </div>

        <div class="pay-box-body">
            <div>Đơn hàng số: <strong>#<?php echo (int) $orderId; ?></strong> · Mã giao dịch: <code><?php echo htmlspecialchars($txnRef); ?></code></div>

            <div class="amount-banner">
                Số tiền cần thanh toán: <strong><?php echo number_format($payAmount, 0, ',', '.'); ?>đ</strong>
            </div>

            <div class="qr-container">
                <img src="<?php echo htmlspecialchars($qrUrl); ?>" alt="QR Code MoMo VietQR">
            </div>
            <p style="font-size: 0.88rem; color: #64748b; margin-top: 4px;">
                Mở ứng dụng <strong>MoMo</strong> hoặc ngân hàng hỗ trợ VietQR để quét mã và chuyển khoản đúng nội dung bên dưới
            </p>

            <div class="transfer-details">
                <div><strong>Cổng thanh toán:</strong> MoMo Sandbox / VietQR Napas 24/7</div>
                <div><strong>Ngân hàng nhận:</strong> MB Bank (Quân Đội)</div>
                <div><strong>Chủ tài khoản:</strong> VU DUY DAI</div>
                <div><strong>Số tài khoản:</strong> 0983461048</div>
                <div><strong>Nội dung chuyển khoản:</strong> <span class="code-highlight"><?php echo htmlspecialchars($transferContent); ?></span></div>
                <div><strong>Xác thực chữ ký khởi tạo:</strong>
                    <?php if ($sig === ''): ?>
                        <span class="badge bg-secondary">Không truyền sig</span>
                    <?php elseif ($sigValid): ?>
                        <span class="badge bg-success">HMAC-SHA256 Hợp lệ</span>
                    <?php else: ?>
                        <span class="badge bg-danger">Chữ ký không khớp</span>
                    <?php endif; ?>
                </div>
            </div>

            <div id="momo-status-box" class="status-bar-wait">
                <div class="loader-circle"></div>
                <span>Hệ thống đang tự động chờ xác nhận IPN / tiền về...</span>
            </div>

            <div class="mt-3 d-flex justify-content-between align-items-center small">
                <a href="my_orders.php?id=<?php echo (int) $orderId; ?>" style="color: #64748b; text-decoration: underline;">← Quay lại chi tiết đơn hàng</a>
                <a href="my_orders.php" style="color: #64748b; text-decoration: underline;">Danh sách đơn hàng</a>
            </div>
        </div>
    </div>
</section>

<script>
const orderId = <?php echo (int) $orderId; ?>;

const pollMomo = setInterval(() => {
    fetch(`check_payment_status.php?order_id=${orderId}`)
        .then(res => res.json())
        .then(data => {
            if (data.paid === true) {
                clearInterval(pollMomo);
                const box = document.getElementById('momo-status-box');
                box.className = 'status-bar-ok';
                box.innerHTML = '✅ Đã nhận được thanh toán thành công! Đang chuyển trang...';
                setTimeout(() => {
                    window.location.href = `order_success.php?order_id=${orderId}&paid=success`;
                }, 1200);
            }
        })
        .catch(() => {});
}, 2500);
</script>

<?php require_once 'includes/footer.php'; ?>