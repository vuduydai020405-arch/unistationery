<?php
/**
 * UC14 - Thống kê doanh thu & Tổng quan quản trị UniStationery
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once 'includes/database.php';

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'admin'
) {
    header('Location: admin_login.php');
    exit;
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('money')) {
    function money($value) {
        return number_format((float) $value, 0, ',', '.') . '₫';
    }
}

function adminOrderStatusLabel(string $st): string {
    $map = [
        'pending'   => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'shipping'  => 'Đang giao hàng',
        'completed' => 'Đã hoàn thành',
        'cancelled' => 'Đã hủy',
        'refunded'  => 'Trả hàng/Hoàn tiền',
    ];
    return $map[$st] ?? $st;
}

function adminReturnStatusLabel(string $st): string {
    $map = [
        'pending'  => 'Chờ duyệt',
        'approved' => 'Đã duyệt',
        'rejected' => 'Từ chối',
        'refunded' => 'Đã hoàn tiền',
    ];
    return $map[$st] ?? $st;
}

$totalOrders = 0;
$pendingOrders = 0;
$completedOrders = 0;
$totalCustomers = 0;
$totalProducts = 0;
$pendingReturns = 0;
$activeCoupons = 0;
$totalRevenue = 0.0;
$monthlyRevenue = [];
$monthlyOrderCounts = [];
$recentOrders = [];
$recentReturns = [];

$startDate = (new DateTimeImmutable('first day of this month'))->modify('-5 months');

try {
    $orderStats = $pdo->query("
        SELECT
            COUNT(*) AS total_orders,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_orders,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_orders,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount ELSE 0 END), 0) AS total_revenue
        FROM orders
    ")->fetch();

    if ($orderStats) {
        $totalOrders     = (int) ($orderStats['total_orders'] ?? 0);
        $pendingOrders   = (int) ($orderStats['pending_orders'] ?? 0);
        $completedOrders = (int) ($orderStats['completed_orders'] ?? 0);
        $totalRevenue    = (float) ($orderStats['total_revenue'] ?? 0);
    }

    $totalCustomers = (int) $pdo->query("
        SELECT COUNT(*) FROM users WHERE role = 'customer'
    ")->fetchColumn();

    $totalProducts = (int) $pdo->query("
        SELECT COUNT(*) FROM products
    ")->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT
            DATE_FORMAT(created_at, '%Y-%m') AS month_key,
            COUNT(*) AS order_count,
            SUM(total_amount) AS revenue
        FROM orders
        WHERE status = 'completed'
          AND created_at >= ?
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month_key ASC
    ");
    $stmt->execute([$startDate->format('Y-m-d 00:00:00')]);
    foreach ($stmt->fetchAll() as $row) {
        $key = (string) $row['month_key'];
        $monthlyRevenue[$key] = (float) ($row['revenue'] ?? 0);
        $monthlyOrderCounts[$key] = (int) ($row['order_count'] ?? 0);
    }

    $recentOrders = $pdo->query("
        SELECT id, recipient_name, total_amount, status, shipping_carrier, tracking_code, created_at
        FROM orders
        ORDER BY created_at DESC, id DESC
        LIMIT 5
    ")->fetchAll();
} catch (Throwable $ex) {
    error_log($ex->getMessage());
}

try {
    $pendingReturns = (int) $pdo->query("
        SELECT COUNT(*) FROM return_requests WHERE status = 'pending'
    ")->fetchColumn();

    $recentReturns = $pdo->query("
        SELECT r.id, r.order_id, r.reason, r.refund_amount, r.status, r.created_at, u.full_name
        FROM return_requests r
        LEFT JOIN users u ON u.id = r.user_id
        ORDER BY r.created_at DESC, r.id DESC
        LIMIT 5
    ")->fetchAll();
} catch (Throwable $ignore) {}

try {
    $activeCoupons = (int) $pdo->query("
        SELECT COUNT(*) FROM coupons WHERE is_active = 1
    ")->fetchColumn();
} catch (Throwable $ignore) {}

$months = [];
$maxRevenue = 0.0;
for ($i = 0; $i < 6; $i++) {
    $month = $startDate->modify("+{$i} months");
    $key = $month->format('Y-m');
    $rev = $monthlyRevenue[$key] ?? 0.0;
    $cnt = $monthlyOrderCounts[$key] ?? 0;

    $months[] = [
        'key'         => $key,
        'label'       => $month->format('m/Y'),
        'revenue'     => $rev,
        'order_count' => $cnt,
    ];
    $maxRevenue = max($maxRevenue, $rev);
}

require_once 'includes/header.php';
?>

<style>
.admin-dash-wrap {
    max-width: 1120px;
    margin: 28px auto 50px;
    padding: 0 16px;
}
.admin-dash-head h1 {
    font-size: 28px;
    font-weight: 800;
    color: #1e293b;
    margin: 0 0 6px;
}
.admin-dash-head p {
    color: #64748b;
    margin: 0 0 24px;
}
.dash-grid-6 {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 16px;
}
.dash-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.dash-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
}
.dash-card.highlight {
    background: #f0f9ff;
    border-color: #bae6fd;
}
.dash-card.warn-card {
    background: #fffbeb;
    border-color: #fde68a;
}
.dash-card .d-icon {
    font-size: 22px;
    margin-bottom: 8px;
}
.dash-card .d-label {
    font-size: 13.5px;
    color: #64748b;
    margin: 0 0 6px;
    font-weight: 600;
}
.dash-card .d-val {
    font-size: 26px;
    font-weight: 800;
    color: #0f172a;
    margin: 0;
}
.dash-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
}
.dash-panel h2 {
    font-size: 19px;
    font-weight: 700;
    color: #1e293b;
    margin: 0 0 4px;
}
.dash-panel .d-sub {
    font-size: 13px;
    color: #64748b;
    margin: 0 0 22px;
}
.chart-6m {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 14px;
    align-items: end;
    padding-top: 10px;
}
.chart-col {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
}
.chart-val {
    font-size: 12px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 8px;
}
.chart-track {
    width: 100%;
    max-width: 72px;
    height: 180px;
    background: #f1f5f9;
    border-radius: 8px 8px 0 0;
    display: flex;
    align-items: flex-end;
    overflow: hidden;
}
.chart-fill {
    width: 100%;
    min-height: 4px;
    background: linear-gradient(180deg, #3b82f6 0%, #2563eb 100%);
    border-radius: 6px 6px 0 0;
    transition: height 0.3s ease;
}
.chart-month {
    margin-top: 10px;
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
}
.chart-orders {
    font-size: 11.5px;
    color: #64748b;
    margin-top: 2px;
}
.quick-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    margin-top: 14px;
}
.quick-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 14px 18px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    text-decoration: none;
    color: #1e293b;
    font-weight: 600;
    background: #f8fafc;
    transition: all 0.2s;
}
.quick-item:hover {
    border-color: #c8815f;
    background: #fff7ed;
    color: #c8815f;
}
@media (max-width: 768px) {
    .dash-grid-6 { grid-template-columns: repeat(2, 1fr); }
    .dash-grid-2 { grid-template-columns: 1fr; }
    .chart-6m { grid-template-columns: repeat(3, 1fr); gap: 20px; }
    .quick-grid { grid-template-columns: 1fr; }
}
</style>

<section class="admin-dash-wrap">

    <div class="admin-dash-head">
        <h1>Tổng quan cửa hàng</h1>
        <p>Chào mừng bạn đến với trang quản trị UniStationery.</p>
    </div>

    <!-- LƯỚI 6 THẺ THỐNG KÊ CÂN ĐỐI (3x2) -->
    <div class="dash-grid-6">
        <div class="dash-card">
            <div class="d-icon">📦</div>
            <p class="d-label">Tổng đơn hàng</p>
            <h2 class="d-val"><?php echo number_format($totalOrders); ?></h2>
        </div>

        <div class="dash-card">
            <div class="d-icon">⏳</div>
            <p class="d-label">Đơn chờ xác nhận</p>
            <h2 class="d-val"><?php echo number_format($pendingOrders); ?></h2>
        </div>

        <div class="dash-card">
            <div class="d-icon">✅</div>
            <p class="d-label">Đơn đã hoàn thành</p>
            <h2 class="d-val"><?php echo number_format($completedOrders); ?></h2>
        </div>

        <div class="dash-card">
            <div class="d-icon">👥</div>
            <p class="d-label">Khách hàng</p>
            <h2 class="d-val"><?php echo number_format($totalCustomers); ?></h2>
        </div>

        <div class="dash-card">
            <div class="d-icon">🖊️</div>
            <p class="d-label">Sản phẩm</p>
            <h2 class="d-val"><?php echo number_format($totalProducts); ?></h2>
        </div>

        <div class="dash-card highlight">
            <div class="d-icon">💰</div>
            <p class="d-label">Doanh thu đã hoàn thành</p>
            <h2 class="d-val"><?php echo e(money($totalRevenue)); ?></h2>
        </div>
    </div>

    <!-- THẺ PHỤ TRỢ ĐỔI TRẢ & MÃ GIẢM GIÁ -->
    <div class="dash-grid-2">
        <div class="dash-card warn-card">
            <div class="d-icon">🔄</div>
            <p class="d-label">Yêu cầu đổi trả / hoàn tiền chờ duyệt (UC08)</p>
            <h2 class="d-val"><?php echo number_format($pendingReturns); ?></h2>
        </div>

        <div class="dash-card">
            <div class="d-icon">🎟️</div>
            <p class="d-label">Mã giảm giá đang hoạt động (UC12)</p>
            <h2 class="d-val"><?php echo number_format($activeCoupons); ?></h2>
        </div>
    </div>

    <!-- BIỂU ĐỒ DOANH THU 6 THÁNG -->
    <div class="dash-panel">
        <h2>Doanh thu 6 tháng gần nhất (UC14)</h2>
        <p class="d-sub">Chỉ tính các đơn hàng có trạng thái Đã hoàn thành.</p>

        <div class="chart-6m">
            <?php foreach ($months as $month): ?>
                <?php
                $height = $maxRevenue > 0
                    ? ($month['revenue'] / $maxRevenue) * 100
                    : 0;
                ?>
                <div class="chart-col">
                    <div class="chart-val"><?php echo e(money($month['revenue'])); ?></div>
                    <div class="chart-track">
                        <div
                            class="chart-fill"
                            style="height: <?php echo round($height, 2); ?>%;"
                            title="<?php echo e($month['label'] . ': ' . money($month['revenue']) . ' (' . $month['order_count'] . ' đơn)'); ?>"
                        ></div>
                    </div>
                    <div class="chart-month"><?php echo e($month['label']); ?></div>
                    <div class="chart-orders"><?php echo (int) $month['order_count']; ?> đơn</div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($maxRevenue <= 0): ?>
            <p class="d-sub" style="margin-top: 16px; margin-bottom: 0;">
                Chưa có doanh thu từ đơn hàng hoàn thành trong khoảng thời gian này.
            </p>
        <?php endif; ?>
    </div>

    <!-- ĐƠN HÀNG & YÊU CẦU ĐỔI TRẢ GẦN ĐÂY -->
    <div class="dash-grid-2">
        <div class="dash-panel mb-0">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="m-0">Đơn hàng gần đây</h2>
                <a href="admin.php" class="small text-decoration-none">Xem tất cả →</a>
            </div>
            <?php if (empty($recentOrders)): ?>
                <p class="text-muted small mb-0">Chưa có đơn hàng nào.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Mã</th>
                                <th>Khách</th>
                                <th>Vận đơn</th>
                                <th>Trạng thái</th>
                                <th class="text-end">Tổng</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $ro): ?>
                                <tr>
                                    <td><strong>#<?php echo (int) $ro['id']; ?></strong></td>
                                    <td><?php echo e($ro['recipient_name']); ?></td>
                                    <td>
                                        <?php if (!empty($ro['tracking_code'])): ?>
                                            <code><?php echo e($ro['tracking_code']); ?></code>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-secondary"><?php echo e(adminOrderStatusLabel((string) $ro['status'])); ?></span></td>
                                    <td class="text-end fw-bold"><?php echo e(money($ro['total_amount'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="dash-panel mb-0">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="m-0">Yêu cầu đổi trả / hoàn tiền gần đây</h2>
                <a href="admin.php#returns" class="small text-decoration-none">Xử lý →</a>
            </div>
            <?php if (empty($recentReturns)): ?>
                <p class="text-muted small mb-0">Chưa có yêu cầu đổi trả / hoàn tiền nào.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Đơn</th>
                                <th>Khách</th>
                                <th>Trạng thái</th>
                                <th class="text-end">Hoàn</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentReturns as $rr): ?>
                                <tr>
                                    <td>#<?php echo (int) $rr['id']; ?></td>
                                    <td><a href="admin.php?order_id=<?php echo (int) $rr['order_id']; ?>">#<?php echo (int) $rr['order_id']; ?></a></td>
                                    <td><?php echo e($rr['full_name'] ?? 'Khách hàng'); ?></td>
                                    <td><span class="badge bg-warning text-dark"><?php echo e(adminReturnStatusLabel((string) $rr['status'])); ?></span></td>
                                    <td class="text-end fw-bold"><?php echo e(money($rr['refund_amount'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- QUẢN LÝ NHANH -->
    <div class="dash-panel">
        <h2>Quản lý nhanh</h2>
        <div class="quick-grid">
            <a href="admin.php" class="quick-item">
                <span>📋 Quản lý đơn hàng &amp; Vận đơn (UC11)</span>
                <span>→</span>
            </a>

            <a href="admin_products.php" class="quick-item">
                <span>🛍️ Quản lý sản phẩm (UC10)</span>
                <span>→</span>
            </a>

            <a href="admin_customers.php" class="quick-item">
                <span>👥 Quản lý khách hàng (UC13)</span>
                <span>→</span>
            </a>

            <a href="admin_staff.php" class="quick-item">
                <span>🛡️ Quản lý Phân quyền Nhân viên</span>
                <span>→</span>
            </a>

            <a href="admin_coupons.php" class="quick-item">
                <span>🎟️ Quản lý Mã giảm giá (UC12)</span>
                <span>→</span>
            </a>

            <a href="privacy_policy.php" class="quick-item">
                <span>📜 Thông tin người bán &amp; Chính sách (UC15)</span>
                <span>→</span>
            </a>
        </div>
    </div>

</section>

<?php require_once 'includes/footer.php'; ?>