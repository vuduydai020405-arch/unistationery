<?php
/**
 * Khu vực làm việc của Nhân viên (Staff Dashboard) - UniStationery
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/database.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'], true)) {
    header('Location: login.php');
    exit;
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$pendingOrders = 0;
$shippingOrders = 0;
$pendingReturns = 0;
$lowStockVariants = 0;
$actionOrders = [];

try {
    $stRow = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS cnt_pending,
            SUM(CASE WHEN status = 'shipping' THEN 1 ELSE 0 END) AS cnt_shipping
        FROM orders
    ")->fetch();

    if ($stRow) {
        $pendingOrders  = (int) ($stRow['cnt_pending'] ?? 0);
        $shippingOrders = (int) ($stRow['cnt_shipping'] ?? 0);
    }

    $stmtOrders = $pdo->query("
        SELECT id, recipient_name, phone, total_amount, status, shipping_carrier, tracking_code, created_at
        FROM orders
        WHERE status IN ('pending', 'confirmed', 'shipping')
        ORDER BY FIELD(status, 'pending', 'confirmed', 'shipping'), created_at ASC
        LIMIT 8
    ");
    $actionOrders = $stmtOrders->fetchAll();
} catch (Throwable $ex) {
    error_log($ex->getMessage());
}

try {
    $pendingReturns = (int) $pdo->query("
        SELECT COUNT(*) FROM return_requests WHERE status = 'pending'
    ")->fetchColumn();
} catch (Throwable $ignore) {}

try {
    $lowStockVariants = (int) $pdo->query("
        SELECT COUNT(*) FROM product_variants WHERE stock <= 5
    ")->fetchColumn();
} catch (Throwable $ignore) {}

$staffLabel = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'Nhân viên');
$roleLabel  = (($_SESSION['user_role'] ?? '') === 'admin') ? 'Quản trị viên' : 'Nhân viên';

require_once 'includes/header.php';
?>

<style>
.staff-wrap {
    max-width: 1080px;
    margin: 28px auto 50px;
}
.staff-hero {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 28px;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    margin-bottom: 22px;
}
.staff-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 22px;
}
.staff-stat-box {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 18px;
}
.staff-stat-box .s-lbl {
    font-size: 13px;
    color: #64748b;
    font-weight: 600;
    margin-bottom: 6px;
}
.staff-stat-box .s-num {
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
}
.staff-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
}
@media (max-width: 768px) {
    .staff-stats { grid-template-columns: repeat(2, 1fr); }
}
</style>

<section class="container staff-wrap">
    <div class="staff-hero">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <span class="badge bg-primary mb-2"><?php echo e($roleLabel); ?></span>
                <h1 class="m-0" style="font-size: 1.75rem; font-weight: 800; color: #1e293b;">
                    Khu vực làm việc của Nhân viên (Staff Dashboard)
                </h1>
                <p class="text-muted mt-2 mb-0">
                    Xin chào <strong><?php echo e($staffLabel); ?></strong> — theo dõi đơn cần xác nhận/giao hàng, cập nhật vận đơn và xử lý đổi trả.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="admin.php" class="btn btn-primary">📦 Xử lý đơn &amp; Vận đơn</a>
                <a href="admin.php#returns" class="btn btn-outline-warning text-dark">🔄 Yêu cầu đổi trả</a>
                <a href="admin_products.php" class="btn btn-outline-secondary">🛍️ Quản lý sản phẩm</a>
            </div>
        </div>
    </div>

    <div class="staff-stats">
        <div class="staff-stat-box">
            <div class="s-lbl">Đơn chờ xác nhận</div>
            <div class="s-num text-warning"><?php echo number_format($pendingOrders); ?></div>
        </div>
        <div class="staff-stat-box">
            <div class="s-lbl">Đơn đang giao hàng</div>
            <div class="s-num text-primary"><?php echo number_format($shippingOrders); ?></div>
        </div>
        <div class="staff-stat-box">
            <div class="s-lbl">Đổi trả chờ duyệt (UC08)</div>
            <div class="s-num text-danger"><?php echo number_format($pendingReturns); ?></div>
        </div>
        <div class="staff-stat-box">
            <div class="s-lbl">Biến thể sắp hết hàng (&le;5)</div>
            <div class="s-num text-secondary"><?php echo number_format($lowStockVariants); ?></div>
        </div>
    </div>

    <div class="staff-panel">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h2 class="m-0" style="font-size: 1.2rem; font-weight: 700;">Đơn hàng ưu tiên xử lý</h2>
            <a href="admin.php" class="small text-decoration-none">Xem toàn bộ danh sách đơn →</a>
        </div>

        <?php if (empty($actionOrders)): ?>
            <p class="text-muted mb-0">Hiện không có đơn hàng nào đang chờ xác nhận hoặc đang giao.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Mã đơn</th>
                            <th>Người nhận</th>
                            <th>Vận đơn</th>
                            <th>Tổng tiền</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($actionOrders as $ao): ?>
                            <?php
                            $st = (string) ($ao['status'] ?? 'pending');
                            $stLabel = $st === 'pending' ? 'Chờ xác nhận' : ($st === 'confirmed' ? 'Đã xác nhận' : 'Đang giao hàng');
                            $stBadge = $st === 'pending' ? 'bg-warning text-dark' : ($st === 'confirmed' ? 'bg-info text-dark' : 'bg-primary');
                            ?>
                            <tr>
                                <td><strong>#<?php echo (int) $ao['id']; ?></strong></td>
                                <td>
                                    <?php echo e($ao['recipient_name']); ?>
                                    <div class="text-muted"><?php echo e($ao['phone'] ?? ''); ?></div>
                                </td>
                                <td>
                                    <?php if (!empty($ao['tracking_code'])): ?>
                                        <span class="fw-semibold"><?php echo e($ao['shipping_carrier'] ?? 'UniExpress'); ?></span>
                                        <div><code><?php echo e($ao['tracking_code']); ?></code></div>
                                    <?php else: ?>
                                        <span class="text-muted">Chưa cấp</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold text-danger"><?php echo number_format((float) $ao['total_amount'], 0, ',', '.'); ?>₫</td>
                                <td><span class="badge <?php echo $stBadge; ?>"><?php echo e($stLabel); ?></span></td>
                                <td class="text-end">
                                    <a href="admin.php?id=<?php echo (int) $ao['id']; ?>" class="btn btn-sm btn-outline-primary">Cập nhật</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>