<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!isset($_SESSION['support_tickets']) || !is_array($_SESSION['support_tickets'])) {
    $_SESSION['support_tickets'] = [];
}

$topicOptions = [
    'order_shipping' => '🚚 Hỗ trợ đơn hàng & giao nhận',
    'product_advice' => '✏️ Tư vấn sản phẩm & phân loại',
    'return_refund'  => '🔄 Đổi trả / Khiếu nại sản phẩm',
    'voucher_pay'    => '🎟️ Mã giảm giá & thanh toán QR',
];

$supportError = '';
$supportSuccess = '';

// Prefill từ query string nếu đi từ trang sản phẩm hoặc đơn hàng
$prefillOrderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
$prefillProductId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
$prefillContext = '';

if ($prefillOrderId) {
    $prefillContext = 'Hỗ trợ đơn hàng #' . $prefillOrderId;
} elseif ($prefillProductId) {
    try {
        $pStmt = $pdo->prepare("SELECT name FROM products WHERE id = ? LIMIT 1");
        $pStmt->execute([$prefillProductId]);
        $pRow = $pStmt->fetch();
        if ($pRow) {
            $prefillContext = 'Hỏi đáp về sản phẩm: ' . (string) $pRow['name'];
        }
    } catch (Throwable $ignore) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_ticket') {
    $token = $_POST['csrf_token'] ?? '';
    $topic = $_POST['topic'] ?? 'order_shipping';
    $customerName = trim($_POST['customer_name'] ?? ($_SESSION['user_name'] ?? ''));
    $contactInfo = trim($_POST['contact_info'] ?? '');
    $orderRef = trim($_POST['order_ref'] ?? '');
    $messageBody = trim($_POST['message'] ?? '');

    $msgLen = function_exists('mb_strlen')
        ? mb_strlen($messageBody, 'UTF-8')
        : strlen($messageBody);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $supportError = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif (!array_key_exists($topic, $topicOptions)) {
        $supportError = 'Vui lòng chọn chủ đề hỗ trợ hợp lệ.';
    } elseif ($customerName === '') {
        $supportError = 'Vui lòng nhập họ tên của bạn.';
    } elseif ($contactInfo === '') {
        $supportError = 'Vui lòng nhập số điện thoại hoặc email liên hệ.';
    } elseif ($messageBody === '' || $msgLen < 5 || $msgLen > 1000) {
        $supportError = 'Nội dung hỗ trợ cần có từ 5 đến 1000 ký tự.';
    } else {
        $ticketCode = 'CSKH-' . date('ymd') . '-' . random_int(100, 999);
        $autoReply = match ($topic) {
            'order_shipping' => 'UniCare đã ghi nhận mã vận chuyển/đơn hàng của bạn. Bộ phận giao nhận sẽ phản hồi trạng thái chặng giao sớm nhất.',
            'return_refund'  => 'UniCare đã tiếp nhận yêu cầu đổi trả/khiếu nại. Vui lòng giữ nguyên bao bì sản phẩm, nhân viên sẽ hướng dẫn quy trình đổi trả.',
            'voucher_pay'    => 'UniCare đã ghi nhận thắc mắc về mã ưu đãi/thanh toán QR. Nếu đơn đã chuyển khoản nhưng chưa cập nhật, bạn kèm mã đơn để đối soát nhanh.',
            default          => 'UniCare đã tiếp nhận câu hỏi tư vấn sản phẩm của bạn và sẽ hỗ trợ chi tiết về chất liệu, phân loại và tồn kho.',
        };

        array_unshift($_SESSION['support_tickets'], [
            'code'         => $ticketCode,
            'topic_label'  => $topicOptions[$topic],
            'customer'     => $customerName,
            'contact'      => $contactInfo,
            'order_ref'    => $orderRef,
            'message'      => $messageBody,
            'auto_reply'   => $autoReply,
            'status_label' => 'Đã tiếp nhận • Phản hồi nhanh',
            'created_at'   => date('d/m/Y H:i'),
        ]);

        $supportSuccess = 'Đã gửi yêu cầu chăm sóc khách hàng #' . $ticketCode . ' thành công!';
    }
}

