<?php

/**
 * JSON response encoding for webhook answers.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bx\Imshop\Integration\Http\JsonResponder;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class JsonResponderTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testEncodesUnicodeAndSlashes',
        ];
    }

    protected function testEncodesUnicodeAndSlashes(): void
    {
        ob_start();
        JsonResponder::send(['message' => 'Заказ /local/imshop', 'ok' => true], 200);
        $body = (string) ob_get_clean();

        $decoded = json_decode($body, true);
        $this->assertTrue(is_array($decoded), 'body is JSON object');
        $this->assertSame('Заказ /local/imshop', $decoded['message'], 'unicode and slashes kept');
        $this->assertSame(true, $decoded['ok'], 'bool kept');
        $this->assertTrue(!str_contains($body, '\\u'), 'unicode not escaped');
        $this->assertTrue(!str_contains($body, '\\/'), 'slashes not escaped');
    }
}
