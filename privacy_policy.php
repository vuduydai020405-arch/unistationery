<?php
/**
 * UC15 - Thông tin người bán & Các chính sách pháp lý của UniStationery
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

require_once 'includes/header.php';
?>

<style>
.policy-nav {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 20px;
}
.policy-nav a {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 999px;
    background: #f1f5f9;
    color: #1e293b;
    font-size: 0.9rem;
    font-weight: 600;
    text-decoration: none;
    border: 1px solid #e2e8f0;
}
.policy-nav a:hover {
    background: #e2e8f0;
    color: #0f172a;
}
.policy-section {
    scroll-margin-top: 80px;
}
.info-table th {
    width: 240px;
    background: #f8fafc;
}
</style>

<section class="container account-section my-5">
    <div class="account-card p-4 bg-white shadow-sm rounded">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h1 class="m-0">Thông tin người bán & Chính sách pháp lý</h1>
            <a href="index.php" class="btn btn-sm btn-outline-secondary">← Trang chủ</a>
        </div>
        <p class="text-muted mb-3"><em>Cập nhật lần cuối: Tháng 11, 2026 — Áp dụng cho hệ thống thương mại điện tử UniStationery</em></p>

        <nav class="policy-nav" aria-label="Mục lục chính sách">
            <a href="#seller">1. Thông tin người bán</a>
            <a href="#terms">2. Điều khoản sử dụng</a>
            <a href="#privacy">3. Bảo vệ dữ liệu cá nhân</a>
            <a href="#payment">4. Chính sách thanh toán</a>
            <a href="#shipping">5. Vận chuyển &amp; Giao nhận</a>
            <a href="#return">6. Đổi trả &amp; Hoàn tiền</a>
        </nav>

        <hr class="my-4">

        <!-- 1. Thông tin người bán -->
        <div id="seller" class="policy-section">
            <h4>1. Thông tin người bán &amp; Đơn vị vận hành</h4>
            <p>
                UniStationery là nền tảng thương mại điện tử chuyên cung cấp văn phòng phẩm, dụng cụ học tập và thiết bị bàn học phục vụ học sinh, sinh viên và khách hàng cá nhân.
            </p>
            <div class="table-responsive">
                <table class="table table-bordered info-table small mb-0">
                    <tbody>
                        <tr>
                            <th>Tên gian hàng / Hệ thống</th>
                            <td><strong>UniStationery</strong></td>
                        </tr>
                        <tr>
                            <th>Người đại diện / Vận hành</th>
                            <td>Vũ Duy Đại</td>
                        </tr>
                        <tr>
                            <th>Địa chỉ liên hệ / Kho hàng</th>
                            <td>12 Chùa Bộc, Đống Đa, Hà Nội</td>
                        </tr>
                        <tr>
                            <th>Email hỗ trợ</th>
                            <td>support@unistationery.vn</td>
                        </tr>
                        <tr>
                            <th>Kênh hỗ trợ trực tuyến</th>
                            <td>Trang <a href="support.php">Hỗ trợ khách hàng</a></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <hr class="my-4">

        <!-- 2. Điều khoản sử dụng -->
        <div id="terms" class="policy-section">
            <h4>2. Điều khoản sử dụng</h4>
            <ul>
                <li>Khách hàng cung cấp thông tin cá nhân và địa chỉ nhận hàng chính xác khi đăng ký tài khoản hoặc đặt hàng để đảm bảo quá trình giao nhận diễn ra thuận lợi.</li>
                <li>Giá bán và số lượng tồn kho của từng phân loại sản phẩm được kiểm tra và cập nhật theo giao dịch thực tế trên hệ thống.</li>
                <li>Mã giảm giá áp dụng theo điều kiện giá trị đơn tối thiểu, thời hạn hiệu lực và giới hạn lượt sử dụng của từng chương trình.</li>
                <li>Khách hàng có thể chủ động hủy đơn khi đơn hàng đang ở trạng thái <strong>Chờ xác nhận</strong>; tồn kho sẽ được hoàn trả tự động ngay khi hủy thành công.</li>
            </ul>
        </div>

        <hr class="my-4">

        <!-- 3. Chính sách bảo vệ dữ liệu cá nhân -->
        <div id="privacy" class="policy-section">
            <h4>3. Chính sách bảo vệ dữ liệu cá nhân</h4>
            <p><strong>Mục đích thu thập:</strong> Quản lý tài khoản, xử lý và giao đơn hàng, đối soát thanh toán, giải quyết yêu cầu đổi trả/hỗ trợ và nâng cao chất lượng dịch vụ.</p>
            <p><strong>Phạm vi dữ liệu thu thập:</strong></p>
            <ul>
                <li>Họ và tên, địa chỉ email, số điện thoại liên hệ</li>
                <li>Sổ địa chỉ và địa chỉ giao nhận hàng hóa</li>
                <li>Lịch sử đơn hàng, giao dịch thanh toán, đánh giá sản phẩm và danh sách yêu thích</li>
            </ul>
            <p>
                <strong>Sự đồng ý tự nguyện &amp; Quyền của chủ thể dữ liệu:</strong> Việc thu thập và xử lý dữ liệu cá nhân thực hiện khi có xác nhận đồng ý của khách hàng (không tích chọn sẵn). Khách hàng có quyền xem, cập nhật thông tin tại trang <a href="profile.php">Tài khoản của tôi</a> hoặc liên hệ <a href="support.php">Hỗ trợ</a> để yêu cầu chỉnh sửa hoặc xóa dữ liệu theo quy định.
            </p>
            <p class="mb-0">
                <strong>Cam kết bảo mật:</strong> Không bán hoặc trao đổi dữ liệu cá nhân cho bên thứ ba trái phép; chỉ chia sẻ thông tin cần thiết với đơn vị vận chuyển hoặc cổng thanh toán để thực hiện giao dịch.
            </p>
        </div>

        <hr class="my-4">

        <!-- 4. Chính sách thanh toán -->
        <div id="payment" class="policy-section">
            <h4>4. Chính sách thanh toán</h4>
            <ul>
                <li><strong>Thanh toán khi nhận hàng (COD):</strong> Khách hàng thanh toán tiền mặt cho nhân viên giao hàng khi nhận sản phẩm.</li>
                <li><strong>Thanh toán trực tuyến (MoMo Sandbox / VNPAY-QR Sandbox):</strong> Hệ thống tạo mã giao dịch, kiểm tra chữ ký xác thực và xử lý thông báo kết quả thanh toán (IPN/Webhook) chống xử lý trùng lặp.</li>
                <li>Nếu giao dịch trực tuyến bị khách hàng hủy tại cổng, đơn hàng sẽ chuyển sang trạng thái hủy và hoàn tồn kho; nếu giao dịch bị từ chối hoặc chưa hoàn tất, hệ thống ghi nhận trạng thái giao dịch để khách hàng kiểm tra hoặc thử lại.</li>
            </ul>
        </div>

        <hr class="my-4">

        <!-- 5. Chính sách vận chuyển & giao nhận -->
        <div id="shipping" class="policy-section">
            <h4>5. Chính sách vận chuyển &amp; Giao nhận</h4>
            <ul>
                <li>Sau khi đơn hàng được xác nhận và đóng gói, hệ thống cập nhật đơn vị vận chuyển, mã vận đơn và trạng thái giao hàng để khách hàng theo dõi trực tiếp tại mục <a href="my_orders.php">Đơn hàng của tôi</a>.</li>
                <li>Thời gian giao hàng dự kiến thông thường khoảng <strong>1–3 ngày</strong> tùy khu vực và tình trạng vận chuyển thực tế.</li>
                <li>Khách hàng vui lòng kiểm tra tình trạng bao bì và số lượng sản phẩm khi nhận hàng.</li>
            </ul>
        </div>

        <hr class="my-4">

        <!-- 6. Chính sách đổi trả, hoàn tiền -->
        <div id="return" class="policy-section">
            <h4>6. Chính sách đổi trả, hoàn tiền</h4>
            <ul>
                <li>Áp dụng cho đơn hàng đã ở trạng thái <strong>Đã hoàn thành</strong> trong các trường hợp: sản phẩm lỗi/hư hỏng khi nhận, giao sai sản phẩm hoặc sai phân loại, thiếu số lượng so với đơn đặt.</li>
                <li>Khách hàng gửi yêu cầu đổi trả/hoàn tiền kèm lý do và mô tả chi tiết ngay trên trang chi tiết đơn hàng tại <a href="my_orders.php">Đơn hàng của tôi</a> để cửa hàng xem xét và xử lý.</li>
            </ul>
        </div>

        <div class="mt-4 d-flex flex-wrap gap-2">
            <a href="checkout.php" class="btn btn-primary">← Quay lại Thanh toán</a>
            <a href="register.php" class="btn btn-outline-secondary">Quay lại Đăng ký</a>
            <a href="support.php" class="btn btn-outline-info">Liên hệ Hỗ trợ</a>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>