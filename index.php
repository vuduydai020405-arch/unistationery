<?php
require __DIR__ . '/includes/database.php';

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

// Icon đại diện tự động theo tên danh mục
function getCategoryIcon($catName) {
    $name = mb_strtolower($catName, 'UTF-8');
    if (strpos($name, 'bút') !== false) return '🖊️';
    if (strpos($name, 'sổ') !== false || strpos($name, 'giấy') !== false || strpos($name, 'vở') !== false) return '📒';
    if (strpos($name, 'túi') !== false || strpos($name, 'hộp') !== false || strpos($name, 'cặp') !== false) return '🎒';
    if (strpos($name, 'kẹp') !== false || strpos($name, 'file') !== false || strpos($name, 'hồ sơ') !== false) return '🗂️';
    if (strpos($name, 'máy tính') !== false || strpos($name, 'điện tử') !== false) return '🧮';
    if (strpos($name, 'vẽ') !== false || strpos($name, 'màu') !== false) return '🎨';
    return '📐';
}

// Lấy danh mục sản phẩm
$catStmt = $pdo->query("SELECT id, name FROM categories ORDER BY id ASC");
$categories = $catStmt->fetchAll();

// Lấy sản phẩm đang hoạt động, có biến thể đang bán còn hàng và tổng tồn kho
$sql = "
    SELECT
        p.id,
        p.category_id,
        p.name,
        p.description,
        p.image_emoji,
        c.name AS category,
        min_v.min_price AS price,
        COALESCE(stock_agg.total_stock, 0) AS total_stock
    FROM products p
    JOIN categories c ON c.id = p.category_id
    INNER JOIN (
        SELECT product_id, MIN(price) AS min_price
        FROM product_variants
        WHERE status = 'active' AND stock > 0
        GROUP BY product_id
    ) min_v ON min_v.product_id = p.id
    LEFT JOIN (
        SELECT product_id, COALESCE(SUM(stock), 0) AS total_stock
        FROM product_variants
        WHERE status = 'active'
        GROUP BY product_id
    ) stock_agg ON stock_agg.product_id = p.id
    WHERE p.status = 'active'
    ORDER BY p.id ASC
";

$stmt = $pdo->query($sql);
$products = $stmt->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<style>
.uni-home-wrap {
    max-width: 1180px;
    margin: 22px auto 60px;
    padding: 0 16px;
}

/* CỤM BANNER CHÍNH - PHỤ KIỂU SÀN TMĐT */
.promo-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 14px;
    margin-bottom: 22px;
}
.promo-main {
    background: linear-gradient(125deg, #263a29 0%, #3d5a42 55%, #c8815f 140%);
    border-radius: 14px;
    padding: 36px 38px;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: relative;
    overflow: hidden;
    box-shadow: 0 8px 24px rgba(38, 58, 41, 0.14);
}
.promo-main::after {
    content: "";
    position: absolute;
    right: -40px;
    bottom: -50px;
    width: 240px;
    height: 240px;
    background: rgba(255, 255, 255, 0.06);
    border-radius: 50%;
}
.promo-tag {
    display: inline-block;
    background: #f59e0b;
    color: #1e293b;
    font-size: 11.5px;
    font-weight: 800;
    padding: 4px 12px;
    border-radius: 20px;
    letter-spacing: 0.5px;
    margin-bottom: 12px;
    text-transform: uppercase;
}
.promo-main h1 {
    font-size: 29px;
    font-weight: 800;
    line-height: 1.25;
    margin: 0 0 10px;
    color: #ffffff;
}
.promo-main p {
    font-size: 14.5px;
    color: #e2e8f0;
    margin: 0 0 22px;
    max-width: 440px;
    line-height: 1.5;
}
.promo-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #ffffff;
    color: #263a29;
    padding: 10px 22px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 14px;
    text-decoration: none;
    transition: transform 0.2s, box-shadow 0.2s;
}
.promo-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.18);
    color: #c8815f;
}
.promo-visual {
    font-size: 74px;
    filter: drop-shadow(0 10px 14px rgba(0, 0, 0, 0.25));
    z-index: 1;
    user-select: none;
}

