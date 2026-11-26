<?php
// Khởi tạo session nếu chưa được khởi tạo
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Tính tổng số lượng sản phẩm trong giỏ hàng
$headerCartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $cartEntry) {
        if (is_array($cartEntry)) {
            $headerCartCount += max(0, (int) ($cartEntry['quantity'] ?? $cartEntry['qty'] ?? 0));
        } else {
            $headerCartCount += max(0, (int) $cartEntry);
        }
    }
}

$headerRole = (string) ($_SESSION['user_role'] ?? 'customer');
$headerDisplayName = (string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? 'Người dùng');
$headerSearchQuery = trim((string) ($_GET['q'] ?? ''));
$gaMeasurementId = defined('GA_MEASUREMENT_ID') ? (string) GA_MEASUREMENT_ID : '';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>UniStationery - Văn phòng phẩm cho sinh viên</title>

    <meta name="description" content="Khám phá văn phòng phẩm, sổ tay, bút viết và combo học tập tại UniStationery.">
    <meta name="robots" content="index, follow">
    <meta property="og:title" content="UniStationery - Văn phòng phẩm cho sinh viên">
    <meta property="og:description" content="Cửa hàng văn phòng phẩm trực tuyến dành cho sinh viên: sổ tay, bút viết, giấy note và combo học tập.">
    <meta property="og:type" content="website">

    <link rel="stylesheet" href="assets/css/style.css">

    <?php if ($gaMeasurementId !== ''): ?>
        <!-- Google Analytics 4 (Đo lường truy cập) -->
        <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo htmlspecialchars($gaMeasurementId, ENT_QUOTES, 'UTF-8'); ?>"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '<?php echo htmlspecialchars($gaMeasurementId, ENT_QUOTES, 'UTF-8'); ?>');
        </script>
    <?php endif; ?>
</head>

<body>

<style>
.site-header {
    background: #ffffff;
    border-bottom: 1px solid #e5e7eb;
    position: sticky;
    top: 0;
    z-index: 100;
}
.site-header .header-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 64px;
    flex-wrap: nowrap;
}
.site-header .logo {
    font-size: 20px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
}
.site-header .navbar {
    display: flex;
    align-items: center;
    flex: 1;
    justify-content: flex-end;
    min-width: 0;
}
.site-header .nav-links {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: nowrap;
    width: 100%;
}
.site-header .nav-links a,
.site-header .welcome-user {
    font-size: 13px;
    white-space: nowrap;
    text-decoration: none;
    line-height: 1.2;
}
.site-header .cart-badge {
    display: inline-block;
    background: #e67e22;
    color: #ffffff;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 999px;
    margin-left: 2px;
    vertical-align: middle;
}
.site-header .header-search {
    display: inline-flex;
    align-items: center;
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 18px;
    padding: 3px 8px;
    width: 155px;
    flex-shrink: 1;
}
.site-header .header-search input {
    border: none;
    outline: none;
    font-size: 12.5px;
    width: 100%;
    background: transparent;
    padding: 2px 0;
    min-width: 0;
}
.site-header .header-search button {
    background: none;
    border: none;
    cursor: pointer;
    font-size: 13px;
    padding: 0 0 0 4px;
    line-height: 1;
}
.site-header .nav-account {
    padding: 6px 10px;
    border-radius: 6px;
    background: #f1f5f9;
    font-weight: 600;
}
.site-header .nav-account:hover {
    background: #e2e8f0;
}
@media (max-width: 1240px) {
    .site-header .header-content,
    .site-header .nav-links {
        flex-wrap: wrap;
        justify-content: center;
    }
    .site-header .header-search {
        width: 180px;
    }
}
</style>

<header class="site-header">
    <div class="container header-content">

        <!-- Logo -->
        <a class="logo" href="index.php">
            Uni<span>Stationery</span>
        </a>

        <!-- Thanh điều hướng -->
        <nav class="navbar">
            <div class="nav-links">

                <a href="index.php">Trang chủ</a>

                <?php if ($headerRole !== 'admin'): ?>
                    <a href="index.php#products">Sản phẩm</a>

                    <!-- Form tìm kiếm nhanh trên header -->
                    <form action="search.php" method="GET" class="header-search">
                        <input
                            type="search"
                            name="q"
                            placeholder="Tìm sản phẩm..."
                            value="<?php echo htmlspecialchars($headerSearchQuery, ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                        <button type="submit" title="Tìm kiếm">🔍</button>
                    </form>

                    <a href="cart.php">
                        Giỏ hàng 🛒<?php if ($headerCartCount > 0): ?><span class="cart-badge"><?php echo (int) $headerCartCount; ?></span><?php endif; ?>
                    </a>

                    <a href="wishlist.php">❤️ Yêu thích</a>
                    <a href="support.php">CSKH</a>
                <?php endif; ?>

                <?php if (isset($_SESSION['user_id'])): ?>

                    <!-- Menu dành cho Khách hàng -->
                    <?php if ($headerRole === 'customer'): ?>
                        <a href="my_orders.php">Đơn của tôi</a>
                    <?php endif; ?>

                    <!-- Chức năng dành riêng cho Nhân viên (Staff) -->
                    <?php if ($headerRole === 'staff'): ?>
                        <a href="staff_dashboard.php">Tổng quan NV</a>
                        <a href="admin.php">Xử lý đơn</a>
                    <?php endif; ?>

                    <!-- Chức năng dành riêng cho Admin -->
                    <?php if ($headerRole === 'admin'): ?>
                        <a href="admin_dashboard.php">Thống kê</a>
                        <a href="admin.php">Đơn hàng</a>
                        <a href="admin_products.php">Sản phẩm</a>
                        <a href="admin_coupons.php">Mã giảm giá</a>
                        <a href="admin_customers.php">Khách hàng</a>
                        <a href="admin_staff.php">Nhân viên</a>
                    <?php endif; ?>

                    <!-- Thông tin tài khoản -->
                    <a href="profile.php" class="welcome-user" title="Quản lý tài khoản &amp; sổ địa chỉ">
                        <?php echo htmlspecialchars($headerDisplayName, ENT_QUOTES, 'UTF-8'); ?>
                        <?php if ($headerRole === 'admin'): ?>
                            <strong>(Admin)</strong>
                        <?php elseif ($headerRole === 'staff'): ?>
                            <strong>(NV)</strong>
                        <?php endif; ?>
                    </a>

                    <a href="logout.php" class="nav-account">
                        Đăng xuất
                    </a>

                <?php else: ?>

                    <a href="login.php" class="nav-account">
                        Đăng nhập
                    </a>

                    <a href="register.php" class="nav-account">
                        Đăng ký
                    </a>

                <?php endif; ?>

            </div>
        </nav>

    </div>
</header>

<main>