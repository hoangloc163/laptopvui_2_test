<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Thanh toán / Checkout (mục 5.2.5 báo cáo QA).
 */
final class CheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-CHK-01: Vào /checkout khi giỏ trống -> redirect /showcart với "Giỏ hàng đang trống". */
    public function testCheckoutRedirectsWhenCartEmpty(): void
    {
        $resp = $this->freshClient()->get('/checkout');
        self::assertSame(302, $resp->status);
        self::assertSame('/showcart', $resp->location());
    }

    /** TC-CHK-02: User login -> mở /checkout -> hoten/email được điền sẵn. */
    public function testCheckoutPrefillsForLoggedInUser(): void
    {
        $client = $this->freshClient();
        [$client, $email] = $this->registerAndLoginUser($client, 'Trần Thành Viên');
        $this->addToCart($client, 1, 1);

        $resp = $client->get('/checkout');
        self::assertStringContainsString('Trần Thành Viên', $resp->body);
        self::assertStringContainsString($email, $resp->body);
    }

    /** TC-CHK-03: Đặt hàng đầy đủ hợp lệ -> tạo đơn, clear cart, flash mã đơn, redirect trang chủ. */
    public function testCompleteValidCheckoutCreatesOrder(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 2, 2 => 1]);
        $resp = $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'a@x.com', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame(302, $resp->status);
        self::assertSame('/', $resp->location());

        $home = $client->get('/');
        self::assertMatchesRegularExpression('/Đặt hàng thành công\. Mã đơn hàng của bạn là #\d+/u', $home->body);

        $cart = $client->get('/showcart');
        self::assertStringContainsString('Tiếp tục mua sắm', $cart->body); // cart đã bị clear
    }

    /** TC-CHK-04: Họ tên rỗng -> error, quay lại /checkout. */
    public function testEmptyNameShowsValidationError(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $resp = $client->post('/checkout_', [
            'hoten' => '', 'email' => 'a@x.com', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame('/checkout', $resp->location());
        $page = $client->get('/checkout');
        self::assertStringContainsString('Vui lòng nhập đầy đủ và đúng thông tin nhận hàng', $page->body);
    }

    /** TC-CHK-05: Email không hợp lệ -> lỗi giống TC-04. */
    public function testInvalidEmailShowsValidationError(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $resp = $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'abc', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame('/checkout', $resp->location());
    }

    /** TC-CHK-06: Địa chỉ rỗng -> lỗi. */
    public function testEmptyAddressShowsValidationError(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $resp = $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'a@x.com', 'dienthoai' => '0912345678',
            'diachi' => '', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame('/checkout', $resp->location());
    }

    /** TC-CHK-07: Điện thoại sai định dạng -> error "Số điện thoại không hợp lệ." */
    public function testInvalidPhoneShowsSpecificError(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'a@x.com', 'dienthoai' => 'abcde',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        $page = $client->get('/checkout');
        self::assertStringContainsString('Số điện thoại không hợp lệ', $page->body);
    }

    /** TC-CHK-08: Điện thoại 8-20 ký tự có +/()- -> qua regex, đặt hàng thành công. */
    public function testPhoneWithAllowedSpecialCharsSucceeds(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $resp = $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'a@x.com', 'dienthoai' => '+84 (28) 123-4567',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame('/', $resp->location());
    }

    /** TC-CHK-09: Điện thoại 7 ký tự -> regex {8,20} thất bại -> lỗi. */
    public function testPhoneTooShortFails(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $resp = $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'a@x.com', 'dienthoai' => '1234567',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame('/checkout', $resp->location());
    }

    /** TC-CHK-10: Ký tự HTML trong hoten -> strip_tags loại bỏ trước lưu. */
    public function testHtmlInNameIsStripped(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $client->post('/checkout_', [
            'hoten' => '<b>Test</b>', 'email' => 'a@x.com', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $orders = $admin->get('/admin/orders');
        self::assertStringContainsString('Test</', preg_replace('/\s+/', '', $orders->body) !== '' ? $orders->body : '');
        self::assertStringNotContainsString('<b>Test</b>', $orders->body);
    }

    /** TC-CHK-12: Tất cả SP trong giỏ bị ẩn giữa chừng trước khi submit -> lỗi "Không thể lưu đơn hàng." */
    public function testAllProductsHiddenBeforeSubmitCausesOrderFailure(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $edit = $admin->get('/admin/editsp', ['id' => 1]);
        $adminCsrf = $edit->csrfToken();
        $admin->post('/admin/editsp_', [
            'id_sp' => 1, 'id_loai' => 1, 'ten_sp' => 'Dell Inspiron 15',
            'ngay' => date('Y-m-d'), 'gia' => 18990000, 'gia_km' => 0,
            'anhien' => 0, 'hot' => 0, 'mota' => '', 'csrf' => $adminCsrf,
        ]);

        $resp = $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'a@x.com', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame('/checkout', $resp->location());
        $page = $client->get('/checkout');
        self::assertStringContainsString('Không thể lưu đơn hàng', $page->body);
    }

    /** TC-CHK-13 / V-FUN-04 (đã fix): double-submit "Xác nhận đặt hàng" 2 lần liên tiếp
     *  KHÔNG còn tạo 2 đơn hàng trùng nhau nhờ checkout_token dùng 1 lần. */
    public function testDoubleSubmitDoesNotCreateDuplicateOrders(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $payload = [
            'hoten' => 'Nguyễn A', 'email' => 'a@x.com', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ];
        $first = $client->post('/checkout_', $payload);
        $second = $client->post('/checkout_', $payload); // resend cùng token

        self::assertSame('/', $first->location());
        self::assertNotSame('/', $second->location(), 'Submit trùng lặp không được tạo đơn hàng thứ 2');

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $orders = $admin->get('/admin/orders');
        self::assertSame(1, substr_count($orders->body, 'a@x.com'));
    }

    /** TC-CHK-15: Guest (chưa đăng nhập) vẫn checkout thành công (đơn không liên kết user). */
    public function testGuestCanCompleteCheckout(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]);
        $resp = $client->post('/checkout_', [
            'hoten' => 'Khách vãng lai', 'email' => 'guest@x.com', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);
        self::assertSame('/', $resp->location());
    }

    /** TC-CHK-16: Đơn hàng lưu snapshot giá - đổi giá SP sau khi đặt không ảnh hưởng đơn cũ. */
    public function testOrderKeepsSnapshotPriceAfterProductPriceChanges(): void
    {
        [$client, $token, $csrf] = $this->prepareCheckout([1 => 1]); // Dell, gia_km=17490000
        $client->post('/checkout_', [
            'hoten' => 'Nguyễn A', 'email' => 'snapshot@x.com', 'dienthoai' => '0912345678',
            'diachi' => '123 abc', 'csrf' => $csrf, 'checkout_token' => $token,
        ]);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        // Đổi giá SP id=1 xuống 1 (thấp hơn nhiều so với lúc đặt hàng).
        $edit = $admin->get('/admin/editsp', ['id' => 1]);
        $adminCsrf = $edit->csrfToken();
        $admin->post('/admin/editsp_', [
            'id_sp' => 1, 'id_loai' => 1, 'ten_sp' => 'Dell Inspiron 15',
            'ngay' => date('Y-m-d'), 'gia' => 1000, 'gia_km' => 0,
            'anhien' => 1, 'hot' => 1, 'mota' => '', 'csrf' => $adminCsrf,
        ]);

        $orders = $admin->get('/admin/orders');
        preg_match('/snapshot@x\.com.*?admin\/order\?id=(\d+)/s', $orders->body, $m);
        self::assertNotEmpty($m, 'Không tìm thấy đơn hàng vừa tạo');
        $detail = $admin->get('/admin/order', ['id' => (int)$m[1]]);
        // Giá snapshot lúc mua (17.490.000) phải còn nguyên, KHÔNG phải giá mới (1.000).
        self::assertStringContainsString('17.490.000', $detail->body);
    }

    // ---------- Helper ----------

    /**
     * Thêm SP vào giỏ, mở trang /checkout để lấy csrf + checkout_token còn hiệu lực.
     * @return array{0:\Tests\Support\HttpClient,1:string,2:string} [$client, $checkoutToken, $csrf]
     */
    private function prepareCheckout(array $cartItems): array
    {
        $client = $this->freshClient();
        foreach ($cartItems as $idSp => $qty) {
            $this->addToCart($client, $idSp, $qty);
        }
        $page = $client->get('/checkout');
        $token = $page->hiddenValue('checkout_token');
        $csrf = $page->csrfToken();
        self::assertNotNull($token);
        self::assertNotNull($csrf);
        return [$client, $token, $csrf];
    }
}
