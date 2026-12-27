<?php

/**
 * Status sync settings helpers (pure, no Bitrix DB).
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bx\Imshop\Integration\Sale\StatusSyncSettings;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class StatusSyncSettingsTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testNormalizeDefaults',
            'testNormalizeStatusesAndCancel',
            'testNormalizeCancelCode',
            'testIsCancelRequestCode',
            'testRenderTemplateFallbacksAndPlaceholders',
            'testMessageMaxLength',
            'testToBool',
        ];
    }

    protected function testNormalizeDefaults(): void
    {
        $normalized = StatusSyncSettings::normalize([]);
        $this->assertSame(false, $normalized['cancel']['enabled'], 'cancel disabled by default');
        $this->assertSame(
            StatusSyncSettings::DEFAULT_CANCEL_CODE,
            $normalized['cancel']['code'],
            'default cancel code is cn'
        );
        $this->assertSame('', $normalized['cancel']['message'], 'empty cancel message by default');
        $this->assertSame([], $normalized['statuses'], 'no statuses by default');
    }

    protected function testNormalizeStatusesAndCancel(): void
    {
        $normalized = StatusSyncSettings::normalize([
            'statuses' => [
                'N' => ['enabled' => 'Y', 'message' => '  Order #ORDER_ID#  '],
                'F' => ['enabled' => 0, 'message' => 'Done'],
                '' => ['enabled' => true, 'message' => 'skip'],
            ],
            'cancel' => [
                'enabled' => true,
                'code' => ' CN ',
                'message' => 'Canceled #ACCOUNT_NUMBER#',
            ],
        ]);

        $this->assertSame(true, $normalized['statuses']['N']['enabled'], 'status N enabled');
        $this->assertSame('Order #ORDER_ID#', $normalized['statuses']['N']['message'], 'status message trimmed');
        $this->assertSame(false, $normalized['statuses']['F']['enabled'], 'status F disabled');
        $this->assertTrue(!isset($normalized['statuses']['']), 'empty status id dropped');
        $this->assertSame(true, $normalized['cancel']['enabled'], 'cancel enabled');
        $this->assertSame('cn', $normalized['cancel']['code'], 'cancel code lowercased');
        $this->assertSame(
            'Canceled #ACCOUNT_NUMBER#',
            $normalized['cancel']['message'],
            'cancel message kept'
        );
    }

    protected function testNormalizeCancelCode(): void
    {
        $this->assertSame('cn', StatusSyncSettings::normalizeCancelCode(''), 'empty cancel code falls back to cn');
        $this->assertSame('abc', StatusSyncSettings::normalizeCancelCode('AbC'), 'cancel code lowercased');
        $long = str_repeat('x', StatusSyncSettings::CODE_MAX + 5);
        $this->assertSame(
            StatusSyncSettings::CODE_MAX,
            mb_strlen(StatusSyncSettings::normalizeCancelCode($long)),
            'cancel code clipped'
        );
    }

    protected function testIsCancelRequestCode(): void
    {
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('canceled'), 'canceled');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode(' cancelled '), 'cancelled trimmed');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('CANCELED'), 'canceled case-insensitive');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('Cancelled'), 'cancelled case-insensitive');
        $this->assertTrue(!StatusSyncSettings::isCancelRequestCode('done'), 'done is not cancel');
        $this->assertTrue(!StatusSyncSettings::isCancelRequestCode('cn'), 'cn is outbound cancel code, not inbound');
    }

    protected function testRenderTemplateFallbacksAndPlaceholders(): void
    {
        $placeholders = [
            '#ORDER_ID#' => '42',
            '#ACCOUNT_NUMBER#' => 'A-42',
        ];

        $this->assertSame(
            'Отменен',
            StatusSyncSettings::renderTemplate('', $placeholders, 'Отменен'),
            'empty template uses fallback'
        );
        $this->assertSame(
            'Заказ 42 / A-42',
            StatusSyncSettings::renderTemplate(
                'Заказ #ORDER_ID# / #ACCOUNT_NUMBER#',
                $placeholders,
                'Отменен'
            ),
            'placeholders replaced'
        );
        $this->assertSame(
            '',
            StatusSyncSettings::renderTemplate('   ', $placeholders, ''),
            'empty template and fallback stay empty'
        );
    }

    protected function testMessageMaxLength(): void
    {
        $long = str_repeat('м', StatusSyncSettings::MESSAGE_MAX + 10);
        $normalized = StatusSyncSettings::normalize([
            'statuses' => [
                'N' => ['enabled' => true, 'message' => $long],
            ],
            'cancel' => [
                'enabled' => false,
                'code' => 'cn',
                'message' => $long,
            ],
        ]);

        $this->assertSame(
            StatusSyncSettings::MESSAGE_MAX,
            mb_strlen($normalized['statuses']['N']['message']),
            'status message clipped'
        );
        $this->assertSame(
            StatusSyncSettings::MESSAGE_MAX,
            mb_strlen($normalized['cancel']['message']),
            'cancel message clipped'
        );
    }

    protected function testToBool(): void
    {
        $this->assertSame(true, StatusSyncSettings::toBool(true), 'bool true');
        $this->assertSame(false, StatusSyncSettings::toBool(false), 'bool false');
        $this->assertSame(true, StatusSyncSettings::toBool('Y'), 'string Y');
        $this->assertSame(false, StatusSyncSettings::toBool('N'), 'string N is false');
        $this->assertSame(false, StatusSyncSettings::toBool('false'), 'string false is false');
        $this->assertSame(true, StatusSyncSettings::toBool('1'), 'string 1');
        $this->assertSame(true, StatusSyncSettings::toBool(1), 'int 1');
        $this->assertSame(false, StatusSyncSettings::toBool(0), 'int 0');
    }
}
