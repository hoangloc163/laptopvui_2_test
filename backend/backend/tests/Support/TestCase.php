<?php

namespace Tests\Support;

use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function freshClient(): HttpClient
    {
        return new HttpClient(TEST_BASE_URL);
    }

    protected function resetDatabase(): void
    {
        reset_demo_database();
    }

    /**
     * GET 1 form bất kỳ có field csrf ẩn rồi trả về token, dùng để POST sau đó.
     */
    protected function csrfFrom(HttpClient $client, string $getPath): string
    {
        $resp = $client->get($getPath);
        $token = $resp->csrfToken();
        self::assertNotNull($token, "Không tìm thấy csrf token trên trang {$getPath}");
        return $token;
    }

    /**
     * Đăng nhập admin demo (admin@demo.local / admin123) trên $client và trả về client đó.
     */
    protected function loginAsAdmin(HttpClient $client): HttpClient
    {
        $csrf = $this->csrfFrom($client, '/admin/login');
        $resp = $client->post('/admin/login_', [
            'email' => 'admin@demo.local',
            'matkhau' => 'admin123',
            'csrf' => $csrf,
        ]);
        self::assertSame(302, $resp->status, 'Đăng nhập admin demo thất bại: ' . $resp->body);
        return $client;
    }

    /**
     * Đăng ký + đăng nhập 1 user thường mới, trả về [client, email].
     */
    protected function registerAndLoginUser(HttpClient $client, string $hoten = 'Nguyễn Test', ?string $email = null, string $matkhau = '123456'): array
    {
        $email ??= 'user_' . bin2hex(random_bytes(4)) . '@test.local';

        $csrf = $this->csrfFrom($client, '/register');
        $resp = $client->post('/register_', ['hoten' => $hoten, 'email' => $email, 'matkhau' => $matkhau, 'csrf' => $csrf]);
        self::assertSame(302, $resp->status, 'Đăng ký thất bại: ' . $resp->body);

        $csrf = $this->csrfFrom($client, '/login');
        $resp = $client->post('/login_', ['email' => $email, 'matkhau' => $matkhau, 'csrf' => $csrf]);
        self::assertSame(302, $resp->status, 'Đăng nhập thất bại: ' . $resp->body);

        return [$client, $email];
    }

    protected function addToCart(HttpClient $client, int $idSp, int $soLuong = 1): HttpResponse
    {
        return $client->get('/addtocart', ['id' => $idSp, 'soluong' => $soLuong]);
    }
}
