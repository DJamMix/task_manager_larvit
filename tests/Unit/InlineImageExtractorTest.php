<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\HtmlSanitizer;
use App\Services\InlineImageExtractor;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InlineImageExtractorTest extends TestCase
{
    public function test_extracts_valid_base64_png_to_public_disk_and_passes_sanitizer(): void
    {
        Storage::fake('public');

        // Valid 1x1 transparent PNG
        $pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $html = '<p>Скриншот:<img src="data:image/png;base64,' . $pngBase64 . '"></p>';

        $extractor = new InlineImageExtractor();
        $result = $extractor->extract($html);

        $this->assertStringNotContainsString('data:image/', $result);
        $this->assertMatchesRegularExpression('#src="/storage/task-descriptions/\d{4}/\d{2}/[0-9a-f\-]+\.png"#', $result);

        preg_match('#/storage/(task-descriptions/[^"]+)#', $result, $m);
        Storage::disk('public')->assertExists($m[1]);

        $sanitized = (new HtmlSanitizer())->sanitize($result);
        $this->assertStringContainsString('/storage/' . $m[1], $sanitized);
    }

    public function test_strips_non_image_payload_disguised_as_png(): void
    {
        Storage::fake('public');

        $fakeBase64 = base64_encode('<svg onload="alert(1)"></svg>');
        $html = '<p><img src="data:image/png;base64,' . $fakeBase64 . '"></p>';

        $extractor = new InlineImageExtractor();
        $result = $extractor->extract($html);

        $this->assertStringNotContainsString('data:image/', $result);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
