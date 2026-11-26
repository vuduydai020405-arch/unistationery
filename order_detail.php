<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once 'includes/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('formatMoney')) {
    function formatMoney($amount) {
        return number_format((float) $amount, 0, ',', '.') . '₫';
    }
}

function paymentMethodLabel($method) {
    switch ($method) {
        case 'BANK_TRANSFER':
            return 'Ví điện tử MoMo (QR)';
        case 'VNPAY':
            return 'Cổng thanh toán trực tuyến (VNPAY-QR)';
        case 'COD':
        default:
            return 'Thanh toán khi nhận hàng (COD)';
    }
}

function getShippingTrackingInfo(array $order): array {
    $status = (string) ($order['status'] ?? 'pending');
    $createdAtStr = (string) ($order['created_at'] ?? 'now');

    try {
        $createdAt = new DateTimeImmutable($createdAtStr);
    } catch (Throwable $e) {
        $createdAt = new DateTimeImmutable('now');
    }

    // Ước tính ngày giao dự kiến: +3 ngày từ ngày đặt
    $estimatedDate = $createdAt->modify('+3 days');
    $now = new DateTimeImmutable('now');

    $trackingCode = 'UNI' . $createdAt->format('ymd') . str_pad((string) ($order['id'] ?? 0), 5, '0', STR_PAD_LEFT);

    $etaText = '';
    $etaSubtext = '';
    $currentLocation = '';
    $currentHeadline = '';

    if ($status === 'cancelled') {
        $currentHeadline = 'Đơn hàng đã bị hủy';
        $currentLocation = 'Dừng vận chuyển — Hàng đã được hoàn về tồn kho UniStationery';
        $etaText = 'Đã hủy';
        $etaSubtext = 'Đơn hàng không còn được giao tới bạn.';
    } elseif ($status === 'returned' || $status === 'refunded') {
        $currentHeadline = 'Trả hàng / Hoàn tiền';
        $currentLocation = 'Đang xử lý hoàn trả về kho / hoàn tiền cho khách hàng';
        $etaText = 'Đang xử lý';
        $etaSubtext = 'Vui lòng theo dõi thông báo cập nhật từ UniStationery.';
    } elseif ($status === 'completed') {
        $currentHeadline = 'Giao hàng thành công';
        $currentLocation = 'Đã giao tới địa chỉ: ' . (string) ($order['address'] ?? 'Người nhận');
        $etaText = 'Đã đến nơi';
        $etaSubtext = 'Đơn hàng đã hoàn tất giao thành công.';
    } elseif ($status === 'shipping') {
        $currentHeadline = 'Đang trên đường giao đến bạn';
        $currentLocation = 'Xe giao hàng UniExpress — Đang trung chuyển tới ' . (string) ($order['address'] ?? 'địa chỉ nhận');

        $secondsDiff = $estimatedDate->getTimestamp() - $now->getTimestamp();
        $daysLeft = (int) ceil($secondsDiff / 86400);

        if ($daysLeft <= 0) {
            $etaText = 'Dự kiến giao hôm nay';
            $etaSubtext = 'Shipper đang trên tuyến giao hàng trong ngày.';
        } elseif ($daysLeft === 1) {
            $etaText = 'Còn khoảng 1 ngày nữa';
            $etaSubtext = 'Dự kiến giao vào ' . $estimatedDate->format('d/m/Y');
        } else {
            $etaText = 'Còn khoảng ' . $daysLeft . ' ngày nữa';
            $etaSubtext = 'Dự kiến giao vào ' . $estimatedDate->format('d/m/Y');
        }
    } elseif ($status === 'confirmed') {
        $currentHeadline = 'Đã xác nhận & đang chuẩn bị hàng';
        $currentLocation = 'Kho UniStationery — Đang lấy hàng, kiểm tra và đóng gói chống sốc';

        $secondsDiff = $estimatedDate->getTimestamp() - $now->getTimestamp();
        $daysLeft = max(1, (int) ceil($secondsDiff / 86400));
        $etaText = 'Dự kiến giao trong ~' . $daysLeft . ' ngày';
        $etaSubtext = 'Ngày giao dự kiến: ' . $estimatedDate->format('d/m/Y');
    } else {
        // pending
        $currentHeadline = 'Chờ cửa hàng xác nhận đơn';
        $currentLocation = 'Hệ thống UniStationery — Tiếp nhận đơn hàng mới';

        $secondsDiff = $estimatedDate->getTimestamp() - $now->getTimestamp();
        $daysLeft = max(1, (int) ceil($secondsDiff / 86400));
        $etaText = 'Dự kiến giao trong ~' . $daysLeft . ' ngày';
        $etaSubtext = 'Thời gian giao tính sau khi đơn được xác nhận (dự kiến ' . $estimatedDate->format('d/m/Y') . ')';
    }

    $events = [
        [
            'time' => $createdAt->format('d/m/Y H:i'),
            'title' => 'Đặt hàng thành công',
            'desc' => 'Đơn hàng đã được ghi nhận trên hệ thống UniStationery.',
            'done' => in_array($status, ['pending', 'confirmed', 'shipping', 'completed', 'cancelled', 'returned', 'refunded'], true),
        ],
        [
            'time' => in_array($status, ['confirmed', 'shipping', 'completed'], true) ? 'Đã cập nhật' : 'Dự kiến',
            'title' => 'Cửa hàng xác nhận & đóng gói',
            'desc' => 'Kiểm tra phân loại sản phẩm, xuất hóa đơn và đóng gói tại kho.',
            'done' => in_array($status, ['confirmed', 'shipping', 'completed'], true),
        ],
        [
            'time' => in_array($status, ['shipping', 'completed'], true) ? 'Đang vận chuyển' : 'Dự kiến',
            'title' => 'Bàn giao đơn vị vận chuyển',
            'desc' => 'Đang trên đường giao tới địa chỉ: ' . (string) ($order['address'] ?? ''),
            'done' => in_array($status, ['shipping', 'completed'], true),
        ],
        [
            'time' => $status === 'completed' ? 'Hoàn tất' : $estimatedDate->format('d/m/Y'),
            'title' => 'Giao hàng thành công',
            'desc' => $status === 'completed'
                ? 'Khách hàng đã nhận đầy đủ sản phẩm.'
                : 'Dự kiến giao vào ngày ' . $estimatedDate->format('d/m/Y') . '.',
            'done' => $status === 'completed',
        ],
    ];

    return [
        'tracking_code' => $trackingCode,
        'estimated_date_formatted' => $estimatedDate->format('d/m/Y'),
        'eta_text' => $etaText,
        'eta_subtext' => $etaSubtext,
        'current_headline' => $currentHeadline,
        'current_location' => $currentLocation,
        'events' => $events,
    ];
}

