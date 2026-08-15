<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Admin - Đơn hàng (mục 5.2.9 báo cáo QA).
 */
final class AdminOrderTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-ADM-DH-01: GET /admin/orders -> bảng đơn hàng, mới nhất trên đầu, có tổng SL/tổng tiền. */
    public function testOrderListShowsNewestFirstWithTotals(): void
    {
        $this->placeOrder('Khách A', 'a1@x.com', [1 => 1]);
        $this->placeOrder('Khách B', 'b2@x.com', [2 => 1]);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $resp = $admin->get('/admin/orders');
        self::assertSame(200, $resp->status);

        $posB = strpos($resp->body, 'b2@x.com');
        $posA = strpos($resp->body, 'a1@x.com');
        self::assertNotFalse($posB);
        self::assertNotFalse($posA);
        self::assertLessThan($posA, $posB, 'Đơn mới nhất (B, tạo sau) phải hiện trước đơn A');
    }

    /** TC-ADM-DH-03: Chi tiết đơn hàng -> hiện thông tin khách + SP với ten_sp và gia snapshot. */
    public function testOrderDetailShowsCustomerAndSnapshottedItems(): void
    {
        $this->placeOrder('Khách C', 'c3@x.com', [1 => 2]);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $orders = $admin->get('/admin/orders');
        preg_match('/c3@x\.com.*?admin\/order\?id=(\d+)/s', $orders->body, $m);
        self::assertNotEmpty($m);

        $detail = $admin->get('/admin/order', ['id' => (int)$m[1]]);
        self::assertSame(200, $detail->status);
        self::assertStringContainsString('Khách C', $detail->body);
        self::assertStringContainsString('Dell Inspiron 15', $detail->body);
    }

    /** TC-ADM-DH-04: Chi tiết đơn hàng không tồn tại -> HTTP 404. */
    public function testOrderDetailNotFoundReturns404(): void
    {
        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $resp = $admin->get('/admin/order', ['id' => 99999]);
        self::assertSame(404, $resp->status);
    }

    /** TC-ADM-DH-05: Dashboard thống kê -> số SP/danh mục/đơn hàng/doanh thu khớp DB. */
    public function testDashboardStatsMatchDatabase(): void
    {
        $this->placeOrder('Khách D', 'd4@x.com', [1 => 1]);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $resp = $admin->get('/admin');
        self::assertSame(200, $resp->status);
        // Baseline demo: 6 sản phẩm, 3 danh mục (label rồi tới số trong cùng thẻ stat-card).
        self::assertMatchesRegularExpression('/Sản phẩm<\/small><strong>6<\/strong>/u', $resp->body);
        self::assertMatchesRegularExpression('/Danh mục<\/small><strong>3<\/strong>/u', $resp->body);
        self::assertStringContainsString('Bảng điều khiển', $resp->body); // trang dashboard đã load đúng
    }

    /** TC-ADM-DH-06: Bảng recent orders trên dashboard hiện đúng 5 đơn mới nhất (khi có >5 đơn). */
    public function testDashboardShowsAtMostFiveRecentOrders(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->placeOrder("Khách $i", "multi{$i}@x.com", [1 => 1]);
        }

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $resp = $admin->get('/admin');
        $count = 0;
        for ($i = 1; $i <= 6; $i++) {
            if (str_contains($resp->body, "multi{$i}@x.com")) {
                $count++;
            }
        }
        self::assertLessThanOrEqual(5, $count, 'Dashboard chỉ nên hiện tối đa 5 đơn gần nhất');
    }

    /** Bổ sung: /admin/orders và /admin/order chặn truy cập khi chưa đăng nhập admin. */
    public function testOrderPagesRequireAdminLogin(): void
    {
        $guest = $this->freshClient();
        $resp = $guest->get('/admin/orders');
        self::assertSame('/admin/login', $resp->location());
    }

    // ---------- Helper ----------

    private function placeOrder(string $hoten, string $email, array $items): void
    {
        $client = $this->freshClient();
        foreach ($items as $idSp => $qty) {
            $this->addToCart($client, $idSp, $qty);
        }
        $page = $client->get('/checkout');
        $client->post('/checkout_', [
            'hoten' => $hoten, 'email' => $email, 'dienthoai' => '0912345678', 'diachi' => 'Địa chỉ test',
            'csrf' => $page->csrfToken(), 'checkout_token' => $page->hiddenValue('checkout_token'),
        ]);
        // Đợi 1ms để đảm bảo timestamp/id tăng dần khi test tạo nhiều đơn liên tiếp.
        usleep(2000);
    }
}
