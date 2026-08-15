<?php
require_once "models/user.php";
require_once BASE_DIR . "/helpers/csrf.php";

class UserController
{
    private user $model;
    public $listloai;

    public function __construct()
    {
        $this->model = new user();
        $this->listloai = $this->model->layDanhSachLoai();
    }

    public function register(): void
    {
        $titlePage = "Đăng ký thành viên";
        $view = "register.php";
        include "views/layout.php";
    }

    public function register_(): void
    {
        csrf_require();

        $hoten = trim(strip_tags($_POST['hoten'] ?? ''));
        $email = strtolower(trim($_POST['email'] ?? ''));
        $matkhau = $_POST['matkhau'] ?? '';

        // AC-08.7 / V-FUN-05: giữ lại dữ liệu form khi validate fail (trừ mật khẩu).
        $_SESSION['form_data'] = ['hoten' => $hoten, 'email' => $email];

        $ip = $this->clientIp();
        if ($this->model->isRateLimited($ip, '__register__:' . $ip)) {
            rate_limit_reject(ROOT_URL . "register");
        }

        if (mb_strlen($hoten) < 2) {
            $this->fail("Họ tên phải có ít nhất 2 ký tự.", $ip);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->fail("Email không hợp lệ.", $ip);
        }
        if (strlen($matkhau) < 6) {
            $this->fail("Mật khẩu phải có ít nhất 6 ký tự.", $ip);
        }
        if ($this->model->emailExists($email)) {
            $this->fail("Email này đã được sử dụng.", $ip);
        }

        $this->model->luuuser($hoten, $email, password_hash($matkhau, PASSWORD_BCRYPT));
        $this->model->recordLoginAttempt($ip, '__register__:' . $ip, true);
        unset($_SESSION['form_data']);
        $_SESSION['success_message'] = "Đăng ký thành công. Bạn có thể đăng nhập ngay.";
        header("Location: " . ROOT_URL . "login");
        exit();
    }

    public function login(): void
    {
        $titlePage = "Đăng nhập";
        $view = "login.php";
        include "views/layout.php";
    }

    public function login_(): void
    {
        csrf_require();

        $email = strtolower(trim($_POST['email'] ?? ''));
        $matkhau = $_POST['matkhau'] ?? '';
        $ip = $this->clientIp();

        // AC-28.2: >= 5 lần fail trong 15 phút -> HTTP 429 (US-28, V-SEC-04).
        if ($this->model->isRateLimited($ip, $email)) {
            rate_limit_reject(ROOT_URL . "login");
        }

        $user = $this->model->checkuser($email, $matkhau);

        if (!is_array($user)) {
            $this->model->recordLoginAttempt($ip, $email, false);
            $_SESSION['error_message'] = $user;
            header("Location: " . ROOT_URL . "login");
            exit();
        }

        $this->model->recordLoginAttempt($ip, $email, true);

        // AC-11.4 / V-SEC-03: chống session fixation.
        session_regenerate_id(true);

        $_SESSION['id_user'] = $user['id_user'];
        $_SESSION['hoten'] = $user['hoten'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['vaitro'] = (int)($user['vaitro'] ?? 0);
        $_SESSION['success_message'] = "Đăng nhập thành công.";
        header("Location: " . ROOT_URL);
        exit();
    }

    public function logout(): void
    {
        unset($_SESSION['id_user'], $_SESSION['hoten'], $_SESSION['email'], $_SESSION['vaitro']);
        $_SESSION['success_message'] = "Bạn đã đăng xuất.";
        header("Location: " . ROOT_URL);
        exit();
    }

    private function fail(string $message, string $ip): void
    {
        $this->model->recordLoginAttempt($ip, '__register__:' . $ip, false);
        $_SESSION['error_message'] = $message;
        header("Location: " . ROOT_URL . "register");
        exit();
    }

    private function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