$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$orderId || $orderId <= 0) {
    header('Location: my_orders.php');
    exit;
}

$message = '';
$error = '';

// Xử lý mua lại toàn bộ sản phẩm trong đơn hàng vào giỏ hàng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reorder'])) {
    try {
        $itemsForReorderStmt = $pdo->prepare("
            SELECT oi.product_variant_id, oi.quantity, pv.product_id, pv.stock, p.name AS product_name, pv.variant_name, pv.price
            FROM order_items oi
            LEFT JOIN product_variants pv ON pv.id = oi.product_variant_id
            LEFT JOIN products p ON p.id = COALESCE(pv.product_id, oi.product_id)
            WHERE oi.order_id = ?
        ");
        $itemsForReorderStmt->execute([$orderId]);
        $reorderRows = $itemsForReorderStmt->fetchAll();

        if (empty($reorderRows)) {
            $error = 'Không tìm thấy sản phẩm trong đơn hàng để mua lại.';
        } else {
            if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }

            $addedCount = 0;
            foreach ($reorderRows as $row) {
                $variantId = (int) ($row['product_variant_id'] ?? 0);
                $qty = max(1, (int) ($row['quantity'] ?? 1));
                $stock = isset($row['stock']) ? (int) $row['stock'] : null;

                if ($variantId > 0 && ($stock === null || $stock > 0)) {
                    $maxAllowed = ($stock !== null) ? min($qty, $stock) : $qty;
                    $currentInCart = (int) ($_SESSION['cart'][$variantId]['quantity'] ?? $_SESSION['cart'][$variantId] ?? 0);

                    if (is_array($_SESSION['cart'][$variantId] ?? null)) {
                        $finalQty = ($stock !== null) ? min($stock, $currentInCart + $maxAllowed) : ($currentInCart + $maxAllowed);
                        $_SESSION['cart'][$variantId]['quantity'] = $finalQty;
                    } else {
                        $finalQty = ($stock !== null) ? min($stock, $currentInCart + $maxAllowed) : ($currentInCart + $maxAllowed);
                        $_SESSION['cart'][$variantId] = $finalQty;
                    }
                    $addedCount++;
                }
            }

            if ($addedCount > 0) {
                header('Location: cart.php?reordered=1');
                exit;
            } else {
                $error = 'Các sản phẩm trong đơn hàng này hiện đã hết hàng.';
            }
        }
    } catch (Throwable $ex) {
        error_log($ex->getMessage());
        $error = 'Không thể thêm sản phẩm vào giỏ hàng lúc này. Vui lòng thử lại.';
    }
}

