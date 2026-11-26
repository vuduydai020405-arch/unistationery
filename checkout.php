<?php
/**
 * UC04 - Đặt hàng | UC05 - Áp dụng mã giảm giá | UC06 - Khởi tạo thanh toán trực tuyến | SCR05
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/database.php';

// Khóa ký chữ ký nội bộ cho luồng sandbox (nên đưa vào biến môi trường khi triển khai thật)
$gatewaySecret = getenv('GATEWAY_SANDBOX_SECRET') ?: 'UNISTATIONERY_SANDBOX_SECRET_2026';

function cartItemQty($raw): int {
    if (is_array($raw)) {
        return (int) ($raw['quantity'] ?? $raw['qty'] ?? 0);
    }
    return (int) $raw;
}

$cart = $_SESSION['cart'] ?? [];

if (empty($cart) || !is_array($cart)) {
    header('Location: cart.php');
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

function paymentMethodLabel(string $method, float $totalAmount): string {
    if ($totalAmount <= 0) {
        return 'Đơn hàng 0đ (Đã xác nhận)';
    }
    if ($method === 'BANK_TRANSFER') {
        return 'Ví điện tử MoMo (QR / Sandbox)';
    }
    if ($method === 'VNPAY') {
        return 'Cổng thanh toán VNPAY-QR (Sandbox)';
    }
    return 'Thanh toán khi nhận hàng (COD)';
}

$sessionCouponRaw = $_SESSION['applied_coupon'] ?? '';
$sessionCouponCode = is_array($sessionCouponRaw)
    ? trim((string) ($sessionCouponRaw['code'] ?? ''))
    : trim((string) $sessionCouponRaw);

$error = '';
$success = false;
$orderId = null;
$totalAmount = 0;
$discountAmount = 0;
$appliedCouponCode = '';
$submittedPaymentMethod = 'COD';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $recipientName          = trim((string) ($_POST['recipient_name'] ?? ''));
    $phone                  = trim((string) ($_POST['phone'] ?? ''));
    $address                = trim((string) ($_POST['address'] ?? ''));
    $note                   = trim((string) ($_POST['note'] ?? ''));
    $couponCodeInput        = $sessionCouponCode;
    $paymentMethod          = (string) ($_POST['payment_method'] ?? 'COD');
    $submittedPaymentMethod = $paymentMethod;
    $csrfToken              = (string) ($_POST['csrf_token'] ?? '');
    $agreedTerms            = isset($_POST['agree_terms']) && $_POST['agree_terms'] === '1';

    $nameLen = function_exists('mb_strlen') ? mb_strlen($recipientName, 'UTF-8') : strlen($recipientName);
    $addrLen = function_exists('mb_strlen') ? mb_strlen($address, 'UTF-8') : strlen($address);

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif (!$agreedTerms) {
        $error = 'Vui lòng xác nhận đồng ý với Điều khoản sử dụng và Chính sách bảo vệ dữ liệu cá nhân trước khi đặt hàng.';
    } elseif ($recipientName === '' || $nameLen < 2 || $nameLen > 120) {
        $error = 'Họ và tên người nhận phải có từ 2 đến 120 ký tự.';
    } elseif (preg_match('/^[\d\s\p{P}\p{S}]+$/u', $recipientName)) {
        $error = 'Họ và tên người nhận không hợp lệ.';
    } elseif ($phone === '' || !preg_match('/^0?[0-9+\-\s]{9,15}$/', $phone)) {
        $error = 'Số điện thoại không hợp lệ (cần từ 9–15 chữ số).';
    } elseif ($address === '' || $addrLen < 5 || $addrLen > 255) {
        $error = 'Vui lòng nhập địa chỉ nhận hàng chi tiết (tối thiểu 5 ký tự).';
    } elseif (!in_array($paymentMethod, ['COD', 'BANK_TRANSFER', 'VNPAY'], true)) {
        $error = 'Phương thức thanh toán không hợp lệ.';
    } else {
        try {
            $pdo->beginTransaction();

            $items = [];
            $subtotalAmount = 0;

            foreach ($cart as $variantId => $rawQty) {
                $variantId = (int) $variantId;
                $quantity  = cartItemQty($rawQty);

                if ($variantId <= 0 || $quantity <= 0) {
                    throw new Exception('Thông tin sản phẩm trong giỏ hàng không hợp lệ.');
                }

                $stmt = $pdo->prepare("
                    SELECT
                        pv.id, pv.sku, pv.variant_name, pv.price, pv.stock,
                        pv.status AS variant_status, p.status AS product_status, p.name AS product_name
                    FROM product_variants pv
                    JOIN products p ON pv.product_id = p.id
                    WHERE pv.id = ?
                    FOR UPDATE
                ");
                $stmt->execute([$variantId]);
                $product = $stmt->fetch();

                if (!$product) {
                    throw new Exception('Có sản phẩm không còn tồn tại.');
                }

                if ($product['variant_status'] !== 'active' || $product['product_status'] !== 'active') {
                    throw new Exception('Sản phẩm "' . $product['product_name'] . '" hiện không còn được bán.');
                }

                if ((int) $product['stock'] < $quantity) {
                    throw new Exception('Sản phẩm "' . $product['product_name'] . ' - ' . $product['variant_name'] . '" không đủ số lượng tồn kho.');
                }

                $itemSubtotal = (float) $product['price'] * $quantity;
                $subtotalAmount += $itemSubtotal;

                $items[] = [
                    'variant_id'   => $variantId,
                    'product_name' => $product['product_name'],
                    'variant_name' => $product['variant_name'],
                    'sku'          => $product['sku'],
                    'price'        => $product['price'],
                    'quantity'     => $quantity,
                    'subtotal'     => $itemSubtotal
                ];
            }

            $totalAmount = $subtotalAmount;
            $validCouponId = null;

            if ($couponCodeInput !== '') {
                $couponStmt = $pdo->prepare("SELECT * FROM coupons WHERE code = ? AND status = 'active' LIMIT 1 FOR UPDATE");
                $couponStmt->execute([$couponCodeInput]);
                $coupon = $couponStmt->fetch();

                if (!$coupon) {
                    unset($_SESSION['applied_coupon']);
                    throw new Exception('Mã giảm giá "' . $couponCodeInput . '" không tồn tại hoặc đã hết hiệu lực.');
                }

                if (!empty($coupon['expires_at']) && strtotime((string) $coupon['expires_at']) < time()) {
                    throw new Exception('Mã giảm giá "' . $couponCodeInput . '" đã hết hạn sử dụng.');
                }

                $usageLimit = (int) ($coupon['usage_limit'] ?? 0);
                $usedCount  = (int) ($coupon['used_count'] ?? 0);
                if ($usageLimit > 0 && $usedCount >= $usageLimit) {
                    throw new Exception('Mã giảm giá "' . $couponCodeInput . '" đã hết lượt sử dụng.');
                }

                $minOrder = isset($coupon['min_order']) && (float) $coupon['min_order'] > 0
                    ? (float) $coupon['min_order']
                    : (isset($coupon['min_order_amount']) ? (float) $coupon['min_order_amount'] : 0.0);

                if ($subtotalAmount < $minOrder) {
                    throw new Exception('Đơn hàng chưa đạt giá trị tối thiểu (' . number_format($minOrder, 0, ',', '.') . 'đ) để dùng mã ' . $couponCodeInput . '.');
                }

                $discountType  = $coupon['discount_type'] ?? 'percent';
                $discountValue = (float) ($coupon['discount_value'] ?? $coupon['discount_percent'] ?? 0);

                if ($discountType === 'fixed') {
                    $discountAmount = $discountValue;
                } else {
                    $discountAmount = ($subtotalAmount * $discountValue) / 100;
                }

                if ($discountAmount > $totalAmount) {
                    $discountAmount = $totalAmount;
                }

                $totalAmount = max(0, $totalAmount - $discountAmount);
                $validCouponId = (int) $coupon['id'];
                $appliedCouponCode = (string) $coupon['code'];
                $note = trim("Mã giảm giá: {$appliedCouponCode} (-" . number_format($discountAmount, 0, ',', '.') . "đ). " . $note);
            }

            $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
            $initialStatus = ($totalAmount <= 0) ? 'confirmed' : 'pending';

            $orderStmt = $pdo->prepare("
                INSERT INTO orders (
                    user_id, recipient_name, phone, address, discount_amount, note, total_amount, payment_method, status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $orderStmt->execute([
                $userId,
                $recipientName,
                $phone,
                $address,
                $discountAmount,
                $note,
                $totalAmount,
                $paymentMethod,
                $initialStatus
            ]);

            $orderId = (int) $pdo->lastInsertId();

            // Ghi lịch sử vòng đời đơn hàng (order_status_logs)
            try {
                $logStmt = $pdo->prepare("
                    INSERT INTO order_status_logs (order_id, old_status, new_status, changed_by, note)
                    VALUES (?, NULL, ?, ?, ?)
                ");
                $logStmt->execute([
                    $orderId,
                    $initialStatus,
                    $userId,
                    'Khách hàng tạo đơn hàng (' . paymentMethodLabel($paymentMethod, (float) $totalAmount) . ')'
                ]);
            } catch (Throwable $ignore) {}

            $insertItem = $pdo->prepare("
                INSERT INTO order_items (
                    order_id, product_variant_id, product_name, variant_name, sku, unit_price, quantity, subtotal
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $updateStock = $pdo->prepare("
                UPDATE product_variants
                SET stock = stock - ?
                WHERE id = ? AND stock >= ?
            ");

            foreach ($items as $item) {
                $insertItem->execute([
                    $orderId,
                    $item['variant_id'],
                    $item['product_name'],
                    $item['variant_name'],
                    $item['sku'],
                    $item['price'],
                    $item['quantity'],
                    $item['subtotal']
                ]);

                $updateStock->execute([
                    $item['quantity'],
                    $item['variant_id'],
                    $item['quantity']
                ]);

                if ($updateStock->rowCount() !== 1) {
                    throw new Exception('Không thể cập nhật tồn kho. Vui lòng thử lại.');
                }
            }

            if ($validCouponId) {
                try {
                    $updateCoupon = $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?");
                    $updateCoupon->execute([$validCouponId]);
                } catch (Throwable $ignore) {}
            }

            // Tạo giao dịch thanh toán nếu chọn cổng trực tuyến & tổng tiền > 0
            $txnRef = null;
            if ($totalAmount > 0 && in_array($paymentMethod, ['BANK_TRANSFER', 'VNPAY'], true)) {
                $txnRef = 'UNI' . $orderId . '_' . strtoupper(bin2hex(random_bytes(4)));
                try {
                    $ptStmt = $pdo->prepare("
                        INSERT INTO payment_transactions (
                            order_id, txn_ref, payment_method, amount, status, signature_valid
                        )
                        VALUES (?, ?, ?, ?, 'pending', 1)
                    ");
                    $ptStmt->execute([$orderId, $txnRef, $paymentMethod, $totalAmount]);
                } catch (Throwable $ignore) {}
            }

            $pdo->commit();

            unset($_SESSION['cart']);
            unset($_SESSION['applied_coupon']);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            if ($totalAmount > 0 && $txnRef !== null) {
                $amountStr = number_format((float) $totalAmount, 2, '.', '');
                $sig = hash_hmac('sha256', $orderId . '|' . $txnRef . '|' . $amountStr . '|' . $paymentMethod, $gatewaySecret);
                $targetGateway = ($paymentMethod === 'BANK_TRANSFER') ? 'momo_sandbox.php' : 'vnpay_sandbox.php';
                header(
                    "Location: {$targetGateway}?order_id={$orderId}&txn_ref=" . urlencode($txnRef)
                    . "&amount=" . urlencode($amountStr) . "&sig=" . urlencode($sig)
                );
                exit;
            }

            $success = true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $error = $exception instanceof PDOException
                ? 'Đã xảy ra lỗi khi lưu đơn hàng. Vui lòng thử lại.'
                : $exception->getMessage();
        }
    }
}

$prefill = $_SESSION['checkout_prefill'] ?? [];
$defaultName    = (string) ($prefill['full_name'] ?? ($_SESSION['user_name'] ?? ''));
$defaultPhone   = (string) ($prefill['phone'] ?? '');
$defaultAddress = (string) ($prefill['address'] ?? '');
$savedAddresses = [];

if (!$success && !empty($_SESSION['user_id'])) {
    try {
        $addrStmt = $pdo->prepare("SELECT id, recipient_name, phone, address FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC");
        $addrStmt->execute([(int) $_SESSION['user_id']]);
        $savedAddresses = $addrStmt->fetchAll();

        if ($defaultPhone === '' || $defaultAddress === '') {
            if (!empty($savedAddresses)) {
                if ($defaultName === '') {
                    $defaultName = (string) $savedAddresses[0]['recipient_name'];
                }
                if ($defaultPhone === '') {
                    $defaultPhone = (string) $savedAddresses[0]['phone'];
                }
                if ($defaultAddress === '') {
                    $defaultAddress = (string) $savedAddresses[0]['address'];
                }
            } else {
                $prevStmt = $pdo->prepare("
                    SELECT recipient_name, phone, address
                    FROM orders
                    WHERE user_id = ?
                    ORDER BY created_at DESC, id DESC
                    LIMIT 1
                ");
                $prevStmt->execute([(int) $_SESSION['user_id']]);
                $prevOrder = $prevStmt->fetch();
                if ($prevOrder) {
                    if ($defaultName === '' && !empty($prevOrder['recipient_name'])) {
                        $defaultName = (string) $prevOrder['recipient_name'];
                    }
                    if ($defaultPhone === '') {
                        $defaultPhone = (string) ($prevOrder['phone'] ?? '');
                    }
                    if ($defaultAddress === '') {
                        $defaultAddress = (string) ($prevOrder['address'] ?? '');
                    }
                }
            }
        }
    } catch (Throwable $ignore) {}
}

$cartItems = [];
$subtotalDisplay = 0;
$discountDisplay = 0;
$finalTotalDisplay = 0;
$activeCouponInfo = null;

if (!$success) {
    $cart = $_SESSION['cart'] ?? [];
    foreach ($cart as $variantId => $rawQty) {
        $qty = cartItemQty($rawQty);
        if ((int) $variantId <= 0 || $qty <= 0) {
            continue;
        }

        $stmt = $pdo->prepare("
            SELECT pv.id, pv.sku, pv.variant_name, pv.price, pv.stock, p.name AS product_name, p.image_emoji
            FROM product_variants pv
            JOIN products p ON pv.product_id = p.id
            WHERE pv.id = ?
        ");
        $stmt->execute([(int) $variantId]);
        $product = $stmt->fetch();

        if ($product) {
            $product['quantity'] = $qty;
            $product['subtotal'] = (float) $product['price'] * $qty;
            $cartItems[] = $product;
            $subtotalDisplay += $product['subtotal'];
        }
    }

    $finalTotalDisplay = $subtotalDisplay;

    if ($sessionCouponCode !== '' && $subtotalDisplay > 0) {
        $cStmt = $pdo->prepare("SELECT * FROM coupons WHERE code = ? AND status = 'active' LIMIT 1");
        $cStmt->execute([$sessionCouponCode]);
        $cRow = $cStmt->fetch();

        if ($cRow) {
            $minOrder = isset($cRow['min_order']) && (float) $cRow['min_order'] > 0
                ? (float) $cRow['min_order']
                : (isset($cRow['min_order_amount']) ? (float) $cRow['min_order_amount'] : 0.0);

            if ($subtotalDisplay >= $minOrder) {
                $activeCouponInfo = $cRow;
                $discountType  = $cRow['discount_type'] ?? 'percent';
                $discountValue = (float) ($cRow['discount_value'] ?? $cRow['discount_percent'] ?? 0);

                if ($discountType === 'fixed') {
                    $discountDisplay = $discountValue;
                } else {
                    $discountDisplay = ($subtotalDisplay * $discountValue) / 100;
                }

                if ($discountDisplay > $subtotalDisplay) {
                    $discountDisplay = $subtotalDisplay;
                }
                $finalTotalDisplay = max(0, $subtotalDisplay - $discountDisplay);
            }
        }
    }
}

require_once 'includes/header.php';
?>

<style>
.payment-option-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    margin-bottom: 10px;
    cursor: pointer;
    transition: all 0.2s;
    background: #fff;
}
.payment-option-row:hover {
    border-color: #6b4423;
    background: #fcf9f6;
}
.payment-option-row input[type="radio"] {
    width: 18px !important;
    height: 18px !important;
    margin: 0 !important;
    flex-shrink: 0;
    cursor: pointer;
}
.payment-option-row span {
    font-weight: 500;
    color: #1e293b;
}
.summary-box {
    background: #fcf9f6;
    border: 1px solid #eadfd5;
    border-radius: 10px;
    padding: 16px 20px;
    margin: 18px 0 24px;
}
.summary-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
    font-size: 0.98rem;
}
.summary-line.total {
    border-top: 1px dashed #d6c5b3;
    padding-top: 10px;
    margin-top: 8px;
    margin-bottom: 0;
    font-size: 1.2rem;
    font-weight: 700;
    color: #1e293b;
}
.coupon-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #dcfce7;
    color: #15803d;
    border: 1px solid #86efac;
    padding: 3px 10px;
    border-radius: 6px;
    font-weight: 600;
    font-size: 0.9rem;
}
.legal-consent-box {
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 12px 14px;
    margin-bottom: 16px;
    font-size: 0.9rem;
}
</style>

<section class="container account-section my-4">
    <?php if ($success): ?>
        <div class="account-card p-4 bg-white shadow-sm rounded text-center" style="max-width: 580px; margin: 30px auto;">
            <div style="font-size: 3rem; margin-bottom: 10px;">🎉</div>
            <h2 style="color: #15803d;">Đặt hàng thành công!</h2>
            <p>Cảm ơn bạn đã mua hàng tại UniStationery.</p>
            <div style="background: #f8fafc; padding: 15px; border-radius: 8px; text-align: left; margin: 20px 0; border: 1px solid #e2e8f0; line-height: 1.8;">
                <div><strong>Mã đơn hàng:</strong> #<?php echo e($orderId); ?></div>
                <?php if ($appliedCouponCode !== ''): ?>
                    <div><strong>Mã giảm giá đã áp dụng:</strong> <span class="coupon-tag"><?php echo e($appliedCouponCode); ?> (-<?php echo number_format($discountAmount, 0, ',', '.'); ?>đ)</span></div>
                <?php endif; ?>
                <div><strong>Phương thức thanh toán:</strong> <?php echo e(paymentMethodLabel($submittedPaymentMethod, (float) $totalAmount)); ?></div>
                <div><strong>Tổng tiền thanh toán:</strong> <strong style="color: #dc2626;"><?php echo number_format($totalAmount, 0, ',', '.'); ?>đ</strong></div>
            </div>

            <div class="mt-4">
                <a href="my_orders.php?id=<?php echo (int) $orderId; ?>" class="btn btn-primary me-2">Xem chi tiết đơn hàng</a>
                <a href="index.php" class="btn btn-outline-secondary">Tiếp tục mua sắm</a>
            </div>
        </div>
    <?php else: ?>
        <div class="account-card p-4 bg-white shadow-sm rounded checkout-card">
            <h2>Thông tin đặt hàng</h2>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger mt-3" style="background:#fee2e2; color:#b91c1c; padding:12px; border-radius:8px; margin-top:12px;"><?php echo e($error); ?></div>
            <?php endif; ?>

            <h3 class="mt-4">Sản phẩm trong đơn hàng</h3>
            <div class="table-responsive">
                <?php foreach ($cartItems as $item): ?>
                    <div class="checkout-item d-flex justify-content-between align-items-center border-bottom py-2" style="display:flex; justify-content:space-between; align-items:center; padding:10px 0; border-bottom:1px solid #eee;">
                        <span>
                            <?php echo e($item['image_emoji'] ?? '📦'); ?>
                            <strong><?php echo e($item['product_name']); ?></strong>
                            <?php echo e($item['variant_name']); ?> (x<?php echo e($item['quantity']); ?>)
                            <br><small style="color:#64748b;">Mã SKU: <?php echo e($item['sku']); ?></small>
                        </span>
                        <strong><?php echo number_format($item['subtotal'], 0, ',', '.'); ?>đ</strong>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="summary-box">
                <div class="summary-line">
                    <span>Tạm tính tiền hàng:</span>
                    <strong><?php echo number_format($subtotalDisplay, 0, ',', '.'); ?>đ</strong>
                </div>

                <?php if ($activeCouponInfo): ?>
                    <div class="summary-line">
                        <span>
                            Mã ưu đãi: <span class="coupon-tag">🎟️ <?php echo e($activeCouponInfo['code']); ?></span>
                            <a href="cart.php" style="font-size: 0.85rem; color: #6b4423; margin-left: 8px; text-decoration: underline;">Đổi mã khác</a>
                        </span>
                        <strong style="color: #15803d;">-<?php echo number_format($discountDisplay, 0, ',', '.'); ?>đ</strong>
                    </div>
                <?php else: ?>
                    <div class="summary-line" style="font-size: 0.9rem; color: #64748b;">
                        <span>Mã giảm giá: Chưa áp dụng</span>
                        <a href="cart.php" style="color: #6b4423; text-decoration: underline;">← Quay lại giỏ hàng để chọn mã</a>
                    </div>
                <?php endif; ?>

                <div class="summary-line total">
                    <span>Tổng tiền thanh toán:</span>
                    <span style="color: #dc2626;"><?php echo number_format($finalTotalDisplay, 0, ',', '.'); ?>đ</span>
                </div>
            </div>

            <?php if (!empty($savedAddresses)): ?>
                <div class="mb-3 p-3 bg-light rounded border">
                    <label for="saved_address_select" class="form-label fw-bold">Chọn nhanh từ sổ địa chỉ đã lưu</label>
                    <select id="saved_address_select" class="form-control">
                        <option value="">-- Nhập thủ công hoặc chọn địa chỉ --</option>
                        <?php foreach ($savedAddresses as $sa): ?>
                            <option
                                value="<?php echo (int) $sa['id']; ?>"
                                data-name="<?php echo e($sa['recipient_name']); ?>"
                                data-phone="<?php echo e($sa['phone']); ?>"
                                data-address="<?php echo e($sa['address']); ?>"
                            >
                                <?php echo e($sa['recipient_name']); ?> - <?php echo e($sa['phone']); ?> (<?php echo e($sa['address']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <form method="POST" action="checkout.php">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">

                <div class="mb-3">
                    <label class="form-label">Họ và tên người nhận</label>
                    <input type="text" class="form-control" id="checkout_recipient_name" name="recipient_name" minlength="2" maxlength="120" required
                           value="<?php echo e($_POST['recipient_name'] ?? $defaultName); ?>" placeholder="Nhập họ và tên">
                </div>

                <div class="mb-3">
                    <label class="form-label">Số điện thoại</label>
                    <input type="tel" class="form-control" id="checkout_phone" name="phone" minlength="9" maxlength="15" required
                           value="<?php echo e($_POST['phone'] ?? $defaultPhone); ?>" placeholder="Nhập số điện thoại">
                </div>

                <div class="mb-3">
                    <label class="form-label">Địa chỉ nhận hàng</label>
                    <textarea class="form-control" id="checkout_address" name="address" rows="3" minlength="5" maxlength="255" required placeholder="Nhập địa chỉ nhận hàng"><?php echo e($_POST['address'] ?? $defaultAddress); ?></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold d-block mb-2">Phương thức thanh toán</label>

                    <label class="payment-option-row" for="cod">
                        <input type="radio" name="payment_method" id="cod" value="COD" <?php echo (!isset($_POST['payment_method']) || $_POST['payment_method'] === 'COD') ? 'checked' : ''; ?>>
                        <span>Thanh toán khi nhận hàng (COD)</span>
                    </label>

                    <label class="payment-option-row" for="bank_transfer">
                        <input type="radio" name="payment_method" id="bank_transfer" value="BANK_TRANSFER" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] === 'BANK_TRANSFER') ? 'checked' : ''; ?>>
                        <span>Ví điện tử MoMo (Quét mã QR / Cổng Sandbox)</span>
                    </label>

                    <label class="payment-option-row" for="vnpay">
                        <input type="radio" name="payment_method" id="vnpay" value="VNPAY" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] === 'VNPAY') ? 'checked' : ''; ?>>
                        <span>Cổng thanh toán VNPAY-QR (Cổng Sandbox)</span>
                    </label>
                </div>

                <div class="mb-3">
                    <label class="form-label">Ghi chú</label>
                    <textarea class="form-control" name="note" rows="2" maxlength="255" placeholder="Ghi chú thêm (nếu có)"><?php echo e($_POST['note'] ?? ''); ?></textarea>
                </div>

                <!-- Ô đồng ý điều khoản & xử lý dữ liệu cá nhân: KHÔNG được tích sẵn -->
                <div class="legal-consent-box">
                    <label class="d-flex align-items-start gap-2 m-0" style="cursor:pointer;">
                        <input type="checkbox" name="agree_terms" value="1" required style="margin-top:4px;" <?php echo (!empty($_POST['agree_terms']) && $_POST['agree_terms'] === '1') ? 'checked' : ''; ?>>
                        <span>
                            Tôi đã đọc và đồng ý với <a href="policies.php#terms" target="_blank">Điều khoản sử dụng</a>,
                            <a href="policies.php#privacy" target="_blank">Chính sách bảo vệ dữ liệu cá nhân</a> và
                            <a href="policies.php#return" target="_blank">Chính sách đổi trả, hoàn tiền</a> của UniStationery.
                        </span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary w-100">Xác nhận đặt hàng</button>
            </form>
        </div>
    <?php endif; ?>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const addrSelect = document.getElementById('saved_address_select');
    if (!addrSelect) return;

    addrSelect.addEventListener('change', function () {
        const opt = addrSelect.selectedOptions[0];
        if (!opt || !opt.value) return;

        const nameEl = document.getElementById('checkout_recipient_name');
        const phoneEl = document.getElementById('checkout_phone');
        const addrEl = document.getElementById('checkout_address');

        if (nameEl && opt.dataset.name) nameEl.value = opt.dataset.name;
        if (phoneEl && opt.dataset.phone) phoneEl.value = opt.dataset.phone;
        if (addrEl && opt.dataset.address) addrEl.value = opt.dataset.address;
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>