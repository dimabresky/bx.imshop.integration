<?php

/**
 * Front controller method routing and error payload shapes.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Main\Config\Option;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Http\FrontController;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class FrontControllerTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testPostRequired',
            'testUsersUpdateRequiresPatch',
            'testUnknownWebhookMessageShape',
            'testOtpErrorShape',
            'testDeliveriesErrorClearsListKey',
        ];
    }

    protected function testPostRequired(): void
    {
        Option::set(Config::MODULE_ID, 'enabled', 'Y');
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $payload = $this->runController('basket');
        $this->assertSame('Ожидается POST', $payload['message'] ?? null, 'GET rejected for basket');
        $this->assertSame([], $payload['items'] ?? null, 'basket list key cleared');
    }

    protected function testUsersUpdateRequiresPatch(): void
    {
        Option::set(Config::MODULE_ID, 'enabled', 'Y');
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $payload = $this->runController('users/update');
        $this->assertSame(
            'Ожидается PATCH',
            $payload['error']['message'] ?? null,
            'POST rejected for users/update'
        );
    }

    protected function testUnknownWebhookMessageShape(): void
    {
        Option::set(Config::MODULE_ID, 'enabled', 'Y');
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $payload = $this->runController('missing/endpoint');
        $this->assertSame(
            'Ожидается POST',
            $payload['message'] ?? null,
            'unknown webhook uses plain message on method fail'
        );
    }

    protected function testOtpErrorShape(): void
    {
        Option::set(Config::MODULE_ID, 'enabled', 'Y');
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $payload = $this->runController('otp');
        $this->assertSame('Ожидается POST', $payload['error']['message'] ?? null, 'otp error.message shape');
    }

    protected function testDeliveriesErrorClearsListKey(): void
    {
        Option::set(Config::MODULE_ID, 'enabled', 'N');
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $payload = $this->runController('deliveries');
        $this->assertSame([], $payload['deliveries'] ?? null, 'deliveries list cleared');
        $this->assertSame('Интеграция IMSHOP выключена', $payload['message'] ?? null, 'disabled message');
    }

    /**
     * @return array<string, mixed>
     */
    private function runController(string $code): array
    {
        ob_start();
        (new FrontController())->run($code);
        $body = (string) ob_get_clean();
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
