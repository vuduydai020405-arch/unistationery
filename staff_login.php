<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/includes/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$message = '';
$enteredEmail = '';
$maxAttempts = 5;
$lockoutSeconds = 60;

if (!isset($_SESSION['staff_login_attempts']) || !is_array($_SESSION['staff_login_attempts'])) {
    $_SESSION['staff_login_attempts'] = [
        'count' => 0,
        'locked_until' => 0,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $enteredEmail = $email;

    $now = time();
    $lockedUntil = (int) ($_SESSION['staff_login_attempts']['locked_until'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($lockedUntil > $now) {
        $remaining = $lockedUntil - $now;
        $message = 'Bạn đã đăng nhập sai quá nhiều lần. Vui lòng thử lại sau ' . $remaining . ' giây.';
    } elseif ($email === '' || $password === '') {
        $message = 'Vui lòng nhập đầy đủ email và mật khẩu nhân viên.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, full_name, email, password_hash, role
             FROM users
             WHERE LOWER(email) = ?
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, (string) $user['password_hash'])) {
            if (($user['role'] ?? '') !== 'staff') {
                $message = 'Tài khoản này không có quyền Nhân viên để truy cập cổng này.';
            } else {
                $_SESSION['staff_login_attempts'] = [
                    'count' => 0,
                    'locked_until' => 0,
                ];

                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user_name'] = (string) $user['full_name'];
                $_SESSION['user_role'] = (string) $user['role'];

                header('Location: staff_dashboard.php');
                exit;
            }
        } else {
            $attempts = (int) ($_SESSION['staff_login_attempts']['count'] ?? 0) + 1;
            if ($attempts >= $maxAttempts) {
                $_SESSION['staff_login_attempts'] = [
                    'count' => 0,
                    'locked_until' => $now + $lockoutSeconds,
                ];
                $message = 'Bạn đã nhập sai ' . $maxAttempts . ' lần. Tài khoản tạm khóa đăng nhập trong ' . $lockoutSeconds . ' giây.';
            } else {
                $_SESSION['staff_login_attempts'] = [
                    'count' => $attempts,
                    'locked_until' => 0,
                ];
                $left = $maxAttempts - $attempts;
                $message = 'Email hoặc mật khẩu nhân viên không chính xác. Còn ' . $left . ' lần thử.';
            }
        }
    }
}

require __DIR__ . '/includes/header.php';
?>

<section class="container account-section my-4" style="max-width: 480px;">
    <h1>Đăng nhập Nhân viên</h1>
    <p>Cổng làm việc dành cho nhân viên xử lý đơn hàng UniStationery.</p>

    <?php if ($message !== ''): ?>
        <div class="alert alert-danger mt-3">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <form method="post" action="staff_login.php" class="account-form">
        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">

        <label for="email">Email nhân viên</label>
        <input
            id="email"
            name="email"
            type="email"
            autocomplete="email"
            value="<?php echo e($enteredEmail); ?>"
            required
        >

        <label for="password">Mật khẩu</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>

        <button class="primary-button" type="submit">
            Đăng nhập Nhân viên
        </button>
    </form>

    <p class="mt-3 small text-muted">
        <a href="login.php">← Về trang đăng nhập Khách hàng</a> · <a href="admin_login.php">Cổng Quản trị</a>
    </p>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>