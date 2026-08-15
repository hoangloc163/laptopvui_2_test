<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/**
 * Nhóm test case: Admin - Quản lý danh mục (mục 5.2.8 báo cáo QA).
 */
final class AdminCategoryTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    /** TC-ADM-LO-01: GET /admin/loai -> hiển thị bảng danh mục có phân trang. */
    public function testCategoryListRenders(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $resp = $client->get('/admin/loai');
        self::assertSame(200, $resp->status);
        self::assertStringContainsString('Laptop văn phòng', $resp->body);
        self::assertStringContainsString('Laptop gaming', $resp->body);
        self::assertStringContainsString('MacBook', $resp->body);
    }

    /** TC-ADM-LO-02: Thêm danh mục hợp lệ -> INSERT thành công. */
    public function testAddValidCategorySucceeds(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $resp = $client->post('/admin/addloai_', ['ten_loai' => 'Ultrabook', 'thutu' => 5, 'anhien' => 1, 'csrf' => $csrf]);
        self::assertSame('/admin/loai', $resp->location());

        $list = $client->get('/admin/loai');
        self::assertStringContainsString('Ultrabook', $list->body);
        self::assertStringContainsString('Đã thêm danh mục', $list->body);
    }

    /** TC-ADM-LO-03 (đã fix V-FUN-09): tên trùng -> KHÔNG còn die(), redirect kèm error_message. */
    public function testDuplicateCategoryNameShowsErrorInsteadOfBlankPage(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $resp = $client->post('/admin/addloai_', ['ten_loai' => 'Laptop gaming', 'thutu' => 0, 'anhien' => 1, 'csrf' => $csrf]);
        self::assertSame(302, $resp->status, 'Không còn die() cho lỗi trùng tên');
        $form = $client->get('/admin/addloai');
        self::assertStringContainsString('Tên danh mục đã tồn tại', $form->body);
    }

    /** TC-ADM-LO-04: Tên danh mục rỗng -> lỗi (redirect, không die()). */
    public function testEmptyCategoryNameShowsError(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $resp = $client->post('/admin/addloai_', ['ten_loai' => '', 'thutu' => 0, 'anhien' => 1, 'csrf' => $csrf]);
        self::assertSame(302, $resp->status);
        $form = $client->get('/admin/addloai');
        self::assertStringContainsString('Tên danh mục không được để trống', $form->body);
    }

    /** TC-ADM-LO-05: anhien không phải 0/1 -> lỗi "Trạng thái danh mục không hợp lệ." */
    public function testInvalidVisibilityValueShowsError(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $client->post('/admin/addloai_', ['ten_loai' => 'Test XYZ', 'thutu' => 0, 'anhien' => 2, 'csrf' => $csrf]);
        $form = $client->get('/admin/addloai');
        self::assertStringContainsString('Trạng thái danh mục không hợp lệ', $form->body);
    }

    /** TC-ADM-LO-06: Sửa danh mục - đổi tên hợp lệ -> UPDATE thành công. */
    public function testEditCategorySucceeds(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $edit = $client->get('/admin/editloai', ['id' => 1]);
        $csrf = $edit->csrfToken();
        $client->post('/admin/editloai_', ['id_loai' => 1, 'ten_loai' => 'Laptop văn phòng (đổi tên)', 'thutu' => 1, 'anhien' => 1, 'csrf' => $csrf]);

        $list = $client->get('/admin/loai');
        self::assertStringContainsString('Laptop văn phòng (đổi tên)', $list->body);
        self::assertStringContainsString('Đã cập nhật danh mục', $list->body);
    }

    /** TC-ADM-LO-07: Xoá danh mục chưa có SP -> DELETE thành công. */
    public function testDeleteEmptyCategorySucceeds(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $client->post('/admin/addloai_', ['ten_loai' => 'Sẽ xoá', 'thutu' => 9, 'anhien' => 1, 'csrf' => $csrf]);

        $list = $client->get('/admin/loai');
        preg_match('/Sẽ xoá.*?editloai\?id=(\d+)/s', $list->body, $m);
        self::assertNotEmpty($m);
        $newId = (int)$m[1];

        $delCsrf = $list->csrfToken();
        $client->post('/admin/deleteloai_', ['id' => $newId, 'csrf' => $delCsrf]);

        $after = $client->get('/admin/loai');
        self::assertStringContainsString('Đã xóa danh mục', $after->body);
        self::assertStringNotContainsString('Sẽ xoá', $after->body);
    }

    /** TC-ADM-LO-08: Xoá danh mục đang có SP -> error "Không thể xóa danh mục đang có sản phẩm." */
    public function testDeleteCategoryWithProductsIsBlocked(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $list = $client->get('/admin/loai');
        $csrf = $list->csrfToken();
        // Category id=1 "Laptop văn phòng" đang có SP (Dell Inspiron 15, Lenovo IdeaPad).
        $client->post('/admin/deleteloai_', ['id' => 1, 'csrf' => $csrf]);

        $after = $client->get('/admin/loai');
        self::assertStringContainsString('Không thể xóa danh mục đang có sản phẩm', $after->body);
        self::assertStringContainsString('Laptop văn phòng', $after->body); // vẫn còn
    }

    /** TC-ADM-LO-09: thutu số âm -> max(0,...) -> chuyển về 0. */
    public function testNegativeSortOrderIsClampedToZero(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $client->post('/admin/addloai_', ['ten_loai' => 'Thu tu am', 'thutu' => -5, 'anhien' => 1, 'csrf' => $csrf]);

        $list = $client->get('/admin/loai');
        preg_match('/Thu tu am<\/strong><\/td>\s*<td data-label="Thứ tự">(\d+)/s', $list->body, $m);
        self::assertSame('0', $m[1] ?? null);
    }

    /** TC-ADM-LO-10: ten_loai chứa HTML -> strip_tags loại bỏ, chỉ còn text thuần. */
    public function testHtmlInCategoryNameIsStripped(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $csrf = $this->csrfFrom($client, '/admin/addloai');
        $client->post('/admin/addloai_', ['ten_loai' => '<script>x</script>', 'thutu' => 0, 'anhien' => 1, 'csrf' => $csrf]);

        $list = $client->get('/admin/loai');
        self::assertStringNotContainsString('<script>x</script>', $list->body);
        self::assertStringContainsString('>x<', $list->body);
    }

    /** Bổ sung (AC-19.4 / V-SEC-02): xoá danh mục qua GET không còn khả dụng - route đã bị gỡ. */
    public function testForgedGetRequestCannotDeleteCategoryAnymore(): void
    {
        $client = $this->freshClient();
        $this->loginAsAdmin($client);
        $resp = $client->get('/admin/deleteloai', ['id' => 2]);
        self::assertSame(404, $resp->status);
        $list = $client->get('/admin/loai');
        self::assertStringContainsString('Laptop gaming', $list->body);
    }
}
