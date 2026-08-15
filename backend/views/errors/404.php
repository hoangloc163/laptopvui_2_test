<div class="error-page">
    <div class="error-icon"><i class="bi bi-compass"></i></div>
    <span class="eyebrow">Lỗi 404</span>
    <h1><?= htmlspecialchars($notFoundMessage ?? 'Không tìm thấy trang bạn yêu cầu.') ?></h1>
    <p>Đường dẫn có thể đã bị xóa, đổi tên hoặc chưa từng tồn tại. Bạn có thể quay lại trang chủ hoặc thử tìm kiếm sản phẩm bên dưới.</p>
    <div class="error-actions">
        <a class="btn btn-primary btn-lg" href="<?= ROOT_URL ?>"><i class="bi bi-house-door me-2"></i>Về trang chủ</a>
        <a class="btn btn-outline-primary btn-lg" href="<?= ROOT_URL ?>tk"><i class="bi bi-search me-2"></i>Tìm kiếm sản phẩm</a>
    </div>
</div>
