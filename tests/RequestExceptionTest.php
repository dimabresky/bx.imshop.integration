<?php

/**
 * HTTP error carrier used by FrontController.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bx\Imshop\Integration\Http\RequestException;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class RequestExceptionTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testStatusCode',
        ];
    }

    protected function testStatusCode(): void
    {
        $exception = new RequestException('Nope', 404);
        $this->assertSame('Nope', $exception->getMessage(), 'message');
        $this->assertSame(404, $exception->getStatusCode(), 'status code');
        $this->assertTrue($exception instanceof \RuntimeException, 'runtime exception');
    }
}
