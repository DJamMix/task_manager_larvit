<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public function test_strips_script_and_event_handlers_and_javascript_urls(): void
    {
        $sanitizer = new HtmlSanitizer();

        $dirty = '<p>Привет</p>'
            . '<script>alert(1)</script>'
            . '<img src=x onerror=alert(2)>'
            . '<a href="&#106;avascript:alert(3)" onmouseover=alert(4)>click</a>'
            . '<a href="https://crewdev.ru" target="_blank">site</a>';

        $clean = $sanitizer->sanitize($dirty);

        $this->assertStringContainsString('<p>Привет</p>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('alert(1)', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('onmouseover', $clean);
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
        $this->assertStringContainsString('href="https://crewdev.ru"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    public function test_preserves_safe_formatting_and_code_blocks(): void
    {
        $sanitizer = new HtmlSanitizer();

        $safe = '<p><strong>Важно</strong>: <em>текст</em></p><ul><li>Пункт</li></ul><pre><code class="language-php">$x = 1;</code></pre>';
        $clean = $sanitizer->sanitize($safe);

        $this->assertStringContainsString('<strong>Важно</strong>', $clean);
        $this->assertStringContainsString('<em>текст</em>', $clean);
        $this->assertStringContainsString('<ul><li>Пункт</li></ul>', $clean);
        $this->assertStringContainsString('<code class="language-php">', $clean);
    }
}
