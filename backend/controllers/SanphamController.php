<?php
require_once "models/sanpham.php";
require_once BASE_DIR . "/helpers/csrf.php";

class SanphamController
{
    private sanpham $model;
    protected $listloai;

    public function __construct()
    {
        $this->model = new sanpham();
        $this->listloai = $this->model->layListLoai();
    }

    public function index(): void
    {
        $spnb = $this->model->sanphamNoiBat(8);
        $spxn = $this->model->sanphamXemNhieu(8);
        $titlePage = "Laptop Vui - Mua laptop dễ dàng";
        $view = "home.php";
        include "views/layout.php";
    }

    public function detail(): void
    {
        global $params;
        $id = max(0, (int)($params['id'] ?? 0));
        $sp = $this->model->detail($id);

        if (!$sp || (int)$sp['anhien'] !== 1) {
            http_response_code(404);
            $spxn = $this->model->sanphamXemNhieu(5);
            $titlePage = "Không tìm thấy sản phẩm";
            $view = "errors/404.php";
            $notFoundMessage = "Không tìm thấy sản phẩm.";
            include "views/layout.php";
            return;
        }

        $this->model->tangLuotXem($id);
        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = $sp['ten_sp'];
        $view = "detail.php";
        include "views/layout.php";
    }

    public function cat(): void
    {
        global $params;
        $idloai = max(0, (int)($params['idloai'] ?? 0));
        $pageNum = max(1, (int)($params['page'] ?? 1));
        $pageSize = 12;
        $demsoSP = $this->model->demSPTrongLoai($idloai);
        $tongSoTrang = max(1, (int)ceil($demsoSP / $pageSize));
        $pageNum = min($pageNum, $tongSoTrang);
        $pagePrev = max(1, $pageNum - 1);
        $pageNext = min($tongSoTrang, $pageNum + 1);
        $listsp = $this->model->sanphamTrongLoai($idloai, $pageNum, $pageSize);
        $ten_loai = $this->model->layTenLoai($idloai);

        if (!$ten_loai) {
            http_response_code(404);
            $spxn = $this->model->sanphamXemNhieu(5);
            $titlePage = "Không tìm thấy danh mục";
            $view = "errors/404.php";
            $notFoundMessage = "Không tìm thấy danh mục.";
            include "views/layout.php";
            return;
        }

        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = $ten_loai;
        $view = "sptrongloai.php";
        include "views/layout.php";
    }

    public function addtocart(): void
    {
        global $params;
        $idSp = max(0, (int)($params['id'] ?? 0));
        $soLuong = max(1, min(99, (int)($params['soluong'] ?? 1)));
        $sp = $this->model->detail($idSp);

        if (!$sp || (int)$sp['anhien'] !== 1) {
            $_SESSION['error_message'] = "Sản phẩm không tồn tại hoặc đang tạm ẩn.";
            header("Location: " . ROOT_URL);
            exit();
        }

        $_SESSION['cart'] ??= [];
        $_SESSION['cart'][$idSp] = min(99, (int)($_SESSION['cart'][$idSp] ?? 0) + $soLuong);
        $_SESSION['success_message'] = "Đã thêm sản phẩm vào giỏ hàng.";
        header("Location: " . ROOT_URL . "showcart");
        exit();
    }

    public function updatecart(): void
    {
        csrf_require();

        $quantities = $_POST['soluong'] ?? [];
        if (!is_array($quantities)) {
            header("Location: " . ROOT_URL . "showcart");
            exit();
        }

        foreach ($quantities as $idSp => $soLuong) {
            $idSp = (int)$idSp;
            $soLuong = (int)$soLuong;
            if ($idSp <= 0) {
                continue;
            }
            if ($soLuong <= 0) {
                unset($_SESSION['cart'][$idSp]);
            } else {
                $_SESSION['cart'][$idSp] = min(99, $soLuong);
            }
        }

        $_SESSION['success_message'] = "Đã cập nhật giỏ hàng.";
        header("Location: " . ROOT_URL . "showcart");
        exit();
    }

    public function removefromcart(): void
    {
        // V-SEC-02 / AC-26.4: destructive GET -> POST + CSRF.
        csrf_require();
        $idSp = (int)($_POST['id'] ?? 0);
        unset($_SESSION['cart'][$idSp]);
        $_SESSION['success_message'] = "Đã xóa sản phẩm khỏi giỏ hàng.";
        header("Location: " . ROOT_URL . "showcart");
        exit();
    }

    public function clearcart(): void
    {
        // V-SEC-02 / AC-26.4: destructive GET -> POST + CSRF.
        csrf_require();
        unset($_SESSION['cart']);
        $_SESSION['success_message'] = "Đã làm trống giỏ hàng.";
        header("Location: " . ROOT_URL . "showcart");
        exit();
    }

