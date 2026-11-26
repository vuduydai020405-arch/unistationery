<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/includes/database.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, password_hash, role
         FROM users
         WHERE email = ?
         LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        if ($user['role'] !== 'admin') {
            $message = 'Từ chối truy cập: Tài khoản này không có quyền Quản trị viên (Admin).';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['full_name'];
            $_SESSION['user_role'] = $user['role'];

            header('Location: admin_dashboard.php');
            exit;
        }
    } else {
        $message = 'Email hoặc mật khẩu quản trị không chính xác.';
    }
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

require __DIR__ . '/includes/header.php';
?>

<section class="container account-section my-4" style="max-width: 480px;">
    <h1>Đăng nhập Quản trị viên</h1>
    <p>Khu vực quản trị hệ thống UniStationery.</p>

    <?php if ($message !== ''): ?>
        <div class="alert alert-danger mt-3">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <form method="post" action="admin_login.php" class="account-form">
        <label for="email">Email quản trị</label>
        <input id="email" name="email" type="email" autocomplete="email" required>

        <label for="password">Mật khẩu</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>

        <button class="primary-button" type="submit">
            Đăng nhập Admin
        </button>
    </form>

    <p class="mt-3 small text-muted">
        <a href="login.php">← Về trang đăng nhập Khách hàng</a> · <a href="staff_login.php">Cổng Nhân viên</a>
    </p>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>