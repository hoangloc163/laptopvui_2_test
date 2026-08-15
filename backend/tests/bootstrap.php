<?php
/**
 * Bootstrap cho bộ test Laptop Vui.
 *
 * - Autoload các class hỗ trợ trong tests/Support (không dùng Composer vì môi
 *   trường build không truy cập được Packagist).
 * - Khởi động 1 instance `php -S` chạy toàn bộ ứng dụng (qua dev-router.php)
 *   để các Feature test có thể gọi HTTP thật (giống hành vi trình duyệt),
 *   thay vì mock/mô phỏng request.
 * - Cung cấp hàm reset_demo_database() để mỗi test bắt đầu từ 1 baseline dữ
 *   liệu demo giống nhau (6 sản phẩm, 3 danh mục, 1 admin - xem models/database.php).
 */

spl_autoload_register(function (string $class): void {
    $prefix = 'Tests\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

const TEST_HOST = '127.0.0.1';
const TEST_PORT = 8199;
const TEST_BASE_URL = 'http://' . TEST_HOST . ':' . TEST_PORT;

define('APP_BACKEND_DIR', dirname(__DIR__));
define('APP_SQLITE_PATH', APP_BACKEND_DIR . '/data/demo.sqlite');

function reset_demo_database(): void
{
    if (is_file(APP_SQLITE_PATH)) {
        unlink(APP_SQLITE_PATH);
    }
    // Chạm 1 request bất kỳ để app tự khởi tạo lại schema + dữ liệu demo
    // (models/database.php::initializeDemoDatabase()).
    $ch = curl_init(TEST_BASE_URL . '/');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    curl_exec($ch);
    curl_close($ch);
}

// ---------- Khởi động PHP built-in server dùng chung cho cả suite ----------
$GLOBALS['__lv_test_server_process'] = null;

function start_test_server(): void
{
    if ($GLOBALS['__lv_test_server_process'] !== null) {
        return;
    }

    $logFile = sys_get_temp_dir() . '/lv_test_server.log';
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']];
    $cmd = sprintf(
        'php -d upload_max_filesize=10M -d post_max_size=12M -S %s:%d %s',
        TEST_HOST,
        TEST_PORT,
        escapeshellarg(APP_BACKEND_DIR . '/dev-router.php')
    );
    $process = proc_open($cmd, $descriptors, $pipes, APP_BACKEND_DIR);
    if (!is_resource($process)) {
        throw new RuntimeException('Không thể khởi động PHP built-in server cho test.');
    }
    $GLOBALS['__lv_test_server_process'] = $process;

    // Chờ server sẵn sàng nhận request (tối đa ~3s).
    $ready = false;
    for ($i = 0; $i < 30; $i++) {
        $ch = curl_init(TEST_BASE_URL . '/');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 1]);
        $result = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($result !== false && $errno === 0) {
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('PHP built-in server không phản hồi sau khi khởi động.');
    }

    reset_demo_database();

    register_shutdown_function(function () use ($process) {
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    });
}

start_test_server();
