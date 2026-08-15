<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Xem chi tiết sản phẩm và danh mục (mục 5.2.2 báo cáo QA).
 */
final class ProductDetailCategoryTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-DETAIL-01: Xem chi tiết SP tồn tại -> hiện đủ thông tin, soluotxem +1 sau khi refresh. */
    public function testViewingProductDetailIncrementsViewCount(): void
    {
        $client = $this->freshClient();
        $resp = $client->get('/sp', ['id' => 1]);
        self::assertSame(200, $resp->status);
        self::assertStringContainsString('Dell Inspiron 15', $resp->body);
        preg_match('/([\d.,]+)\s*lượt xem/u', $resp->body, $m1);
        $before = (int)str_replace([',', '.'], '', $m1[1] ?? '0');

        $client->get('/sp', ['id' => 1]); // refresh lần nữa

        $resp2 = $client->get('/sp', ['id' => 1]);
        preg_match('/([\d.,]+)\s*lượt xem/u', $resp2->body, $m2);
        $after = (int)str_replace([',', '.'], '', $m2[1] ?? '0');

        self::assertGreaterThan($before, $after, 'soluotxem phải tăng sau mỗi lần xem chi tiết');
    }

    /** TC-DETAIL-02: ID SP không tồn tại -> HTTP 404. */
    public function testNonExistentProductReturns404(): void
    {
        $resp = $this->freshClient()->get('/sp', ['id' => 99999]);
        self::assertSame(404, $resp->status);
        self::assertStringContainsString('Không tìm thấy sản phẩm', $resp->body);
    }

    /** TC-DETAIL-03: ID SP là chuỗi -> ép kiểu (int)0 -> 404. */
    public function testNonNumericIdReturns404(): void
    {
        $resp = $this->freshClient()->get('/sp', ['id' => 'abc']);
        self::assertSame(404, $resp->status);
    }

    /** TC-DETAIL-04: ID SP âm -> max(0,...) -> 0 -> 404. */
    public function testNegativeIdReturns404(): void
    {
        $resp = $this->freshClient()->get('/sp', ['id' => -5]);
        self::assertSame(404, $resp->status);
    }

    /** TC-DETAIL-05: SP đã ẩn (anhien=0) -> guest xem detail -> 404. */
    public function testHiddenProductReturns404ForGuest(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $this->hideProduct($client, 1);

        $guest = $this->freshClient();
        $resp = $guest->get('/sp', ['id' => 1]);
        self::assertSame(404, $resp->status);
    }

    /** TC-DETAIL-06: SP có giá khuyến mãi -> hiện nhãn "Đang giảm giá" + giá KM + giá gốc gạch ngang. */
    public function testPromotedPriceShowsSaleBadgeAndStrikethrough(): void
    {
        // Dell Inspiron 15 (id=1): gia=18990000, gia_km=17490000 (0 < gia_km < gia).
        $resp = $this->freshClient()->get('/sp', ['id' => 1]);
        self::assertStringContainsString('Đang giảm giá', $resp->body);
        self::assertStringContainsString('<del>', $resp->body);
    }

    /** TC-DETAIL-07: SP không có KM (gia_km=0) -> chỉ hiện 1 mức giá. */
    public function testProductWithoutPromotionShowsSinglePrice(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        // Đặt gia_km=0 cho SP id=1 để kiểm tra rẽ nhánh không khuyến mãi.
        $this->editProductPromotion($client, 1, 0);

        $resp = $this->freshClient()->get('/sp', ['id' => 1]);
        self::assertStringNotContainsString('Đang giảm giá', $resp->body);
        self::assertStringNotContainsString('<del>', $resp->body);
    }

    /** TC-DETAIL-08: Mô tả có ký tự đặc biệt <, >, & -> escape qua htmlspecialchars, không XSS. */
    public function testDescriptionWithSpecialCharsIsEscaped(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $payload = '<script>alert(1)</script> & "quotes"';
        $this->editProductDescription($client, 1, $payload);

        $resp = $this->freshClient()->get('/sp', ['id' => 1]);
        self::assertStringNotContainsString('<script>alert(1)</script>', $resp->body);
        self::assertStringContainsString('&lt;script&gt;', $resp->body);
    }

    /** TC-DETAIL-09: Mô tả rỗng -> fallback "Thông tin sản phẩm đang được cập nhật." */
    public function testEmptyDescriptionShowsFallback(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $this->editProductDescription($client, 1, '');

        $resp = $this->freshClient()->get('/sp', ['id' => 1]);
        self::assertStringContainsString('Thông tin sản phẩm đang được cập nhật.', $resp->body);
    }

    /** TC-DETAIL-10: Danh mục hợp lệ -> hiện tối đa 12 SP, phân trang nếu > 12. */
    public function testCategoryPageShowsProducts(): void
    {
        $resp = $this->freshClient()->get('/loai', ['idloai' => 1, 'page' => 1]);
        self::assertSame(200, $resp->status);
        self::assertStringContainsString('Dell Inspiron 15', $resp->body); // id_loai=1
    }

    /** TC-DETAIL-11: Danh mục không tồn tại -> HTTP 404. */
    public function testNonExistentCategoryReturns404(): void
    {
        $resp = $this->freshClient()->get('/loai', ['idloai' => 999]);
        self::assertSame(404, $resp->status);
    }

    /** TC-DETAIL-12: Trang vượt quá tổng số trang -> pageNum bị min() về tongSoTrang, không lỗi 500. */
    public function testPageBeyondTotalIsClampedNotError(): void
    {
        $resp = $this->freshClient()->get('/loai', ['idloai' => 1, 'page' => 99]);
        self::assertSame(200, $resp->status);
    }

    /** TC-DETAIL-13: Danh mục rỗng -> tongSoTrang=1, trang hiển thị trống nhưng không lỗi. */
    public function testEmptyCategoryShowsWithoutError(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $client->post('/admin/addloai_', ['ten_loai' => 'Danh mục rỗng test', 'thutu' => 9, 'anhien' => 1, 'csrf' => $csrf]);

        $resp = $client->get('/admin/loai');
        preg_match('/Danh mục rỗng test.*?editloai\?id=(\d+)/s', $resp->body, $m);
        self::assertNotEmpty($m, 'Không tìm thấy id danh mục vừa tạo');
        $newId = (int)$m[1];

        $guest = $this->freshClient();
        $catResp = $guest->get('/loai', ['idloai' => $newId]);
        self::assertSame(200, $catResp->status);
    }

    // ---------- Helpers dùng riêng cho lớp test này ----------

    private function hideProduct(\Tests\Support\HttpClient $client, int $id): void
    {
        $edit = $client->get('/admin/editsp', ['id' => $id]);
        $csrf = $edit->csrfToken();
        preg_match('/name="id_loai"[^>]*>.*?<option value="(\d+)" selected/s', $edit->body, $mLoai);
        $client->post('/admin/editsp_', [
            'id_sp' => $id,
            'id_loai' => (int)($mLoai[1] ?? 1),
            'ten_sp' => $this->extractValue($edit->body, 'ten_sp'),
            'ngay' => $this->extractValue($edit->body, 'ngay'),
            'gia' => $this->extractValue($edit->body, 'gia'),
            'gia_km' => $this->extractValue($edit->body, 'gia_km'),
            'anhien' => 0,
            'hot' => 0,
            'mota' => '',
            'csrf' => $csrf,
        ]);
    }

    private function editProductPromotion(\Tests\Support\HttpClient $client, int $id, int $giaKm): void
    {
        $edit = $client->get('/admin/editsp', ['id' => $id]);
        $csrf = $edit->csrfToken();
        $client->post('/admin/editsp_', [
            'id_sp' => $id,
            'id_loai' => 1,
            'ten_sp' => $this->extractValue($edit->body, 'ten_sp'),
            'ngay' => $this->extractValue($edit->body, 'ngay'),
            'gia' => $this->extractValue($edit->body, 'gia'),
            'gia_km' => $giaKm,
            'anhien' => 1,
            'hot' => 1,
            'mota' => '',
            'csrf' => $csrf,
        ]);
    }

    private function editProductDescription(\Tests\Support\HttpClient $client, int $id, string $mota): void
    {
        $edit = $client->get('/admin/editsp', ['id' => $id]);
        $csrf = $edit->csrfToken();
        $client->post('/admin/editsp_', [
            'id_sp' => $id,
            'id_loai' => 1,
            'ten_sp' => $this->extractValue($edit->body, 'ten_sp'),
            'ngay' => $this->extractValue($edit->body, 'ngay'),
            'gia' => $this->extractValue($edit->body, 'gia'),
            'gia_km' => $this->extractValue($edit->body, 'gia_km'),
            'anhien' => 1,
            'hot' => 1,
            'mota' => $mota,
            'csrf' => $csrf,
        ]);
    }

    private function extractValue(string $html, string $field): string
    {
        if (preg_match('/id="' . preg_quote($field, '/') . '"[^>]*value="([^"]*)"/', $html, $m)) {
            return html_entity_decode($m[1]);
        }
        return '';
    }
}
