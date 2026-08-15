<?php
/**
 * CSRF protection helpers (US-26 / AC-26.*, V-SEC-01, V-SEC-02).
 *
 * - csrf_token(): sinh (nếu chưa có) và trả về token của session hiện tại.
 * - csrf_field(): trả về HTML hidden input để nhúng vào form.
 * - csrf_verify(): so khớp $_POST['csrf'] với $_SESSION['csrf'] bằng hash_equals().
 * - csrf_require(): gọi csrf_verify(), nếu sai thì trả HTTP 419 và dừng xử lý.
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

function csrf_verify(): bool
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf'], $token);
}

function csrf_require(): void
{
    if (!csrf_verify()) {
        http_response_code(419);
        include BASE_DIR . '/views/errors/419.php';
        exit();
    }
}

/**
 * Trả HTTP 429 trực tiếp (KHÔNG qua header("Location: ...")) vì PHP có thể
 * ghi đè status code về 302 khi gọi header("Location: ...") sau
 * http_response_code(). AC-28.2: "Trả HTTP 429 với thông báo...".
 */
function rate_limit_reject(string $retryUrl): void
{
    http_response_code(429);
    include BASE_DIR . '/views/errors/429.php';
    exit();
}
