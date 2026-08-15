<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Đăng ký / Đăng nhập / Đăng xuất (mục 5.2.6 báo cáo QA).
 */
final class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-REG-01: Đăng ký hợp lệ -> user mới INSERT (bcrypt), redirect /login với success message. */
    public function testValidRegistrationCreatesUser(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $resp = $client->post('/register_', ['hoten' => 'Nguyễn A', 'email' => 'new@x.com', 'matkhau' => '123456', 'csrf' => $csrf]);
        self::assertSame(302, $resp->status);
        self::assertSame('/login', $resp->location());

        $login = $client->get('/login');
        self::assertStringContainsString('Đăng ký thành công', $login->body);
    }

    /** TC-REG-02: Họ tên 1 ký tự -> error "Họ tên phải có ít nhất 2 ký tự." */
    public function testNameTooShortShowsError(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $client->post('/register_', ['hoten' => 'A', 'email' => 'x1@x.com', 'matkhau' => '123456', 'csrf' => $csrf]);
        $page = $client->get('/register');
        self::assertStringContainsString('Họ tên phải có ít nhất 2 ký tự', $page->body);
    }

    /** TC-REG-03: Email sai định dạng -> error "Email không hợp lệ." */
    public function testInvalidEmailFormatShowsError(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $client->post('/register_', ['hoten' => 'Nguyễn A', 'email' => 'notanemail', 'matkhau' => '123456', 'csrf' => $csrf]);
        $page = $client->get('/register');
        self::assertStringContainsString('Email không hợp lệ', $page->body);
    }

    /** TC-REG-04: Mật khẩu < 6 ký tự -> error. */
    public function testShortPasswordShowsError(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $client->post('/register_', ['hoten' => 'Nguyễn A', 'email' => 'x2@x.com', 'matkhau' => '12345', 'csrf' => $csrf]);
        $page = $client->get('/register');
        self::assertStringContainsString('Mật khẩu phải có ít nhất 6 ký tự', $page->body);
    }

    /** TC-REG-05: Email đã tồn tại (admin@demo.local) -> error "Email này đã được sử dụng." */
    public function testDuplicateEmailShowsError(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $client->post('/register_', ['hoten' => 'Nguyễn A', 'email' => 'admin@demo.local', 'matkhau' => '123456', 'csrf' => $csrf]);
        $page = $client->get('/register');
        self::assertStringContainsString('Email này đã được sử dụng', $page->body);
    }

    /** TC-REG-06: Email viết hoa/thường -> server strtolower -> so khớp existing -> bị chặn. */
    public function testDuplicateEmailCaseInsensitive(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $client->post('/register_', ['hoten' => 'Nguyễn A', 'email' => 'ADMIN@Demo.Local', 'matkhau' => '123456', 'csrf' => $csrf]);
        $page = $client->get('/register');
        self::assertStringContainsString('Email này đã được sử dụng', $page->body);
    }

    /** TC-REG-07: Password yếu ("000000") vẫn ĐƯỢC chấp nhận ở v1.0 (chưa có policy phức tạp - theo đúng PRD). */
    public function testWeakPasswordIsStillAcceptedInV1(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $resp = $client->post('/register_', ['hoten' => 'Nguyễn A', 'email' => 'weak@x.com', 'matkhau' => '000000', 'csrf' => $csrf]);
        self::assertSame('/login', $resp->location());
    }

    /** TC-REG-08: Password có ký tự đặc biệt -> được chấp nhận, bcrypt hash lưu đúng (đăng nhập lại được). */
    public function testPasswordWithSpecialCharsWorksEndToEnd(): void
    {
        $client = $this->freshClient();
        [$client, $email] = $this->registerAndLoginUser($client, 'Nguyễn A', 'special@x.com', 'Aa@1234!');
        $home = $client->get('/');
        self::assertStringContainsString('Đăng nhập thành công', $home->body);
    }

    /** TC-REG-09: Tag HTML trong hoten -> strip_tags -> "AB". */
    public function testHtmlTagsInNameAreStripped(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/register');
        $client->post('/register_', ['hoten' => '<b>A</b>B', 'email' => 'strip@x.com', 'matkhau' => '123456', 'csrf' => $csrf]);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        // Đăng nhập bằng tài khoản vừa tạo để xem hoten đã lưu (qua trang chủ user-greeting).
        $userClient = $this->freshClient();
        $lcsrf = $this->csrfFrom($userClient, '/login');
        $userClient->post('/login_', ['email' => 'strip@x.com', 'matkhau' => '123456', 'csrf' => $lcsrf]);
        $home = $userClient->get('/');
        self::assertStringContainsString('AB', $home->body);
        self::assertStringNotContainsString('<b>A</b>B', $home->body);
    }

    /** TC-REG-10 / V-SEC-04 (đã fix): rate limit chặn brute-force trên /register_. */
    public function testRegisterEndpointIsRateLimited(): void
    {
        $client = $this->freshClient();
        $lastStatus = null;
        for ($i = 0; $i < 6; $i++) {
            $csrf = $this->csrfFrom($client, '/register');
            // Luôn gửi email trùng (admin@demo.local) để cố tình fail nhanh, không tạo user thật.
            $resp = $client->post('/register_', ['hoten' => 'A', 'email' => 'admin@demo.local', 'matkhau' => '123456', 'csrf' => $csrf]);
            $lastStatus = $resp->status;
        }
        self::assertSame(429, $lastStatus, 'Sau nhiều lần thử liên tiếp, /register_ phải trả 429');
    }

    /** TC-LOGIN-01: Đăng nhập đúng -> set session, redirect trang chủ. */
    public function testValidLoginSucceeds(): void
    {
        $client = $this->freshClient();
        $csrf = $this->csrfFrom($client, '/login');
        $resp = $client->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'admin123', 'csrf' => $csrf]);
        self::assertSame('/', $resp->location());
    }

    /**
     * TC-LOGIN-02/03 (đã fix theo AC-11.2/AC-11.3, V-SEC-05): sai email KHÔNG tồn tại
     * và sai mật khẩu giờ trả về CÙNG MỘT thông báo chung để chống user enumeration -
     * đây là hành vi ĐÃ SỬA, khác với hành vi lỗ hổng mô tả trong báo cáo gốc.
     */
    public function testWrongEmailAndWrongPasswordShowIdenticalGenericMessage(): void
    {
        $clientWrongEmail = $this->freshClient();
        $csrf1 = $this->csrfFrom($clientWrongEmail, '/login');
        $clientWrongEmail->post('/login_', ['email' => 'doesnotexist@x.com', 'matkhau' => 'whatever', 'csrf' => $csrf1]);
        $page1 = $clientWrongEmail->get('/login');

        $clientWrongPw = $this->freshClient();
        $csrf2 = $this->csrfFrom($clientWrongPw, '/login');
        $clientWrongPw->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'WRONG', 'csrf' => $csrf2]);
        $page2 = $clientWrongPw->get('/login');

        self::assertStringContainsString('Email hoặc mật khẩu không đúng', $page1->body);
        self::assertStringContainsString('Email hoặc mật khẩu không đúng', $page2->body);
        self::assertStringNotContainsString('Email không tồn tại', $page1->body);
    }

    /** TC-LOGIN-05 / V-SEC-04 (đã fix): brute-force bị chặn bởi rate limit sau 5 lần fail -> 429. */
    public function testBruteForceLoginIsRateLimited(): void
    {
        $client = $this->freshClient();
        $lastStatus = null;
        for ($i = 0; $i < 6; $i++) {
            $csrf = $this->csrfFrom($client, '/login');
            $resp = $client->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'wrong-' . $i, 'csrf' => $csrf]);
            $lastStatus = $resp->status;
        }
        self::assertSame(429, $lastStatus);
    }

    /**
     * TC-LOGIN-06 / V-SEC-03 (đã fix): session ID PHẢI thay đổi sau khi đăng nhập
     * thành công (session_regenerate_id) để chống session fixation - khác hành vi
     * lỗ hổng gốc mô tả trong báo cáo.
     */
    public function testSessionIdRegeneratesAfterLogin(): void
    {
        $client = $this->freshClient();
        $client->get('/login'); // khởi tạo session trước khi login
        $before = $this->readSessionCookie($client);

        $csrf = $this->csrfFrom($client, '/login');
        $client->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'admin123', 'csrf' => $csrf]);
        $after = $this->readSessionCookie($client);

        self::assertNotSame($before, $after, 'PHPSESSID phải đổi sau khi đăng nhập thành công');
    }

    /** TC-LOGIN-07 / V-SEC-01 (đã fix): POST /login_ thiếu csrf token -> bị từ chối (419), không đăng nhập được. */
    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $client = $this->freshClient();
        $client->get('/login');
        $resp = $client->post('/login_', ['email' => 'admin@demo.local', 'matkhau' => 'admin123']);
        self::assertSame(419, $resp->status);
    }

    /** TC-LOGIN-08: Đăng nhập admin bằng account user thường -> error "Tài khoản không có quyền quản trị." */
    public function testRegularUserCannotLoginToAdmin(): void
    {
        $client = $this->freshClient();
        $this->registerAndLoginUser($client, 'User Thường', 'plainuser@x.com', '123456');

        $adminClient = $this->freshClient();
        $csrf = $this->csrfFrom($adminClient, '/admin/login');
        $adminClient->post('/admin/login_', ['email' => 'plainuser@x.com', 'matkhau' => '123456', 'csrf' => $csrf]);
        $page = $adminClient->get('/admin/login');
        self::assertStringContainsString('Tài khoản không có quyền quản trị', $page->body);
    }

    /** TC-LOGIN-09: Vào /admin khi chưa đăng nhập -> redirect /admin/login. */
    public function testAccessingAdminWithoutLoginRedirects(): void
    {
        $resp = $this->freshClient()->get('/admin');
        self::assertSame(302, $resp->status);
        self::assertSame('/admin/login', $resp->location());
    }

    /** TC-LOGOUT-01: Đăng xuất user -> xoá session, redirect trang chủ; sau đó /admin vẫn chặn. */
    public function testUserLogout(): void
    {
        $client = $this->freshClient();
        $this->registerAndLoginUser($client);
        $resp = $client->get('/logout');
        self::assertSame(302, $resp->status);
        self::assertSame('/', $resp->location());
    }

    /** TC-LOGOUT-02: Đăng xuất admin -> redirect /admin/login. */
    public function testAdminLogout(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $resp = $client->get('/admin/logout');
        self::assertSame('/admin/login', $resp->location());

        // Sau logout, truy cập /admin phải bị chặn lại.
        $blocked = $client->get('/admin');
        self::assertSame('/admin/login', $blocked->location());
    }

    // ---------- Helper ----------

    private function readSessionCookie(\Tests\Support\HttpClient $client): ?string
    {
        // Đọc trực tiếp cookie jar file của client (dùng Reflection vì cookieJar là private).
        $ref = new \ReflectionClass($client);
        $prop = $ref->getProperty('cookieJar');
        $prop->setAccessible(true);
        $jarPath = $prop->getValue($client);
        $contents = file_get_contents($jarPath);
        if (preg_match('/PHPSESSID\s+([^\s]+)\s*$/m', $contents, $m)) {
            return $m[1];
        }
        return null;
    }
}
