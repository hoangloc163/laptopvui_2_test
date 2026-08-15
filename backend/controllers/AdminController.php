<?php
require_once "models/user.php";
require_once "models/sanpham.php";
require_once "models/loai.php";
require_once "models/donhang.php";
require_once BASE_DIR . "/helpers/csrf.php";

class AdminController
{
    private user $model;

    public function __construct()
    {
        $this->model = new user();
    }

    public function index(): void
    {
        $this->checkLoginAdmin();
        $productModel = new sanpham();
        $categoryModel = new loai();
        $orderModel = new donhang();
        $stats = [
            'products' => $productModel->demSP('', false),
            'categories' => $categoryModel->demLoaiSP(),
            'orders' => $orderModel->demDonHang(),
            'revenue' => $orderModel->tongDoanhThu(),
        ];
        $recentOrders = $orderModel->danhSachDonHang(1, 5);
        $tittlePage = "Tổng quan quản trị";
        $viewnoidung = "views/admin/index.php";
        include "views/admin/layout.php";
    }

    public function login(): void
    {
        if (isset($_SESSION['vaitro']) && (int)$_SESSION['vaitro'] === 1) {
            header("Location: " . ROOT_URL . "admin");
            exit();
        }
        $isLoginPage = true;
        $tittlePage = "Đăng nhập quản trị";
        $viewnoidung = "views/admin/login.php";
        include "views/admin/layout.php";
    }

    public function login_(): void
    {
        csrf_require();

        $email = strtolower(trim($_POST['email'] ?? ''));
        $matkhau = $_POST['matkhau'] ?? '';
        $ip = $this->clientIp();

        // AC-28.2 / V-SEC-04: rate limit cho /admin/login_ giống /login_.
        if ($this->model->isRateLimited($ip, $email)) {
            rate_limit_reject(ROOT_URL . "admin/login");
        }

        $user = $this->model->checkuser($email, $matkhau);

        if (!is_array($user)) {
            $this->model->recordLoginAttempt($ip, $email, false);
            $_SESSION['error_message'] = $user;
            header("Location: " . ROOT_URL . "admin/login");
            exit();
        }
        if ((int)($user['vaitro'] ?? 0) !== 1) {
            $this->model->recordLoginAttempt($ip, $email, false);
            $_SESSION['error_message'] = "Tài khoản không có quyền quản trị.";
            header("Location: " . ROOT_URL . "admin/login");
            exit();
        }

        $this->model->recordLoginAttempt($ip, $email, true);

        // AC-11.4 / V-SEC-03: chống session fixation.
        session_regenerate_id(true);

        $_SESSION['id_user'] = $user['id_user'];
        $_SESSION['hoten'] = $user['hoten'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['vaitro'] = 1;

        // V-SEC-12: chỉ cho phép quay lại đường dẫn nội bộ /admin/* để tránh open redirect.
        $back = $_SESSION['back'] ?? ROOT_URL . "admin";
        unset($_SESSION['back']);
        if (!is_string($back) || !str_starts_with($back, ROOT_URL . 'admin')) {
            $back = ROOT_URL . "admin";
        }
        header("Location: " . $back);
        exit();
    }

    public function logout(): void
    {
        unset($_SESSION['id_user'], $_SESSION['hoten'], $_SESSION['email'], $_SESSION['vaitro']);
        $_SESSION['success_message'] = "Đã đăng xuất khỏi trang quản trị.";
        header("Location: " . ROOT_URL . "admin/login");
        exit();
    }

    /**
     * LƯU Ý BẢO MẬT: bản gốc có cửa hậu "mobile_auth" (login admin qua
     * base64(email) trong query string, KHÔNG kiểm tra mật khẩu). Đây là lỗ
     * hổng auth-bypass nghiêm trọng, vi phạm BR-10 (chỉ vaitro=1 mới được
     * vào /admin/*) và nằm trong phạm vi hardening bảo mật Epic 6 của PRD,
     * nên đã được loại bỏ hoàn toàn ở bản vá này.
     */
    private function checkLoginAdmin(): void
    {
        if (!isset($_SESSION['vaitro']) || (int)$_SESSION['vaitro'] !== 1) {
            $_SESSION['back'] = $_SERVER['REQUEST_URI'];
            header("Location: " . ROOT_URL . "admin/login");
            exit();
        }
    }

    private function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
