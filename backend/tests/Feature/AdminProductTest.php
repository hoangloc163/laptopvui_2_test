<?php

namespace Tests\Feature;

use Tests\Support\TestCase;
use Tests\Support\HttpClient;

/**
 * Nhóm test case: Admin - Quản lý sản phẩm (mục 5.2.7 báo cáo QA).
 */
final class AdminProductTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-ADM-SP-01: GET /admin/sp -> bảng 10 SP/trang với đủ cột. */
    public function testProductListShowsExpectedColumns(): void
    {
        $client = $this->adminClient();
        $resp = $client->get('/admin/sp');
        self::assertSame(200, $resp->status);
        foreach (['Sản phẩm', 'Danh mục', 'Giá', 'Trạng thái', 'Nổi bật', 'Ngày', 'Thao tác'] as $col) {
            self::assertStringContainsString($col, $resp->body);
        }
    }

    /** TC-ADM-SP-02: Tìm SP theo tên -> chỉ hiện SP khớp; nút "Xóa bộ lọc" xuất hiện. */
    public function testSearchFiltersProductList(): void
    {
        $client = $this->adminClient();
        $resp = $client->get('/admin/sp', ['keyword' => 'Dell']);
        self::assertStringContainsString('Dell Inspiron 15', $resp->body);
        self::assertStringNotContainsString('MacBook Air M2', $resp->body);
        self::assertStringContainsString('Xóa bộ lọc', $resp->body);
    }

    /** TC-ADM-SP-03/04: Sắp xếp theo giá/ngày -> toggle ASC/DESC qua query string. */
    public function testSortingByPriceTogglesOrder(): void
    {
        $client = $this->adminClient();
        $asc = $client->get('/admin/sp', ['sort' => 'gia', 'order' => 'ASC']);
        self::assertSame(200, $asc->status);
        self::assertStringContainsString('sort=gia&order=DESC', $asc->body);
    }

    /** TC-ADM-SP-06: Thêm SP đủ thông tin -> INSERT thành công, redirect /admin/sp + flash. */
    public function testAddProductWithValidDataSucceeds(): void
    {
        $client = $this->adminClient();
        $csrf = $this->csrfFrom($client, '/admin/addsp');
        $resp = $client->postMultipart('/admin/addsp_', [
            'ten_sp' => 'Test Laptop Mới', 'id_loai' => 1, 'ngay' => date('Y-m-d'),
            'gia' => 1000000, 'gia_km' => 800000, 'anhien' => 1, 'hot' => 0, 'mota' => 'Mô tả test',
            'csrf' => $csrf,
        ], ['hinh' => ['path' => self::FIXTURES . '/tiny.jpg', 'mime' => 'image/jpeg', 'name' => 'tiny.jpg']]);
        self::assertSame(302, $resp->status);
        self::assertSame('/admin/sp', $resp->location());

        $list = $client->get('/admin/sp');
        self::assertStringContainsString('Đã thêm sản phẩm mới', $list->body);
        self::assertStringContainsString('Test Laptop Mới', $list->body);
    }

    /**
     * TC-ADM-SP-07/08/09/10/11 (đã fix V-FUN-09): các lỗi validate KHÔNG còn die()
     * ra trang trắng; thay vào đó redirect về form kèm error_message + giữ dữ liệu đã nhập.
     */
    public function testInvalidCategoryShowsErrorInsteadOfBlankPage(): void
    {
        $resp = $this->submitAddProduct(['id_loai' => 0]);
        self::assertSame(302, $resp->status, 'AC-16.6: không còn die(), phải redirect');
        $form = $this->clientUsed()->get('/admin/addsp');
        self::assertStringContainsString('Vui lòng chọn danh mục hợp lệ', $form->body);
    }

    public function testEmptyNameShowsErrorInsteadOfBlankPage(): void
    {
        $this->submitAddProduct(['ten_sp' => '']);
        $form = $this->clientUsed()->get('/admin/addsp');
        self::assertStringContainsString('Tên sản phẩm không được để trống', $form->body);
    }

    public function testInvalidDateFormatShowsError(): void
    {
        $this->submitAddProduct(['ngay' => '31/12/2026']);
        $form = $this->clientUsed()->get('/admin/addsp');
        self::assertStringContainsString('Ngày sản phẩm không hợp lệ', $form->body);
    }

    public function testZeroPriceShowsError(): void
    {
        $this->submitAddProduct(['gia' => 0]);
        $form = $this->clientUsed()->get('/admin/addsp');
        self::assertStringContainsString('Giá sản phẩm không hợp lệ', $form->body);
    }

    public function testSalePriceHigherThanRegularShowsError(): void
    {
        $this->submitAddProduct(['gia' => 1000, 'gia_km' => 2000]);
        $form = $this->clientUsed()->get('/admin/addsp');
        self::assertStringContainsString('Giá sản phẩm không hợp lệ', $form->body);
    }

    /** TC-ADM-SP-12: Giá KM = 0 -> được chấp nhận (không giảm giá). */
    public function testZeroSalePriceIsAccepted(): void
    {
        $resp = $this->submitAddProduct(['gia_km' => 0]);
        self::assertSame('/admin/sp', $resp->location());
    }

    /** TC-ADM-SP-13: Không upload ảnh khi thêm -> lỗi "Vui lòng chọn ảnh sản phẩm." (redirect, không còn die()). */
    public function testMissingImageShowsError(): void
    {
        $client = $this->adminClient();
        $csrf = $this->csrfFrom($client, '/admin/addsp');
        $resp = $client->post('/admin/addsp_', [
            'ten_sp' => 'SP không ảnh', 'id_loai' => 1, 'ngay' => date('Y-m-d'),
            'gia' => 1000000, 'gia_km' => 0, 'anhien' => 1, 'hot' => 0, 'mota' => '', 'csrf' => $csrf,
        ]);
        self::assertSame(302, $resp->status);
        $form = $client->get('/admin/addsp');
        self::assertStringContainsString('Vui lòng chọn ảnh sản phẩm', $form->body);
    }

    /** TC-ADM-SP-14: Upload file .pdf giả dạng ảnh -> finfo phát hiện MIME thật -> bị từ chối. */
    public function testFakeImageFileIsRejectedByRealMimeCheck(): void
    {
        $client = $this->adminClient();
        $csrf = $this->csrfFrom($client, '/admin/addsp');
        $resp = $client->postMultipart('/admin/addsp_', [
            'ten_sp' => 'SP ảnh giả', 'id_loai' => 1, 'ngay' => date('Y-m-d'),
            'gia' => 1000000, 'gia_km' => 0, 'anhien' => 1, 'hot' => 0, 'mota' => '', 'csrf' => $csrf,
        ], ['hinh' => ['path' => self::FIXTURES . '/fake.pdf', 'mime' => 'image/jpeg', 'name' => 'fake.jpg']]);
        self::assertSame(302, $resp->status);
        $form = $client->get('/admin/addsp');
        self::assertStringContainsString('Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP', $form->body);
    }

    /** TC-ADM-SP-15: Upload ảnh > 5MB -> bị từ chối. */
    public function testOversizedImageIsRejected(): void
    {
        $client = $this->adminClient();
        $csrf = $this->csrfFrom($client, '/admin/addsp');
        $resp = $client->postMultipart('/admin/addsp_', [
            'ten_sp' => 'SP ảnh to', 'id_loai' => 1, 'ngay' => date('Y-m-d'),
            'gia' => 1000000, 'gia_km' => 0, 'anhien' => 1, 'hot' => 0, 'mota' => '', 'csrf' => $csrf,
        ], ['hinh' => ['path' => self::FIXTURES . '/oversized.jpg', 'mime' => 'image/jpeg', 'name' => 'big.jpg']]);
        self::assertSame(302, $resp->status);
        $form = $client->get('/admin/addsp');
        self::assertStringContainsString('không được vượt quá 5 MB', $form->body);
    }

    /** TC-ADM-SP-18: Sửa SP không upload ảnh mới -> hinh giữ nguyên giá trị cũ. */
    public function testEditingWithoutNewImageKeepsExistingImage(): void
    {
        $client = $this->adminClient();
        $before = $client->get('/admin/editsp', ['id' => 1]);
        preg_match('/<img src="([^"]+)" alt="Ảnh hiện tại"/', $before->body, $mImg);
        $csrf = $before->csrfToken();

        $client->post('/admin/editsp_', [
            'id_sp' => 1, 'id_loai' => 1, 'ten_sp' => 'Dell Inspiron 15',
            'ngay' => date('Y-m-d'), 'gia' => 18990000, 'gia_km' => 17490000,
            'anhien' => 1, 'hot' => 1, 'mota' => 'no change', 'csrf' => $csrf,
        ]);

        $after = $client->get('/admin/editsp', ['id' => 1]);
        preg_match('/<img src="([^"]+)" alt="Ảnh hiện tại"/', $after->body, $mImg2);
        self::assertSame($mImg[1] ?? null, $mImg2[1] ?? null, 'Ảnh phải giữ nguyên khi không upload ảnh mới');
    }

    /** TC-ADM-SP-19: Sửa SP id không tồn tại -> HTTP 404. */
    public function testEditingNonExistentProductReturns404(): void
    {
        $client = $this->adminClient();
        $resp = $client->get('/admin/editsp', ['id' => 99999]);
        self::assertSame(404, $resp->status);
    }

    /** TC-ADM-SP-20: Xoá SP -> DELETE + @unlink ảnh + flash "Đã xóa sản phẩm." (giờ qua POST + CSRF). */
    public function testDeleteProductRemovesItAndShowsFlash(): void
    {
        $client = $this->adminClient();
        $list = $client->get('/admin/sp');
        $csrf = $list->csrfToken();
        $resp = $client->post('/admin/deletesp_', ['id' => 6, 'csrf' => $csrf]); // MacBook Pro 14
        self::assertSame('/admin/sp', $resp->location());

        $after = $client->get('/admin/sp');
        self::assertStringContainsString('Đã xóa sản phẩm', $after->body);
        self::assertStringNotContainsString('MacBook Pro 14', $after->body);
    }

    /** TC-ADM-SP-21: Xoá SP đang có trong đơn hàng -> DELETE vẫn thành công (không có FK ràng buộc, orphan data). */
    public function testDeletingProductReferencedInOrderStillSucceeds(): void
    {
        // Tạo đơn hàng có SP id=1 trước.
        $guest = $this->freshClient();
        $this->addToCart($guest, 1, 1);
        $page = $guest->get('/checkout');
        $guest->post('/checkout_', [
            'hoten' => 'Test', 'email' => 'orphan@x.com', 'dienthoai' => '0912345678',
            'diachi' => 'abc', 'csrf' => $page->csrfToken(), 'checkout_token' => $page->hiddenValue('checkout_token'),
        ]);

        $client = $this->adminClient();
        $list = $client->get('/admin/sp');
        $csrf = $list->csrfToken();
        $resp = $client->post('/admin/deletesp_', ['id' => 1, 'csrf' => $csrf]);
        self::assertSame('/admin/sp', $resp->location());

        // Chi tiết đơn hàng cũ vẫn xem được nhờ snapshot ten_sp/gia (không JOIN sanpham).
        $orders = $client->get('/admin/orders');
        preg_match('/orphan@x\.com.*?admin\/order\?id=(\d+)/s', $orders->body, $m);
        self::assertNotEmpty($m);
        $detail = $client->get('/admin/order', ['id' => (int)$m[1]]);
        self::assertSame(200, $detail->status);
        self::assertStringContainsString('Dell Inspiron 15', $detail->body);
    }

    /** TC-ADM-SP-22 (đã fix): Xoá id không tồn tại -> KHÔNG hiện flash "Đã xóa..." gây hiểu lầm nữa. */
    public function testDeletingNonExistentProductShowsHonestError(): void
    {
        $client = $this->adminClient();
        $list = $client->get('/admin/sp');
        $csrf = $list->csrfToken();
        $client->post('/admin/deletesp_', ['id' => 99999, 'csrf' => $csrf]);
        $after = $client->get('/admin/sp');
        self::assertStringContainsString('không tồn tại hoặc đã bị xóa trước đó', $after->body);
        self::assertStringNotContainsString('Đã xóa sản phẩm.', $after->body);
    }

    /**
     * TC-ADM-SP-23 / V-SEC-01 / V-SEC-02 (đã fix, CRITICAL): route GET
     * /admin/deletesp?id= không còn tồn tại -> ảnh giả mạo <img src="..."> từ site
     * khác không còn thể xoá SP. Xác nhận cả (a) route GET trả 404 và (b) SP
     * KHÔNG bị xoá dù admin đang đăng nhập truy cập URL đó.
     */
    public function testForgedGetRequestCannotDeleteProductAnymore(): void
    {
        $client = $this->adminClient();
        $resp = $client->get('/admin/deletesp', ['id' => 1]);
        self::assertSame(404, $resp->status, 'Route GET /admin/deletesp phải không còn tồn tại (CSRF-forge protection)');

        $list = $client->get('/admin/sp');
        self::assertStringContainsString('Dell Inspiron 15', $list->body, 'SP không được xoá qua GET giả mạo');
    }

    /** Bổ sung: POST xoá SP KHÔNG kèm csrf hợp lệ -> HTTP 419, SP không bị xoá (V-SEC-01). */
    public function testDeleteWithoutCsrfIsRejected(): void
    {
        $client = $this->adminClient();
        $resp = $client->post('/admin/deletesp_', ['id' => 1]); // thiếu csrf
        self::assertSame(419, $resp->status);

        $list = $client->get('/admin/sp');
        self::assertStringContainsString('Dell Inspiron 15', $list->body);
    }

    // ---------- Helpers ----------

    private ?HttpClient $lastClient = null;

    private function adminClient(): HttpClient
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        return $client;
    }

    private function clientUsed(): HttpClient
    {
        return $this->lastClient;
    }

    private function submitAddProduct(array $overrides)
    {
        $client = $this->adminClient();
        $this->lastClient = $client;
        $csrf = $this->csrfFrom($client, '/admin/addsp');
        $data = array_merge([
            'ten_sp' => 'SP hợp lệ', 'id_loai' => 1, 'ngay' => date('Y-m-d'),
            'gia' => 1000000, 'gia_km' => 0, 'anhien' => 1, 'hot' => 0, 'mota' => '',
        ], $overrides, ['csrf' => $csrf]);

        return $client->postMultipart('/admin/addsp_', $data, [
            'hinh' => ['path' => self::FIXTURES . '/tiny.jpg', 'mime' => 'image/jpeg', 'name' => 'tiny.jpg'],
        ]);
    }
}
