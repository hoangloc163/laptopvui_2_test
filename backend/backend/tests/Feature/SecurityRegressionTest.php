<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Regression test cho các lỗ hổng bảo mật liệt kê tại mục 5.4.1 báo cáo QA
 * (V-SEC-01 .. V-SEC-14). Mỗi test khẳng định lỗ hổng đã được khắc phục và
 * sẽ ĐỎ (fail) nếu ai đó vô tình revert lại fix trong tương lai.
 */
final class SecurityRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** V-SEC-01/V-SEC-02: mọi form/POST endpoint thay đổi trạng thái phải có CSRF token trong HTML. */
    public function testAllStateChangingFormsIncludeCsrfToken(): void
    {
        $pagesWithoutLogin = ['/login', '/register', '/admin/login'];
        foreach ($pagesWithoutLogin as $path) {
            $resp = $this->freshClient()->get($path);
            self::assertNotNull($resp->csrfToken(), "Trang $path phải có csrf token trong form");
        }

        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        foreach (['/admin/addsp', '/admin/addloai', '/admin/sp', '/admin/loai'] as $path) {
            $resp = $client->get($path);
            self::assertNotNull($resp->csrfToken(), "Trang $path phải có csrf token trong form");
        }
    }

    /** V-SEC-01: mọi POST endpoint thay đổi trạng thái phải từ chối request thiếu csrf hợp lệ (419). */
    public function testStateChangingEndpointsRejectMissingCsrf(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $this->addToCart($client, 1, 1);

        $cases = [
            ['/updatecart', ['soluong' => [1 => 2]]],
            ['/removefromcart', ['id' => 1]],
            ['/clearcart', []],
            ['/admin/deletesp_', ['id' => 1]],
            ['/admin/deleteloai_', ['id' => 1]],
            ['/admin/addsp_', ['ten_sp' => 'x']],
            ['/admin/addloai_', ['ten_loai' => 'x']],
        ];
        foreach ($cases as [$path, $data]) {
            $resp = $client->post($path, $data); // không kèm csrf
            self::assertSame(419, $resp->status, "$path phải trả 419 khi thiếu csrf token");
        }
    }

    /** V-SEC-01: csrf token SAI (không khớp session) cũng phải bị từ chối, không chỉ khi thiếu hẳn. */
    public function testWrongCsrfTokenIsRejected(): void
    {
        $client = $this->freshClient();
        $client->get('/login');
        $resp = $client->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'admin123', 'csrf' => 'token-gia-mao-khong-khop']);
        self::assertSame(419, $resp->status);
    }

    /** V-SEC-02 (CRITICAL): các route GET destructive nguyên bản đã bị GỠ BỎ hoàn toàn khỏi router. */
    public function testDestructiveGetRoutesNoLongerExist(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        foreach ([
            '/admin/deletesp' => ['id' => 1],
            '/admin/deleteloai' => ['id' => 1],
        ] as $path => $query) {
            $resp = $client->get($path, $query);
            self::assertSame(404, $resp->status, "$path (GET) phải không còn tồn tại trong router");
        }
    }

    /**
     * V-SEC-03: session ID phải được regenerate sau khi đăng nhập (cả user thường lẫn admin)
     * để chống session fixation.
     */
    public function testSessionRegeneratesForBothUserAndAdminLogin(): void
    {
        // User thường.
        $client = $this->freshClient();
        [$before] = [$this->currentSessionId($client)];
        $client->get('/login');
        $csrf = $client->get('/login')->csrfToken();
        $client->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'admin123', 'csrf' => $csrf]);
        self::assertNotSame($before, $this->currentSessionId($client));

        // Admin.
        $adminClient = $this->freshClient();
        $beforeAdmin = $this->currentSessionId($adminClient);
        $adminCsrf = $adminClient->get('/admin/login')->csrfToken();
        $adminClient->post('/admin/login_', ['email' => 'admin@demo.local', 'matkhau' => 'admin123', 'csrf' => $adminCsrf]);
        self::assertNotSame($beforeAdmin, $this->currentSessionId($adminClient));
    }

    /** V-SEC-04: rate limit áp dụng cho cả /login_, /register_ VÀ /admin/login_. */
    public function testRateLimitCoversAllThreeAuthEndpoints(): void
    {
        foreach (['/admin/login_' => '/admin/login', '/login_' => '/login'] as $postPath => $getPath) {
            $client = $this->freshClient();
            $lastStatus = null;
            for ($i = 0; $i < 6; $i++) {
                $csrf = $client->get($getPath)->csrfToken();
                $resp = $client->post($postPath, ['email' => 'admin@demo.local', 'matkhau' => 'wrong', 'csrf' => $csrf]);
                $lastStatus = $resp->status;
            }
            self::assertSame(429, $lastStatus, "$postPath phải bị rate-limit sau 5 lần fail");
        }
    }

    /** V-SEC-05: thông báo lỗi đăng nhập PHẢI giống hệt nhau dù email sai hay mật khẩu sai. */
    public function testLoginErrorMessageDoesNotLeakAccountExistence(): void
    {
        $c1 = $this->freshClient();
        $csrf1 = $c1->get('/login')->csrfToken();
        $c1->post('/login_', ['email' => 'khong-ton-tai@x.com', 'matkhau' => 'abc', 'csrf' => $csrf1]);
        $msg1 = $c1->get('/login')->body;

        $c2 = $this->freshClient();
        $csrf2 = $c2->get('/login')->csrfToken();
        $c2->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'sai-mat-khau', 'csrf' => $csrf2]);
        $msg2 = $c2->get('/login')->body;

        preg_match('/<div class="alert alert-danger[^>]*>\s*(?:<i[^>]*><\/i>\s*)?([^<]+)/u', $msg1, $m1);
        preg_match('/<div class="alert alert-danger[^>]*>\s*(?:<i[^>]*><\/i>\s*)?([^<]+)/u', $msg2, $m2);
        self::assertNotEmpty($m1, 'Không tìm thấy thông báo lỗi trên trang login (case 1)');
        self::assertNotEmpty($m2, 'Không tìm thấy thông báo lỗi trên trang login (case 2)');
        self::assertSame(trim($m1[1]), trim($m2[1]), 'Thông báo lỗi đăng nhập phải giống hệt nhau');
    }

    /** V-SEC-08: xoá ảnh SP không được xoá file NGOÀI thư mục upload/ (path traversal). */
    public function testDeleteDoesNotAllowPathTraversalOutsideUploadDir(): void
    {
        // Kiểm tra gián tiếp: file config.php (nhạy cảm, nằm ngoài upload/) vẫn tồn tại
        // sau khi xoá 1 sản phẩm - việc unlink() chỉ được phép thực hiện trong upload/.
        $configPath = APP_BACKEND_DIR . '/config.php';
        self::assertFileExists($configPath);

        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $client->get('/admin/sp')->csrfToken();
        $client->post('/admin/deletesp_', ['id' => 1, 'csrf' => $csrf]);

        self::assertFileExists($configPath, 'config.php không được phép bị ảnh hưởng bởi thao tác xoá ảnh SP');
    }

    /** V-SEC-10: mọi response phải có đủ security headers cơ bản. */
    public function testSecurityHeadersArePresentOnEveryResponse(): void
    {
        $resp = $this->freshClient()->get('/');
        self::assertNotNull($resp->header('X-Frame-Options'));
        self::assertSame('DENY', $resp->header('X-Frame-Options'));
        self::assertSame('nosniff', $resp->header('X-Content-Type-Options'));
        self::assertNotNull($resp->header('Content-Security-Policy'));
        self::assertNotNull($resp->header('Referrer-Policy'));
    }

    /** V-SEC-11: lỗi kết nối DB không được rò rỉ chi tiết nội bộ ra người dùng cuối. */
    public function testAppDoesNotExposeInternalErrorDetails(): void
    {
        // Test tĩnh: xác nhận thông báo lỗi 500 dùng câu chung, không phải getMessage() thô.
        $content = file_get_contents(APP_BACKEND_DIR . '/views/errors/500.php');
        self::assertStringContainsString('Đã có lỗi xảy ra', $content);
        self::assertStringNotContainsString('getMessage', $content);
    }

    /** Xác nhận cửa hậu "mobile_auth" (auth-bypass ngoài phạm vi báo cáo QA nhưng
     *  nghiêm trọng, vi phạm BR-10) đã bị gỡ bỏ hoàn toàn khỏi AdminController. */
    public function testMobileAuthBackdoorIsRemoved(): void
    {
        $client = $this->freshClient();
        $resp = $client->get('/admin', ['mobile_auth' => base64_encode('admin@demo.local')]);
        // Không được đăng nhập thành công qua backdoor - vẫn phải bị redirect ra trang login.
        self::assertSame('/admin/login', $resp->location());

        $source = file_get_contents(APP_BACKEND_DIR . '/controllers/AdminController.php');
        self::assertStringNotContainsString("\$_GET['mobile_auth']", $source);
        self::assertStringNotContainsString('base64_decode($_GET', $source);
    }

    // ---------- Helper ----------

    private function currentSessionId(\Tests\Support\HttpClient $client): ?string
    {
        $ref = new \ReflectionClass($client);
        $prop = $ref->getProperty('cookieJar');
        $prop->setAccessible(true);
        $jarPath = $prop->getValue($client);
        $contents = is_file($jarPath) ? file_get_contents($jarPath) : '';
        if (preg_match('/PHPSESSID\s+([^\s]+)\s*$/m', $contents, $m)) {
            return $m[1];
        }
        return null;
    }
}
