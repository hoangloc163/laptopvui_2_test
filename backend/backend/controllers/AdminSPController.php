<?php
require_once "models/sanpham.php";
require_once BASE_DIR . "/helpers/csrf.php";

class AdminSPController
{
    private sanpham $model;

    public function __construct()
    {
        $this->model = new sanpham();
    }

    public function index(): void
    {
        $this->checkLoginAdmin();
        global $params;

        $keyword = trim($params['keyword'] ?? '');
        $pageNum = max(1, (int)($params['page'] ?? 1));
        $pageSize = 10;
        $sort = $params['sort'] ?? '';
        $order = strtoupper($params['order'] ?? '');

        if ($keyword !== '') {
            $demsoSP = $this->model->demSP($keyword, false);
            $listsp = $this->model->timKiemSanPham($keyword, $pageNum, $pageSize, $sort ?: 'ten_sp', $order ?: 'ASC', false);
        } else {
            $demsoSP = $this->model->demSP('', false);
            $listsp = $this->model->danhsachsanpham($pageNum, $pageSize, $sort, $order);
        }

        $tongSoTrang = max(1, (int)ceil($demsoSP / $pageSize));
        $tittlePage = "Quản lý sản phẩm";
        $viewnoidung = "views/admin/sanphamds.php";
        include "views/admin/layout.php";
    }

    public function add(): void
    {
        $this->checkLoginAdmin();
        $listLoaiSP = $this->model->layTatCaLoai();
        $formData = $_SESSION['form_data'] ?? [];
        unset($_SESSION['form_data']);
        $tittlePage = "Thêm sản phẩm";
        $viewnoidung = "views/admin/sanphamthem.php";
        include "views/admin/layout.php";
    }

    public function add_(): void
    {
        $this->checkLoginAdmin();
        csrf_require();

        $input = $this->validatedProductInput();
        if ($input === null) {
            // AC-16.6 / V-FUN-09: không còn die() -> redirect lại form kèm
            // error_message + form_data để giữ nguyên dữ liệu người dùng đã nhập.
            header("Location: " . ROOT_URL . "admin/addsp");
            exit();
        }
        [$idLoai, $tenSp, $ngay, $gia, $giaKm, $anhien, $hot, $mota] = $input;

        $filePath = $this->uploadImage(true);
        if ($filePath === false) {
            header("Location: " . ROOT_URL . "admin/addsp");
            exit();
        }

        $this->model->luusanpham($idLoai, $tenSp, $ngay, $gia, $giaKm, $anhien, $hot, $mota, $filePath);
        unset($_SESSION['form_data']);
        $_SESSION['success_message'] = "Đã thêm sản phẩm mới.";
        header("Location: " . ROOT_URL . "admin/sp");
        exit();
    }

    public function edit(): void
    {
        $this->checkLoginAdmin();
        global $params;

        $id = (int)($params['id'] ?? 0);
        $sp = $this->model->detail($id);
        if (!$sp) {
            http_response_code(404);
            $notFoundMessage = "Không tìm thấy sản phẩm.";
            $tittlePage = "Không tìm thấy";
            $viewnoidung = "views/errors/404.php";
            include "views/admin/layout.php";
            return;
        }

        // AC-17.5: nếu quay lại từ 1 lần submit lỗi, prefill bằng form_data thay vì dữ liệu cũ trong DB.
        $formData = $_SESSION['form_data'] ?? null;
        unset($_SESSION['form_data']);
        if (is_array($formData)) {
            $sp = array_merge($sp, $formData);
        }

        $listLoaiSP = $this->model->layTatCaLoai();
        $tittlePage = "Chỉnh sửa sản phẩm";
        $viewnoidung = "views/admin/sanphamsua.php";
        include "views/admin/layout.php";
    }

    public function edit_(): void
    {
        $this->checkLoginAdmin();
        csrf_require();

        $idSp = (int)($_POST['id_sp'] ?? 0);
        $existing = $this->model->detail($idSp);
        if (!$existing) {
            http_response_code(404);
            $notFoundMessage = "Không tìm thấy sản phẩm.";
            $tittlePage = "Không tìm thấy";
            $viewnoidung = "views/errors/404.php";
            include "views/admin/layout.php";
            return;
        }

        $input = $this->validatedProductInput();
        if ($input === null) {
            header("Location: " . ROOT_URL . "admin/editsp?id={$idSp}");
            exit();
        }
        [$idLoai, $tenSp, $ngay, $gia, $giaKm, $anhien, $hot, $mota] = $input;

        $filePath = $this->uploadImage(false);
        if ($filePath === false) {
            header("Location: " . ROOT_URL . "admin/editsp?id={$idSp}");
            exit();
        }
        $filePath = $filePath ?: $existing['hinh'];

        $this->model->capnhatsanpham($idSp, $idLoai, $tenSp, $ngay, $gia, $giaKm, $anhien, $hot, $mota, $filePath);
        unset($_SESSION['form_data']);
        $_SESSION['success_message'] = "Đã cập nhật sản phẩm.";
        header("Location: " . ROOT_URL . "admin/sp");
        exit();
    }

