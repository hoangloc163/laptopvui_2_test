<?php

namespace Tests\Support;

class HttpResponse
{
    public int $status;
    public string $rawHeaders;
    public string $body;

    public function __construct(int $status, string $rawHeaders, string $body)
    {
        $this->status = $status;
        $this->rawHeaders = $rawHeaders;
        $this->body = $body;
    }

    public function header(string $name): ?string
    {
        if (preg_match('/^' . preg_quote($name, '/') . ':\s*(.+)$/mi', $this->rawHeaders, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    public function location(): ?string
    {
        return $this->header('Location');
    }

    public function csrfToken(): ?string
    {
        if (preg_match('/name="csrf" value="([a-f0-9]{40,})"/', $this->body, $m)) {
            return $m[1];
        }
        return null;
    }

    public function hiddenValue(string $name): ?string
    {
        if (preg_match('/name="' . preg_quote($name, '/') . '" value="([^"]*)"/', $this->body, $m)) {
            return $m[1];
        }
        return null;
    }

    public function contains(string $needle): bool
    {
        return str_contains($this->body, $needle);
    }
}