// Xử lý hủy đơn hàng ngay trên trang chi tiết nếu đang ở trạng thái pending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    try {
        $pdo->beginTransaction();

        $checkStmt = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? AND user_id = ? LIMIT 1 FOR UPDATE");
        $checkStmt->execute([$orderId, $userId]);
        $targetOrder = $checkStmt->fetch();

        if (!$targetOrder) {
            $pdo->rollBack();
            $error = 'Không tìm thấy đơn hàng hoặc bạn không có quyền hủy đơn này.';
        } elseif ($targetOrder['status'] !== 'pending') {
            $pdo->rollBack();
            $error = 'Chỉ có thể hủy đơn hàng khi đang ở trạng thái Chờ xác nhận.';
        } else {
            $itemsStmt = $pdo->prepare("SELECT product_variant_id, quantity FROM order_items WHERE order_id = ?");
            $itemsStmt->execute([$orderId]);
            $orderItemsToRestore = $itemsStmt->fetchAll();

            $restoreStock = $pdo->prepare("UPDATE product_variants SET stock = stock + ? WHERE id = ?");
            foreach ($orderItemsToRestore as $it) {
                $restoreStock->execute([(int) $it['quantity'], (int) $it['product_variant_id']]);
            }

            $cancelStmt = $pdo->prepare("
                UPDATE orders
                SET status = 'cancelled',
                    note = CONCAT(IFNULL(note, ''), ' [Khách hàng tự hủy đơn]')
                WHERE id = ?
            ");
            $cancelStmt->execute([$orderId]);

            $pdo->commit();
            header("Location: order_detail.php?id=" . $orderId . "&cancelled=1");
            exit;
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        $error = 'Có lỗi xảy ra khi hủy đơn hàng. Vui lòng thử lại.';
    }
}

if (($_GET['cancelled'] ?? '') === '1') {
    $message = 'Đã hủy đơn hàng thành công và hoàn trả lại số lượng tồn kho.';
}

// Chỉ lấy đơn hàng thuộc về tài khoản đang đăng nhập
$stmt = $pdo->prepare("
    SELECT *
    FROM orders
    WHERE id = ? AND user_id = ?
    LIMIT 1
");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    exit('Không tìm thấy đơn hàng hoặc bạn không có quyền xem đơn hàng này.');
}

