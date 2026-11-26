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

// Xử lý xóa sản phẩm khỏi wishlist
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($productId && $productId > 0) {
        $delStmt = $pdo->prepare("DELETE FROM wishlists WHERE user_id = ? AND product_id = ?");
        $delStmt->execute([$userId, $productId]);
        if ($delStmt->rowCount() > 0) {
            $message = 'Đã xóa sản phẩm khỏi danh sách yêu thích.';
        }
    }
}

// Lấy danh sách yêu thích kèm thông tin sản phẩm & giá biến thể thấp nhất
$stmt = $pdo->prepare("
    SELECT
        p.id,
        p.name,
        p.description,
        p.image_emoji,
        p.status,
        c.name AS category_name,
        MIN(pv.price) AS min_price
    FROM wishlists w
    JOIN products p ON w.product_id = p.id
    JOIN categories c ON p.category_id = c.id
    LEFT JOIN product_variants pv ON pv.product_id = p.id AND pv.status = 'active' AND pv.stock > 0
    WHERE w.user_id = ?
    GROUP BY p.id, p.name, p.description, p.image_emoji, p.status, c.name
    ORDER BY MAX(w.created_at) DESC
");
$stmt->execute([$userId]);
$wishlistItems = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<section class="container my-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <h1>❤️ Sản phẩm yêu thích của tôi</h1>
        <a href="index.php" class="btn btn-outline-secondary">← Tiếp tục mua sắm</a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success"><?php echo e($message); ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?php echo e($error); ?></div>
    <?php endif; ?>

    <?php if (empty($wishlistItems)): ?>
        <div class="text-center py-5 bg-white shadow-sm rounded">
            <h3>Danh sách yêu thích trống</h3>
            <p class="text-muted">Bạn chưa lưu sản phẩm nào vào danh sách quan tâm.</p>
            <a href="index.php" class="btn btn-primary mt-2">Khám phá sản phẩm ngay</a>
        </div>
    <?php else: ?>
        <div class="row">
            <?php foreach ($wishlistItems as $item): ?>
                <?php
                    $desc = (string) ($item['description'] ?? '');
                    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                        $shortDesc = mb_strlen($desc, 'UTF-8') > 80
                            ? mb_substr($desc, 0, 80, 'UTF-8') . '...'
                            : $desc;
                    } else {
                        $shortDesc = strlen($desc) > 80
                            ? substr($desc, 0, 80) . '...'
                            : $desc;
                    }
                    $hasPrice = $item['min_price'] !== null;
                    $isActive = (($item['status'] ?? 'active') === 'active');
                ?>
                <div class="col-md-4 mb-4">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body text-center">
                            <div style="font-size: 3rem;" class="mb-2"><?php echo e($item['image_emoji']); ?></div>
                            <span class="badge bg-secondary mb-2"><?php echo e($item['category_name']); ?></span>
                            <?php if (!$isActive): ?>
                                <span class="badge bg-warning text-dark mb-2">Ngừng kinh doanh</span>
                            <?php endif; ?>
                            <h5 class="card-title"><?php echo e($item['name']); ?></h5>
                            <p class="card-text text-muted small"><?php echo e($shortDesc); ?></p>
                            <?php if ($hasPrice): ?>
                                <div class="fw-bold text-danger">
                                    <?php echo number_format((float) $item['min_price'], 0, ',', '.'); ?>₫
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="card-footer bg-white border-top-0 d-flex justify-content-between align-items-center pb-3">
                            <?php if ($isActive): ?>
                                <a href="product.php?id=<?php echo (int) $item['id']; ?>" class="btn btn-sm btn-primary">Xem chi tiết</a>
                            <?php else: ?>
                                <span class="small text-muted">Không khả dụng</span>
                            <?php endif; ?>
                            <form method="POST" class="mb-0">
                                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?php echo (int) $item['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Xóa sản phẩm này khỏi yêu thích?');">Xóa</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once 'includes/footer.php'; ?>