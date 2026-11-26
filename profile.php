<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/database.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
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

$userId = (int) $_SESSION['user_id'];
$message = '';
$error = '';

$strLen = function (string $val): int {
    return function_exists('mb_strlen') ? mb_strlen($val, 'UTF-8') : strlen($val);
};

$isValidPhone = function (string $phone): bool {
    return (bool) preg_match('/^[0-9+\-\s()]{8,16}$/', $phone);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $action = (string) ($_POST['action'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($action === 'update_profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));

        if ($fullName === '' || $strLen($fullName) < 2 || $strLen($fullName) > 100) {
            $error = 'Họ và tên phải có từ 2 đến 100 ký tự.';
        } elseif ($phone !== '' && !$isValidPhone($phone)) {
            $error = 'Số điện thoại không đúng định dạng.';
        } else {
            $stmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ? WHERE id = ?");
            $stmt->execute([$fullName, $phone !== '' ? $phone : null, $userId]);
            $_SESSION['user_name'] = $fullName;
            $_SESSION['checkout_prefill'] = array_merge(
                $_SESSION['checkout_prefill'] ?? [],
                [
                    'full_name' => $fullName,
                    'phone'     => $phone,
                ]
            );
            $message = 'Cập nhật thông tin cá nhân thành công!';
        }
    } elseif ($action === 'add_address') {
        $recipientName = trim((string) ($_POST['recipient_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        if ($recipientName === '' || $strLen($recipientName) < 2 || $strLen($recipientName) > 100) {
            $error = 'Họ tên người nhận phải có từ 2 đến 100 ký tự.';
        } elseif (!$isValidPhone($phone)) {
            $error = 'Số điện thoại nhận hàng không hợp lệ.';
        } elseif ($address === '' || $strLen($address) < 5 || $strLen($address) > 255) {
            $error = 'Địa chỉ chi tiết phải có từ 5 đến 255 ký tự.';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO addresses (user_id, recipient_name, phone, address)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$userId, $recipientName, $phone, $address]);
            $_SESSION['checkout_prefill'] = [
                'full_name' => $recipientName,
                'phone'     => $phone,
                'address'   => $address,
            ];
            $message = 'Thêm địa chỉ giao hàng mới thành công!';
        }
    } elseif ($action === 'delete_address') {
        $addressId = filter_input(INPUT_POST, 'address_id', FILTER_VALIDATE_INT);
        if ($addressId && $addressId > 0) {
            $delStmt = $pdo->prepare("DELETE FROM addresses WHERE id = ? AND user_id = ?");
            $delStmt->execute([$addressId, $userId]);
            if ($delStmt->rowCount() > 0) {
                $message = 'Đã xóa địa chỉ khỏi sổ địa chỉ.';
            }
        }
    }
}

// Lấy thông tin user hiện tại
$userStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$currentUser = $userStmt->fetch();

// Lấy danh sách sổ địa chỉ của user
$addrStmt = $pdo->prepare("SELECT * FROM addresses WHERE user_id = ? ORDER BY id DESC");
$addrStmt->execute([$userId]);
$addresses = $addrStmt->fetchAll();

require_once 'includes/header.php';
?>

<section class="container account-section my-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <h1>Tài khoản của tôi & Sổ địa chỉ</h1>
        <a href="index.php" class="btn btn-outline-secondary">← Về trang chủ</a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success"><?php echo e($message); ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="row">
        <!-- Cập nhật thông tin cá nhân -->
        <div class="col-md-6 mb-4">
            <div class="account-card p-4 bg-white shadow-sm rounded h-100">
                <h3>Thông tin tài khoản</h3>
                <form method="POST" action="profile.php" class="mt-3">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="mb-3">
                        <label class="form-label">Email đăng nhập</label>
                        <input type="email" class="form-control" value="<?php echo e($currentUser['email'] ?? ''); ?>" disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Họ và tên</label>
                        <input type="text" class="form-control" name="full_name" value="<?php echo e($currentUser['full_name'] ?? ''); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Số điện thoại</label>
                        <input type="tel" class="form-control" name="phone" value="<?php echo e($currentUser['phone'] ?? ''); ?>" placeholder="Nhập số điện thoại">
                    </div>

                    <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                </form>
            </div>
        </div>

        <!-- Thêm địa chỉ mới -->
        <div class="col-md-6 mb-4">
            <div class="account-card p-4 bg-white shadow-sm rounded h-100">
                <h3>Thêm địa chỉ giao hàng</h3>
                <form method="POST" action="profile.php" class="mt-3">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="add_address">

                    <div class="mb-3">
                        <label class="form-label">Họ tên người nhận</label>
                        <input type="text" class="form-control" name="recipient_name" value="<?php echo e($currentUser['full_name'] ?? ''); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Số điện thoại nhận hàng</label>
                        <input type="tel" class="form-control" name="phone" value="<?php echo e($currentUser['phone'] ?? ''); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Địa chỉ chi tiết (Số nhà, đường, phường/xã...)</label>
                        <textarea name="address" class="form-control" rows="2" required placeholder="VD: Số 12 Chùa Bộc, Đống Đa, Hà Nội"></textarea>
                    </div>

                    <button type="submit" class="btn btn-success">Thêm địa chỉ</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Danh sách sổ địa chỉ đã lưu -->
    <div class="account-card p-4 bg-white shadow-sm rounded">
        <h3>Sổ địa chỉ đã lưu</h3>
        <?php if (empty($addresses)): ?>
            <p class="text-muted mt-2">Bạn chưa lưu địa chỉ giao hàng nào.</p>
        <?php else: ?>
            <div class="row mt-3">
                <?php foreach ($addresses as $addr): ?>
                    <div class="col-md-4 mb-3">
                        <div class="border p-3 rounded bg-light h-100 d-flex flex-column justify-content-between">
                            <div>
                                <h5 class="mb-1"><?php echo e($addr['recipient_name']); ?></h5>
                                <p class="mb-1 text-muted">📞 <?php echo e($addr['phone']); ?></p>
                                <p class="mb-2">📍 <?php echo e($addr['address']); ?></p>
                            </div>
                            <form method="POST" action="profile.php" class="mt-2" onsubmit="return confirm('Xóa địa chỉ này?');">
                                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="action" value="delete_address">
                                <input type="hidden" name="address_id" value="<?php echo (int) $addr['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Xóa địa chỉ</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>