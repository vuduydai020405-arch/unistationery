<?php
/**
 * UC11 - Xử lý đơn hàng, cập nhật vận đơn & UC08 - Duyệt yêu cầu đổi trả / hoàn tiền
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once 'includes/database.php';

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_role']) ||
    !in_array($_SESSION['user_role'], ['admin', 'staff'], true)
) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập trang quản trị.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function statusText($status) {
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

function statusBadgeClass($status) {
    switch ($status) {
        case 'pending':   return 'bg-warning text-dark';
        case 'confirmed': return 'bg-info text-dark';
        case 'shipping':  return 'bg-primary text-white';
        case 'completed': return 'bg-success text-white';
        case 'cancelled': return 'bg-danger text-white';
        case 'refunded':  return 'bg-secondary text-white';
        default:          return 'bg-light text-dark';
    }
}

function returnStatusLabel(string $st): string {
    $map = [
        'pending'  => 'Chờ duyệt',
        'approved' => 'Đã duyệt đổi trả',
        'rejected' => 'Từ chối',
        'refunded' => 'Đã hoàn tiền',
    ];
    return $map[$st] ?? $st;
}

function writeAdminOrderLog(PDO $pdo, int $orderId, ?string $oldStatus, string $newStatus, ?int $changedBy, string $note): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO order_status_logs (order_id, old_status, new_status, changed_by, note)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$orderId, $oldStatus, $newStatus, $changedBy, $note]);
    } catch (Throwable $ignore) {}
}

$staffUserId = (int) $_SESSION['user_id'];
$error = '';
$success = '';

// Xử lý POST: cập nhật đơn hàng/vận đơn HOẶC xử lý yêu cầu đổi trả
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $formAction = (string) ($_POST['form_action'] ?? 'update_order');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($formAction === 'process_return') {
        $returnId = filter_input(INPUT_POST, 'return_id', FILTER_VALIDATE_INT);
        $decision = (string) ($_POST['decision'] ?? '');
        $adminNote = trim((string) ($_POST['admin_note'] ?? ''));

        if (!$returnId || !in_array($decision, ['approved', 'rejected', 'refunded'], true)) {
            $error = 'Thông tin xử lý yêu cầu đổi trả không hợp lệ.';
        } else {
            try {
                $pdo->beginTransaction();

                $retStmt = $pdo->prepare("SELECT * FROM return_requests WHERE id = ? FOR UPDATE");
                $retStmt->execute([$returnId]);
                $retRow = $retStmt->fetch();

                if (!$retRow) {
                    $pdo->rollBack();
                    $error = 'Không tìm thấy yêu cầu đổi trả.';
                } else {
                    $updRet = $pdo->prepare("
                        UPDATE return_requests
                        SET status = ?, admin_note = ?, processed_by = ?, processed_at = NOW()
                        WHERE id = ?
                    ");
                    $updRet->execute([
                        $decision,
                        $adminNote !== '' ? $adminNote : null,
                        $staffUserId,
                        $returnId
                    ]);

                    $linkedOrderId = (int) $retRow['order_id'];
                    if ($decision === 'refunded') {
                        $ordStmt = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? FOR UPDATE");
                        $ordStmt->execute([$linkedOrderId]);
                        $ordRow = $ordStmt->fetch();

                        if ($ordRow && $ordRow['status'] !== 'refunded') {
                            $prevSt = (string) $ordRow['status'];
                            $pdo->prepare("UPDATE orders SET status = 'refunded' WHERE id = ?")->execute([$linkedOrderId]);
                            writeAdminOrderLog(
                                $pdo,
                                $linkedOrderId,
                                $prevSt,
                                'refunded',
                                $staffUserId,
                                'Hoàn tất đổi trả / hoàn tiền (Yêu cầu #' . $returnId . ')' . ($adminNote !== '' ? ' - ' . $adminNote : '')
                            );
                        }
                    } else {
                        $ordStmt = $pdo->prepare("SELECT status FROM orders WHERE id = ? LIMIT 1");
                        $ordStmt->execute([$linkedOrderId]);
                        $curSt = (string) ($ordStmt->fetchColumn() ?: 'completed');
                        $labelLog = ($decision === 'approved') ? 'Duyệt yêu cầu đổi trả #' . $returnId : 'Từ chối yêu cầu đổi trả #' . $returnId;
                        writeAdminOrderLog(
                            $pdo,
                            $linkedOrderId,
                            $curSt,
                            $curSt,
                            $staffUserId,
                            $labelLog . ($adminNote !== '' ? ' - ' . $adminNote : '')
                        );
                    }

                    $pdo->commit();
                    $success = 'Đã cập nhật xử lý yêu cầu đổi trả #' . $returnId . '.';
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($ex->getMessage());
                $error = 'Không thể xử lý yêu cầu đổi trả lúc này.';
            }
        }
    } else {
        $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
        $newStatus = (string) ($_POST['status'] ?? '');
        $shippingCarrier = trim((string) ($_POST['shipping_carrier'] ?? ''));
        $trackingCode = trim((string) ($_POST['tracking_code'] ?? ''));
        $shippingStage = trim((string) ($_POST['shipping_stage'] ?? ''));

        $allowedStatuses = [
            'pending',
            'confirmed',
            'shipping',
            'completed',
            'cancelled',
            'refunded'
        ];

        if (!$orderId || !in_array($newStatus, $allowedStatuses, true)) {
            $error = 'Thông tin cập nhật không hợp lệ.';
        } else {
            try {
                $pdo->beginTransaction();

                $orderStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1 FOR UPDATE");
                $orderStmt->execute([$orderId]);
                $currentOrderRow = $orderStmt->fetch();

                if (!$currentOrderRow) {
                    $pdo->rollBack();
                    $error = 'Không tìm thấy đơn hàng.';
                } else {
                    $oldStatus = (string) $currentOrderRow['status'];

                    if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
                        $itemsStmt = $pdo->prepare("SELECT product_variant_id, quantity FROM order_items WHERE order_id = ?");
                        $itemsStmt->execute([$orderId]);
                        $itemsToRestore = $itemsStmt->fetchAll();

                        $restoreStmt = $pdo->prepare("UPDATE product_variants SET stock = stock + ? WHERE id = ?");
                        foreach ($itemsToRestore as $it) {
                            if (!empty($it['product_variant_id'])) {
                                $restoreStmt->execute([(int) $it['quantity'], (int) $it['product_variant_id']]);
                            }
                        }
                    }

                    $finalCarrier = $shippingCarrier !== ''
                        ? $shippingCarrier
                        : (string) ($currentOrderRow['shipping_carrier'] ?? '');
                    $finalTracking = $trackingCode !== ''
                        ? $trackingCode
                        : (string) ($currentOrderRow['tracking_code'] ?? '');

                    if ($newStatus === 'shipping') {
                        if ($finalCarrier === '') {
                            $finalCarrier = 'UniExpress';
                        }
                        if ($finalTracking === '') {
                            $finalTracking = 'UNI' . date('ymd') . str_pad((string) $orderId, 5, '0', STR_PAD_LEFT);
                        }
                    }

                    $updatedNote = (string) ($currentOrderRow['note'] ?? '');
                    if ($shippingStage !== '') {
                        $stageTag = '[Vận chuyển: ' . $shippingStage . ']';
                        $updatedNote = trim($updatedNote . ' ' . $stageTag);
                    }

                    try {
                        $updStmt = $pdo->prepare("
                            UPDATE orders
                            SET status = ?,
                                shipping_carrier = ?,
                                tracking_code = ?,
                                note = ?
                            WHERE id = ?
                        ");
                        $updStmt->execute([
                            $newStatus,
                            $finalCarrier !== '' ? $finalCarrier : null,
                            $finalTracking !== '' ? $finalTracking : null,
                            $updatedNote !== '' ? $updatedNote : null,
                            $orderId
                        ]);
                    } catch (Throwable $colFallback) {
                        $updStmt = $pdo->prepare("
                            UPDATE orders
                            SET status = ?, note = ?
                            WHERE id = ?
                        ");
                        $updStmt->execute([
                            $newStatus,
                            $updatedNote !== '' ? $updatedNote : null,
                            $orderId
                        ]);
                    }

                    $logParts = ['Cập nhật trạng thái: ' . statusText($oldStatus) . ' → ' . statusText($newStatus)];
                    if ($finalCarrier !== '' || $finalTracking !== '') {
                        $logParts[] = 'Vận đơn: ' . trim($finalCarrier . ' ' . $finalTracking);
                    }
                    if ($shippingStage !== '') {
                        $logParts[] = 'Chặng: ' . $shippingStage;
                    }
                    writeAdminOrderLog($pdo, $orderId, $oldStatus, $newStatus, $staffUserId, implode(' | ', $logParts));

                    $pdo->commit();
                    $success = ($newStatus === 'cancelled' && $oldStatus !== 'cancelled')
                        ? 'Đã hủy đơn hàng và hoàn trả tồn kho thành công.'
                        : 'Cập nhật trạng thái & thông tin vận đơn thành công.';
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($exception->getMessage());
                $error = 'Không thể cập nhật đơn hàng.';
            }
        }
    }
}

$selectedOrder = null;
$orderItems = [];
$orderLogs = [];
$orderReturnReq = null;

$detailId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$detailId) {
    $detailId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
}

if ($detailId) {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$detailId]);
    $selectedOrder = $stmt->fetch();

    if ($selectedOrder) {
        $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
        $stmt->execute([$detailId]);
        $orderItems = $stmt->fetchAll();

        try {
            $logStmt = $pdo->prepare("
                SELECT l.*, u.full_name AS actor_name
                FROM order_status_logs l
                LEFT JOIN users u ON u.id = l.changed_by
                WHERE l.order_id = ?
                ORDER BY l.created_at ASC, l.id ASC
            ");
            $logStmt->execute([$detailId]);
            $orderLogs = $logStmt->fetchAll();
        } catch (Throwable $ignore) {}

        try {
            $rStmt = $pdo->prepare("
                SELECT r.*, u.full_name AS customer_name
                FROM return_requests r
                LEFT JOIN users u ON u.id = r.user_id
                WHERE r.order_id = ?
                ORDER BY r.id DESC LIMIT 1
            ");
            $rStmt->execute([$detailId]);
            $orderReturnReq = $rStmt->fetch() ?: null;
        } catch (Throwable $ignore) {}
    }
}

$stmt = $pdo->query("SELECT * FROM orders ORDER BY created_at DESC");
$allOrders = $stmt->fetchAll();

$counts = [
    'all'       => count($allOrders),
    'pending'   => 0,
    'confirmed' => 0,
    'shipping'  => 0,
    'completed' => 0,
    'cancelled' => 0,
    'refunded'  => 0,
];

foreach ($allOrders as $o) {
    $st = $o['status'] ?? '';
    if (isset($counts[$st])) {
        $counts[$st]++;
    }
}

$filterStatus = $_GET['status'] ?? 'all';
$searchQuery = trim($_GET['q'] ?? '');

$orders = array_filter($allOrders, function ($order) use ($filterStatus, $searchQuery) {
    if ($filterStatus !== 'all' && ($order['status'] ?? '') !== $filterStatus) {
        return false;
    }
    if ($searchQuery !== '') {
        $qClean = ltrim($searchQuery, '#');
        $haystack = mb_strtolower(
            ($order['id'] ?? '') . ' ' .
            ($order['recipient_name'] ?? '') . ' ' .
            ($order['phone'] ?? '') . ' ' .
            ($order['tracking_code'] ?? ''),
            'UTF-8'
        );
        $needle = mb_strtolower($qClean, 'UTF-8');
        if (mb_strpos($haystack, $needle, 0, 'UTF-8') === false) {
            return false;
        }
    }
    return true;
});

$returnRequestsList = [];
try {
    $returnRequestsList = $pdo->query("
        SELECT r.*, u.full_name AS customer_name, u.phone AS customer_phone
        FROM return_requests r
        LEFT JOIN users u ON u.id = r.user_id
        ORDER BY FIELD(r.status, 'pending', 'approved', 'refunded', 'rejected'), r.created_at DESC
    ")->fetchAll();
} catch (Throwable $ignore) {}

require_once 'includes/header.php';
?>

<style>
.adm-filter-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 16px;
}
.adm-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid #d6d3cd;
    background: #fff;
    color: #39332D;
    font-size: 13.5px;
    font-weight: 600;
    text-decoration: none;
}
.adm-tab:hover {
    border-color: #6B4F3A;
    color: #6B4F3A;
}
.adm-tab.active {
    background: #6B4F3A;
    border-color: #6B4F3A;
    color: #fff;
}
.adm-search-bar {
    display: flex;
    gap: 8px;
    margin-bottom: 18px;
    max-width: 560px;
}
.adm-search-bar input {
    flex: 1;
}
@media print {
    header, footer, nav, .no-print {
        display: none !important;
    }
    body {
        background: #fff !important;
    }
    .admin-detail-card {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
    }
}
</style>

<section class="container admin-section py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 no-print">
        <h1 class="m-0" style="font-weight: 700; color: #2c3e50;">Xử lý & Quản lý đơn hàng</h1>
        <a href="admin_dashboard.php" class="btn btn-sm btn-outline-secondary">← Tổng quan quản trị</a>
    </div>

    <div class="admin-stats row mb-4 no-print">
        <div class="col-md-4 mb-3">
            <div class="admin-stat-card bg-white p-3 rounded-3 shadow-sm border">
                <h3 class="text-muted fs-6">Tổng đơn hàng</h3>
                <strong class="fs-3 text-dark"><?php echo $counts['all']; ?></strong>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="admin-stat-card bg-white p-3 rounded-3 shadow-sm border">
                <h3 class="text-muted fs-6">Chờ xác nhận</h3>
                <strong class="fs-3 text-warning"><?php echo $counts['pending']; ?></strong>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="admin-stat-card bg-white p-3 rounded-3 shadow-sm border">
                <h3 class="text-muted fs-6">Đã hoàn thành</h3>
                <strong class="fs-3 text-success"><?php echo $counts['completed']; ?></strong>
            </div>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger shadow-sm no-print">⚠️ <?php echo e($error); ?></div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success shadow-sm no-print">✅ <?php echo e($success); ?></div>
    <?php endif; ?>

    <?php if ($selectedOrder): ?>

        <div class="admin-detail-card bg-white p-4 rounded-3 shadow-sm border">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h2 class="m-0" style="font-size: 1.35rem; font-weight: 700;">
                    Phiếu chi tiết đơn hàng #<?php echo e($selectedOrder['id']); ?>
                </h2>
                <button type="button" class="btn btn-outline-secondary btn-sm no-print" onclick="window.print()">
                    🖨️ In phiếu giao hàng
                </button>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <p class="mb-1"><strong>Trạng thái hiện tại:</strong> <span class="badge <?php echo statusBadgeClass($selectedOrder['status']); ?>"><?php echo e(statusText($selectedOrder['status'])); ?></span></p>
                    <p class="mb-1"><strong>Người nhận:</strong> <?php echo e($selectedOrder['recipient_name']); ?></p>
                    <p class="mb-1"><strong>Số điện thoại:</strong> <?php echo e($selectedOrder['phone']); ?></p>
                    <p class="mb-1"><strong>Địa chỉ:</strong> <?php echo e($selectedOrder['address']); ?></p>
                </div>
                <div class="col-md-6">
                    <p class="mb-1"><strong>Phương thức thanh toán:</strong> <code><?php echo e($selectedOrder['payment_method'] ?? 'COD'); ?></code></p>
                    <p class="mb-1"><strong>Đơn vị vận chuyển:</strong> <?php echo e($selectedOrder['shipping_carrier'] ?? 'Chưa gán'); ?></p>
                    <p class="mb-1"><strong>Mã vận đơn:</strong> <code><?php echo e($selectedOrder['tracking_code'] ?? 'Chưa cấp'); ?></code></p>
                    <p class="mb-1"><strong>Ngày đặt:</strong> <?php echo e($selectedOrder['created_at']); ?></p>
                </div>
            </div>
            <p class="mb-3"><strong>Ghi chú:</strong> <?php echo e($selectedOrder['note'] ?? 'Không có'); ?></p>

            <h3 class="fs-5 mt-3 mb-3">Sản phẩm trong đơn hàng</h3>

            <div class="list-group mb-3">
                <?php foreach ($orderItems as $item): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong><?php echo e($item['product_name']); ?></strong>
                            <?php if (!empty($item['variant_name'])): ?>
                                <small class="text-muted">(Phân loại: <?php echo e($item['variant_name']); ?>)</small>
                            <?php endif; ?>
                            <br><small class="text-muted">Số lượng: <?php echo (int) $item['quantity']; ?></small>
                        </div>
                        <strong class="text-danger">
                            <?php echo number_format((float) $item['subtotal'], 0, ',', '.'); ?>₫
                        </strong>
                    </div>
                <?php endforeach; ?>
            </div>

            <h3 class="fs-5 text-end mb-4">
                Tổng tiền: <strong class="text-danger"><?php echo number_format((float) $selectedOrder['total_amount'], 0, ',', '.'); ?>₫</strong>
            </h3>

            <?php if (!empty($orderLogs)): ?>
                <div class="p-3 bg-light rounded border mb-4 no-print">
                    <h4 class="fs-6 fw-bold mb-2">Nhật ký trạng thái & vận chuyển</h4>
                    <ul class="list-unstyled mb-0 small">
                        <?php foreach ($orderLogs as $lg): ?>
                            <li class="mb-1">
                                <strong><?php echo e($lg['created_at']); ?></strong> —
                                <span class="badge <?php echo statusBadgeClass((string) $lg['new_status']); ?>"><?php echo e(statusText((string) $lg['new_status'])); ?></span>
                                <?php if (!empty($lg['actor_name'])): ?>
                                    <span class="text-muted">(bởi <?php echo e($lg['actor_name']); ?>)</span>
                                <?php endif; ?>
                                <?php if (!empty($lg['note'])): ?>
                                    <span>· <?php echo e($lg['note']); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($orderReturnReq): ?>
                <div class="p-3 bg-warning-subtle rounded border border-warning mb-4 no-print">
                    <h4 class="fs-6 fw-bold mb-2">🔄 Yêu cầu đổi trả / hoàn tiền #<?php echo (int) $orderReturnReq['id']; ?> (UC08)</h4>
                    <p class="mb-1 small"><strong>Trạng thái yêu cầu:</strong> <span class="badge bg-dark"><?php echo e(returnStatusLabel((string) $orderReturnReq['status'])); ?></span></p>
                    <p class="mb-1 small"><strong>Lý do khách chọn:</strong> <?php echo e($orderReturnReq['reason']); ?></p>
                    <?php if (!empty($orderReturnReq['description'])): ?>
                        <p class="mb-2 small"><strong>Mô tả:</strong> <?php echo e($orderReturnReq['description']); ?></p>
                    <?php endif; ?>

                    <form method="POST" action="admin.php?id=<?php echo (int) $selectedOrder['id']; ?>" class="row g-2 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="form_action" value="process_return">
                        <input type="hidden" name="return_id" value="<?php echo (int) $orderReturnReq['id']; ?>">

                        <div class="col-md-4">
                            <label class="form-label small fw-bold mb-1">Quyết định xử lý</label>
                            <select name="decision" class="form-select form-select-sm" required>
                                <option value="approved" <?php echo $orderReturnReq['status'] === 'approved' ? 'selected' : ''; ?>>Duyệt đổi trả</option>
                                <option value="refunded" <?php echo $orderReturnReq['status'] === 'refunded' ? 'selected' : ''; ?>>Xác nhận đã hoàn tiền</option>
                                <option value="rejected" <?php echo $orderReturnReq['status'] === 'rejected' ? 'selected' : ''; ?>>Từ chối yêu cầu</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold mb-1">Ghi chú phản hồi khách hàng</label>
                            <input type="text" name="admin_note" class="form-control form-control-sm" value="<?php echo e($orderReturnReq['admin_note'] ?? ''); ?>" placeholder="VD: Đã duyệt, vui lòng gửi hoàn về kho...">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-sm btn-dark w-100">Lưu xử lý đổi trả</button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

            <div class="no-print">
                <hr>

                <h3 class="fs-5 mb-3">Cập nhật trạng thái & vận đơn (UC11)</h3>

                <form method="POST" action="admin.php?id=<?php echo (int) $selectedOrder['id']; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="form_action" value="update_order">
                    <input type="hidden" name="order_id" value="<?php echo (int) $selectedOrder['id']; ?>">

                    <div class="row g-3 mb-3" style="max-width: 720px;">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Trạng thái đơn hàng</label>
                            <select name="status" class="form-select" required>
                                <option value="pending" <?php echo $selectedOrder['status'] === 'pending' ? 'selected' : ''; ?>>Chờ xác nhận</option>
                                <option value="confirmed" <?php echo $selectedOrder['status'] === 'confirmed' ? 'selected' : ''; ?>>Đã xác nhận</option>
                                <option value="shipping" <?php echo $selectedOrder['status'] === 'shipping' ? 'selected' : ''; ?>>Đang giao hàng</option>
                                <option value="completed" <?php echo $selectedOrder['status'] === 'completed' ? 'selected' : ''; ?>>Đã hoàn thành</option>
                                <option value="cancelled" <?php echo $selectedOrder['status'] === 'cancelled' ? 'selected' : ''; ?>>Đã hủy</option>
                                <option value="refunded" <?php echo $selectedOrder['status'] === 'refunded' ? 'selected' : ''; ?>>Trả hàng/Hoàn tiền</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Đơn vị vận chuyển</label>
                            <?php $curCarrier = (string) ($selectedOrder['shipping_carrier'] ?? ''); ?>
                            <select name="shipping_carrier" class="form-select">
                                <option value="">-- Tự động / Giữ nguyên --</option>
                                <?php
                                $carriers = ['UniExpress', 'Giao Hàng Nhanh (GHN)', 'Giao Hàng Tiết Kiệm (GHTK)', 'Viettel Post', 'J&T Express'];
                                foreach ($carriers as $cName):
                                ?>
                                    <option value="<?php echo e($cName); ?>" <?php echo $curCarrier === $cName ? 'selected' : ''; ?>>
                                        <?php echo e($cName); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Mã vận đơn</label>
                            <input
                                type="text"
                                name="tracking_code"
                                class="form-control"
                                value="<?php echo e($selectedOrder['tracking_code'] ?? ''); ?>"
                                placeholder="Để trống sẽ tự sinh khi giao"
                            >
                        </div>
                    </div>

                    <div class="mb-3" style="max-width: 720px;">
                        <label class="form-label fw-semibold">Ghi chú chặng giao hàng / vị trí (tùy chọn)</label>
                        <input
                            type="text"
                            name="shipping_stage"
                            class="form-control"
                            placeholder="VD: Đã bàn giao cho bưu cục Đống Đa, dự kiến giao trong ngày"
                        >
                    </div>

                    <button type="submit" class="btn btn-dark px-4 py-2" style="background: #2c3e50; border-color: #2c3e50;">
                        Lưu cập nhật
                    </button>
                </form>

                <a href="admin.php" class="btn btn-outline-secondary mt-3 d-inline-block">
                    ← Quay lại danh sách
                </a>
            </div>

        </div>

    <?php else: ?>

        <h2 class="fs-4 mb-3">Danh sách đơn hàng</h2>

        <div class="adm-filter-tabs">
            <?php
            $tabLabels = [
                'all'       => 'Tất cả (' . $counts['all'] . ')',
                'pending'   => 'Chờ xác nhận (' . $counts['pending'] . ')',
                'confirmed' => 'Đã xác nhận (' . $counts['confirmed'] . ')',
                'shipping'  => 'Đang giao (' . $counts['shipping'] . ')',
                'completed' => 'Hoàn thành (' . $counts['completed'] . ')',
                'cancelled' => 'Đã hủy (' . $counts['cancelled'] . ')',
                'refunded'  => 'Trả hàng/Hoàn tiền (' . $counts['refunded'] . ')',
            ];
            foreach ($tabLabels as $tabKey => $tabText):
                $activeClass = ($filterStatus === $tabKey) ? 'active' : '';
                $href = 'admin.php?status=' . urlencode($tabKey) . ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '');
            ?>
                <a href="<?php echo e($href); ?>" class="adm-tab <?php echo $activeClass; ?>">
                    <?php echo e($tabText); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="admin.php" class="adm-search-bar">
            <input type="hidden" name="status" value="<?php echo e($filterStatus); ?>">
            <input
                type="text"
                name="q"
                class="form-control"
                placeholder="Tìm theo mã đơn (#17), mã vận đơn, tên hoặc SĐT người nhận..."
                value="<?php echo e($searchQuery); ?>"
            >
            <button type="submit" class="btn btn-dark">Tìm</button>
            <?php if ($searchQuery !== ''): ?>
                <a href="admin.php?status=<?php echo e(urlencode($filterStatus)); ?>" class="btn btn-outline-secondary">Xóa lọc</a>
            <?php endif; ?>
        </form>

        <?php if (empty($orders)): ?>
            <div class="alert alert-info">Không tìm thấy đơn hàng nào phù hợp điều kiện lọc.</div>
        <?php else: ?>
            <div class="admin-table-wrapper bg-white p-3 rounded-3 shadow-sm border mb-5">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã đơn</th>
                            <th>Người nhận</th>
                            <th>Vận đơn</th>
                            <th>Ngày đặt</th>
                            <th>Tổng tiền</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><strong>#<?php echo e($order['id']); ?></strong></td>
                                <td>
                                    <?php echo e($order['recipient_name']); ?>
                                    <div class="small text-muted"><?php echo e($order['phone'] ?? ''); ?></div>
                                </td>
                                <td>
                                    <?php if (!empty($order['tracking_code'])): ?>
                                        <div class="small fw-semibold"><?php echo e($order['shipping_carrier'] ?? 'UniExpress'); ?></div>
                                        <code><?php echo e($order['tracking_code']); ?></code>
                                    <?php else: ?>
                                        <span class="text-muted small">Chưa cấp</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e($order['created_at']); ?></td>
                                <td><strong class="text-danger"><?php echo number_format((float) $order['total_amount'], 0, ',', '.'); ?>₫</strong></td>
                                <td>
                                    <span class="badge <?php echo statusBadgeClass($order['status']); ?>">
                                        <?php echo e(statusText($order['status'])); ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="admin.php?id=<?php echo (int) $order['id']; ?>" class="btn btn-sm btn-outline-primary">
                                        Xử lý / Xem
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- DANH SÁCH YÊU CẦU ĐỔI TRẢ / HOÀN TIỀN (UC08) -->
        <div id="returns" class="bg-white p-4 rounded-3 shadow-sm border">
            <h2 class="fs-4 mb-3">🔄 Yêu cầu đổi trả / hoàn tiền từ khách hàng (UC08)</h2>

            <?php if (empty($returnRequestsList)): ?>
                <p class="text-muted mb-0">Hiện chưa có yêu cầu đổi trả / hoàn tiền nào.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Mã YC</th>
                                <th>Đơn hàng</th>
                                <th>Khách hàng</th>
                                <th>Lý do &amp; Mô tả</th>
                                <th>Số tiền hoàn</th>
                                <th>Trạng thái</th>
                                <th>Xử lý nhanh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($returnRequestsList as $rr): ?>
                                <tr>
                                    <td><strong>#<?php echo (int) $rr['id']; ?></strong></td>
                                    <td><a href="admin.php?id=<?php echo (int) $rr['order_id']; ?>">#<?php echo (int) $rr['order_id']; ?></a></td>
                                    <td>
                                        <?php echo e($rr['customer_name'] ?? 'Khách hàng'); ?>
                                        <div class="text-muted"><?php echo e($rr['customer_phone'] ?? ''); ?></div>
                                    </td>
                                    <td>
                                        <strong><?php echo e($rr['reason']); ?></strong>
                                        <?php if (!empty($rr['description'])): ?>
                                            <div class="text-muted"><?php echo e($rr['description']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong class="text-danger"><?php echo number_format((float) $rr['refund_amount'], 0, ',', '.'); ?>₫</strong></td>
                                    <td><span class="badge bg-secondary"><?php echo e(returnStatusLabel((string) $rr['status'])); ?></span></td>
                                    <td>
                                        <form method="POST" action="admin.php#returns" class="d-flex flex-wrap gap-1">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="form_action" value="process_return">
                                            <input type="hidden" name="return_id" value="<?php echo (int) $rr['id']; ?>">
                                            <select name="decision" class="form-select form-select-sm" style="width: auto;">
                                                <option value="approved" <?php echo $rr['status'] === 'approved' ? 'selected' : ''; ?>>Duyệt</option>
                                                <option value="refunded" <?php echo $rr['status'] === 'refunded' ? 'selected' : ''; ?>>Hoàn tiền</option>
                                                <option value="rejected" <?php echo $rr['status'] === 'rejected' ? 'selected' : ''; ?>>Từ chối</option>
                                            </select>
                                            <input type="text" name="admin_note" class="form-control form-control-sm" style="width: 150px;" value="<?php echo e($rr['admin_note'] ?? ''); ?>" placeholder="Ghi chú...">
                                            <button type="submit" class="btn btn-sm btn-dark">Lưu</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>