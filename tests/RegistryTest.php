<?php

/**
 * Webhook registry codes and lookup.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bx\Imshop\Integration\Tests\Support\TestCase;
use Bx\Imshop\Integration\Webhook\Registry;

final class RegistryTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testKnownHandlers',
            'testUnknownCode',
        ];
    }

    protected function testKnownHandlers(): void
    {
        $registry = new Registry();
        foreach (
            [
                'deliveries',
                'payments',
                'payments/create',
                'payments/check',
                'orders/create',
                'orders/status',
                'orders/history',
                'availability',
                'basket',
                'otp',
                'otp/confirm',
                'users',
                'users/update',
                'users/otp',
                'users/otp/confirm',
            ] as $code
        ) {
            $handler = $registry->get($code);
            $this->assertNotNull($handler, "handler for {$code}");
            $this->assertSame($code, $handler->code(), "code() matches {$code}");
        }
    }

    protected function testUnknownCode(): void
    {
        $registry = new Registry();
        $this->assertNull($registry->get('missing'), 'unknown code is null');
    }
}
