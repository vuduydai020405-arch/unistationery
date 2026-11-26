<?php
/**
 * UC07 - Theo dõi, hủy đơn hàng | UC08 - Yêu cầu đổi trả, hoàn tiền | UC09 - Liên kết đánh giá sản phẩm
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];
$message = '';
$error = '';

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function orderStatus($status) {
    $statuses = [
        'pending'   => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'shipping'  => 'Đang giao hàng',
        'completed' => 'Đã hoàn thành',
        'cancelled' => 'Đã hủy',
        'refunded'  => 'Trả hàng/Hoàn tiền'
    ];
    return $statuses[$status] ?? 'Không xác định';
}

function orderStatusBadgeClass($status) {
    $classes = [
        'pending'   => 'bg-warning text-dark',
        'confirmed' => 'bg-primary',
        'shipping'  => 'bg-info text-dark',
        'completed' => 'bg-success',
        'cancelled' => 'bg-danger',
        'refunded'  => 'bg-secondary'
    ];
    return $classes[$status] ?? 'bg-secondary';
}

function returnRequestStatusLabel(string $st): string {
    $map = [
        'pending'  => 'Chờ cửa hàng duyệt',
        'approved' => 'Đã duyệt đổi trả',
        'rejected' => 'Từ chối yêu cầu',
        'refunded' => 'Đã hoàn tiền',
    ];
    return $map[$st] ?? $st;
}

function recordOrderStatusLog(PDO $pdo, int $orderId, ?string $oldStatus, string $newStatus, ?int $changedBy, string $note): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO order_status_logs (order_id, old_status, new_status, changed_by, note)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$orderId, $oldStatus, $newStatus, $changedBy, $note]);
    } catch (Throwable $ignore) {}
}

function getOrderShippingSummary(array $order): array {
    $status = (string) ($order['status'] ?? 'pending');
    $createdAtStr = (string) ($order['created_at'] ?? 'now');

    try {
        $createdAt = new DateTimeImmutable($createdAtStr);
    } catch (Throwable $ex) {
        $createdAt = new DateTimeImmutable('now');
    }

    $estimatedDate = $createdAt->modify('+3 days');
    $now = new DateTimeImmutable('now');
    $secondsDiff = $estimatedDate->getTimestamp() - $now->getTimestamp();
    $daysLeft = (int) ceil($secondsDiff / 86400);

    $dbTracking = trim((string) ($order['tracking_code'] ?? ''));
    $trackingCode = $dbTracking !== ''
        ? $dbTracking
        : ('UNI' . $createdAt->format('ymd') . str_pad((string) ($order['id'] ?? 0), 5, '0', STR_PAD_LEFT));

    $carrierName = trim((string) ($order['shipping_carrier'] ?? ''));
    if ($carrierName === '') {
        $carrierName = 'UniExpress';
    }

    if ($status === 'cancelled') {
        $headline = 'Đơn hàng đã bị hủy';
        $location = 'Dừng vận chuyển — Hàng đã được hoàn kho UniStationery';
        $etaShort = 'Đã hủy';
        $etaDetail = 'Đơn hàng không còn trong quá trình giao.';
    } elseif ($status === 'refunded') {
        $headline = 'Trả hàng / Hoàn tiền';
        $location = 'Đang xử lý hoàn trả sản phẩm / hoàn tiền cho khách hàng';
        $etaShort = 'Trả hàng/Hoàn tiền';
        $etaDetail = 'Yêu cầu trả hàng / hoàn tiền đang được theo dõi.';
    } elseif ($status === 'completed') {
        $headline = 'Giao hàng thành công';
        $location = 'Đã giao tới địa chỉ: ' . (string) ($order['address'] ?? 'Người nhận');
        $etaShort = 'Đã đến nơi';
        $etaDetail = 'Đơn hàng đã giao thành công.';
    } elseif ($status === 'shipping') {
        $headline = 'Đang trên đường giao đến bạn';
        $location = $carrierName . ' — Đang trung chuyển tới ' . (string) ($order['address'] ?? 'địa chỉ nhận');
        if ($daysLeft <= 0) {
            $etaShort = 'Dự kiến giao hôm nay';
            $etaDetail = 'Đơn vị vận chuyển (' . $carrierName . ') đang giao trong ngày.';
        } elseif ($daysLeft === 1) {
            $etaShort = 'Còn khoảng 1 ngày nữa';
            $etaDetail = 'Dự kiến giao vào ' . $estimatedDate->format('d/m/Y');
        } else {
            $etaShort = 'Còn khoảng ' . $daysLeft . ' ngày nữa';
            $etaDetail = 'Dự kiến giao vào ' . $estimatedDate->format('d/m/Y');
        }
    } elseif ($status === 'confirmed') {
        $headline = 'Đã xác nhận & đang đóng gói';
        $location = 'Kho UniStationery — Đang lấy hàng, kiểm tra và đóng gói (' . $carrierName . ')';
        $d = max(1, $daysLeft);
        $etaShort = 'Dự kiến giao trong ~' . $d . ' ngày';
        $etaDetail = 'Ngày giao dự kiến: ' . $estimatedDate->format('d/m/Y');
    } else {
        $headline = 'Chờ cửa hàng xác nhận đơn';
        $location = 'Hệ thống UniStationery — Tiếp nhận đơn hàng mới';
        $d = max(1, $daysLeft);
        $etaShort = 'Dự kiến giao trong ~' . $d . ' ngày';
        $etaDetail = 'Dự kiến giao ngày ' . $estimatedDate->format('d/m/Y') . ' (tính sau khi xác nhận).';
    }

    $timeline = [
        [
            'time'  => $createdAt->format('d/m/Y H:i'),
            'title' => 'Đặt hàng thành công',
            'desc'  => 'Đơn hàng đã được tạo trên UniStationery.',
            'done'  => true,
        ],
        [
            'time'  => in_array($status, ['confirmed', 'shipping', 'completed', 'refunded'], true) ? 'Đã xác nhận' : 'Dự kiến',
            'title' => 'Xác nhận & đóng gói tại kho',
            'desc'  => 'Kiểm tra số lượng, phân loại và đóng gói gửi đi.',
            'done'  => in_array($status, ['confirmed', 'shipping', 'completed', 'refunded'], true),
        ],
        [
            'time'  => in_array($status, ['shipping', 'completed', 'refunded'], true) ? 'Đang giao' : 'Dự kiến',
            'title' => 'Đang vận chuyển tới địa chỉ nhận',
            'desc'  => 'Giao tới: ' . (string) ($order['address'] ?? ''),
            'done'  => in_array($status, ['shipping', 'completed', 'refunded'], true),
        ],
        [
            'time'  => in_array($status, ['completed', 'refunded'], true) ? 'Hoàn tất' : $estimatedDate->format('d/m/Y'),
            'title' => 'Giao hàng thành công',
            'desc'  => in_array($status, ['completed', 'refunded'], true) ? 'Đã giao tới tay khách hàng.' : 'Dự kiến giao ngày ' . $estimatedDate->format('d/m/Y') . '.',
            'done'  => in_array($status, ['completed', 'refunded'], true),
        ],
    ];

    return [
        'tracking_code'  => $trackingCode,
        'carrier_name'   => $carrierName,
        'estimated_date' => $estimatedDate->format('d/m/Y'),
        'eta_short'      => $etaShort,
        'eta_detail'     => $etaDetail,
        'headline'       => $headline,
        'location'       => $location,
        'timeline'       => $timeline,
    ];
}

// Xử lý mua lại đơn hàng vào giỏ hàng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reorder_order_id'])) {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $reorderId = (int) $_POST['reorder_order_id'];
        try {
            $checkOwn = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
            $checkOwn->execute([$reorderId, $userId]);
            if (!$checkOwn->fetch()) {
                $error = 'Không tìm thấy đơn hàng để mua lại.';
            } else {
                $itemsStmt = $pdo->prepare("
                    SELECT oi.product_variant_id, oi.quantity, pv.stock
                    FROM order_items oi
                    LEFT JOIN product_variants pv ON pv.id = oi.product_variant_id
                    WHERE oi.order_id = ?
                ");
                $itemsStmt->execute([$reorderId]);
                $rows = $itemsStmt->fetchAll();

                if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
                    $_SESSION['cart'] = [];
                }

                $added = 0;
                foreach ($rows as $r) {
                    $vid = (int) ($r['product_variant_id'] ?? 0);
                    $qty = max(1, (int) ($r['quantity'] ?? 1));
                    $stock = isset($r['stock']) ? (int) $r['stock'] : null;

                    if ($vid > 0 && ($stock === null || $stock > 0)) {
                        $allowedQty = ($stock !== null) ? min($qty, $stock) : $qty;
                        if (isset($_SESSION['cart'][$vid]) && is_array($_SESSION['cart'][$vid])) {
                            $cur = (int) ($_SESSION['cart'][$vid]['quantity'] ?? 0);
                            $_SESSION['cart'][$vid]['quantity'] = ($stock !== null) ? min($stock, $cur + $allowedQty) : ($cur + $allowedQty);
                        } else {
                            $cur = (int) ($_SESSION['cart'][$vid] ?? 0);
                            $_SESSION['cart'][$vid] = ($stock !== null) ? min($stock, $cur + $allowedQty) : ($cur + $allowedQty);
                        }
                        $added++;
                    }
                }

                if ($added > 0) {
                    header('Location: cart.php?reordered=1');
                    exit;
                }
                $error = 'Sản phẩm trong đơn này hiện đã hết hàng.';
            }
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $error = 'Không thể mua lại đơn hàng lúc này.';
        }
    }
}

// Xử lý gửi yêu cầu đổi trả / hoàn tiền (UC08)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_return') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $retOrderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
    $reason = trim((string) ($_POST['reason'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif (!$retOrderId || $retOrderId <= 0) {
        $error = 'Mã đơn hàng không hợp lệ.';
    } elseif ($reason === '') {
        $error = 'Vui lòng chọn lý do đổi trả / hoàn tiền.';
    } else {
        try {
            $ordCheck = $pdo->prepare("SELECT id, status, total_amount FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
            $ordCheck->execute([$retOrderId, $userId]);
            $ordRow = $ordCheck->fetch();

            if (!$ordRow) {
                $error = 'Không tìm thấy đơn hàng của bạn.';
            } elseif ($ordRow['status'] !== 'completed') {
                $error = 'Chỉ có thể gửi yêu cầu đổi trả / hoàn tiền khi đơn hàng đã hoàn thành.';
            } else {
                $dupRet = $pdo->prepare("
                    SELECT id FROM return_requests
                    WHERE order_id = ? AND user_id = ? AND status IN ('pending', 'approved', 'refunded')
                    LIMIT 1
                ");
                $dupRet->execute([$retOrderId, $userId]);
                if ($dupRet->fetch()) {
                    $error = 'Đơn hàng này đã có yêu cầu đổi trả / hoàn tiền đang xử lý hoặc đã được duyệt.';
                } else {
                    $insRet = $pdo->prepare("
                        INSERT INTO return_requests (order_id, user_id, reason, description, refund_amount, status)
                        VALUES (?, ?, ?, ?, ?, 'pending')
                    ");
                    $insRet->execute([
                        $retOrderId,
                        $userId,
                        $reason,
                        $desc !== '' ? $desc : null,
                        (float) ($ordRow['total_amount'] ?? 0)
                    ]);
                    header("Location: my_orders.php?id=" . $retOrderId . "&return_sent=1");
                    exit;
                }
            }
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $error = 'Không thể gửi yêu cầu đổi trả lúc này. Vui lòng kiểm tra bảng return_requests.';
        }
    }
}

// Xử lý hủy đơn hàng nếu khách bấm nút hủy
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order_id'])) {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $cancelOrderId = (int) $_POST['cancel_order_id'];

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmt->execute([$cancelOrderId, $userId]);
            $orderToCancel = $stmt->fetch();

            if (!$orderToCancel) {
                $pdo->rollBack();
                $error = 'Không tìm thấy đơn hàng hoặc bạn không có quyền hủy đơn này.';
            } elseif ($orderToCancel['status'] !== 'pending') {
                $pdo->rollBack();
                $error = 'Chỉ có thể hủy đơn hàng khi đang ở trạng thái Chờ xác nhận.';
            } else {
                $itemsStmt = $pdo->prepare("SELECT product_variant_id, quantity FROM order_items WHERE order_id = ?");
                $itemsStmt->execute([$cancelOrderId]);
                $orderItemsList = $itemsStmt->fetchAll();

                $updateStock = $pdo->prepare("UPDATE product_variants SET stock = stock + ? WHERE id = ?");
                foreach ($orderItemsList as $it) {
                    if (!empty($it['product_variant_id'])) {
                        $updateStock->execute([(int) $it['quantity'], (int) $it['product_variant_id']]);
                    }
                }

                $cancelStmt = $pdo->prepare("
                    UPDATE orders
                    SET status = 'cancelled',
                        note = CONCAT(IFNULL(note, ''), ' [Khách hàng tự hủy đơn]')
                    WHERE id = ?
                ");
                $cancelStmt->execute([$cancelOrderId]);

                recordOrderStatusLog(
                    $pdo,
                    $cancelOrderId,
                    'pending',
                    'cancelled',
                    $userId,
                    'Khách hàng hủy đơn và hoàn tồn kho'
                );

                $pdo->commit();

                $redirectUrl = isset($_POST['from_list'])
                    ? "my_orders.php?success=cancelled"
                    : "my_orders.php?id=" . $cancelOrderId . "&success=cancelled";
                header("Location: " . $redirectUrl);
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $error = 'Có lỗi xảy ra khi hủy đơn hàng. Vui lòng thử lại.';
        }
    }
}

if (($_GET['success'] ?? '') === 'cancelled') {
    $message = 'Đã hủy đơn hàng thành công và hoàn trả lại số lượng tồn kho.';
} elseif (($_GET['return_sent'] ?? '') === '1') {
    $message = 'Đã gửi yêu cầu đổi trả / hoàn tiền. Cửa hàng sẽ xem xét và phản hồi sớm nhất.';
}

$stmt = $pdo->prepare("
    SELECT *
    FROM orders
    WHERE user_id = ?
    ORDER BY created_at DESC
");
$stmt->execute([$userId]);
$allUserOrders = $stmt->fetchAll();

$userCounts = [
    'all'       => count($allUserOrders),
    'pending'   => 0,
    'confirmed' => 0,
    'shipping'  => 0,
    'completed' => 0,
    'cancelled' => 0,
    'refunded'  => 0,
];
foreach ($allUserOrders as $uo) {
    $st = $uo['status'] ?? '';
    if (isset($userCounts[$st])) {
        $userCounts[$st]++;
    }
}

$activeTab = $_GET['tab'] ?? 'all';
$orders = array_filter($allUserOrders, function ($o) use ($activeTab) {
    if ($activeTab === 'all') {
        return true;
    }
    return ($o['status'] ?? '') === $activeTab;
});

$selectedOrder = null;
$orderItems = [];
$orderLogs = [];
$returnRequest = null;

if (isset($_GET['id'])) {
    $orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if ($orderId) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM orders
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$orderId, $userId]);
        $selectedOrder = $stmt->fetch();

        if ($selectedOrder) {
            $stmt = $pdo->prepare("
                SELECT oi.*, pv.product_id
                FROM order_items oi
                LEFT JOIN product_variants pv ON pv.id = oi.product_variant_id
                WHERE oi.order_id = ?
                ORDER BY oi.id ASC
            ");
            $stmt->execute([$orderId]);
            $orderItems = $stmt->fetchAll();

            try {
                $logStmt = $pdo->prepare("
                    SELECT l.*, u.full_name AS actor_name
                    FROM order_status_logs l
                    LEFT JOIN users u ON u.id = l.changed_by
                    WHERE l.order_id = ?
                    ORDER BY l.created_at ASC, l.id ASC
                ");
                $logStmt->execute([$orderId]);
                $orderLogs = $logStmt->fetchAll();
            } catch (Throwable $ignore) {}

            try {
                $retStmt = $pdo->prepare("
                    SELECT * FROM return_requests
                    WHERE order_id = ? AND user_id = ?
                    ORDER BY id DESC LIMIT 1
                ");
                $retStmt->execute([$orderId, $userId]);
                $returnRequest = $retStmt->fetch() ?: null;
            } catch (Throwable $ignore) {}
        }
    }
}

require_once 'includes/header.php';
?>

<style>
.orders-section {
    max-width: 960px !important;
}
.orders-section .orders-list,
.orders-section .order-card,
.orders-section .order-detail-card {
    width: 100% !important;
    max-width: 100% !important;
    box-sizing: border-box;
}
.orders-section .order-card .d-flex,
.orders-section .order-detail-card .d-flex {
    display: flex !important;
    flex-direction: row !important;
    flex-wrap: wrap !important;
    align-items: center !important;
    gap: 10px !important;
}
.orders-section .order-card .d-flex > *,
.orders-section .order-detail-card .d-flex > *,
.orders-section .order-card .d-flex form,
.orders-section .order-detail-card .d-flex form,
.orders-section .order-card .d-flex button,
.orders-section .order-detail-card .d-flex button,
.orders-section .order-card .d-flex a,
.orders-section .order-detail-card .d-flex a {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: auto !important;
    margin: 0 !important;
}
.mo-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 16px 0 20px;
}
.mo-tab {
    display: inline-flex;
    align-items: center;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid #d6d3cd;
    background: #fff;
    color: #39332D;
    font-size: 13.5px;
    font-weight: 600;
    text-decoration: none;
}
.mo-tab:hover {
    border-color: #6B4F3A;
    color: #6B4F3A;
}
.mo-tab.active {
    background: #6B4F3A;
    border-color: #6B4F3A;
    color: #fff;
}
.mo-steps {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 8px;
    margin: 14px 0;
}
.mo-step {
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    border-radius: 8px;
    padding: 10px 6px;
    text-align: center;
}
.mo-step.done {
    border-color: #16a34a;
    background: #f0fdf4;
}
.mo-step .dot {
    width: 26px;
    height: 26px;
    line-height: 26px;
    border-radius: 50%;
    margin: 0 auto 5px;
    font-size: 12px;
    font-weight: 700;
    background: #e2e8f0;
    color: #334155;
}
.mo-step.done .dot {
    background: #16a34a;
    color: #fff;
}
.mo-step .lbl {
    font-size: 12.5px;
    font-weight: 700;
    color: #1e293b;
}
.mo-ship-box {
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 10px;
    padding: 12px 14px;
    color: #78350f;
    font-size: 14px;
}
.mo-timeline {
    list-style: none;
    margin: 12px 0 0;
    padding: 0 0 0 16px;
    border-left: 2px solid #e2e8f0;
}
.mo-timeline li {
    position: relative;
    padding-bottom: 10px;
}
.mo-timeline li:last-child {
    padding-bottom: 0;
}
.mo-timeline li::before {
    content: '';
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #cbd5e1;
    position: absolute;
    left: -21px;
    top: 5px;
}
.mo-timeline li.done::before {
    background: #16a34a;
}
@media (max-width: 640px) {
    .mo-steps { grid-template-columns: repeat(2, 1fr); }
}
</style>

<section class="container orders-section my-4">

    <h1 class="mb-3" style="font-weight: 700; color: #2c3e50;">📦 Đơn hàng của tôi</h1>

    <?php if (isset($_GET['paid']) && $_GET['paid'] === 'success'): ?>
        <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
            <strong>Thanh toán thành công!</strong> Giao dịch qua cổng trực tuyến đã được xác nhận tự động.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php elseif (isset($_GET['paid']) && $_GET['paid'] === 'cancelled'): ?>
        <div class="alert alert-warning alert-dismissible fade show mt-3" role="alert">
            <strong>Đã hủy giao dịch!</strong> Bạn đã hủy quá trình thanh toán trực tuyến. Đơn hàng đang ở trạng thái chờ.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success mt-3">✅ <?php echo e($message); ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger mt-3">⚠️ <?php echo e($error); ?></div>
    <?php endif; ?>

    <?php if ($selectedOrder): ?>
        <?php
        $shipInfo = getOrderShippingSummary($selectedOrder);
        $steps = [
            'pending'   => 'Chờ xác nhận',
            'confirmed' => 'Đã xác nhận',
            'shipping'  => 'Đang giao hàng',
            'completed' => 'Đã hoàn thành'
        ];
        $stepKeys = array_keys($steps);
        $curIdx = array_search((string) $selectedOrder['status'], $stepKeys, true);
        if ($selectedOrder['status'] === 'refunded') {
            $curIdx = 3;
        }
        $isCancelled = ($selectedOrder['status'] === 'cancelled');
        ?>

        <div class="order-detail-card mt-3 bg-white p-4 shadow-sm rounded-3 border">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <h2 class="m-0" style="font-size: 1.4rem; font-weight: 700;">
                    <?php echo e($shipInfo['headline']); ?> (#<?php echo e($selectedOrder['id']); ?>)
                </h2>
                <span class="badge <?php echo orderStatusBadgeClass($selectedOrder['status']); ?>" style="font-size: 0.9rem; padding: 6px 12px;">
                    <?php echo e(orderStatus($selectedOrder['status'])); ?>
                </span>
            </div>

            <div class="row g-2 mb-3 small">
                <div class="col-md-4">
                    <div class="p-2 bg-light rounded border">
                        <span class="text-muted d-block">Đơn vị & Mã vận đơn</span>
                        <strong><?php echo e($shipInfo['carrier_name']); ?> · <span id="moTrackCode"><?php echo e($shipInfo['tracking_code']); ?></span></strong>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ms-1" onclick="copyMoTrack()">Sao chép</button>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-2 bg-light rounded border">
                        <span class="text-muted d-block">Thời gian dự kiến</span>
                        <strong><?php echo e($shipInfo['eta_short']); ?></strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-2 bg-light rounded border">
                        <span class="text-muted d-block">Ngày giao dự kiến</span>
                        <strong><?php echo e($shipInfo['estimated_date']); ?></strong>
                    </div>
                </div>
            </div>

            <p class="mb-1"><strong>Ngày đặt:</strong> <?php echo e($selectedOrder['created_at']); ?></p>
            <p class="mb-3">
                <strong>Phương thức thanh toán:</strong>
                <?php
                    $pm = $selectedOrder['payment_method'] ?? 'COD';
                    if ($pm === 'BANK_TRANSFER') echo 'Ví điện tử MoMo (QR / Sandbox)';
                    elseif ($pm === 'VNPAY') echo 'Cổng thanh toán trực tuyến (VNPAY-QR)';
                    else echo 'Thanh toán khi nhận hàng (COD)';
                ?>
            </p>

            <?php if (!$isCancelled): ?>
                <div class="mo-steps">
                    <?php foreach ($steps as $stKey => $stLabel): ?>
                        <?php $done = ($curIdx !== false && array_search($stKey, $stepKeys, true) <= $curIdx); ?>
                        <div class="mo-step <?php echo $done ? 'done' : ''; ?>">
                            <div class="dot"><?php echo $done ? '✓' : (array_search($stKey, $stepKeys, true) + 1); ?></div>
                            <div class="lbl"><?php echo e($stLabel); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="mo-ship-box mb-3">
                <div><strong>📍 Vị trí hiện tại:</strong> <?php echo e($shipInfo['location']); ?></div>
                <div class="small mt-1"><strong>⏱️ Dự kiến:</strong> <?php echo e($shipInfo['eta_detail']); ?></div>
            </div>

            <?php if (!$isCancelled): ?>
                <ul class="mo-timeline mb-3">
                    <?php foreach ($shipInfo['timeline'] as $tl): ?>
                        <li class="<?php echo !empty($tl['done']) ? 'done' : ''; ?>">
                            <div class="small"><strong><?php echo e($tl['title']); ?></strong> <span class="text-muted">(<?php echo e($tl['time']); ?>)</span></div>
                            <div class="small text-secondary"><?php echo e($tl['desc']); ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (!empty($orderLogs)): ?>
                <div class="p-3 bg-light rounded border mb-3">
                    <h4 style="font-size: 1rem; font-weight: 700;" class="mb-2">Nhật ký trạng thái đơn hàng</h4>
                    <ul class="list-unstyled mb-0 small">
                        <?php foreach ($orderLogs as $lg): ?>
                            <li class="mb-1">
                                <strong><?php echo e($lg['created_at']); ?></strong> —
                                <span class="badge <?php echo orderStatusBadgeClass((string) $lg['new_status']); ?>">
                                    <?php echo e(orderStatus((string) $lg['new_status'])); ?>
                                </span>
                                <?php if (!empty($lg['note'])): ?>
                                    <span class="text-secondary">· <?php echo e($lg['note']); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <hr>

            <h3 style="font-size: 1.15rem; font-weight: 700;">Thông tin nhận hàng</h3>
            <p class="mb-1"><strong>Người nhận:</strong> <?php echo e($selectedOrder['recipient_name']); ?></p>
            <p class="mb-1"><strong>Số điện thoại:</strong> <?php echo e($selectedOrder['phone']); ?></p>
            <p class="mb-1"><strong>Địa chỉ:</strong> <?php echo e($selectedOrder['address']); ?></p>
            <?php if (!empty($selectedOrder['note'])): ?>
                <p class="mb-1"><strong>Ghi chú:</strong> <?php echo e($selectedOrder['note']); ?></p>
            <?php endif; ?>

            <hr>

            <h3 style="font-size: 1.15rem; font-weight: 700;">Sản phẩm đã đặt</h3>

            <?php if (empty($orderItems)): ?>
                <p>Không có sản phẩm trong đơn hàng.</p>
            <?php else: ?>
                <?php foreach ($orderItems as $item): ?>
                    <div class="order-item-row d-flex justify-content-between align-items-center border-bottom py-2">
                        <div>
                            <strong><?php echo e($item['product_name']); ?></strong>
                            <?php if (!empty($item['variant_name'])): ?>
                                <small class="text-muted d-block">Phân loại: <?php echo e($item['variant_name']); ?></small>
                            <?php endif; ?>
                            <small class="text-muted">Số lượng: <?php echo (int) $item['quantity']; ?></small>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <?php if ($selectedOrder['status'] === 'completed' && !empty($item['product_id'])): ?>
                                <a href="product.php?id=<?php echo (int) $item['product_id']; ?>#reviews" class="btn btn-sm btn-outline-warning text-dark">⭐ Đánh giá</a>
                            <?php endif; ?>
                            <strong><?php echo number_format((float) $item['subtotal'], 0, ',', '.'); ?>₫</strong>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <div class="order-detail-total text-end mt-3" style="font-size: 1.15rem;">
                Tổng tiền thanh toán:
                <strong class="text-danger">
                    <?php echo number_format((float) $selectedOrder['total_amount'], 0, ',', '.'); ?>₫
                </strong>
            </div>

            <!-- Trạng thái hoặc form Yêu cầu đổi trả / hoàn tiền (UC08) -->
            <?php if ($returnRequest): ?>
                <div class="alert alert-info mt-3">
                    <strong>Yêu cầu đổi trả / hoàn tiền #<?php echo (int) $returnRequest['id']; ?>:</strong>
                    <span class="badge bg-secondary ms-1"><?php echo e(returnRequestStatusLabel((string) $returnRequest['status'])); ?></span>
                    <div class="small mt-1"><strong>Lý do:</strong> <?php echo e($returnRequest['reason']); ?></div>
                    <?php if (!empty($returnRequest['description'])): ?>
                        <div class="small"><strong>Chi tiết:</strong> <?php echo e($returnRequest['description']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($returnRequest['admin_note'])): ?>
                        <div class="small mt-1"><strong>Phản hồi từ cửa hàng:</strong> <?php echo e($returnRequest['admin_note']); ?></div>
                    <?php endif; ?>
                </div>
            <?php elseif ($selectedOrder['status'] === 'completed'): ?>
                <div class="p-3 bg-light rounded border mt-4">
                    <h4 style="font-size: 1.05rem; font-weight: 700;">🔄 Yêu cầu đổi trả / hoàn tiền (UC08)</h4>
                    <p class="small text-muted mb-2">Áp dụng cho đơn hàng đã hoàn thành nếu sản phẩm lỗi, hư hỏng khi vận chuyển hoặc giao sai phân loại.</p>
                    <form method="POST" action="my_orders.php?id=<?php echo (int) $selectedOrder['id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="action" value="request_return">
                        <input type="hidden" name="order_id" value="<?php echo (int) $selectedOrder['id']; ?>">

                        <div class="mb-2">
                            <label class="form-label small fw-bold">Lý do đổi trả / hoàn tiền</label>
                            <select name="reason" class="form-control form-control-sm" required style="max-width: 380px;">
                                <option value="">-- Chọn lý do --</option>
                                <option value="Sản phẩm bị lỗi hoặc hư hỏng khi nhận">Sản phẩm bị lỗi hoặc hư hỏng khi nhận</option>
                                <option value="Giao sai sản phẩm hoặc sai phân loại">Giao sai sản phẩm hoặc sai phân loại</option>
                                <option value="Thiếu số lượng so với đơn đặt">Thiếu số lượng so với đơn đặt</option>
                                <option value="Lý do khác">Lý do khác</option>
                            </select>
                        </div>

                        <div class="mb-2">
                            <label class="form-label small fw-bold">Mô tả chi tiết (tùy chọn)</label>
                            <textarea name="description" class="form-control form-control-sm" rows="2" maxlength="500" placeholder="Mô tả tình trạng sản phẩm..."></textarea>
                        </div>

                        <button type="submit" class="btn btn-sm btn-warning text-dark fw-bold">Gửi yêu cầu đổi trả / hoàn tiền</button>
                    </form>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 mt-4">
                <?php if ($selectedOrder['status'] === 'pending'): ?>
                    <form method="POST" action="my_orders.php?id=<?php echo (int) $selectedOrder['id']; ?>" onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng #<?php echo (int) $selectedOrder['id']; ?> không?');">
                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="cancel_order_id" value="<?php echo (int) $selectedOrder['id']; ?>">
                        <button type="submit" class="btn btn-danger">Hủy đơn hàng</button>
                    </form>
                <?php endif; ?>

                <?php if (!empty($orderItems)): ?>
                    <form method="POST" action="my_orders.php?id=<?php echo (int) $selectedOrder['id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="reorder_order_id" value="<?php echo (int) $selectedOrder['id']; ?>">
                        <button type="submit" class="btn btn-outline-primary">🛒 Mua lại đơn này</button>
                    </form>
                <?php endif; ?>

                <a href="my_orders.php" class="btn btn-outline-secondary">
                    ← Quay lại danh sách đơn hàng
                </a>
            </div>

        </div>

    <?php else: ?>

        <div class="mo-tabs">
            <?php
            $moTabLabels = [
                'all'       => 'Tất cả (' . $userCounts['all'] . ')',
                'pending'   => 'Chờ xác nhận (' . $userCounts['pending'] . ')',
                'confirmed' => 'Đã xác nhận (' . $userCounts['confirmed'] . ')',
                'shipping'  => 'Đang giao (' . $userCounts['shipping'] . ')',
                'completed' => 'Hoàn thành (' . $userCounts['completed'] . ')',
                'cancelled' => 'Đã hủy (' . $userCounts['cancelled'] . ')',
                'refunded'  => 'Trả hàng/Hoàn tiền (' . $userCounts['refunded'] . ')',
            ];
            foreach ($moTabLabels as $tKey => $tText):
                $act = ($activeTab === $tKey) ? 'active' : '';
            ?>
                <a href="my_orders.php?tab=<?php echo e(urlencode($tKey)); ?>" class="mo-tab <?php echo $act; ?>">
                    <?php echo e($tText); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (empty($orders)): ?>

            <div class="order-empty mt-3 text-center py-5 bg-white shadow-sm rounded-3 border">
                <h3>Chưa có đơn hàng nào ở mục này.</h3>
                <p class="text-muted">Hãy chọn cho mình những món văn phòng phẩm ưng ý nhé!</p>
                <a href="index.php" class="btn btn-primary mt-2">
                    Mua sắm ngay
                </a>
            </div>

        <?php else: ?>

            <div class="orders-list mt-3">

                <?php foreach ($orders as $order): ?>
                    <?php $rowShip = getOrderShippingSummary($order); ?>

                    <article class="order-card card mb-3 p-3 shadow-sm border">

                        <div class="order-card-header d-flex justify-content-between align-items-center mb-2">
                            <strong style="font-size: 1.05rem;">
                                Đơn hàng #<?php echo e($order['id']); ?>
                            </strong>

                            <span class="badge <?php echo orderStatusBadgeClass($order['status']); ?>">
                                <?php echo e(orderStatus($order['status'])); ?>
                            </span>
                        </div>

                        <p class="mb-1 text-muted small">
                            Ngày đặt: <?php echo e($order['created_at']); ?> · <?php echo e($rowShip['carrier_name']); ?>: <strong><?php echo e($rowShip['tracking_code']); ?></strong>
                        </p>

                        <p class="mb-1 small">
                            🚚 <strong><?php echo e($rowShip['eta_short']); ?></strong> · <?php echo e($rowShip['eta_detail']); ?>
                        </p>

                        <p class="mb-1">
                            Người nhận: <?php echo e($order['recipient_name']); ?>
                        </p>

                        <p class="mb-3">
                            Tổng tiền:
                            <strong class="text-danger">
                                <?php echo number_format((float) $order['total_amount'], 0, ',', '.'); ?>₫
                            </strong>
                        </p>

                        <div class="d-flex flex-wrap gap-2">
                            <a href="my_orders.php?id=<?php echo (int) $order['id']; ?>" class="btn btn-sm btn-primary">
                                Xem chi tiết & hành trình
                            </a>

                            <?php if ($order['status'] === 'pending'): ?>
                                <form method="POST" action="my_orders.php" onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng #<?php echo (int) $order['id']; ?> không?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="cancel_order_id" value="<?php echo (int) $order['id']; ?>">
                                    <input type="hidden" name="from_list" value="1">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Hủy đơn</button>
                                </form>
                            <?php endif; ?>
                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</section>

<script>
function copyMoTrack() {
    const el = document.getElementById('moTrackCode');
    if (!el) return;
    const code = el.textContent.trim();
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(code).then(() => {
            alert('Đã sao chép mã vận đơn: ' + code);
        }).catch(() => {});
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>