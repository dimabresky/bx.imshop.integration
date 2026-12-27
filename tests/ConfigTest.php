<?php

/**
 * Config option parsing helpers.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Main\Config\Option;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class ConfigTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testFlagsAndSecrets',
            'testPickupAndOnlineIds',
            'testEmptyStatusSyncUrlSkipsOutbound',
        ];
    }

    protected function testFlagsAndSecrets(): void
    {
        Option::set(Config::MODULE_ID, 'enabled', 'N');
        Option::set(Config::MODULE_ID, 'logging', 'Y');
        Option::set(Config::MODULE_ID, 'logging_secrets', 'Y');
        Option::set(Config::MODULE_ID, 'api_key', '  key  ');
        Option::set(Config::MODULE_ID, 'site_id', 's2');

        $this->assertSame(false, Config::isEnabled(), 'disabled');
        $this->assertSame(true, Config::isLoggingEnabled(), 'logging on');
        $this->assertSame(true, Config::isSecretLoggingEnabled(), 'secret logging on');
        $this->assertSame('key', Config::getApiKey(), 'api key trimmed');
        $this->assertSame('s2', Config::getSiteId(), 'configured site');
    }

    protected function testPickupAndOnlineIds(): void
    {
        Option::set(Config::MODULE_ID, 'pickup_delivery_ids', '1, 2,2, x, 3');
        Option::set(Config::MODULE_ID, 'online_store_ids', '10,0,-1,10, 11');
        Option::set(Config::MODULE_ID, 'stores_require_all_products', 'Y');

        $this->assertSame([1, 2, 3], Config::pickupDeliveryIds(), 'pickup ids unique');
        $this->assertSame(true, Config::isPickupDelivery(2), 'pickup membership');
        $this->assertSame(false, Config::isPickupDelivery(9), 'non-pickup');
        $this->assertSame([10, 11], Config::onlineStoreIds(), 'online store ids');
        $this->assertSame(true, Config::requireStoresWithAllProducts(), 'all-products flag');
    }

    protected function testEmptyStatusSyncUrlSkipsOutbound(): void
    {
        Option::set(Config::MODULE_ID, 'status_sync_url', '   ');
        Option::set(Config::MODULE_ID, 'status_sync_token', ' tok ');
        $this->assertSame('', Config::statusSyncUrl(), 'empty sync url');
        $this->assertSame('tok', Config::statusSyncToken(), 'token trimmed');
        $this->assertTrue(
            Config::statusSyncUrl() === '' || !\Bx\Imshop\Integration\Sale\OrderStatusSync::isHttpsSyncUrl(Config::statusSyncUrl()),
            'empty url is not a sendable https target'
        );
    }
}
