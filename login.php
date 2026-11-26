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
$messageType = 'danger';
$email = '';

if (isset($_GET['registered'])) {
    $message = 'Đăng ký thành công! Hãy đăng nhập.';
    $messageType = 'success';
} elseif (isset($_GET['error']) && $_GET['error'] === 'wrong_portal') {
    $message = 'Tài khoản của bạn không thuộc cổng đăng nhập này.';
    $messageType = 'warning';
}

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['login_lock_until'] = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $emailRaw = trim((string) ($_POST['email'] ?? ''));
    $email = function_exists('mb_strtolower') ? mb_strtolower($emailRaw, 'UTF-8') : strtolower($emailRaw);
    $password = (string) ($_POST['password'] ?? '');
    $now = time();

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
        $messageType = 'danger';
    } elseif ($now < (int) $_SESSION['login_lock_until']) {
        $wait = (int) $_SESSION['login_lock_until'] - $now;
        $message = "Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau {$wait} giây.";
        $messageType = 'danger';
    } elseif ($email === '' || $password === '') {
        $message = 'Vui lòng nhập đầy đủ email và mật khẩu.';
        $messageType = 'danger';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $message = 'Địa chỉ email không đúng định dạng.';
        $messageType = 'danger';
    } elseif (strlen($password) < 6 || strlen($password) > 100) {
        $message = 'Mật khẩu phải có ít nhất 6 ký tự.';
        $messageType = 'danger';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, full_name, email, phone, password_hash, role
             FROM users
             WHERE LOWER(email) = ?
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, (string) $user['password_hash'])) {
            if ($user['role'] === 'admin') {
                $message = 'Tài khoản Quản trị viên vui lòng chọn cổng Quản trị viên (admin_login.php).';
                $messageType = 'warning';
            } elseif ($user['role'] === 'staff') {
                $message = 'Tài khoản Nhân viên vui lòng chọn cổng Nhân viên (staff_login.php).';
                $messageType = 'warning';
            } else {
                $_SESSION['login_attempts'] = 0;
                $_SESSION['login_lock_until'] = 0;

                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user_name'] = (string) $user['full_name'];
                $_SESSION['user_email'] = (string) $user['email'];
                $_SESSION['user_phone'] = (string) ($user['phone'] ?? '');
                $_SESSION['user_role'] = (string) $user['role'];

                header('Location: index.php');
                exit;
            }
        } else {
            $_SESSION['login_attempts'] = (int) $_SESSION['login_attempts'] + 1;
            if ($_SESSION['login_attempts'] >= 5) {
                $_SESSION['login_lock_until'] = time() + 60;
                $_SESSION['login_attempts'] = 0;
                $message = 'Bạn đã nhập sai 5 lần liên tiếp. Vui lòng thử lại sau 60 giây.';
            } else {
                $message = 'Email hoặc mật khẩu không chính xác.';
            }
            $messageType = 'danger';
        }
    }
}

require __DIR__ . '/includes/header.php';
?>

<style>
.login-portal-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    margin: 16px 0 22px;
}
.portal-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 12px 8px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #334155;
    text-decoration: none;
    transition: all 0.2s ease;
}
.portal-card:hover {
    border-color: #c8815f;
    background: #fff7ed;
    transform: translateY(-2px);
}
.portal-card.active {
    border-color: #263a29;
    background: #ecfdf5;
    color: #064e3b;
    font-weight: 700;
    box-shadow: 0 3px 10px rgba(38, 58, 41, 0.08);
}
.portal-icon {
    font-size: 22px;
    margin-bottom: 4px;
}
.portal-title {
    font-size: 13px;
    font-weight: 700;
}
.portal-sub {
    font-size: 11px;
    color: #64748b;
    margin-top: 2px;
}
@media (max-width: 520px) {
    .login-portal-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<section class="container account-section my-4" style="max-width: 520px;">
    <h1>Đăng nhập</h1>
    <p>Chọn cổng đăng nhập phù hợp với vai trò của bạn tại UniStationery:</p>

    <div class="login-portal-grid">
        <a href="login.php" class="portal-card active">
            <span class="portal-icon">🛒</span>
            <span class="portal-title">Khách hàng</span>
            <span class="portal-sub">Mua sắm &amp; đặt hàng</span>
        </a>

        <a href="staff_login.php" class="portal-card">
            <span class="portal-icon">📦</span>
            <span class="portal-title">Nhân viên</span>
            <span class="portal-sub">Xử lý đơn hàng</span>
        </a>

        <a href="admin_login.php" class="portal-card">
            <span class="portal-icon">🛡️</span>
            <span class="portal-title">Quản trị viên</span>
            <span class="portal-sub">Quản lý hệ thống</span>
        </a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?php echo e($messageType); ?> mt-3">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <form method="post" action="login.php" class="account-form">
        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">

        <label for="email">Email khách hàng</label>
        <input
            id="email"
            name="email"
            type="email"
            maxlength="190"
            autocomplete="email"
            required
            value="<?php echo e($email); ?>"
        >

        <label for="password">Mật khẩu</label>
        <input
            id="password"
            name="password"
            type="password"
            minlength="6"
            maxlength="100"
            autocomplete="current-password"
            required
        >

        <button class="primary-button" type="submit">
            Đăng nhập Khách hàng
        </button>
    </form>

    <p class="mt-3">
        Chưa có tài khoản? <a href="register.php">Đăng ký ngay</a>
    </p>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>