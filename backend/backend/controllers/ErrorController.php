<?php
require_once "models/sanpham.php";

/**
 * Xử lý các lỗi ở tầng router (route không khớp, phương thức không hỗ trợ)
 * bằng trang lỗi có đầy đủ header/footer/menu thay vì die() text thô
 * (AC-30.1, AC-30.3, V-UX-01).
 */
class ErrorController
{
    private sanpham $model;
    public $listloai;

    public function __construct()
    {
        $this->model = new sanpham();
        $this->listloai = $this->model->layListLoai();
    }

    public function notFound(string $route = ''): void
    {
        http_response_code(404);
        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = "Không tìm thấy trang";
        $notFoundMessage = "Không tìm thấy đường dẫn: " . $route;
        $view = "errors/404.php";
        include "views/layout.php";
    }

    public function methodNotAllowed(string $method = ''): void
    {
        http_response_code(405);
        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = "Phương thức không được hỗ trợ";
        $notFoundMessage = "Phương thức không được hỗ trợ: " . strtoupper($method);
        $view = "errors/404.php";
        include "views/layout.php";
    }
}
