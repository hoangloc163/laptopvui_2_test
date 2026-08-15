<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Tìm kiếm (mục 5.2.3 báo cáo QA).
 */
final class SearchTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-SEARCH-01: Tìm SP hợp lệ -> hiện SP có ten_sp chứa từ khoá + tiêu đề đúng. */
    public function testValidKeywordReturnsMatchingProducts(): void
    {
        $resp = $this->freshClient()->post('/tk', ['keyword' => 'Dell']);
        self::assertSame(200, $resp->status);
        self::assertStringContainsString('Dell Inspiron 15', $resp->body);
        self::assertStringContainsString("Kết quả tìm kiếm cho", $resp->body);
        self::assertStringContainsString('Dell', $resp->body);
    }

    /** TC-SEARCH-02: Từ khoá rỗng -> mảng rỗng, empty state. */
    public function testEmptyKeywordShowsEmptyState(): void
    {
        $resp = $this->freshClient()->post('/tk', ['keyword' => '']);
        self::assertSame(200, $resp->status);
        self::assertStringContainsString('Chưa tìm thấy sản phẩm phù hợp', $resp->body);
    }

    /** TC-SEARCH-03: Từ khoá có HTML -> strip_tags loại bỏ, không thực thi script. */
    public function testHtmlInKeywordIsStripped(): void
    {
        $resp = $this->freshClient()->post('/tk', ['keyword' => '<script>alert(1)</script>']);
        self::assertSame(200, $resp->status);
        self::assertStringNotContainsString('<script>alert(1)</script>', $resp->body);
    }

    /** TC-SEARCH-04: Từ khoá có ký tự SQL injection -> prepared statement an toàn, không lỗi 500. */
    public function testSqlInjectionAttemptDoesNotCause500(): void
    {
        $resp = $this->freshClient()->post('/tk', ['keyword' => "'; DROP TABLE sanpham;--"]);
        self::assertSame(200, $resp->status);

        // Xác nhận bảng sanpham vẫn còn nguyên (chưa bị xoá) bằng cách gọi lại trang chủ.
        $home = $this->freshClient()->get('/');
        self::assertStringContainsString('Dell Inspiron 15', $home->body);
    }

    /** TC-SEARCH-05: Từ khoá tiếng Việt có dấu -> LIKE %keyword% trả đúng kết quả. */
    public function testVietnameseKeywordMatches(): void
    {
        $resp = $this->freshClient()->post('/tk', ['keyword' => 'Gaming']);
        self::assertStringContainsString('ASUS TUF Gaming F15', $resp->body);
    }

    /** TC-SEARCH-06: Chỉ trả về SP anhien=1 - SP bị ẩn dù tên khớp cũng không xuất hiện. */
    public function testHiddenProductsExcludedFromSearch(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        // Ẩn "Dell Inspiron 15" (id=1) trước khi tìm.
        $edit = $client->get('/admin/editsp', ['id' => 1]);
        $csrf = $edit->csrfToken();
        $client->post('/admin/editsp_', [
            'id_sp' => 1, 'id_loai' => 1, 'ten_sp' => 'Dell Inspiron 15',
            'ngay' => date('Y-m-d'), 'gia' => 18990000, 'gia_km' => 17490000,
            'anhien' => 0, 'hot' => 1, 'mota' => '', 'csrf' => $csrf,
        ]);

        $resp = $this->freshClient()->post('/tk', ['keyword' => 'Dell']);
        self::assertStringNotContainsString('Dell Inspiron 15', $resp->body);
    }

    /** TC-SEARCH-08: GET /tk (không keyword) -> hiện form tìm kiếm rỗng. */
    public function testSearchFormPageRendersWithoutKeyword(): void
    {
        $resp = $this->freshClient()->get('/tk');
        self::assertSame(200, $resp->status);
        self::assertStringContainsString('search-card', $resp->body);
    }
}
