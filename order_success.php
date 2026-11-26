<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/database.php';

$orderId = (int)($_GET['order_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: index.php');
    exit;
}

require_once 'includes/header.php';
?>

<section class="container">
    <div style="max-width: 560px; margin: 40px auto; background: #fff; padding: 30px; border-radius: 14px; box-shadow: 0 8px 24px rgba(0,0,0,0.08); text-align: center; border: 1px solid #e2e8f0;">
        <div style="font-size: 3.5rem; margin-bottom: 10px;">🎉</div>
        <h2 style="color: #15803d; margin-bottom: 8px;">Đặt hàng & Thanh toán thành công!</h2>
        <p style="color: #64748b;">Hệ thống đã tự động xác nhận giao dịch chuyển khoản của bạn.</p>

        <div style="background: #f8fafc; padding: 16px; border-radius: 10px; text-align: left; margin: 20px 0; border: 1px solid #e2e8f0; line-height: 1.8;">
            <div><strong>Mã đơn hàng:</strong> #<?php echo (int)$order['id']; ?></div>
            <div><strong>Người nhận:</strong> <?php echo htmlspecialchars($order['recipient_name']); ?> (<?php echo htmlspecialchars($order['phone']); ?>)</div>
            <div><strong>Địa chỉ:</strong> <?php echo htmlspecialchars($order['address']); ?></div>
            <div><strong>Tổng tiền đã thanh toán:</strong> <span style="color: #dc2626; font-weight: 700;"><?php echo number_format($order['total_amount'], 0, ',', '.'); ?>đ</span></div>
        </div>

        <div style="display: flex; justify-content: center; gap: 12px;">
            <a href="my_orders.php?id=<?php echo (int)$order['id']; ?>" class="btn btn-primary">Xem chi tiết đơn hàng</a>
            <a href="index.php" class="btn btn-outline-secondary">Tiếp tục mua sắm</a>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>