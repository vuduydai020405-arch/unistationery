<?php
/**
 * UC12 - Quản lý mã giảm giá (Tạo, Bật/Tắt trạng thái, Xóa mã)
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/database.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $action = (string) ($_POST['action'] ?? 'create');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($action === 'toggle_status') {
        $couponId = filter_input(INPUT_POST, 'coupon_id', FILTER_VALIDATE_INT);
        if (!$couponId) {
            $error = 'Mã giảm giá không hợp lệ.';
        } else {
            try {
                $curStmt = $pdo->prepare("SELECT id, status FROM coupons WHERE id = ? LIMIT 1");
                $curStmt->execute([$couponId]);
                $curRow = $curStmt->fetch();

                if (!$curRow) {
                    $error = 'Không tìm thấy mã giảm giá.';
                } else {
                    $nextStatus = (($curRow['status'] ?? 'active') === 'active') ? 'inactive' : 'active';
                    $upd = $pdo->prepare("UPDATE coupons SET status = ? WHERE id = ?");
                    $upd->execute([$nextStatus, $couponId]);
                    $message = 'Đã cập nhật trạng thái mã giảm giá #' . $couponId . '.';
                }
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $error = 'Không thể cập nhật trạng thái mã giảm giá.';
            }
        }
    } elseif ($action === 'delete') {
        $couponId = filter_input(INPUT_POST, 'coupon_id', FILTER_VALIDATE_INT);
        if (!$couponId) {
            $error = 'Mã giảm giá không hợp lệ.';
        } else {
            try {
                $chkStmt = $pdo->prepare("SELECT id, code, used_count FROM coupons WHERE id = ? LIMIT 1");
                $chkStmt->execute([$couponId]);
                $cRow = $chkStmt->fetch();

                if (!$cRow) {
                    $error = 'Không tìm thấy mã giảm giá để xóa.';
                } elseif ((int) ($cRow['used_count'] ?? 0) > 0) {
                    $error = 'Không thể xóa mã ' . (string) $cRow['code'] . ' vì đã có lượt sử dụng; bạn có thể chuyển sang Tạm tắt.';
                } else {
                    $del = $pdo->prepare("DELETE FROM coupons WHERE id = ?");
                    $del->execute([$couponId]);
                    $message = 'Đã xóa mã giảm giá ' . (string) $cRow['code'] . '.';
                }
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $error = 'Không thể xóa mã giảm giá lúc này.';
            }
        }
    } else {
        $codeRaw = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $discountType = (string) ($_POST['discount_type'] ?? 'fixed');
        $discountValueRaw = trim((string) ($_POST['discount_value'] ?? ''));
        $minOrderRaw = trim((string) ($_POST['min_order_amount'] ?? '0'));
        $usageLimitRaw = trim((string) ($_POST['usage_limit'] ?? '100'));
        $expiresAtRaw = trim((string) ($_POST['expires_at'] ?? ''));

        if (!in_array($discountType, ['fixed', 'percent'], true)) {
            $discountType = 'fixed';
        }

        $discountValue = is_numeric($discountValueRaw) ? (float) $discountValueRaw : 0.0;
        $minOrderAmount = is_numeric($minOrderRaw) ? max(0.0, (float) $minOrderRaw) : 0.0;
        $usageLimit = filter_var($usageLimitRaw, FILTER_VALIDATE_INT);
        $usageLimit = ($usageLimit !== false && $usageLimit > 0) ? $usageLimit : 100;

        $expiresAtDb = null;
        if ($expiresAtRaw !== '') {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $expiresAtRaw) ?: DateTime::createFromFormat('Y-m-d H:i:s', $expiresAtRaw);
            if ($dt) {
                $expiresAtDb = $dt->format('Y-m-d H:i:s');
            } else {
                $error = 'Định dạng ngày hết hạn không hợp lệ.';
            }
        }

        if ($error === '') {
            if ($codeRaw === '' || !preg_match('/^[A-Z0-9_-]{3,30}$/', $codeRaw)) {
                $error = 'Mã giảm giá gồm 3–30 ký tự chữ in hoa, số, gạch ngang hoặc gạch dưới (VD: SALE50K).';
            } elseif ($discountValue <= 0) {
                $error = 'Giá trị giảm phải là số lớn hơn 0.';
            } elseif ($discountType === 'percent' && $discountValue > 100) {
                $error = 'Giá trị giảm theo phần trăm không được vượt quá 100%.';
            } else {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO coupons (code, discount_type, discount_value, min_order_amount, usage_limit, used_count, expires_at, status)
                        VALUES (?, ?, ?, ?, ?, 0, ?, 'active')
                    ");
                    $stmt->execute([
                        $codeRaw,
                        $discountType,
                        $discountValue,
                        $minOrderAmount,
                        $usageLimit,
                        $expiresAtDb
                    ]);
                    $message = 'Thêm mã giảm giá ' . $codeRaw . ' thành công!';
                } catch (PDOException $e) {
                    if ((string) $e->getCode() === '23000') {
                        $error = 'Mã giảm giá ' . $codeRaw . ' đã tồn tại trong hệ thống.';
                    } else {
                        error_log($e->getMessage());
                        $error = 'Không thể lưu mã giảm giá do lỗi dữ liệu.';
                    }
                }
            }
        }
    }
}

$coupons = [];
try {
    $stmt = $pdo->query("SELECT * FROM coupons ORDER BY id DESC");
    $coupons = $stmt->fetchAll();
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    $error = $error ?: 'Không thể tải danh sách mã giảm giá.';
}

require_once 'includes/header.php';
?>

<section class="container account-section my-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <h1 class="m-0">Quản lý Mã giảm giá (UC12)</h1>
        <a href="admin_dashboard.php" class="btn btn-outline-secondary">← Quay lại Dashboard</a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success">✅ <?php echo e($message); ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger">⚠️ <?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="account-card p-4 bg-white shadow-sm rounded mb-4">
        <h3>Thêm mã giảm giá mới</h3>
        <form method="POST" action="admin_coupons.php" class="row g-3 mt-2">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="create">

            <div class="col-md-4">
                <label class="form-label">Mã giảm giá (Code)</label>
                <input type="text" class="form-control" name="code" maxlength="30" required placeholder="VD: SALE50K">
            </div>
            <div class="col-md-4">
                <label class="form-label">Loại giảm giá</label>
                <select class="form-control" name="discount_type">
                    <option value="fixed">Giảm số tiền cố định (đ)</option>
                    <option value="percent">Giảm theo phần trăm (%)</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Giá trị giảm</label>
                <input type="number" step="0.01" min="0.01" class="form-control" name="discount_value" required placeholder="VD: 10000 hoặc 15">
            </div>
            <div class="col-md-4">
                <label class="form-label">Đơn hàng tối thiểu (đ)</label>
                <input type="number" min="0" step="1000" class="form-control" name="min_order_amount" value="0" placeholder="0">
            </div>
            <div class="col-md-4">
                <label class="form-label">Giới hạn lượt dùng</label>
                <input type="number" min="1" class="form-control" name="usage_limit" value="100" placeholder="100">
            </div>
            <div class="col-md-4">
                <label class="form-label">Ngày hết hạn</label>
                <input type="datetime-local" class="form-control" name="expires_at">
            </div>
            <div class="col-12 mt-3">
                <button type="submit" class="btn btn-primary">Tạo mã giảm giá</button>
            </div>
        </form>
    </div>

    <div class="account-card p-4 bg-white shadow-sm rounded">
        <h3>Danh sách mã hiện có</h3>
        <?php if (empty($coupons)): ?>
            <p class="text-muted mt-2">Chưa có mã giảm giá nào.</p>
        <?php else: ?>
            <div class="table-responsive mt-3">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Mã Code</th>
                            <th>Loại giảm</th>
                            <th>Giá trị</th>
                            <th>Đơn tối thiểu</th>
                            <th>Đã dùng / Giới hạn</th>
                            <th>Hết hạn</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($coupons as $c): ?>
                            <?php
                            $st = (string) ($c['status'] ?? 'active');
                            $isActive = ($st === 'active');
                            $usedCnt = (int) ($c['used_count'] ?? 0);
                            ?>
                            <tr>
                                <td>#<?php echo e($c['id']); ?></td>
                                <td><strong><?php echo e($c['code']); ?></strong></td>
                                <td><?php echo $c['discount_type'] === 'fixed' ? 'Tiền mặt' : 'Phần trăm'; ?></td>
                                <td>
                                    <?php
                                    if ($c['discount_type'] === 'fixed') {
                                        echo number_format((float) $c['discount_value'], 0, ',', '.') . 'đ';
                                    } else {
                                        echo rtrim(rtrim((string) $c['discount_value'], '0'), '.') . '%';
                                    }
                                    ?>
                                </td>
                                <td><?php echo number_format((float) ($c['min_order_amount'] ?? 0), 0, ',', '.'); ?>đ</td>
                                <td><?php echo $usedCnt; ?> / <?php echo (int) ($c['usage_limit'] ?? 0); ?></td>
                                <td><?php echo e($c['expires_at'] ?? 'Không thời hạn'); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $isActive ? 'success' : 'secondary'; ?>">
                                        <?php echo $isActive ? 'Đang hoạt động' : 'Tạm tắt'; ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <form method="POST" action="admin_coupons.php">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="coupon_id" value="<?php echo (int) $c['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                <?php echo $isActive ? 'Tắt' : 'Bật'; ?>
                                            </button>
                                        </form>

                                        <?php if ($usedCnt === 0): ?>
                                            <form method="POST" action="admin_coupons.php" onsubmit="return confirm('Xóa mã giảm giá <?php echo e($c['code']); ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="coupon_id" value="<?php echo (int) $c['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Xóa</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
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