    public function delete(): void
    {
        // AC-18.2 / V-SEC-01 / V-SEC-02 / TC-ADM-SP-23: xoá sản phẩm giờ CHỈ
        // nhận POST + CSRF hợp lệ. Route GET tương ứng đã bị gỡ khỏi $router.
        $this->checkLoginAdmin();
        csrf_require();

        $id = (int)($_POST['id'] ?? 0);
        $sp = $id > 0 ? $this->model->detail($id) : null;

        // AC-18.4 / V-FUN: chỉ báo thành công nếu thực sự có SP bị xoá.
        if (!$sp) {
            $_SESSION['error_message'] = "Sản phẩm không tồn tại hoặc đã bị xóa trước đó.";
            header("Location: " . ROOT_URL . "admin/sp");
            exit();
        }

        $this->model->deleteSanPham($id);

        if (!empty($sp['hinh'])) {
            // V-SEC-08: chống path traversal khi unlink - chỉ xoá file thực sự
            // nằm trong thư mục upload/, dùng realpath để chặn "../".
            $uploadDir = realpath(BASE_DIR . '/upload');
            $absolutePath = realpath(BASE_DIR . '/' . ltrim($sp['hinh'], '/'));
            if ($uploadDir && $absolutePath && str_starts_with($absolutePath, $uploadDir . DIRECTORY_SEPARATOR) && is_file($absolutePath)) {
                @unlink($absolutePath);
            }
        }

        $_SESSION['success_message'] = "Đã xóa sản phẩm.";
        header("Location: " . ROOT_URL . "admin/sp");
        exit();
    }

    /**
     * Trả về mảng dữ liệu đã validate, hoặc null nếu có lỗi (đồng thời set
     * $_SESSION['error_message'] và $_SESSION['form_data'] để redirect về form).
     */
    private function validatedProductInput(): ?array
    {
        $idLoai = (int)($_POST['id_loai'] ?? 0);
        $tenSp = trim(strip_tags($_POST['ten_sp'] ?? ''));
        $ngay = trim(strip_tags($_POST['ngay'] ?? ''));
        $gia = (int)($_POST['gia'] ?? 0);
        $giaKm = (int)($_POST['gia_km'] ?? 0);
        $anhien = (int)($_POST['anhien'] ?? 0);
        $hot = (int)($_POST['hot'] ?? 0);
        $mota = trim($_POST['mota'] ?? '');

        $_SESSION['form_data'] = [
            'id_loai' => $idLoai, 'ten_sp' => $tenSp, 'ngay' => $ngay,
            'gia' => $gia, 'gia_km' => $giaKm, 'anhien' => $anhien, 'hot' => $hot, 'mota' => $mota,
        ];

        if ($idLoai <= 0 || !$this->model->layTenLoai($idLoai)) {
            return $this->reject("Vui lòng chọn danh mục hợp lệ.");
        }
        if ($tenSp === '') {
            return $this->reject("Tên sản phẩm không được để trống.");
        }
        if ($ngay === '' || !DateTime::createFromFormat('Y-m-d', $ngay)) {
            return $this->reject("Ngày sản phẩm không hợp lệ.");
        }
        if ($gia <= 0 || $giaKm < 0 || ($giaKm > 0 && $giaKm > $gia)) {
            return $this->reject("Giá sản phẩm không hợp lệ.");
        }
        if (!in_array($anhien, [0, 1], true) || !in_array($hot, [0, 1], true)) {
            return $this->reject("Trạng thái sản phẩm không hợp lệ.");
        }

        return [$idLoai, $tenSp, $ngay, $gia, $giaKm, $anhien, $hot, $mota];
    }

    private function reject(string $message): ?array
    {
        $_SESSION['error_message'] = $message;
        return null;
    }

    /**
     * @return string|null|false Đường dẫn ảnh mới; null nếu không upload (hợp lệ khi $required=false);
     *                            false nếu có lỗi (đã set error_message).
     */
    private function uploadImage(bool $required)
    {
        if (!isset($_FILES['hinh']) || $_FILES['hinh']['error'] === UPLOAD_ERR_NO_FILE) {
            if ($required) {
                $_SESSION['error_message'] = "Vui lòng chọn ảnh sản phẩm.";
                return false;
            }
            return null;
        }

        if ($_FILES['hinh']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['error_message'] = "Tải ảnh lên thất bại.";
            return false;
        }

        if ((int)$_FILES['hinh']['size'] > 5 * 1024 * 1024) {
            $_SESSION['error_message'] = "Ảnh sản phẩm không được vượt quá 5 MB.";
            return false;
        }

        $allowedMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['hinh']['tmp_name']);
        if (!isset($allowedMime[$mime])) {
            $_SESSION['error_message'] = "Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.";
            return false;
        }

        $uploadDir = BASE_DIR . '/upload';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
            $_SESSION['error_message'] = "Không thể tạo thư mục upload.";
            return false;
        }

        $filename = bin2hex(random_bytes(12)) . '.' . $allowedMime[$mime];
        $destination = $uploadDir . '/' . $filename;
        if (!move_uploaded_file($_FILES['hinh']['tmp_name'], $destination)) {
            $_SESSION['error_message'] = "Không thể lưu ảnh sản phẩm.";
            return false;
        }

        return 'upload/' . $filename;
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
