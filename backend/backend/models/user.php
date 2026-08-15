<?php
require_once "database.php";

class user extends database
{
    public function luuuser($hoten, $email, $matKhauMaHoa): int
    {
        $stmt = $this->conn->prepare("INSERT INTO users (hoten, email, matkhau) VALUES (:hoten, :email, :matkhau)");
        $stmt->execute([
            'hoten' => $hoten,
            'email' => strtolower(trim($email)),
            'matkhau' => $matKhauMaHoa,
        ]);
        return (int)$this->conn->lastInsertId();
    }

    public function emailExists($email): bool
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
        $stmt->execute(['email' => strtolower(trim($email))]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function checkuser($email, $matkhau)
    {
        $stmt = $this->conn->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute(['email' => strtolower(trim($email))]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // AC-11.2/AC-11.3: dùng CHUNG một thông báo lỗi cho cả 2 trường hợp
        // (email không tồn tại HOẶC mật khẩu sai) để chống user enumeration (V-SEC-05).
        if (!$user || !password_verify($matkhau, $user['matkhau'])) {
            return "Email hoặc mật khẩu không đúng.";
        }
        return $user;
    }

    public function layDanhSachLoai(): array
    {
        $stmt = $this->conn->query("SELECT id_loai, ten_loai FROM loai WHERE anhien = 1 ORDER BY thutu, ten_loai");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserByEmail($email)
    {
        $stmt = $this->conn->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute(['email' => strtolower(trim($email))]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Ghi nhận 1 lần thử đăng nhập (US-28 / V-SEC-04: rate limiting).
     */
    public function recordLoginAttempt(string $ip, string $email, bool $success): void
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO login_attempts (ip, email, success, attempted_at) VALUES (:ip, :email, :success, :attempted_at)"
        );
        $stmt->execute([
            'ip' => $ip,
            'email' => strtolower(trim($email)),
            'success' => $success ? 1 : 0,
            'attempted_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Đếm số lần đăng nhập thất bại liên tiếp của IP+email trong $windowMinutes phút gần nhất.
     */
    public function countRecentFailedAttempts(string $ip, string $email, int $windowMinutes = 15): int
    {
        $since = gmdate('Y-m-d H:i:s', time() - $windowMinutes * 60);
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE ip = :ip AND email = :email AND success = 0 AND attempted_at >= :since"
        );
        $stmt->execute([
            'ip' => $ip,
            'email' => strtolower(trim($email)),
            'since' => $since,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * true nếu IP+email đã vượt ngưỡng cho phép (mặc định 5 lần fail / 15 phút - AC-28.2).
     */
    public function isRateLimited(string $ip, string $email, int $maxAttempts = 5, int $windowMinutes = 15): bool
    {
        return $this->countRecentFailedAttempts($ip, $email, $windowMinutes) >= $maxAttempts;
    }
}
