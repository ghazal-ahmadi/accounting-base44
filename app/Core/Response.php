<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP response value object with the standard JSON envelope.
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body
    ) {
    }

    /**
     * Successful API response:
     * {"success": true, "message": "...", "data": {}, "errors": null}
     */
    public static function success(string $message, mixed $data = null, int $status = 200): self
    {
        return self::json(true, $message, $data, null, $status);
    }

    /**
     * Failed API response:
     * {"success": false, "message": "...", "data": null, "errors": {}}
     *
     * @param array<string, string> $errors
     */
    public static function error(string $message, array $errors = [], int $status = 422): self
    {
        return self::json(false, $message, null, $errors === [] ? null : $errors, $status);
    }

    /**
     * @param array<string, string>|null $errors
     */
    private static function json(bool $success, string $message, mixed $data, ?array $errors, int $status): self
    {
        $payload = json_encode(
            ['success' => $success, 'message' => $message, 'data' => $data, 'errors' => $errors],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return new self($status, ['Content-Type' => 'application/json; charset=utf-8'], $payload ?: '{}');
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'text/html; charset=utf-8'], $html);
    }

    /**
     * File download with an explicit filename. CSV bodies get a UTF-8 BOM so
     * Excel opens Persian text correctly.
     */
    public static function download(string $filename, string $content, string $mime = 'text/csv; charset=utf-8'): self
    {
        if (str_contains($mime, 'csv')) {
            $content = "\xEF\xBB\xBF" . $content;
        }

        return new self(200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store',
        ], $content);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self($status, ['Location' => $location], '');
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }
}
