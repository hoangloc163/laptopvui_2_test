<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quá nhiều lần thử - Laptop Vui</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php if (defined('PUBLIC_URL')): ?><link href="<?= PUBLIC_URL ?>css/style.css" rel="stylesheet"><?php endif; ?>
</head>
<body>
    <main class="container text-center" style="min-height:70vh;display:flex;flex-direction:column;align-items:center;justify-content:center;">
        <div class="error-icon mb-3"><i class="bi bi-hourglass-split" style="font-size:3rem;color:#dc2626;"></i></div>
        <span class="eyebrow">Lỗi 429</span>
        <h1>Quá nhiều lần thử. Vui lòng chờ 15 phút.</h1>
        <p class="text-muted">Vì lý do bảo mật, hệ thống tạm khoá đăng nhập từ địa chỉ này sau nhiều lần thử sai liên tiếp.</p>
        <a class="btn btn-primary btn-lg mt-3" href="<?= htmlspecialchars($retryUrl ?? (defined('ROOT_URL') ? ROOT_URL : '/')) ?>"><i class="bi bi-arrow-left me-2"></i>Quay lại</a>
    </main>
</body>
</html>
