<?php
require_once "models/loai.php";
require_once BASE_DIR . "/helpers/csrf.php";

class AdminLoaiController
{
    private loai $model;

    public function __construct()
    {
        $this->model = new loai();
    }

    public function index(): void
    {
        $this->checkLoginAdmin();
        global $params;
        $pageNum = max(1, (int)($params['page'] ?? 1));
        $pageSize = 10;
        $demLoaiSP = $this->model->demLoaiSP();
        $tongSoTrang = max(1, (int)ceil($demLoaiSP / $pageSize));
        $listLoaiSP = $this->model->danhSachLoaiSP($pageNum, $pageSize);
        $tittlePage = "Quản lý danh mục";
        $viewnoidung = "views/admin/loaisp.php";
        include "views/admin/layout.php";
    }

    public function add(): void
    {
        $this->checkLoginAdmin();
        $formData = $_SESSION['form_data'] ?? [];
        unset($_SESSION['form_data']);
        $tittlePage = "Thêm danh mục";
        $viewnoidung = "views/admin/loaispthem.php";
        include "views/admin/layout.php";
    }

    public function add_(): void
    {
        $this->checkLoginAdmin();
        csrf_require();

        $input = $this->validatedInput();
        if ($input === null) {
            header("Location: " . ROOT_URL . "admin/addloai");
            exit();
        }
        [$tenLoai, $thuTu, $anHien] = $input;

        if ($this->model->isTenLoaiExists($tenLoai)) {
            // AC-19.2: không còn die() -> redirect kèm error + giữ dữ liệu form.
            $_SESSION['error_message'] = "Tên danh mục đã tồn tại.";
            header("Location: " . ROOT_URL . "admin/addloai");
            exit();
        }

        $this->model->luuloaisanpham($tenLoai, $thuTu, $anHien);
        unset($_SESSION['form_data']);
        $_SESSION['success_message'] = "Đã thêm danh mục.";
        header("Location: " . ROOT_URL . "admin/loai");
        exit();
    }

    public function edit(): void
    {
        $this->checkLoginAdmin();
        global $params;
        $id = (int)($params['id'] ?? 0);
        $loai = $this->model->detail($id);
        if (!$loai) {
            http_response_code(404);
            $notFoundMessage = "Không tìm thấy danh mục.";
            $tittlePage = "Không tìm thấy";
            $viewnoidung = "views/errors/404.php";
            include "views/admin/layout.php";
            return;
        }

        $formData = $_SESSION['form_data'] ?? null;
        unset($_SESSION['form_data']);
        if (is_array($formData)) {
            $loai = array_merge($loai, $formData);
        }

        $tittlePage = "Chỉnh sửa danh mục";
        $viewnoidung = "views/admin/loaispsua.php";
        include "views/admin/layout.php";
    }

    public function edit_(): void
    {
        $this->checkLoginAdmin();
        csrf_require();

        $idLoai = (int)($_POST['id_loai'] ?? 0);
        $input = $this->validatedInput();
        if ($input === null) {
            header("Location: " . ROOT_URL . "admin/editloai?id={$idLoai}");
            exit();
        }
        [$tenLoai, $thuTu, $anHien] = $input;

        if ($this->model->isTenLoaiExists($tenLoai) && $tenLoai !== $this->model->detail($idLoai)['ten_loai']) {
            $_SESSION['error_message'] = "Tên danh mục đã tồn tại.";
            header("Location: " . ROOT_URL . "admin/editloai?id={$idLoai}");
            exit();
        }

        $this->model->capnhatloai($idLoai, $tenLoai, $thuTu, $anHien);
        unset($_SESSION['form_data']);
        $_SESSION['success_message'] = "Đã cập nhật danh mục.";
        header("Location: " . ROOT_URL . "admin/loai");
        exit();
    }

    public function delete(): void
    {
        // AC-19.4: xoá danh mục cũng chuyển sang POST + CSRF giống US-18.
        $this->checkLoginAdmin();
        csrf_require();

        $id = (int)($_POST['id'] ?? 0);
        if ($this->model->demSanPhamTrongLoai($id) > 0) {
            $_SESSION['error_message'] = "Không thể xóa danh mục đang có sản phẩm.";
        } elseif (!$this->model->detail($id)) {
            $_SESSION['error_message'] = "Danh mục không tồn tại hoặc đã bị xóa trước đó.";
        } else {
            $this->model->deleteLoaiSP($id);
            $_SESSION['success_message'] = "Đã xóa danh mục.";
        }
        header("Location: " . ROOT_URL . "admin/loai");
        exit();
    }

    private function validatedInput(): ?array
    {
        $tenLoai = trim(strip_tags($_POST['ten_loai'] ?? ''));
        $thuTu = max(0, (int)($_POST['thutu'] ?? 0));
        $anHien = (int)($_POST['anhien'] ?? 1);

        $_SESSION['form_data'] = ['ten_loai' => $tenLoai, 'thutu' => $thuTu, 'anhien' => $anHien];

        if ($tenLoai === '') {
            $_SESSION['error_message'] = "Tên danh mục không được để trống.";
            return null;
        }
        if (!in_array($anHien, [0, 1], true)) {
            $_SESSION['error_message'] = "Trạng thái danh mục không hợp lệ.";
            return null;
        }
        return [$tenLoai, $thuTu, $anHien];
    }

    private function checkLoginAdmin(): void
    {
        if (!isset($_SESSION['vaitro']) || (int)$_SESSION['vaitro'] !== 1) {
            $_SESSION['back'] = $_SERVER['REQUEST_URI'];
            header("Location: " . ROOT_URL . "admin/login");
            exit();
        }
    }
}