require_once 'includes/header.php';
?>

<style>
.cs-wrap {
    max-width: 1080px;
    margin: 28px auto 56px;
    padding: 0 16px;
}
.cs-hero {
    background: linear-gradient(120deg, #1e293b 0%, #334155 60%, #c8815f 150%);
    color: #fff;
    border-radius: 14px;
    padding: 28px 32px;
    margin-bottom: 24px;
}
.cs-hero h1 {
    font-size: 26px;
    font-weight: 800;
    margin: 0 0 8px;
}
.cs-hero p {
    margin: 0;
    color: #e2e8f0;
    font-size: 14.5px;
}
.cs-grid {
    display: grid;
    grid-template-columns: 1.35fr 1fr;
    gap: 20px;
    align-items: start;
}
.cs-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    margin-bottom: 18px;
}
.cs-ticket-item {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 16px;
    margin-bottom: 12px;
    background: #fafafa;
}
.cs-reply-box {
    margin-top: 10px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
    font-size: 13px;
}
@media (max-width: 860px) {
    .cs-grid { grid-template-columns: 1fr; }
}
</style>

<section class="cs-wrap">
    <div class="cs-hero">
        <h1>💬 Trung tâm Chăm sóc khách hàng UniCare</h1>
        <p>Hỗ trợ nhanh các vấn đề về đơn hàng, giao nhận, đổi trả, mã ưu đãi và tư vấn văn phòng phẩm cho sinh viên.</p>
    </div>

    <?php if ($supportSuccess !== ''): ?>
        <div class="alert alert-success shadow-sm">✅ <?php echo e($supportSuccess); ?></div>
    <?php endif; ?>

    <?php if ($supportError !== ''): ?>
        <div class="alert alert-danger shadow-sm">⚠️ <?php echo e($supportError); ?></div>
    <?php endif; ?>

    <div class="cs-grid">
        <!-- CỘT TRÁI: GỬI YÊU CẦU HỖ TRỢ & LỊCH SỬ PHIẾU -->
        <div>
            <div class="cs-card">
                <h2 class="fs-5 fw-bold mb-3">Gửi yêu cầu hỗ trợ mới</h2>

                <form method="POST" action="support.php">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="send_ticket">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Chủ đề cần hỗ trợ</label>
                        <select name="topic" class="form-select" required>
                            <?php foreach ($topicOptions as $key => $label): ?>
                                <option value="<?php echo e($key); ?>" <?php echo (($_POST['topic'] ?? 'order_shipping') === $key) ? 'selected' : ''; ?>>
                                    <?php echo e($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Họ và tên</label>
                            <input
                                type="text"
                                name="customer_name"
                                class="form-control"
                                required
                                value="<?php echo e($_POST['customer_name'] ?? ($_SESSION['user_name'] ?? '')); ?>"
                                placeholder="Nhập họ tên"
                            >
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">SĐT hoặc Email</label>
                            <input
                                type="text"
                                name="contact_info"
                                class="form-control"
                                required
                                value="<?php echo e($_POST['contact_info'] ?? ''); ?>"
                                placeholder="VD: 0912345678 hoặc email"
                            >
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Mã đơn hàng / Sản phẩm liên quan (tùy chọn)</label>
                        <input
                            type="text"
                            name="order_ref"
                            class="form-control"
                            value="<?php echo e($_POST['order_ref'] ?? $prefillContext); ?>"
                            placeholder="VD: #17 hoặc Sổ tay A5"
                        >
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Chi tiết nội dung cần hỗ trợ</label>
                        <textarea
                            name="message"
                            class="form-control"
                            rows="4"
                            minlength="5"
                            maxlength="1000"
                            required
                            placeholder="Mô tả rõ vấn đề bạn gặp phải để UniCare hỗ trợ chính xác..."
                        ><?php echo e($_POST['message'] ?? ''); ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                        Gửi yêu cầu đến UniCare
                    </button>
                </form>
            </div>

            <div class="cs-card">
                <h2 class="fs-5 fw-bold mb-3">Yêu cầu hỗ trợ đã gửi (<?php echo count($_SESSION['support_tickets']); ?>)</h2>

                <?php if (empty($_SESSION['support_tickets'])): ?>
                    <p class="text-muted mb-0">Bạn chưa gửi yêu cầu hỗ trợ nào trong phiên này.</p>
                <?php else: ?>
                    <?php foreach ($_SESSION['support_tickets'] as $t): ?>
                        <div class="cs-ticket-item">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
                                <strong><?php echo e($t['code']); ?> · <?php echo e($t['topic_label']); ?></strong>
                                <span class="badge bg-success"><?php echo e($t['status_label']); ?></span>
                            </div>
                            <div class="small text-muted mb-2">
                                Khách: <strong><?php echo e($t['customer']); ?></strong> (<?php echo e($t['contact']); ?>) · <?php echo e($t['created_at']); ?>
                                <?php if (!empty($t['order_ref'])): ?>
                                    · Liên quan: <strong><?php echo e($t['order_ref']); ?></strong>
                                <?php endif; ?>
                            </div>
                            <p class="mb-0 small"><?php echo e($t['message']); ?></p>
                            <div class="cs-reply-box">
                                <strong>Phản hồi hệ thống UniCare:</strong> <?php echo e($t['auto_reply']); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- CỘT PHẢI: HỎI ĐÁP NHANH (FAQ) & KÊNH LIÊN HỆ -->
        <div>
            <div class="cs-card">
                <h2 class="fs-5 fw-bold mb-3">⚡ Câu hỏi thường gặp (FAQ)</h2>

                <div class="accordion" id="uniFaqAccordion">
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                                Khi nào tôi có thể tự hủy đơn hàng?
                            </button>
                        </h3>
                        <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#uniFaqAccordion">
                            <div class="accordion-body small text-secondary">
                                Bạn có thể hủy đơn ngay trong mục <strong>Đơn hàng của tôi</strong> khi đơn đang ở trạng thái <strong>Chờ xác nhận</strong>. Tồn kho sẽ được hoàn lại tự động.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                                Đã quét mã QR MoMo / VNPAY thì kiểm tra ở đâu?
                            </button>
                        </h3>
                        <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#uniFaqAccordion">
                            <div class="accordion-body small text-secondary">
                                Sau khi hoàn tất thao tác trên cổng QR, bạn vào <strong>Đơn hàng của tôi</strong> để xem trạng thái đơn, mã vận đơn và tiến trình giao hàng.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                                Điều kiện để đánh giá sao cho sản phẩm?
                            </button>
                        </h3>
                        <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#uniFaqAccordion">
                            <div class="accordion-body small text-secondary">
                                Tài khoản cần đăng nhập và có đơn hàng ở trạng thái <strong>Đã hoàn thành</strong> chứa sản phẩm đó. Mỗi lần mua sẽ đánh giá một lần.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="cs-card">
                <h2 class="fs-5 fw-bold mb-2">Kênh hỗ trợ trực tiếp</h2>
                <p class="small text-muted mb-2">Giờ làm việc hỗ trợ sinh viên: 08:00 – 22:00 (Thứ 2 – Chủ nhật).</p>
                <div class="small">
                    <div>📞 Hotline: <strong>1900 6868</strong></div>
                    <div>✉️ Email: <strong>support@unistationery.vn</strong></div>
                    <div>📦 Theo dõi đơn nhanh: <a href="my_orders.php">Đơn hàng của tôi →</a></div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>