    public function showcart(): void
    {
        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = "Giỏ hàng";
        $unavailableCount = 0;
        if (!empty($_SESSION['cart'])) {
            // V-FUN-02: đếm SP trong giỏ đã bị admin ẩn/xoá để cảnh báo cho user
            // thay vì âm thầm bỏ qua như bản gốc.
            foreach ($_SESSION['cart'] as $idSp => $soLuong) {
                $sp = $this->model->detail((int)$idSp);
                if (!$sp || (int)$sp['anhien'] !== 1) {
                    $unavailableCount++;
                }
            }
        }
        $view = empty($_SESSION['cart']) ? "showcart_empty.php" : "showcart.php";
        include "views/layout.php";
    }

    public function checkout(): void
    {
        if (empty($_SESSION['cart'])) {
            $_SESSION['error_message'] = "Giỏ hàng đang trống.";
            header("Location: " . ROOT_URL . "showcart");
            exit();
        }

        // V-FUN-04 / AC-08.8: sinh idempotency token cho lần submit checkout kế tiếp
        // để phát hiện và chặn double-submit (bấm "Xác nhận đặt hàng" 2 lần).
        $_SESSION['checkout_token'] = bin2hex(random_bytes(16));

        $formData = $_SESSION['form_data'] ?? [];
        unset($_SESSION['form_data']);

        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = "Thanh toán";
        $view = "checkout.php";
        include "views/layout.php";
    }

    public function checkout_(): void
    {
        csrf_require();

        if (empty($_SESSION['cart'])) {
            $_SESSION['error_message'] = "Giỏ hàng đang trống.";
            header("Location: " . ROOT_URL . "showcart");
            exit();
        }

        // V-FUN-04 / AC-08.8: double-submit protection. Nếu token không khớp
        // (hoặc đã dùng rồi), coi như submit trùng lặp -> không tạo đơn lần 2.
        $submittedToken = $_POST['checkout_token'] ?? '';
        $expectedToken = $_SESSION['checkout_token'] ?? null;
        if ($expectedToken === null || !hash_equals($expectedToken, (string)$submittedToken)) {
            $_SESSION['error_message'] = "Yêu cầu đặt hàng đã được xử lý hoặc đã hết hạn. Vui lòng kiểm tra lại giỏ hàng.";
            header("Location: " . ROOT_URL . "showcart");
            exit();
        }
        // Token dùng 1 lần: xoá ngay để chặn resubmit (double-click, F5, back button).
        unset($_SESSION['checkout_token']);

        $hoten = trim(strip_tags($_POST['hoten'] ?? ''));
        $email = trim($_POST['email'] ?? '');
        $diachi = trim(strip_tags($_POST['diachi'] ?? ''));
        $dienthoai = trim(strip_tags($_POST['dienthoai'] ?? ''));

        // AC-08.7 / V-FUN-05: giữ lại dữ liệu form khi validate fail.
        $_SESSION['form_data'] = ['hoten' => $hoten, 'email' => $email, 'diachi' => $diachi, 'dienthoai' => $dienthoai];

        if ($hoten === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $diachi === '') {
            $_SESSION['error_message'] = "Vui lòng nhập đầy đủ và đúng thông tin nhận hàng.";
            header("Location: " . ROOT_URL . "checkout");
            exit();
        }

        if (!preg_match('/^[0-9+\s().-]{8,20}$/', $dienthoai)) {
            $_SESSION['error_message'] = "Số điện thoại không hợp lệ.";
            header("Location: " . ROOT_URL . "checkout");
            exit();
        }

        try {
            $idDh = $this->model->taoDonHang($hoten, $email, $diachi, $dienthoai, $_SESSION['cart']);
            unset($_SESSION['cart'], $_SESSION['form_data']);
            $_SESSION['success_message'] = "Đặt hàng thành công. Mã đơn hàng của bạn là #{$idDh}.";
            header("Location: " . ROOT_URL);
            exit();
        } catch (Throwable $e) {
            $_SESSION['error_message'] = "Không thể lưu đơn hàng. Vui lòng thử lại.";
            header("Location: " . ROOT_URL . "checkout");
            exit();
        }
    }

    public function searchForm(): void
    {
        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = "Tìm kiếm sản phẩm";
        $view = "searchform.php";
        include "views/layout.php";
    }

    public function searchResult(): void
    {
        $keyword = trim(strip_tags($_POST['keyword'] ?? $_GET['keyword'] ?? ''));
        $results = $keyword === '' ? [] : $this->model->timKiemSanPham($keyword, 1, 50, 'ten_sp', 'ASC', true);
        $spxn = $this->model->sanphamXemNhieu(5);
        $titlePage = $keyword === '' ? "Tìm kiếm sản phẩm" : "Kết quả tìm kiếm cho '{$keyword}'";
        $view = "searchresult.php";
        include "views/layout.php";
    }
}
