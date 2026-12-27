<?php

/**
 * API key validation from Bearer header and JSON body.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\HttpRequest;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Http\AuthGuard;
use Bx\Imshop\Integration\Http\RequestException;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class AuthGuardTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testEmptyConfiguredKey',
            'testBearerHeader',
            'testBodyKey',
            'testWrongKey',
            'testRedirectAuthorizationFallback',
        ];
    }

    protected function testEmptyConfiguredKey(): void
    {
        Option::set(Config::MODULE_ID, 'api_key', '');
        try {
            AuthGuard::assert([]);
            $this->assertTrue(false, 'empty key should throw');
        } catch (RequestException $exception) {
            $this->assertSame(401, $exception->getStatusCode(), 'empty key status');
            $this->assertTrue(str_contains($exception->getMessage(), 'не настроен'), 'empty key message');
        }
    }

    protected function testBearerHeader(): void
    {
        Option::set(Config::MODULE_ID, 'api_key', 'secret-key');
        $request = new HttpRequest();
        $request->setHeader('Authorization', 'Bearer secret-key');
        Application::getInstance()->getContext()->setRequest($request);

        try {
            AuthGuard::assert(['key' => 'wrong']);
            $this->assertTrue(true, 'bearer accepted over body');
        } catch (RequestException) {
            $this->assertTrue(false, 'bearer should pass');
        }
    }

    protected function testBodyKey(): void
    {
        Option::set(Config::MODULE_ID, 'api_key', 'body-secret');
        Application::getInstance()->getContext()->setRequest(new HttpRequest());

        try {
            AuthGuard::assert(['key' => ' body-secret ']);
            $this->assertTrue(true, 'body key accepted');
        } catch (RequestException) {
            $this->assertTrue(false, 'body key should pass');
        }
    }

    protected function testWrongKey(): void
    {
        Option::set(Config::MODULE_ID, 'api_key', 'expected');
        Application::getInstance()->getContext()->setRequest(new HttpRequest());

        try {
            AuthGuard::assert(['key' => 'other']);
            $this->assertTrue(false, 'wrong key should throw');
        } catch (RequestException $exception) {
            $this->assertSame(401, $exception->getStatusCode(), 'wrong key status');
        }
    }

    protected function testRedirectAuthorizationFallback(): void
    {
        Option::set(Config::MODULE_ID, 'api_key', 'redirect-secret');
        Application::getInstance()->getContext()->setRequest(new HttpRequest());
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer redirect-secret';

        try {
            AuthGuard::assert([]);
            $this->assertTrue(true, 'redirect authorization accepted');
        } catch (RequestException) {
            $this->assertTrue(false, 'redirect authorization should pass');
        }
    }
}
