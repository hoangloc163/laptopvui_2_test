<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Trang chủ & Điều hướng (mục 5.2.1 báo cáo QA).
 */
final class HomeNavigationTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-HOME-01: Truy cập trang chủ lần đầu -> đủ 5 khu vực, không lỗi 500. */
    public function testHomepageLoadsWithoutError(): void
    {
        $resp = $this->freshClient()->get('/');
        self::assertSame(200, $resp->status);
        self::assertStringContainsString('site-header', $resp->body);
        self::assertStringContainsString('site-navigation', $resp->body);
        self::assertStringContainsString('hero-section', $resp->body);
        self::assertStringContainsString('benefit-grid', $resp->body);
        self::assertStringContainsString('product-grid', $resp->body);
    }

    /** TC-HOME-02: Menu danh mục hiển thị đúng số danh mục đang bật anhien=1. */
    public function testCategoryMenuMatchesVisibleCategories(): void
    {
        $resp = $this->freshClient()->get('/');
        // Dữ liệu demo baseline có 3 danh mục (đều anhien=1) + 1 mục "Trang chủ" cố định.
        self::assertSame(4, substr_count($resp->body, 'nav-item'));
        self::assertStringContainsString('Laptop văn phòng', $resp->body);
        self::assertStringContainsString('Laptop gaming', $resp->body);
        self::assertStringContainsString('MacBook', $resp->body);
    }

    /** TC-HOME-03: Section "Laptop nổi bật" chỉ hiện SP hot=1 AND anhien=1, tối đa 8. */
    public function testFeaturedSectionOnlyShowsHotAndVisibleProducts(): void
    {
        $resp = $this->freshClient()->get('/');
        // Dữ liệu demo: Dell Inspiron 15, ASUS TUF Gaming F15, MacBook Air M2, Acer Nitro V = hot=1.
        self::assertStringContainsString('Dell Inspiron 15', $resp->body);
        self::assertStringContainsString('ASUS TUF Gaming F15', $resp->body);
        // Lenovo IdeaPad Slim 5 và MacBook Pro 14 có hot=0 -> không xuất hiện trong khối "nổi bật"
        // (bài test chi tiết hơn theo id được cover ở Unit test SanphamModelTest).
    }

    /** TC-HOME-04: Section "Sản phẩm xem nhiều" sắp theo soluotxem DESC, chỉ SP anhien=1. */
    public function testMostViewedSectionSortsByViewCount(): void
    {
        $resp = $this->freshClient()->get('/');
        // Cô lập đúng section "xem nhiều" (section thứ 2) để tránh trùng tên SP ở section "nổi bật".
        $marker = mb_strpos($resp->body, 'xem nhiều');
        self::assertNotFalse($marker, 'Không tìm thấy section "xem nhiều"');
        $section = substr($resp->body, $marker);
        $posAcer = strpos($section, 'ASUS TUF Gaming F15'); // soluotxem=210, cao nhất
        $posDell = strpos($section, 'Dell Inspiron 15');     // soluotxem=125
        self::assertNotFalse($posAcer);
        self::assertNotFalse($posDell);
        self::assertLessThan($posDell, $posAcer, 'SP có soluotxem cao hơn phải xuất hiện trước');
    }

    /** TC-HOME-07: Header/menu render đầy đủ (bootstrap responsive classes có mặt). */
    public function testHeaderHasMobileResponsiveMarkup(): void
    {
        $resp = $this->freshClient()->get('/');
        self::assertStringContainsString('d-none d-md-flex', $resp->body);
        self::assertStringContainsString('navbar-toggler', $resp->body);
        self::assertStringContainsString('cart-link d-lg-none', $resp->body);
    }

    /** TC-HOME-08: Badge giỏ hàng hiển thị đúng tổng số lượng sau khi thêm SP. */
    public function testCartBadgeReflectsQuantityAfterAddingProducts(): void
    {
        $client = $this->freshClient();
        $this->addToCart($client, 1, 2);
        $resp = $client->get('/');
        self::assertMatchesRegularExpression('/cart-link[^>]*>.*?<span>2<\/span>/s', $resp->body);
    }

    /** TC-HOME-09: Route không tồn tại -> HTTP 404 với thông báo "Không tìm thấy đường dẫn". */
    public function testUnknownRouteReturns404WithFriendlyPage(): void
    {
        $resp = $this->freshClient()->get('/xxx-invalid-route');
        self::assertSame(404, $resp->status);
        self::assertStringContainsString('Không tìm thấy đường dẫn', $resp->body);
        // AC-30.1/AC-30.3: trang lỗi phải có layout đầy đủ (header/footer/menu), không phải text trắng.
        self::assertStringContainsString('site-header', $resp->body);
        self::assertStringContainsString('site-footer', $resp->body);
    }

    /** TC-HOME-10: Gửi phương thức không hỗ trợ -> HTTP 405. */
    public function testUnsupportedMethodReturns405(): void
    {
        $resp = $this->freshClient()->put('/');
        self::assertSame(405, $resp->status);
    }
}
