<?php
/**
 * UC06 - Cổng thanh toán VNPAY-QR Sandbox (VietQR + Checksum HMAC + IPN) | SCR05 / SCR06
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$gatewaySecret = getenv('GATEWAY_SANDBOX_SECRET') ?: 'UNISTATIONERY_SANDBOX_SECRET_2026';

$userId  = (int) $_SESSION['user_id'];
$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
$amount  = filter_input(INPUT_GET, 'amount', FILTER_VALIDATE_FLOAT);
$txnRef  = trim((string) ($_GET['txn_ref'] ?? ''));
$sig     = trim((string) ($_GET['sig'] ?? ''));

if (!$orderId) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch();

if (!$order) {
    die("Đơn hàng không tồn tại hoặc bạn không có quyền truy cập.");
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
            WHERE order_id = ? AND payment_method = 'VNPAY'
            ORDER BY id DESC LIMIT 1
        ");
        $ptStmt->execute([$orderId]);
        $ptRow = $ptStmt->fetch();
        $txnRef = $ptRow['txn_ref'] ?? ('UNI' . $orderId . '_VNPAY');
    } catch (Throwable $ignore) {
        $txnRef = 'UNI' . $orderId . '_VNPAY';
    }
}

$expectedSig = hash_hmac('sha256', $orderId . '|' . $txnRef . '|' . $amountStr . '|VNPAY', $gatewaySecret);
$sigValid = ($sig !== '' && hash_equals($expectedSig, $sig));

$transferContent = "UNISTATIONERY DH" . $orderId;
$qrUrl = "https://img.vietqr.io/image/970422-0983461048-compact2.png?amount="
    . urlencode((string) round($payAmount))
    . "&addInfo=" . urlencode($transferContent)
    . "&accountName=VU%20DUY%20DAI";

require_once 'includes/header.php';
?>

<style>
.vnpay-box {
    max-width: 560px;
    margin: 35px auto;
    background: #ffffff;
    border-radius: 14px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.08);
    border: 1px solid #bfdbfe;
    overflow: hidden;
}
.vnpay-box-header {
    background: #005baa;
    color: #ffffff;
    padding: 18px;
    text-align: center;
}
.vnpay-box-header h3 {
    margin: 0;
    font-size: 1.25rem;
}
.vnpay-box-body {
    padding: 25px;
    text-align: center;
}
.amount-banner-vn {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    color: #0369a1;
    padding: 10px 15px;
    border-radius: 8px;
    margin: 12px 0 18px;
}
.amount-banner-vn strong {
    color: #dc2626;
    font-size: 1.25rem;
}
.qr-container-vn {
    display: inline-block;
    padding: 12px;
    background: #ffffff;
    border: 2px dashed #60a5fa;
    border-radius: 12px;
    margin-bottom: 10px;
}
.qr-container-vn img {
    width: 240px;
    max-width: 100%;
    height: auto;
    display: block;
}
.transfer-details-vn {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 18px;
    text-align: left;
    margin: 15px 0 20px;
    line-height: 1.8;
    font-size: 0.92rem;
}
.code-highlight-vn {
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
.status-bar-err {
    background: #fee2e2;
    color: #b91c1c;
    border: 1px solid #fca5a5;
    padding: 12px;
    border-radius: 8px;
    font-weight: 600;
    margin-top: 10px;
    text-align: left;
    font-size: 0.9rem;
}
.loader-circle {
    width: 16px;
    height: 16px;
    border: 3px solid #1d4ed8;
    border-top-color: transparent;
    border-radius: 50%;
    animation: spinVn 0.8s linear infinite;
}
@keyframes spinVn { to { transform: rotate(360deg); } }
.sim-panel {
    margin-top: 18px;
    padding-top: 14px;
    border-top: 1px dashed #cbd5e1;
    text-align: left;
}
.sim-btns {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 8px;
}
</style>

<section class="container">
    <div class="vnpay-box">
        <div class="vnpay-box-header">
            <h3>Cổng thanh toán VNPAY-QR Sandbox</h3>
        </div>

        <div class="vnpay-box-body">
            <div>Đơn hàng số: <strong>#<?php echo (int) $orderId; ?></strong> · Mã giao dịch: <code><?php echo htmlspecialchars($txnRef); ?></code></div>

            <div class="amount-banner-vn">
                Số tiền cần thanh toán: <strong><?php echo number_format($payAmount, 0, ',', '.'); ?>đ</strong>
            </div>

            <div class="qr-container-vn">
                <img src="<?php echo htmlspecialchars($qrUrl); ?>" alt="QR Code VNPAY">
            </div>
            <p style="font-size: 0.88rem; color: #64748b; margin-top: 4px;">
                Quét mã bằng ứng dụng <strong>Mobile Banking</strong> hoặc <strong>Ví VNPAY</strong>
            </p>

            <div class="transfer-details-vn">
                <div><strong>Cổng thanh toán:</strong> VNPAY-QR / VietQR Napas 247</div>
                <div><strong>Chủ tài khoản:</strong> VU DUY DAI</div>
                <div><strong>Số tài khoản:</strong> 0983461048</div>
                <div><strong>Nội dung chuyển khoản:</strong> <span class="code-highlight-vn"><?php echo htmlspecialchars($transferContent); ?></span></div>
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

            <div id="vnpay-status-box" class="status-bar-wait">
                <div class="loader-circle"></div>
                <span>Hệ thống đang tự động chờ ngân hàng xác nhận...</span>
            </div>

            <div id="vnpay-feedback-box"></div>

            <div class="sim-panel">
                <div class="small fw-bold text-secondary">Bảng mô phỏng IPN & Kịch bản kiểm thử VNPAY-QR (UC06):</div>
                <div class="sim-btns">
                    <button type="button" class="btn btn-sm btn-success" onclick="sendVnpayEvent('success', false)">
                        ✓ Thanh toán thành công
                    </button>
                    <button type="button" class="btn btn-sm btn-warning text-dark" onclick="sendVnpayEvent('failed', false)">
                        ✕ Giao dịch bị từ chối
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="sendVnpayEvent('cancelled', false)">
                        Khách hủy giao dịch
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="sendVnpayEvent('success', true)">
                        Gửi IPN trùng lặp (Idempotency)
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-dark" onclick="sendInvalidVnpaySig()">
                        Test sai chữ ký HMAC
                    </button>
                </div>
            </div>

            <div class="mt-3 d-flex justify-content-between align-items-center small">
                <a href="my_orders.php?id=<?php echo (int) $orderId; ?>" style="color: #64748b; text-decoration: underline;">← Quay lại chi tiết đơn hàng</a>
                <a href="my_orders.php" style="color: #64748b; text-decoration: underline;">Danh sách đơn hàng</a>
            </div>
        </div>
    </div>
</section>

<script>
const orderId  = <?php echo (int) $orderId; ?>;
const amount   = <?php echo json_encode($amountStr); ?>;
const txnRef   = <?php echo json_encode($txnRef); ?>;
const validSig = <?php echo json_encode($expectedSig); ?>;
let lastSuccessEventId = 'IPN_' + txnRef + '_001';

const pollVnpay = setInterval(() => {
    fetch(`check_payment_status.php?order_id=${orderId}`)
        .then(res => res.json())
        .then(data => {
            if (data.paid === true) {
                clearInterval(pollVnpay);
                const box = document.getElementById('vnpay-status-box');
                box.className = 'status-bar-ok';
                box.innerHTML = '✅ Thanh toán VNPAY thành công! Đang chuyển trang...';
                setTimeout(() => {
                    window.location.href = `order_success.php?order_id=${orderId}&paid=success`;
                }, 1200);
            }
        })
        .catch(() => {});
}, 2500);

function showVnpayFeedback(html, isError = false) {
    const fb = document.getElementById('vnpay-feedback-box');
    fb.innerHTML = `<div class="${isError ? 'status-bar-err' : 'alert alert-info mt-2 mb-0 small text-start'}">${html}</div>`;
}

function sendVnpayEvent(outcome, reuseEventId) {
    const eventId = reuseEventId ? lastSuccessEventId : ('IPN_' + txnRef + '_' + Date.now());
    if (outcome === 'success' && !reuseEventId) {
        lastSuccessEventId = eventId;
    }

    const fd = new FormData();
    fd.append('simulate_webhook', '1');
    fd.append('order_id', orderId);
    fd.append('amount', amount);
    fd.append('txn_ref', txnRef);
    fd.append('payment_method', 'VNPAY');
    fd.append('outcome', outcome);
    fd.append('ipn_event_id', eventId);
    fd.append('sig', validSig);

    fetch('payment_webhook.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            showVnpayFeedback(`<strong>Phản hồi IPN (${eventId}):</strong> ${res.message || 'Đã xử lý'}`, !res.ok);
            if (res.ok && outcome === 'cancelled') {
                clearInterval(pollVnpay);
                setTimeout(() => {
                    window.location.href = `my_orders.php?id=${orderId}&paid=cancelled`;
                }, 1000);
            }
        })
        .catch(() => showVnpayFeedback('Không gọi được tới payment_webhook.php', true));
}

function sendInvalidVnpaySig() {
    const fd = new FormData();
    fd.append('simulate_webhook', '1');
    fd.append('order_id', orderId);
    fd.append('amount', amount);
    fd.append('txn_ref', txnRef);
    fd.append('payment_method', 'VNPAY');
    fd.append('outcome', 'success');
    fd.append('ipn_event_id', 'IPN_VNPAY_INVALID_' + Date.now());
    fd.append('sig', '0000000000000000000000000000000000000000000000000000000000000000');

    fetch('payment_webhook.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            showVnpayFeedback(`<strong>Kiểm thử chữ ký sai:</strong> ${res.message || 'Từ chối'}`, true);
        })
        .catch(() => showVnpayFeedback('Không gọi được tới payment_webhook.php', true));
}
</script>

<?php require_once 'includes/footer.php'; ?>