.promo-side {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.promo-card-sm {
    flex: 1;
    border-radius: 14px;
    padding: 20px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    text-decoration: none;
    transition: transform 0.2s;
    position: relative;
    overflow: hidden;
}
.promo-card-sm:hover {
    transform: translateY(-2px);
}
.promo-card-sm.amber {
    background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%);
    border: 1px solid #ffcc80;
    color: #7c2d12;
}
.promo-card-sm.mint {
    background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
    border: 1px solid #a7f3d0;
    color: #064e3b;
}
.promo-card-sm h3 {
    font-size: 16px;
    font-weight: 800;
    margin: 0 0 4px;
}
.promo-card-sm span {
    font-size: 12.5px;
    opacity: 0.88;
    display: block;
}
.promo-card-sm .code-pill {
    display: inline-block;
    margin-top: 8px;
    background: rgba(255, 255, 255, 0.85);
    padding: 2px 10px;
    border-radius: 6px;
    font-size: 11.5px;
    font-weight: 700;
    border: 1px dashed currentColor;
}

/* DẢI TIỆN ÍCH NHANH */
.quick-perks {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    background: #ffffff;
    border: 1px solid #ece8e1;
    border-radius: 12px;
    padding: 16px 20px;
    margin-bottom: 24px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
}
.perk-box {
    display: flex;
    align-items: center;
    gap: 12px;
}
.perk-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: #fcf6f0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}
.perk-box strong {
    display: block;
    font-size: 13.5px;
    color: #1e293b;
}
.perk-box small {
    font-size: 12px;
    color: #64748b;
}

/* THANH DANH MỤC LỌC NHANH */
.cat-strip-box {
    background: #ffffff;
    border: 1px solid #ece8e1;
    border-radius: 12px;
    padding: 18px 20px;
    margin-bottom: 26px;
}
.cat-strip-title {
    font-size: 13px;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    margin-bottom: 14px;
}
.cat-list {
    display: flex;
    gap: 12px;
    overflow-x: auto;
    padding-bottom: 4px;
}
.cat-pill {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-width: 108px;
    padding: 12px 14px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #fafaf9;
    cursor: pointer;
    transition: all 0.2s;
    text-align: center;
    font-family: inherit;
}
.cat-pill:hover, .cat-pill.active {
    border-color: #c8815f;
    background: #fff7ed;
    color: #c8815f;
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(200, 129, 95, 0.12);
}
.cat-pill .cat-emoji {
    font-size: 26px;
    margin-bottom: 6px;
}
.cat-pill .cat-name {
    font-size: 13px;
    font-weight: 600;
    color: #334155;
    white-space: nowrap;
}
.cat-pill.active .cat-name {
    color: #c8815f;
}

