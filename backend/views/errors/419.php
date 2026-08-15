<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiên làm việc đã hết hạn - Laptop Vui</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php if (defined('PUBLIC_URL')): ?><link href="<?= PUBLIC_URL ?>css/style.css" rel="stylesheet"><?php endif; ?>
</head>
<body>
    <main class="container text-center" style="min-height:70vh;display:flex;flex-direction:column;align-items:center;justify-content:center;">
        <div class="error-icon mb-3"><i class="bi bi-shield-exclamation" style="font-size:3rem;color:#dc2626;"></i></div>
        <span class="eyebrow">Lỗi 419</span>
        <h1>Phiên làm việc đã hết hạn hoặc yêu cầu không hợp lệ.</h1>
        <p class="text-muted">Để bảo vệ tài khoản của bạn khỏi tấn công giả mạo (CSRF), yêu cầu này đã bị từ chối. Vui lòng quay lại và thử lại thao tác.</p>
        <a class="btn btn-primary btn-lg mt-3" href="<?= defined('ROOT_URL') ? ROOT_URL : '/' ?>"><i class="bi bi-house-door me-2"></i>Về trang chủ</a>
    </main>
</body>
</html>