// Lấy sản phẩm trong đơn hàng
$stmt = $pdo->prepare("
    SELECT *
    FROM order_items
    WHERE order_id = ?
    ORDER BY id ASC
");
$stmt->execute([$orderId]);
$items = $stmt->fetchAll();

$steps = [
    'pending'   => 'Chờ xác nhận',
    'confirmed' => 'Đã xác nhận',
    'shipping'  => 'Đang giao hàng',
    'completed' => 'Đã hoàn thành'
];

$statusOrder = array_keys($steps);
$currentStatus = (string) $order['status'];
$isCancelled = ($currentStatus === 'cancelled');
$currentIndex = array_search($currentStatus, $statusOrder, true);
$shippingInfo = getShippingTrackingInfo($order);

require_once 'includes/header.php';
?>

<style>
.od-wrap {
    max-width: 980px;
    margin: 28px auto 52px;
    padding: 0 16px;
}
.od-banner {
    background: linear-gradient(135deg, #1f3326 0%, #2e4d39 100%);
    color: #ffffff;
    border-radius: 14px;
    padding: 22px 24px;
    margin-bottom: 20px;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 16px;
}
.od-banner.cancelled-banner {
    background: linear-gradient(135deg, #7f1d1d 0%, #991b1b 100%);
}
.od-banner h1 {
    font-size: 22px;
    margin: 0 0 6px;
    font-weight: 800;
}
.od-banner p {
    margin: 0;
    font-size: 14px;
    opacity: 0.92;
}
.od-eta-box {
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.22);
    border-radius: 10px;
    padding: 12px 16px;
    min-width: 230px;
}
.od-eta-box .eta-main {
    font-size: 16px;
    font-weight: 800;
}
.od-eta-box .eta-sub {
    font-size: 12.5px;
    opacity: 0.9;
    margin-top: 3px;
}
.od-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px 22px;
    margin-bottom: 18px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
}
.od-card h2 {
    font-size: 17px;
    font-weight: 700;
    margin: 0 0 14px;
    color: #0f172a;
}
.od-meta-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 12px;
    font-size: 14px;
}
.od-meta-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 10px 12px;
}
.od-meta-item span {
    display: block;
    font-size: 12px;
    color: #64748b;
    margin-bottom: 3px;
}
.od-copy-btn {
    margin-left: 6px;
    padding: 2px 8px;
    font-size: 12px;
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    cursor: pointer;
}
.od-steps {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
    margin: 14px 0 18px;
}
.od-step {
    text-align: center;
    padding: 12px 8px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
}
.od-step.done {
    border-color: #16a34a;
    background: #f0fdf4;
}
.od-step .s-num {
    width: 30px;
    height: 30px;
    line-height: 30px;
    border-radius: 50%;
    margin: 0 auto 6px;
    font-weight: 700;
    font-size: 13px;
    background: #e2e8f0;
    color: #334155;
}
.od-step.done .s-num {
    background: #16a34a;
    color: #ffffff;
}
.od-step .s-label {
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
}
.od-loc-box {
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 10px;
    padding: 12px 14px;
    font-size: 14px;
    color: #78350f;
}
.od-timeline {
    list-style: none;
    margin: 14px 0 0;
    padding: 0;
    border-left: 2px solid #e2e8f0;
    margin-left: 8px;
}
.od-timeline li {
    position: relative;
    padding: 0 0 14px 18px;
}
.od-timeline li:last-child {
    padding-bottom: 0;
}
.od-timeline li::before {
    content: '';
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #cbd5e1;
    position: absolute;
    left: -6px;
    top: 4px;
}
.od-timeline li.done::before {
    background: #16a34a;
}
.od-product-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f1f5f9;
}
.od-product-row:last-of-type {
    border-bottom: none;
}
.od-total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 14px;
    margin-top: 8px;
    border-top: 2px solid #e2e8f0;
    font-size: 17px;
}
.od-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    margin-top: 18px;
}
@media (max-width: 680px) {
    .od-steps { grid-template-columns: repeat(2, 1fr); }
}
</style>