/* LƯỚI THẺ SẢN PHẨM */
.products-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 18px;
}
.products-header h2 {
    font-size: 22px;
    font-weight: 800;
    color: #1e293b;
    margin: 0;
}
.products-controls {
    display: flex;
    align-items: center;
    gap: 10px;
}
.product-grid-modern {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(215px, 1fr));
    gap: 16px;
}
.p-card {
    background: #ffffff;
    border-radius: 12px;
    border: 1px solid #ece8e1;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
}
.p-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 24px rgba(0, 0, 0, 0.07);
    border-color: #c8815f;
}
.p-thumb {
    position: relative;
    height: 175px;
    background: radial-gradient(circle at center, #ffffff 0%, #f8f5f0 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    overflow: hidden;
}
.p-thumb .emoji-art {
    font-size: 62px;
    transition: transform 0.3s ease;
}
.p-card:hover .p-thumb .emoji-art {
    transform: scale(1.12) rotate(-3deg);
}
.p-badge-mall {
    position: absolute;
    top: 10px;
    left: 10px;
    background: #263a29;
    color: #fff;
    font-size: 10.5px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 4px;
}
.p-badge-stock {
    position: absolute;
    bottom: 8px;
    right: 8px;
    background: rgba(255, 255, 255, 0.9);
    color: #64748b;
    font-size: 11px;
    padding: 2px 8px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
}
.p-body {
    padding: 14px;
    display: flex;
    flex-direction: column;
    flex-grow: 1;
}
.p-cat {
    font-size: 11px;
    color: #c8815f;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-bottom: 4px;
}
.p-title {
    font-size: 14.5px;
    font-weight: 600;
    color: #1e293b;
    margin: 0 0 8px;
    line-height: 1.35;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 39px;
}
.p-title a {
    color: inherit;
    text-decoration: none;
}
.p-title a:hover {
    color: #c8815f;
}
.p-rating {
    font-size: 11.5px;
    color: #64748b;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.p-footer {
    margin-top: auto;
    padding-top: 10px;
    border-top: 1px dashed #ede9e2;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.p-price {
    color: #dc2626;
    font-size: 16.5px;
    font-weight: 800;
}
.p-btn-view {
    background: #fff7ed;
    color: #c8815f;
    border: 1px solid #fed7aa;
    padding: 5px 12px;
    border-radius: 6px;
    font-size: 12.5px;
    font-weight: 700;
    text-decoration: none;
    transition: all 0.2s;
}
.p-btn-view:hover {
    background: #c8815f;
    color: #ffffff;
    border-color: #c8815f;
}

@media (max-width: 860px) {
    .promo-grid { grid-template-columns: 1fr; }
    .quick-perks { grid-template-columns: repeat(2, 1fr); }
}
</style>

<div class="uni-home-wrap">

    <!-- 1. CỤM BANNER KHUYẾN MÃI (1 CHÍNH - 2 PHỤ) -->
    <section class="promo-grid">
        <div class="promo-main">
            <div>
                <span class="promo-tag">🎉 MÙA TỰU TRƯỜNG 2026</span>
                <h1>Góc học tập chuẩn gu,<br>Ưu đãi tới 20% mỗi ngày</h1>
                <p>Đầy đủ bút viết, sổ tay, dụng cụ học tập chính hãng cho sinh viên. Thanh toán QR tự động xác nhận chỉ trong 3 giây.</p>
                <a href="#products" class="promo-btn">Mua sắm ngay →</a>
            </div>
            <div class="promo-visual" aria-hidden="true">🎒📚✏️</div>
        </div>

        <div class="promo-side">
            <a href="cart.php" class="promo-card-sm amber">
                <div>
                    <h3>Voucher Tân Sinh Viên</h3>
                    <span>Giảm trực tiếp 10.000₫ cho mọi đơn</span>
                    <span class="code-pill">Mã: UNILETOWIN</span>
                </div>
                <div style="font-size: 40px;">🎟️</div>
            </a>

            <a href="cart.php" class="promo-card-sm mint">
                <div>
                    <h3>Siêu Sale Văn Phòng Phẩm</h3>
                    <span>Giảm ngay 20% toàn bộ giỏ hàng</span>
                    <span class="code-pill">Mã: UNISALE20</span>
                </div>
                <div style="font-size: 40px;">⚡</div>
            </a>
        </div>
    </section>

    <!-- 2. DẢI TIỆN ÍCH CAM KẾT -->
    <section class="quick-perks">
        <div class="perk-box">
            <div class="perk-icon">🛡️</div>
            <div><strong>Hàng chính hãng 100%</strong><small>Tuyển chọn cho sinh viên</small></div>
        </div>
        <div class="perk-box">
            <div class="perk-icon">⚡</div>
            <div><strong>Thanh toán QR 3 giây</strong><small>Hỗ trợ MoMo & VNPAY-QR</small></div>
        </div>
        <div class="perk-box">
            <div class="perk-icon">🎟️</div>
            <div><strong>Kho Voucher ngập tràn</strong><small>Áp mã trực tiếp tại giỏ</small></div>
        </div>
        <div class="perk-box">
            <div class="perk-icon">🚚</div>
            <div><strong>Giao nhanh nội thành</strong><small>Đóng gói chống sốc kỹ</small></div>
        </div>
    </section>

    <!-- 3. DANH MỤC SẢN PHẨM LỌC NHANH -->
    <section class="cat-strip-box">
        <div class="cat-strip-title">📂 Danh mục sản phẩm</div>
        <div class="cat-list">
            <button type="button" class="cat-pill active" onclick="filterCategory('all', this)">
                <span class="cat-emoji">✨</span>
                <span class="cat-name">Tất cả (<?php echo count($products); ?>)</span>
            </button>
            <?php foreach ($categories as $cat): ?>
                <button type="button" class="cat-pill" onclick="filterCategory('<?php echo (int) $cat['id']; ?>', this)">
                    <span class="cat-emoji"><?php echo getCategoryIcon($cat['name']); ?></span>
                    <span class="cat-name"><?php echo e($cat['name']); ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 4. DANH SÁCH SẢN PHẨM NỔI BẬT -->
    <section id="products">
        <div class="products-header">
            <h2>🔥 Gợi ý hôm nay</h2>
            <div class="products-controls">
                <select id="sort-products" class="form-select form-select-sm" style="width: auto;" onchange="sortProducts(this.value)">
                    <option value="default">Sắp xếp: Mặc định</option>
                    <option value="price-asc">Giá: Thấp đến cao</option>
                    <option value="price-desc">Giá: Cao đến thấp</option>
                </select>
                <span id="product-counter" style="background: #f1f5f9; color: #475569; padding: 5px 14px; border-radius: 20px; font-size: 13px; font-weight: 600;">
                    Hiển thị <?php echo count($products); ?> sản phẩm
                </span>
            </div>
        </div>

        <div class="product-grid-modern" id="product-grid">
            <?php foreach ($products as $product):
                $soldFake = 35 + ((int) $product['id'] * 17) % 180;
                $priceVal = (float) $product['price'];
                $pid = (int) $product['id'];
            ?>
                <article
                    class="p-card"
                    data-category="<?php echo (int) $product['category_id']; ?>"
                    data-price="<?php echo e($priceVal); ?>"
                    data-id="<?php echo $pid; ?>"
                >
                    <a href="product.php?id=<?php echo $pid; ?>" class="p-thumb">
                        <span class="p-badge-mall">UniMall</span>
                        <span class="emoji-art"><?php echo e($product['image_emoji']); ?></span>
                        <span class="p-badge-stock">Còn <?php echo (int) $product['total_stock']; ?></span>
                    </a>

                    <div class="p-body">
                        <span class="p-cat"><?php echo e($product['category']); ?></span>
                        <h3 class="p-title">
                            <a href="product.php?id=<?php echo $pid; ?>"><?php echo e($product['name']); ?></a>
                        </h3>

                        <div class="p-rating">
                            <span style="color: #f59e0b;">★★★★★</span>
                            <span>4.9</span>
                            <span>•</span>
                            <span>Đã bán <?php echo $soldFake; ?></span>
                        </div>

                        <div class="p-footer">
                            <span class="p-price"><?php echo number_format($priceVal, 0, ',', '.'); ?>₫</span>
                            <a href="product.php?id=<?php echo $pid; ?>" class="p-btn-view">Chọn mua</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (count($products) === 0): ?>
            <div style="text-align: center; padding: 40px; background: #fff; border-radius: 12px; color: #64748b; border: 1px solid #ece8e1;">
                Hiện chưa có sản phẩm nào còn hàng.
            </div>
        <?php endif; ?>
    </section>

</div>

<script>
function filterCategory(catId, el) {
    document.querySelectorAll('.cat-pill').forEach(btn => btn.classList.remove('active'));
    el.classList.add('active');

    const cards = document.querySelectorAll('#product-grid .p-card');
    let visibleCount = 0;

    cards.forEach(card => {
        if (catId === 'all' || card.getAttribute('data-category') === catId) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    document.getElementById('product-counter').textContent = 'Hiển thị ' + visibleCount + ' sản phẩm';
}

function sortProducts(mode) {
    const grid = document.getElementById('product-grid');
    if (!grid) return;
    const cards = Array.from(grid.querySelectorAll('.p-card'));

    cards.sort((a, b) => {
        const priceA = parseFloat(a.getAttribute('data-price')) || 0;
        const priceB = parseFloat(b.getAttribute('data-price')) || 0;
        const idA = parseInt(a.getAttribute('data-id'), 10) || 0;
        const idB = parseInt(b.getAttribute('data-id'), 10) || 0;

        if (mode === 'price-asc') return priceA - priceB;
        if (mode === 'price-desc') return priceB - priceA;
        return idA - idB;
    });

    cards.forEach(card => grid.appendChild(card));
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>