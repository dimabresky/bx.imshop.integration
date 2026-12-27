<?php

/**
 * Outbound URL rules and status sync / incoming event merges.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Main\Event;
use Bitrix\Main\EventManager;
use Bitrix\Main\EventResult;
use Bitrix\Sale\Order;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Sale\OrderStatusSync;
use Bx\Imshop\Integration\Sale\StatusSyncSettings;
use Bx\Imshop\Integration\Tests\Support\TestCase;
use Bx\Imshop\Integration\Webhook\OrderStatusWebhook;

final class OrderStatusSyncTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testHttpsSyncUrl',
            'testInboundCancelCodes',
            'testMergeSyncBuildSendFalse',
            'testMergeSyncBuildPayloadOverride',
            'testMergeIncomingResponseOverride',
            'testApplySyncBuildEventViaHandlers',
            'testApplyIncomingEventViaHandlers',
            'testWebhookDelegatesCode',
        ];
    }

    protected function testHttpsSyncUrl(): void
    {
        $this->assertTrue(OrderStatusSync::isHttpsSyncUrl('https://example.com/hook'), 'https ok');
        $this->assertTrue(OrderStatusSync::isHttpsSyncUrl('HTTPS://EXAMPLE.COM'), 'case-insensitive');
        $this->assertTrue(!OrderStatusSync::isHttpsSyncUrl(''), 'empty rejected');
        $this->assertTrue(!OrderStatusSync::isHttpsSyncUrl('http://example.com'), 'http rejected');
        $this->assertTrue(!OrderStatusSync::isHttpsSyncUrl('ftp://example.com'), 'ftp rejected');
        $this->assertTrue(!OrderStatusSync::isHttpsSyncUrl('example.com'), 'bare host rejected');
    }

    protected function testInboundCancelCodes(): void
    {
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('canceled'), 'canceled');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('cancelled'), 'cancelled');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode(' Canceled '), 'trimmed canceled');
        $this->assertTrue(!StatusSyncSettings::isCancelRequestCode('cn'), 'outbound code is not inbound');
    }

    protected function testMergeSyncBuildSendFalse(): void
    {
        $event = new Event(Config::MODULE_ID, 'onOrderStatusSyncBuild', []);
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'SEND' => false,
            'PAYLOAD' => ['id' => '1', 'code' => 'n'],
        ]));

        $merged = OrderStatusSync::mergeSyncBuildResults(
            $event,
            ['id' => '1', 'code' => 'f'],
            true
        );
        $this->assertSame(false, $merged['SEND'], 'SEND false stops push');
        $this->assertSame('n', $merged['PAYLOAD']['code'], 'payload still merged');
    }

    protected function testMergeSyncBuildPayloadOverride(): void
    {
        $event = new Event(Config::MODULE_ID, 'onOrderStatusSyncBuild', []);
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'PAYLOAD' => [
                'id' => '9',
                'code' => 'shipped',
                'trackingUrl' => 'https://track.example/9',
            ],
        ]));
        $event->addResult(new EventResult(EventResult::ERROR, [
            'SEND' => false,
        ]));

        $merged = OrderStatusSync::mergeSyncBuildResults(
            $event,
            ['id' => '1', 'code' => 'n'],
            true
        );
        $this->assertSame(true, $merged['SEND'], 'error result ignored for SEND');
        $this->assertSame('shipped', $merged['PAYLOAD']['code'], 'payload overridden');
        $this->assertSame(
            'https://track.example/9',
            $merged['PAYLOAD']['trackingUrl'],
            'extra payload fields kept'
        );
    }

    protected function testMergeIncomingResponseOverride(): void
    {
        $event = new Event(Config::MODULE_ID, 'onOrderStatusIncoming', []);
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'RESPONSE' => ['success' => true, 'status' => 'custom'],
        ]));
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'RESPONSE' => null,
        ]));

        $merged = OrderStatusSync::mergeIncomingResponse(
            $event,
            ['success' => true, 'status' => 'cn']
        );
        $this->assertNull($merged, 'null RESPONSE clears answer');

        $event2 = new Event(Config::MODULE_ID, 'onOrderStatusIncoming', []);
        $event2->addResult(new EventResult(EventResult::SUCCESS, [
            'RESPONSE' => ['success' => true, 'status' => 'done'],
        ]));
        $merged2 = OrderStatusSync::mergeIncomingResponse($event2, null);
        $this->assertSame('done', $merged2['status'] ?? null, 'array RESPONSE replaces null');
    }

    protected function testApplySyncBuildEventViaHandlers(): void
    {
        EventManager::getInstance()->addEventHandler(
            Config::MODULE_ID,
            'onOrderStatusSyncBuild',
            static fn (): EventResult => new EventResult(EventResult::SUCCESS, [
                'SEND' => 'N',
                'PAYLOAD' => ['id' => '3', 'code' => 'hold'],
            ])
        );

        $sync = new OrderStatusSync();
        $order = new Order(3, ['STATUS_ID' => 'N']);
        $merged = $sync->applySyncBuildEvent($order, 'N', false, ['id' => '3', 'code' => 'n'], true);
        $this->assertSame(false, $merged['SEND'], 'handler SEND N');
        $this->assertSame('hold', $merged['PAYLOAD']['code'], 'handler payload');
    }

    protected function testApplyIncomingEventViaHandlers(): void
    {
        EventManager::getInstance()->addEventHandler(
            Config::MODULE_ID,
            'onOrderStatusIncoming',
            static fn (): EventResult => new EventResult(EventResult::SUCCESS, [
                'RESPONSE' => ['success' => true, 'status' => 'site'],
            ])
        );

        $sync = new OrderStatusSync();
        $order = new Order(8);
        $response = $sync->applyIncomingEvent($order, ['status' => 'packed'], null);
        $this->assertSame('site', $response['status'] ?? null, 'incoming handler fills response');
    }

    protected function testWebhookDelegatesCode(): void
    {
        $webhook = new OrderStatusWebhook();
        $this->assertSame('orders/status', $webhook->code(), 'webhook code');
        $this->assertSame([], $webhook->responseListKeys(), 'no list keys');
        $this->assertTrue($webhook->failureMessage() !== '', 'failure message set');
    }
}
