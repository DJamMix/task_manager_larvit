<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Извлекает inline base64-изображения (из Quill paste) в файлы на public-диске,
 * чтобы описание задачи не раздувало БД и картинки проходили через HtmlSanitizer.
 */
final class InlineImageExtractor
{
    private const MAX_BYTES = 10 * 1024 * 1024; // 10 MB

    /** @var array<string, string> */
    private const MIME_TO_EXT = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function extract(?string $html, string $directory = 'task-descriptions'): string
    {
        $html = (string) ($html ?? '');
        if ($html === '' || !str_contains($html, 'data:image/')) {
            return $html;
        }

        return preg_replace_callback(
            '/(<img\b[^>]*\bsrc=)(["\'])data:image\/([a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+\/=\s]+)\2/i',
            function (array $matches) use ($directory): string {
                $prefix = $matches[1];
                $quote = $matches[2];
                $rawBase64 = preg_replace('/\s+/', '', $matches[4]) ?? '';

                // Примерная проверка до декодирования, чтобы не аллоцировать гигабайты
                if ($rawBase64 === '' || strlen($rawBase64) > (int) (self::MAX_BYTES * 1.4)) {
                    return $matches[0];
                }

                $binary = base64_decode($rawBase64, true);
                if ($binary === false || strlen($binary) === 0 || strlen($binary) > self::MAX_BYTES) {
                    return $matches[0];
                }

                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detectedMime = strtolower((string) $finfo->buffer($binary));
                $ext = self::MIME_TO_EXT[$detectedMime] ?? null;

                if ($ext === null) {
                    // Невалидная или опасная картинка (например, SVG) — убираем data-src
                    return $prefix . $quote . $quote;
                }

                $relativePath = trim($directory, '/')
                    . '/' . now()->format('Y/m')
                    . '/' . Str::uuid() . '.' . $ext;

                Storage::disk('public')->put($relativePath, $binary);

                return $prefix . $quote . '/storage/' . $relativePath . $quote;
            },
            $html
        ) ?? $html;
    }
}
