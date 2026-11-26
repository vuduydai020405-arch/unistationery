<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/includes/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(404);
    exit('Sản phẩm không tồn tại.');
}

$sql = "
    SELECT
        p.id,
        p.name,
        p.description,
        p.image_emoji,
        c.name AS category
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.id = :id
      AND p.status = 'active'
";

$stmt = $pdo->prepare($sql);
$stmt->execute(['id' => $id]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    exit('Không tìm thấy sản phẩm.');
}

$productId = (int) $product['id'];
$productName = (string) $product['name'];
$currentUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

$stmt = $pdo->prepare("
    SELECT
        id,
        sku,
        variant_name,
        price,
        stock
    FROM product_variants
    WHERE product_id = ?
      AND status = 'active'
    ORDER BY id ASC
");

$stmt->execute([$id]);
$variants = $stmt->fetchAll();

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

$reviewError = '';
$reviewSuccess = '';
$submittedComment = '';
$submittedRating = 5;

$wishlistMsg = '';
$wishlistErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');

    if ($action === 'toggle_wishlist') {
        if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
            $wishlistErr = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
        } elseif (!$currentUserId) {
            $wishlistErr = 'Vui lòng đăng nhập để lưu sản phẩm yêu thích.';
        } else {
            try {
                $checkWish = $pdo->prepare("SELECT id FROM wishlists WHERE user_id = ? AND product_id = ? LIMIT 1");
                $checkWish->execute([$currentUserId, $productId]);
                $existingWish = $checkWish->fetch();

                if ($existingWish) {
                    $delWish = $pdo->prepare("DELETE FROM wishlists WHERE id = ? AND user_id = ?");
                    $delWish->execute([(int) $existingWish['id'], $currentUserId]);
                    $wishlistMsg = 'Đã xóa sản phẩm khỏi danh sách yêu thích.';
                } else {
                    $insWish = $pdo->prepare("INSERT INTO wishlists (user_id, product_id) VALUES (?, ?)");
                    $insWish->execute([$currentUserId, $productId]);
                    $wishlistMsg = 'Đã thêm sản phẩm vào danh sách yêu thích!';
                }
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $wishlistErr = 'Không thể cập nhật danh sách yêu thích lúc này.';
            }
        }
    }

    if ($action === 'submit_review') {
        $rating = (int) ($_POST['rating'] ?? 0);
        $comment = trim((string) ($_POST['comment'] ?? ''));
        $submittedComment = $comment;
        if ($rating >= 1 && $rating <= 5) {
            $submittedRating = $rating;
        }

        $commentLen = function_exists('mb_strlen')
            ? mb_strlen($comment, 'UTF-8')
            : strlen($comment);

        if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
            $reviewError = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
        } elseif (!$currentUserId) {
            $reviewError = 'Bạn cần đăng nhập để gửi đánh giá.';
        } elseif ($rating < 1 || $rating > 5) {
            $reviewError = 'Vui lòng chọn số sao đánh giá từ 1 đến 5.';
        } elseif ($comment === '' || $commentLen < 3 || $commentLen > 500) {
            $reviewError = 'Nội dung nhận xét phải có từ 3 đến 500 ký tự.';
        } else {
            try {
                $checkOrderStmt = $pdo->prepare("
                    SELECT oi.id AS order_item_id
                    FROM order_items oi
                    JOIN orders o ON oi.order_id = o.id
                    LEFT JOIN product_variants pv ON oi.product_variant_id = pv.id
                    WHERE o.user_id = ?
                      AND o.status = 'completed'
                      AND (
                          pv.product_id = ?
                          OR (oi.product_variant_id IS NULL AND oi.product_name = ?)
                      )
                    ORDER BY oi.id DESC
                    LIMIT 1
                ");
                $checkOrderStmt->execute([$currentUserId, $productId, $productName]);
                $boughtItem = $checkOrderStmt->fetch();

                if (!$boughtItem) {
                    $reviewError = 'Bạn chỉ có thể đánh giá sản phẩm sau khi đã mua hàng thành công.';
                } else {
                    $dupStmt = $pdo->prepare("
                        SELECT id FROM reviews
                        WHERE user_id = ? AND order_item_id = ?
                        LIMIT 1
                    ");
                    $dupStmt->execute([$currentUserId, (int) $boughtItem['order_item_id']]);

                    if ($dupStmt->fetch()) {
                        $reviewError = 'Bạn đã gửi đánh giá cho lần mua sản phẩm này rồi.';
                    } else {
                        $insertReviewStmt = $pdo->prepare("
                            INSERT INTO reviews (user_id, product_id, order_item_id, rating, comment)
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        $insertReviewStmt->execute([
                            $currentUserId,
                            $productId,
                            (int) $boughtItem['order_item_id'],
                            $rating,
                            $comment
                        ]);
                        $reviewSuccess = 'Cảm ơn bạn đã gửi đánh giá cho sản phẩm!';
                        $submittedComment = '';
                        $submittedRating = 5;
                    }
                }
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $reviewError = 'Không thể lưu đánh giá lúc này. Vui lòng thử lại.';
            }
        }
    }
}

$isInWishlist = false;
if ($currentUserId) {
    try {
        $wCheckStmt = $pdo->prepare("SELECT 1 FROM wishlists WHERE user_id = ? AND product_id = ? LIMIT 1");
        $wCheckStmt->execute([$currentUserId, $productId]);
        $isInWishlist = (bool) $wCheckStmt->fetchColumn();
    } catch (Throwable $ignore) {}
}

$reviewsList = [];
try {
    $reviewsStmt = $pdo->prepare("
        SELECT
            r.*,
            u.full_name,
            oi.variant_name
        FROM reviews r
        JOIN users u ON r.user_id = u.id
        LEFT JOIN order_items oi ON r.order_item_id = oi.id
        WHERE r.product_id = ?
        ORDER BY r.created_at DESC
    ");
    $reviewsStmt->execute([$productId]);
    $reviewsList = $reviewsStmt->fetchAll();
} catch (Throwable $ignore) {}

$starCounts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$sumRatings = 0;
foreach ($reviewsList as $revItem) {
    $stVal = (int) ($revItem['rating'] ?? 0);
    if (isset($starCounts[$stVal])) {
        $starCounts[$stVal]++;
    }
    $sumRatings += $stVal;
}
$totalReviews = count($reviewsList);
$avgRating = $totalReviews > 0 ? round($sumRatings / $totalReviews, 1) : 0;

$selectedStar = filter_input(INPUT_GET, 'star', FILTER_VALIDATE_INT);
if ($selectedStar && ($selectedStar < 1 || $selectedStar > 5)) {
    $selectedStar = null;
}

$filteredReviews = $selectedStar
    ? array_values(array_filter($reviewsList, fn($r) => (int) ($r['rating'] ?? 0) === $selectedStar))
    : $reviewsList;

$selectedVariant = null;
foreach ($variants as $variant) {
    if ((int) $variant['stock'] > 0) {
        $selectedVariant = $variant;
        break;
    }
}
if ($selectedVariant === null && !empty($variants)) {
    $selectedVariant = $variants[0];
}

require __DIR__ . '/includes/header.php';
?>

<style>
.rev-filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 18px;
}
.rev-filter-btn {
    padding: 6px 14px;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #334155;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
}
.rev-filter-btn:hover,
.rev-filter-btn.active {
    background: #fff7ed;
    border-color: #e67e22;
    color: #c25900;
}
.rev-verified-badge {
    display: inline-block;
    font-size: 11.5px;
    font-weight: 600;
    color: #15803d;
    background: #dcfce7;
    padding: 2px 8px;
    border-radius: 999px;
    margin-left: 6px;
}
.star-bars {
    flex: 1;
    max-width: 340px;
}
.star-bar-row {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12.5px;
    margin-bottom: 4px;
    color: #475569;
}
.star-bar-track {
    flex: 1;
    height: 8px;
    background: #f1f5f9;
    border-radius: 999px;
    overflow: hidden;
}
.star-bar-fill {
    height: 100%;
    background: #f59e0b;
    border-radius: 999px;
}
</style>

<section class="container product-detail">

    <p class="eyebrow">CHI TIẾT SẢN PHẨM</p>

    <?php if ($wishlistMsg !== ''): ?>
        <div class="alert alert-success"><?php echo e($wishlistMsg); ?> <a href="wishlist.php" class="alert-link ms-1">Xem danh sách yêu thích →</a></div>
    <?php endif; ?>
    <?php if ($wishlistErr !== ''): ?>
        <div class="alert alert-danger"><?php echo e($wishlistErr); ?></div>
    <?php endif; ?>

    <div class="detail-layout">

        <!-- HÌNH ẢNH SẢN PHẨM -->
        <div class="detail-image" aria-hidden="true">
            <?php echo e($product['image_emoji'] ?: '📦'); ?>
        </div>

        <!-- THÔNG TIN SẢN PHẨM -->
        <div class="detail-info">

            <span class="category">
                <?php echo e($product['category']); ?>
            </span>

            <h1>
                <?php echo e($productName); ?>
            </h1>

            <h3>Mô tả sản phẩm</h3>

            <p>
                <?php
                echo e(
                    $product['description']
                    ?: 'Chưa có mô tả sản phẩm.'
                );
                ?>
            </p>

            <?php if (!empty($variants)): ?>

                <form
                    method="POST"
                    action="cart.php"
                    id="variant-form"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo e($_SESSION['csrf_token']); ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="add"
                    >

                    <h3>Chọn biến thể</h3>

                    <label for="variant_id">
                        Loại sản phẩm:
                    </label>

                    <select
                        name="variant_id"
                        id="variant_id"
                        required
                    >

                        <?php foreach ($variants as $variant): ?>

                            <option
                                value="<?php echo (int) $variant['id']; ?>"
                                data-price="<?php echo e($variant['price']); ?>"
                                data-stock="<?php echo (int) $variant['stock']; ?>"
                                data-sku="<?php echo e($variant['sku']); ?>"
                                <?php
                                echo (int) $selectedVariant['id'] ===
                                    (int) $variant['id']
                                    ? 'selected'
                                    : '';
                                ?>
                                <?php
                                echo (int) $variant['stock'] < 1
                                    ? 'disabled'
                                    : '';
                                ?>
                            >

                                <?php echo e($variant['variant_name']); ?>
                                <?php if ((int) $variant['stock'] < 1): ?>
                                    (Hết hàng)
                                <?php endif; ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <p class="detail-price">
                        Giá bán:

                        <strong id="variant-price">
                            <?php
                            echo number_format(
                                (float) $selectedVariant['price'],
                                0,
                                ',',
                                '.'
                            );
                            ?>₫
                        </strong>
                    </p>

                    <p>
                        Mã sản phẩm:

                        <strong id="variant-sku">
                            <?php echo e($selectedVariant['sku']); ?>
                        </strong>
                    </p>

                    <p>
                        Số lượng tồn kho:

                        <strong id="variant-stock">
                            <?php echo (int) $selectedVariant['stock']; ?>
                        </strong>
                    </p>

                    <label for="quantity">
                        Số lượng:
                    </label>

                    <input
                        type="number"
                        id="quantity"
                        name="quantity"
                        min="1"
                        max="<?php echo (int) $selectedVariant['stock']; ?>"
                        value="1"
                        required
                        <?php
                        echo (int) $selectedVariant['stock'] < 1
                            ? 'disabled'
                            : '';
                        ?>
                    >

                    <button
                        type="submit"
                        class="primary-button"
                        id="add-cart-button"
                        <?php
                        echo (int) $selectedVariant['stock'] < 1
                            ? 'disabled'
                            : '';
                        ?>
                    >
                        Thêm vào giỏ hàng
                    </button>

                </form>

            <?php else: ?>

                <p class="error-message">
                    Sản phẩm hiện chưa có biến thể đang kinh doanh.
                </p>

            <?php endif; ?>

            <div class="mt-3 d-flex flex-wrap align-items-center gap-3">
                <a href="index.php#products">
                    ← Quay lại cửa hàng
                </a>

                <form method="POST" action="product.php?id=<?php echo $productId; ?>" class="d-inline m-0">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="toggle_wishlist">
                    <button type="submit" class="btn btn-sm <?php echo $isInWishlist ? 'btn-danger' : 'btn-outline-danger'; ?>">
                        <?php echo $isInWishlist ? '❤️ Đã yêu thích' : '🤍 Yêu thích'; ?>
                    </button>
                </form>

                <a href="support.php?product_id=<?php echo $productId; ?>">
                    💬 Chat / Hỏi đáp về sản phẩm
                </a>
            </div>

        </div>

    </div>

    <!-- KHU VỰC ĐÁNH GIÁ SẢN PHẨM (UC09) -->
    <div id="reviews" class="account-card p-4 bg-white shadow-sm rounded mt-5">
        <h3 class="mb-3">Đánh giá sản phẩm</h3>

        <div class="d-flex flex-wrap align-items-center gap-4 mb-4">
            <div class="text-center">
                <h1 class="display-4 text-warning mb-0"><?php echo $avgRating; ?> / 5</h1>
                <p class="text-muted mb-0">(<?php echo $totalReviews; ?> đánh giá)</p>
            </div>

            <div class="star-bars">
                <?php for ($s = 5; $s >= 1; $s--): ?>
                    <?php
                    $cntStar = (int) ($starCounts[$s] ?? 0);
                    $pctStar = $totalReviews > 0 ? round(($cntStar / $totalReviews) * 100) : 0;
                    ?>
                    <div class="star-bar-row">
                        <span><?php echo $s; ?> ★</span>
                        <div class="star-bar-track">
                            <div class="star-bar-fill" style="width: <?php echo $pctStar; ?>%;"></div>
                        </div>
                        <span><?php echo $cntStar; ?></span>
                    </div>
                <?php endfor; ?>
            </div>

            <div class="small text-muted">
                <div>Chỉ khách hàng đã hoàn tất đơn mua sản phẩm này mới có thể đánh giá.</div>
                <div>Lọc nhanh theo mức sao để xem trải nghiệm thực tế.</div>
            </div>
        </div>

        <div class="rev-filter-bar">
            <a href="product.php?id=<?php echo $productId; ?>#reviews" class="rev-filter-btn <?php echo !$selectedStar ? 'active' : ''; ?>">
                Tất cả (<?php echo $totalReviews; ?>)
            </a>
            <?php for ($s = 5; $s >= 1; $s--): ?>
                <a
                    href="product.php?id=<?php echo $productId; ?>&star=<?php echo $s; ?>#reviews"
                    class="rev-filter-btn <?php echo $selectedStar === $s ? 'active' : ''; ?>"
                >
                    <?php echo $s; ?> ★ (<?php echo (int) $starCounts[$s]; ?>)
                </a>
            <?php endfor; ?>
        </div>

        <?php if ($reviewSuccess !== ''): ?>
            <div class="alert alert-success"><?php echo e($reviewSuccess); ?></div>
        <?php endif; ?>
        <?php if ($reviewError !== ''): ?>
            <div class="alert alert-danger"><?php echo e($reviewError); ?></div>
        <?php endif; ?>

        <?php if ($currentUserId): ?>
            <form method="POST" action="product.php?id=<?php echo $productId; ?>#reviews" class="mb-5 p-3 border rounded bg-light">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="submit_review">
                <h5>Viết đánh giá của bạn</h5>

                <div class="mb-3">
                    <label class="form-label fw-bold">Số sao đánh giá</label>
                    <select name="rating" class="form-control" required style="max-width: 240px;">
                        <option value="5" <?php echo $submittedRating === 5 ? 'selected' : ''; ?>>⭐⭐⭐⭐⭐ (5/5 - Rất tốt)</option>
                        <option value="4" <?php echo $submittedRating === 4 ? 'selected' : ''; ?>>⭐⭐⭐⭐ (4/5 - Tốt)</option>
                        <option value="3" <?php echo $submittedRating === 3 ? 'selected' : ''; ?>>⭐⭐⭐ (3/5 - Bình thường)</option>
                        <option value="2" <?php echo $submittedRating === 2 ? 'selected' : ''; ?>>⭐⭐ (2/5 - Tạm được)</option>
                        <option value="1" <?php echo $submittedRating === 1 ? 'selected' : ''; ?>>⭐ (1/5 - Kém)</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Bình luận / Nhận xét</label>
                    <textarea name="comment" class="form-control" rows="3" minlength="3" maxlength="500" placeholder="Chia sẻ trải nghiệm sử dụng sản phẩm..." required><?php echo e($submittedComment); ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Gửi đánh giá</button>
            </form>
        <?php else: ?>
            <p class="text-muted"><a href="login.php">Đăng nhập</a> để gửi đánh giá cho sản phẩm này.</p>
        <?php endif; ?>

        <div class="review-list">
            <?php if (empty($filteredReviews)): ?>
                <p class="text-muted">Chưa có đánh giá nào phù hợp với bộ lọc hiện tại.</p>
            <?php else: ?>
                <?php foreach ($filteredReviews as $rev): ?>
                    <div class="border-bottom py-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <strong><?php echo e($rev['full_name']); ?></strong>
                                <?php if (!empty($rev['order_item_id'])): ?>
                                    <span class="rev-verified-badge">✓ Đã mua hàng</span>
                                <?php endif; ?>
                                <?php if (!empty($rev['variant_name'])): ?>
                                    <small class="text-muted ms-2">Phân loại: <?php echo e($rev['variant_name']); ?></small>
                                <?php endif; ?>
                            </div>
                            <small class="text-muted"><?php echo date('d/m/Y H:i', strtotime($rev['created_at'])); ?></small>
                        </div>
                        <div class="text-warning my-1">
                            <?php echo str_repeat('⭐', (int) $rev['rating']); ?>
                        </div>
                        <p class="mb-0"><?php echo e($rev['comment']); ?></p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

</section>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const variantSelect = document.getElementById('variant_id');

    if (!variantSelect) {
        return;
    }

    const priceElement = document.getElementById('variant-price');
    const stockElement = document.getElementById('variant-stock');
    const skuElement = document.getElementById('variant-sku');

    const quantityInput = document.getElementById('quantity');
    const addButton = document.getElementById('add-cart-button');

    function updateVariant() {

        const option = variantSelect.selectedOptions[0];

        if (!option) {
            return;
        }

        const price = Number(option.dataset.price);
        const stock = Number(option.dataset.stock);
        const sku = option.dataset.sku;

        priceElement.textContent =
            new Intl.NumberFormat('vi-VN').format(price) + '₫';

        skuElement.textContent = sku;
        stockElement.textContent = stock;

        quantityInput.value = 1;
        quantityInput.max = stock;
        quantityInput.disabled = stock < 1;
        addButton.disabled = stock < 1;
    }

    variantSelect.addEventListener('change', updateVariant);
    updateVariant();

});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>