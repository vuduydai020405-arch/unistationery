<?php
/**
 * Đăng ký tài khoản khách hàng UniStationery & Xác nhận đồng ý dữ liệu cá nhân (UC15)
 */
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
$fullName = '';
$email = '';
$privacyConsent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $emailRaw = trim((string) ($_POST['email'] ?? ''));
    $email = function_exists('mb_strtolower') ? mb_strtolower($emailRaw, 'UTF-8') : strtolower($emailRaw);
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $privacyConsent = isset($_POST['privacy_consent']);

    $nameLen = function_exists('mb_strlen')
        ? mb_strlen($fullName, 'UTF-8')
        : strlen($fullName);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($fullName === '' || $nameLen < 2 || $nameLen > 120) {
        $message = 'Họ và tên phải có từ 2 đến 120 ký tự.';
    } elseif (preg_match('/^[\d\s\p{P}\p{S}]+$/u', $fullName)) {
        $message = 'Họ và tên không hợp lệ, vui lòng nhập tên thật.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $message = 'Email không hợp lệ.';
    } elseif (strlen($password) < 8 || strlen($password) > 100) {
        $message = 'Mật khẩu phải có từ 8 ký tự trở lên.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $message = 'Mật khẩu nên bao gồm cả chữ cái và chữ số để bảo mật hơn.';
    } elseif ($password !== $confirmPassword) {
        $message = 'Mật khẩu nhập lại không khớp.';
    } elseif (!$privacyConsent) {
        $message = 'Bạn phải đồng ý với chính sách xử lý dữ liệu cá nhân để đăng ký tài khoản.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
            $stmt->execute([$email]);

            if ($stmt->fetch()) {
                $message = 'Email này đã được đăng ký.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, role)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$fullName, $email, $hash, 'customer']);

                header('Location: login.php?registered=1');
                exit;
            }
        } catch (PDOException $ex) {
            if ((string) $ex->getCode() === '23000') {
                $message = 'Email này đã được đăng ký.';
            } else {
                error_log($ex->getMessage());
                $message = 'Không thể tạo tài khoản lúc này. Vui lòng thử lại.';
            }
        }
    }
}

require __DIR__ . '/includes/header.php';
?>

<section class="container account-section">
    <h1>Tạo tài khoản UniStationery</h1>
    <p>Đăng ký để trải nghiệm cửa hàng văn phòng phẩm.</p>

    <?php if ($message !== ''): ?>
        <p class="form-message text-danger"><?php echo e($message); ?></p>
    <?php endif; ?>

    <form method="post" action="register.php" class="account-form">
        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">

        <label for="full_name">Họ và tên</label>
        <input
            id="full_name"
            name="full_name"
            type="text"
            minlength="2"
            maxlength="120"
            autocomplete="name"
            required
            value="<?php echo e($fullName); ?>"
        >
        <small class="text-muted">Tối thiểu 2 ký tự (VD: Nguyễn Văn A).</small>

        <label for="email">Email</label>
        <input
            id="email"
            name="email"
            type="email"
            maxlength="190"
            autocomplete="email"
            required
            value="<?php echo e($email); ?>"
        >
        <small class="text-muted">Dùng để đăng nhập và nhận thông báo đơn hàng.</small>

        <label for="password">Mật khẩu</label>
        <input
            id="password"
            name="password"
            type="password"
            minlength="8"
            maxlength="100"
            autocomplete="new-password"
            required
        >
        <small class="text-muted">Tối thiểu 8 ký tự, gồm cả chữ và số.</small>

        <label for="confirm_password">Nhập lại mật khẩu</label>
        <input
            id="confirm_password"
            name="confirm_password"
            type="password"
            minlength="8"
            maxlength="100"
            autocomplete="new-password"
            required
        >

        <div class="mb-3 form-check my-3" style="display: flex; align-items: flex-start; gap: 10px;">
            <input
                type="checkbox"
                class="form-check-input"
                id="privacy_consent"
                name="privacy_consent"
                required
                <?php echo $privacyConsent ? 'checked' : ''; ?>
                style="margin-top: 4px;"
            >
            <label class="form-check-label" for="privacy_consent" style="font-size: 0.95rem;">
                Tôi đồng ý cho phép hệ thống thu thập và xử lý dữ liệu cá nhân theo <a href="privacy_policy.php" target="_blank">Chính sách bảo vệ dữ liệu cá nhân</a>.
            </label>
        </div>

        <button class="primary-button btn btn-primary w-100" type="submit">
            Đăng ký
        </button>
    </form>

    <p class="mt-3">Đã có tài khoản?
        <a href="login.php">Đăng nhập</a>
    </p>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>