<section class="od-wrap">

    <?php if ($message !== ''): ?>
        <div class="alert alert-success mt-2">✅ <?php echo e($message); ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger mt-2">⚠️ <?php echo e($error); ?></div>
    <?php endif; ?>

    <!-- BANNER TRẠNG THÁI & THỜI GIAN DỰ KIẾN -->
    <div class="od-banner <?php echo $isCancelled ? 'cancelled-banner' : ''; ?>">
        <div>
            <h1><?php echo e($shippingInfo['current_headline']); ?></h1>
            <p>Mã đơn hàng: <strong>#<?php echo (int) $order['id']; ?></strong> · Ngày đặt: <?php echo e($order['created_at']); ?></p>
        </div>

        <div class="od-eta-box">
            <div class="eta-main">🚚 <?php echo e($shippingInfo['eta_text']); ?></div>
            <div class="eta-sub"><?php echo e($shippingInfo['eta_subtext']); ?></div>
        </div>
    </div>

    <!-- THÔNG TIN VẬN CHUYỂN & THANH TOÁN -->
    <div class="od-card">
        <h2>Thông tin vận chuyển & thanh toán</h2>
        <div class="od-meta-grid">
            <div class="od-meta-item">
                <span>Mã vận đơn</span>
                <strong id="trackingCodeText"><?php echo e($shippingInfo['tracking_code']); ?></strong>
                <button type="button" class="od-copy-btn" onclick="copyTrackingCode()">Sao chép</button>
            </div>
            <div class="od-meta-item">
                <span>Ngày giao dự kiến</span>
                <strong><?php echo e($shippingInfo['estimated_date_formatted']); ?></strong>
            </div>
            <div class="od-meta-item">
                <span>Phương thức thanh toán</span>
                <strong><?php echo e(paymentMethodLabel($order['payment_method'] ?? 'COD')); ?></strong>
            </div>
        </div>
    </div>

    <!-- TIẾN TRÌNH & LỘ TRÌNH VẬN CHUYỂN -->
    <div class="od-card">
        <h2>Theo dõi hành trình đơn hàng</h2>

        <?php if ($isCancelled): ?>
            <div class="alert alert-danger mb-0">
                <strong>Đơn hàng đã bị hủy.</strong> Đơn hàng này không còn trong quá trình vận chuyển.
            </div>
        <?php else: ?>
            <div class="od-steps">
                <?php foreach ($steps as $status => $label): ?>
                    <?php
                    $stepIndex = array_search($status, $statusOrder, true);
                    $isDone = ($currentIndex !== false && $stepIndex <= $currentIndex);
                    ?>
                    <div class="od-step <?php echo $isDone ? 'done' : ''; ?>">
                        <div class="s-num"><?php echo $isDone ? '✓' : ($stepIndex + 1); ?></div>
                        <div class="s-label"><?php echo e($label); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="od-loc-box">
                <strong>📍 Vị trí / Chặng hiện tại:</strong> <?php echo e($shippingInfo['current_location']); ?>
            </div>

            <ul class="od-timeline">
                <?php foreach ($shippingInfo['events'] as $ev): ?>
                    <li class="<?php echo !empty($ev['done']) ? 'done' : ''; ?>">
                        <div><strong><?php echo e($ev['title']); ?></strong> <small class="text-muted">(<?php echo e($ev['time']); ?>)</small></div>
                        <div class="small text-secondary"><?php echo e($ev['desc']); ?></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <!-- THÔNG TIN NHẬN HÀNG -->
    <div class="od-card">
        <h2>Thông tin nhận hàng</h2>
        <p class="mb-1"><strong>Người nhận:</strong> <?php echo e($order['recipient_name']); ?></p>
        <p class="mb-1"><strong>Số điện thoại:</strong> <?php echo e($order['phone']); ?></p>
        <p class="mb-1"><strong>Địa chỉ:</strong> <?php echo e($order['address']); ?></p>
        <?php if (!empty($order['note'])): ?>
            <p class="mb-0"><strong>Ghi chú:</strong> <?php echo e($order['note']); ?></p>
        <?php endif; ?>
    </div>

    <!-- SẢN PHẨM ĐÃ ĐẶT -->
    <div class="od-card">
        <h2>Sản phẩm đã đặt</h2>

        <?php if (empty($items)): ?>
            <p>Đơn hàng chưa có thông tin sản phẩm.</p>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
                <div class="od-product-row">
                    <div>
                        <strong><?php echo e($item['product_name']); ?></strong>
                        <?php if (!empty($item['variant_name'])): ?>
                            <div class="small text-muted">Phân loại: <?php echo e($item['variant_name']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($item['sku'])): ?>
                            <div class="small text-muted">SKU: <?php echo e($item['sku']); ?></div>
                        <?php endif; ?>
                        <div class="small">Số lượng: <?php echo (int) $item['quantity']; ?></div>
                    </div>
                    <strong><?php echo formatMoney($item['subtotal']); ?></strong>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="od-total-row">
            <span>Tổng tiền</span>
            <strong><?php echo formatMoney($order['total_amount']); ?></strong>
        </div>
    </div>

    <!-- CÁC NÚT THAO TÁC -->
    <div class="od-actions">
        <?php if ($order['status'] === 'pending'): ?>
            <form method="POST" action="order_detail.php?id=<?php echo (int) $order['id']; ?>" onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng #<?php echo (int) $order['id']; ?> không?');" class="m-0">
                <button type="submit" name="cancel_order" value="1" class="btn btn-danger">Hủy đơn hàng</button>
            </form>
        <?php endif; ?>

        <?php if (!empty($items)): ?>
            <form method="POST" action="order_detail.php?id=<?php echo (int) $order['id']; ?>" class="m-0">
                <button type="submit" name="reorder" value="1" class="btn btn-outline-primary">🛒 Mua lại đơn này</button>
            </form>
        <?php endif; ?>

        <a href="my_orders.php" class="primary-button">
            ← Quay lại đơn hàng của tôi
        </a>
    </div>

</section>

<script>
function copyTrackingCode() {
    const el = document.getElementById('trackingCodeText');
    if (!el) return;
    const text = el.textContent.trim();
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => {
            alert('Đã sao chép mã vận đơn: ' + text);
        }).catch(() => {});
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>