<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Unit test cho tầng model (business rules BR-01..BR-15), chạy độc lập với
 * HTTP server, dùng SQLite in-memory riêng cho từng test để cô lập hoàn toàn.
 */
final class SanphamModelTest extends TestCase
{
    private PDO $pdo;
    private object $model;

    protected function setUp(): void
    {
        if (!defined('BASE_DIR')) {
            define('BASE_DIR', dirname(__DIR__, 2));
        }
        require_once BASE_DIR . '/models/database.php';
        require_once BASE_DIR . '/models/sanpham.php';

        // Dùng Reflection để tạo instance sanpham nhưng thay $conn bằng SQLite in-memory
        // riêng của test (tránh đụng file demo.sqlite dùng chung với Feature test).
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec("
            CREATE TABLE loai (id_loai INTEGER PRIMARY KEY AUTOINCREMENT, ten_loai TEXT NOT NULL UNIQUE, thutu INTEGER NOT NULL DEFAULT 0, anhien INTEGER NOT NULL DEFAULT 1);
            CREATE TABLE sanpham (id_sp INTEGER PRIMARY KEY AUTOINCREMENT, id_loai INTEGER NOT NULL, ten_sp TEXT NOT NULL, gia INTEGER NOT NULL DEFAULT 0, gia_km INTEGER NOT NULL DEFAULT 0, hinh TEXT NOT NULL DEFAULT '', soluotxem INTEGER NOT NULL DEFAULT 0, ngay TEXT NOT NULL, hot INTEGER NOT NULL DEFAULT 0, anhien INTEGER NOT NULL DEFAULT 1, mota TEXT NOT NULL DEFAULT '');
            CREATE TABLE donhang (id_dh INTEGER PRIMARY KEY AUTOINCREMENT, hoten TEXT NOT NULL, email TEXT NOT NULL, diachi TEXT NOT NULL, dienthoai TEXT NOT NULL);
            CREATE TABLE donhangchitiet (id INTEGER PRIMARY KEY AUTOINCREMENT, id_dh INTEGER NOT NULL, id_sp INTEGER NOT NULL, ten_sp TEXT NOT NULL, soluong INTEGER NOT NULL, gia INTEGER NOT NULL);
        ");
        $this->pdo->exec("INSERT INTO loai (ten_loai, thutu, anhien) VALUES ('Test Loai', 1, 1)");
        $this->pdo->exec("INSERT INTO sanpham (id_loai, ten_sp, gia, gia_km, hinh, soluotxem, ngay, hot, anhien, mota)
            VALUES (1, 'SP anhien=1', 1000000, 0, 'upload/a.jpg', 0, '2026-01-01', 0, 1, '')");
        $this->pdo->exec("INSERT INTO sanpham (id_loai, ten_sp, gia, gia_km, hinh, soluotxem, ngay, hot, anhien, mota)
            VALUES (1, 'SP anhien=0', 1000000, 0, 'upload/b.jpg', 0, '2026-01-01', 0, 0, '')");

        $model = (new \ReflectionClass('sanpham'))->newInstanceWithoutConstructor();
        $ref = new \ReflectionClass($model);
        $connProp = $ref->getParentClass()->getProperty('conn');
        $connProp->setAccessible(true);
        $connProp->setValue($model, $this->pdo);
        $this->model = $model;
    }

    /** BR-04: không được thêm/hiển thị SP có anhien=0 - detail() vẫn trả về record (kiểm tra ở controller),
     *  nhưng demSPTrongLoai/sanphamTrongLoai phải loại trừ SP ẩn. */
    public function testHiddenProductsExcludedFromCategoryListing(): void
    {
        $list = $this->model->sanphamTrongLoai(1, 1, 10);
        $names = array_column($list, 'ten_sp');
        self::assertContains('SP anhien=1', $names);
        self::assertNotContains('SP anhien=0', $names);
    }

    /** BR-06: taoDonHang() phải throw nếu KHÔNG có SP hợp lệ nào trong giỏ (toàn bộ anhien=0 hoặc không tồn tại). */
    public function testCreateOrderThrowsWhenNoValidItems(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->model->taoDonHang('A', 'a@x.com', 'addr', '0912345678', [2 => 1, 999 => 1]); // id=2 ẩn, id=999 không tồn tại
    }

    /** BR-13: đơn hàng phải snapshot ten_sp + gia tại thời điểm tạo (dùng gia_km nếu có khuyến mãi hợp lệ). */
    public function testOrderSnapshotsNameAndPriceAtCreationTime(): void
    {
        $this->pdo->exec("UPDATE sanpham SET gia = 1000000, gia_km = 800000 WHERE id_sp = 1");
        $idDh = $this->model->taoDonHang('A', 'a@x.com', 'addr', '0912345678', [1 => 2]);

        // Đổi giá SAU khi đã tạo đơn.
        $this->pdo->exec("UPDATE sanpham SET gia = 1, gia_km = 0 WHERE id_sp = 1");

        $stmt = $this->pdo->prepare("SELECT * FROM donhangchitiet WHERE id_dh = :id");
        $stmt->execute(['id' => $idDh]);
        $item = $stmt->fetch();

        self::assertSame('SP anhien=1', $item['ten_sp']);
        self::assertSame(800000, (int)$item['gia'], 'Phải dùng gia_km (khuyến mãi) làm đơn giá snapshot');
    }

    /** BR-01 (mức model): giá hiển thị dùng gia_km khi 0 < gia_km < gia, ngược lại dùng gia gốc. */
    public function testEffectivePriceLogicMatchesPromotionRule(): void
    {
        $this->pdo->exec("UPDATE sanpham SET gia = 1000000, gia_km = 1200000 WHERE id_sp = 1"); // gia_km > gia -> invalid promo
        $idDh = $this->model->taoDonHang('A', 'a@x.com', 'addr', '0912345678', [1 => 1]);
        $stmt = $this->pdo->prepare("SELECT gia FROM donhangchitiet WHERE id_dh = :id");
        $stmt->execute(['id' => $idDh]);
        $gia = (int)$stmt->fetchColumn();
        self::assertSame(1000000, $gia, 'gia_km > gia phải bị bỏ qua, dùng giá gốc');
    }

    /** timKiemSanPham(): chỉ khớp SP anhien=1 khi onlyVisible=true (dùng bởi search công khai). */
    public function testSearchOnlyReturnsVisibleProductsWhenRequested(): void
    {
        $results = $this->model->timKiemSanPham('SP', 1, 10, 'ten_sp', 'ASC', true);
        $names = array_column($results, 'ten_sp');
        self::assertContains('SP anhien=1', $names);
        self::assertNotContains('SP anhien=0', $names);
    }

    /** timKiemSanPham(): admin (onlyVisible=false) thấy cả SP ẩn. */
    public function testAdminSearchSeesHiddenProductsToo(): void
    {
        $results = $this->model->timKiemSanPham('SP', 1, 10, 'ten_sp', 'ASC', false);
        self::assertCount(2, $results);
    }

    /** timKiemSanPham(): sort chỉ chấp nhận whitelist (ten_sp, gia, ngay) - tránh SQL injection qua ORDER BY. */
    public function testSortColumnIsWhitelisted(): void
    {
        // Truyền cột không hợp lệ -> phải fallback về ten_sp thay vì lỗi hoặc injection.
        $results = $this->model->timKiemSanPham('SP', 1, 10, 'id_sp; DROP TABLE sanpham;--', 'ASC', false);
        self::assertCount(2, $results); // Không lỗi, không bị injection, bảng vẫn còn nguyên dữ liệu
    }
}
