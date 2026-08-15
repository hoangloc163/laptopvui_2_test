<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Giỏ hàng (mục 5.2.4 báo cáo QA).
 */
final class CartTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-CART-01: Thêm SP mới vào giỏ trống -> cart[1]=2, flash + redirect /showcart. */
    public function testAddNewProductToEmptyCart(): void
    {
        $client = $this->freshClient();
        $resp = $this->addToCart($client, 1, 2);
        self::assertSame(302, $resp->status);
        self::assertSame('/showcart', $resp->location());

        $cart = $client->get('/showcart');
        self::assertStringContainsString('Đã thêm sản phẩm vào giỏ hàng', $cart->body);
        self::assertMatchesRegularExpression('/value="2"/', $cart->body);
    }

    /** TC-CART-02: SP đã có trong giỏ (2) + thêm tiếp 3 -> số lượng thành 5. */
    public function testAddingExistingProductAccumulatesQuantity(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 2);
        $this->addToCart($client, 1, 3);

        $cart = $client->get('/showcart');
        self::assertMatchesRegularExpression('/value="5"/', $cart->body);
    }

    /** TC-CART-03: Thêm soluong=200 -> bị cap về 99 (min(99,...)). */
    public function testQuantityAboveMaxIsCappedAt99(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 200);
        $cart = $client->get('/showcart');
        self::assertMatchesRegularExpression('/value="99"/', $cart->body);
    }

    /** TC-CART-04: Cart có 90, thêm 20 -> cộng dồn 110 -> cap về 99. */
    public function testAccumulatingOver99IsCapped(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 90);
        $this->addToCart($client, 1, 20);
        $cart = $client->get('/showcart');
        self::assertMatchesRegularExpression('/value="99"/', $cart->body);
    }

    /** TC-CART-05: soluong=0 hoặc âm -> max(1,...) -> tối thiểu 1 được thêm. */
    public function testZeroOrNegativeQuantityClampsToOne(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 0);
        $cart = $client->get('/showcart');
        self::assertMatchesRegularExpression('/value="1"/', $cart->body);
    }

    /** TC-CART-06: Thêm SP không tồn tại -> error_message + redirect trang chủ. */
    public function testAddingNonExistentProductShowsError(): void
    {
        $client = $this->freshClient();
        $resp = $this->addToCart($client, 9999, 1);
        self::assertSame(302, $resp->status);
        self::assertSame('/', $resp->location());
        $home = $client->get('/');
        self::assertStringContainsString('Sản phẩm không tồn tại hoặc đang tạm ẩn', $home->body);
    }

    /** TC-CART-07: Thêm SP đang bị admin ẩn -> bị từ chối như TC-06. */
    public function testAddingHiddenProductIsRejected(): void
    {
        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $this->setProductVisibility($admin, 1, 0);

        $guest = $this->freshClient();
        $resp = $this->addToCart($guest, 1, 1);
        self::assertSame('/', $resp->location());
        $home = $guest->get('/');
        self::assertStringContainsString('Sản phẩm không tồn tại hoặc đang tạm ẩn', $home->body);
    }

    /** TC-CART-08: Xem giỏ trống -> hiện showcart_empty.php với CTA "Tiếp tục mua sắm". */
    public function testEmptyCartShowsEmptyState(): void
    {
        $resp = $this->freshClient()->get('/showcart');
        self::assertStringContainsString('Tiếp tục mua sắm', $resp->body);
    }

    /** TC-CART-09: Cập nhật số lượng qua POST /updatecart -> cart[1]=5, flash message. */
    public function testUpdateCartQuantity(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 2);
        $csrf = $this->csrfFrom($client, '/showcart');
        $resp = $client->post('/updatecart', ['soluong' => [1 => 5], 'csrf' => $csrf]);
        self::assertSame(302, $resp->status);

        $cart = $client->get('/showcart');
        self::assertStringContainsString('Đã cập nhật giỏ hàng', $cart->body);
        self::assertMatchesRegularExpression('/value="5"/', $cart->body);
    }

    /** TC-CART-10: Set số lượng = 0 khi cập nhật -> SP bị unset khỏi cart. */
    public function testUpdateQuantityToZeroRemovesItem(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 2);
        $csrf = $this->csrfFrom($client, '/showcart');
        $client->post('/updatecart', ['soluong' => [1 => 0], 'csrf' => $csrf]);

        $cart = $client->get('/showcart');
        self::assertStringContainsString('Tiếp tục mua sắm', $cart->body); // giỏ rỗng trở lại
    }

    /** TC-CART-11: Cập nhật với body soluong không phải mảng -> server bỏ qua, redirect không lỗi. */
    public function testUpdateCartWithNonArrayQuantityIsIgnoredGracefully(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 2);
        $csrf = $this->csrfFrom($client, '/showcart');
        $resp = $client->post('/updatecart', ['soluong' => 'abc', 'csrf' => $csrf]);
        self::assertSame(302, $resp->status);
        self::assertSame('/showcart', $resp->location());
    }

    /** TC-CART-12: Xoá 1 SP -> POST /removefromcart -> SP bị unset + flash. (V-SEC-02: giờ là POST+CSRF) */
    public function testRemoveSingleItemFromCart(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 1);
        $this->addToCart($client, 2, 1);
        $csrf = $this->csrfFrom($client, '/showcart');
        $resp = $client->post('/removefromcart', ['id' => 1, 'csrf' => $csrf]);
        self::assertSame(302, $resp->status);

        $cart = $client->get('/showcart');
        self::assertStringContainsString('Đã xóa sản phẩm khỏi giỏ hàng', $cart->body);
        self::assertStringNotContainsString('Dell Inspiron 15', $cart->body);
    }

    /** TC-CART-13: Làm trống giỏ -> POST /clearcart -> cart bị unset hoàn toàn. */
    public function testClearCartEmptiesEverything(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 1);
        $this->addToCart($client, 2, 1);
        $csrf = $this->csrfFrom($client, '/showcart');
        $client->post('/clearcart', ['csrf' => $csrf]);

        $cart = $client->get('/showcart');
        self::assertStringContainsString('Tiếp tục mua sắm', $cart->body);
    }

    /** TC-CART-14: SP trong cart bị admin ẩn/xoá ở background -> view bỏ qua dòng đó
     *  NHƯNG hiển thị cảnh báo cho user (đã fix V-FUN-02, khác hành vi gốc). */
    public function testHiddenProductInCartShowsWarningInsteadOfSilentDrop(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 5, 1);

        $admin = $this->freshClient();
        $this->loginAsAdmin($admin);
        $this->setProductVisibility($admin, 5, 0);

        $cart = $client->get('/showcart');
        self::assertStringContainsString('không còn khả dụng', $cart->body);
    }

    /** TC-CART-16: Giỏ hàng vẫn còn khi refresh lại (lưu trong $_SESSION). */
    public function testCartPersistsAcrossRequestsInSameSession(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 3);
        $cart1 = $client->get('/showcart');
        $cart2 = $client->get('/showcart');
        self::assertStringContainsString('Dell Inspiron 15', $cart1->body);
        self::assertStringContainsString('Dell Inspiron 15', $cart2->body);
    }

    /** TC-CART-17: Đổi trình duyệt/máy (session khác) -> giỏ KHÔNG đồng bộ (chỉ ở session cũ). */
    public function testCartDoesNotSyncAcrossDifferentSessions(): void
    {
        $clientA = $this->freshClient();
        $this->addToCart($clientA, 1, 1);

        $clientB = $this->freshClient(); // session/cookie khác hoàn toàn
        $cartB = $clientB->get('/showcart');
        self::assertStringContainsString('Tiếp tục mua sắm', $cartB->body); // giỏ B vẫn trống
    }

    // ---------- Helper ----------

    private function setProductVisibility(\Tests\Support\HttpClient $admin, int $id, int $anhien): void
    {
        $edit = $admin->get('/admin/editsp', ['id' => $id]);
        $csrf = $edit->csrfToken();
        preg_match('/id="ten_sp"[^>]*value="([^"]*)"/', $edit->body, $mName);
        preg_match('/id="ngay"[^>]*value="([^"]*)"/', $edit->body, $mDate);
        preg_match('/id="gia"[^>]*value="([^"]*)"/', $edit->body, $mGia);
        preg_match('/id="gia_km"[^>]*value="([^"]*)"/', $edit->body, $mGiaKm);
        $admin->post('/admin/editsp_', [
            'id_sp' => $id,
            'id_loai' => 1,
            'ten_sp' => html_entity_decode($mName[1] ?? 'SP'),
            'ngay' => $mDate[1] ?? date('Y-m-d'),
            'gia' => $mGia[1] ?? 1000000,
            'gia_km' => $mGiaKm[1] ?? 0,
            'anhien' => $anhien,
            'hot' => 0,
            'mota' => '',
            'csrf' => $csrf,
        ]);
    }
}
