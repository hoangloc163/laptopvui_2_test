<?php

namespace Tests\Support;

/**
 * HTTP client dùng chung cho các Feature test (black-box, giống hành vi
 * trình duyệt thật): giữ cookie jar riêng theo từng instance để mô phỏng
 * 1 phiên làm việc (session) của 1 người dùng.
 */
class HttpClient
{
    private string $baseUrl;
    private string $cookieJar;

    public function __construct(string $baseUrl)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'lvcookie_');
    }

    public function __destruct()
    {
        if (is_file($this->cookieJar)) {
            @unlink($this->cookieJar);
        }
    }

    public function resetCookies(): void
    {
        @unlink($this->cookieJar);
        touch($this->cookieJar);
    }

    public function get(string $path, array $query = []): HttpResponse
    {
        $url = $this->url($path, $query);
        return $this->exec($url, 'GET');
    }

    public function post(string $path, array $fields = []): HttpResponse
    {
        $url = $this->url($path);
        return $this->exec($url, 'POST', $fields);
    }

    /**
     * POST multipart/form-data (dùng cho upload ảnh). $files là mảng
     * ['field' => ['path' => ..., 'mime' => ..., 'name' => ...]].
     */
    public function postMultipart(string $path, array $fields = [], array $files = []): HttpResponse
    {
        $url = $this->url($path);
        $payload = $fields;
        foreach ($files as $field => $file) {
            $payload[$field] = new \CURLFile($file['path'], $file['mime'] ?? 'application/octet-stream', $file['name'] ?? basename($file['path']));
        }
        return $this->exec($url, 'POST', $payload, true);
    }

    public function put(string $path, array $fields = []): HttpResponse
    {
        return $this->exec($this->url($path), 'PUT', $fields);
    }

    private function url(string $path, array $query = []): string
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        if ($query) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }
        return $url;
    }

    private function exec(string $url, string $method, array $fields = [], bool $multipart = false): HttpResponse
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 10,
        ]);

        if ($method === 'POST' || $method === 'PUT') {
            $body = $multipart ? $fields : http_build_query($fields);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            throw new \RuntimeException('cURL error: ' . curl_error($ch) . " for $method $url");
        }
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headerRaw = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);

        return new HttpResponse($status, $headerRaw, $body);
    }
}
