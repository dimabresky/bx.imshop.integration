<?php

/**
 * Lightweight tests for status sync settings helpers (no Bitrix runtime).
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bx\Imshop\Integration\Sale\StatusSyncSettings;

require_once dirname(__DIR__) . '/lib/Sale/StatusSyncSettings.php';

final class StatusSyncSettingsTest
{
    private int $passed = 0;

    private int $failed = 0;

    public function run(): int
    {
        $this->testNormalizeDefaults();
        $this->testNormalizeStatusesAndCancel();
        $this->testNormalizeCancelCode();
        $this->testIsCancelRequestCode();
        $this->testRenderTemplateFallbacksAndPlaceholders();
        $this->testMessageMaxLength();
        $this->testToBool();

        echo "Passed: {$this->passed}; Failed: {$this->failed}\n";

        return $this->failed === 0 ? 0 : 1;
    }

    private function testNormalizeDefaults(): void
    {
        $normalized = StatusSyncSettings::normalize([]);
        $this->assertTrue($normalized['cancel']['enabled'] === false, 'cancel disabled by default');
        $this->assertTrue(
            $normalized['cancel']['code'] === StatusSyncSettings::DEFAULT_CANCEL_CODE,
            'default cancel code is cn'
        );
        $this->assertTrue($normalized['cancel']['message'] === '', 'empty cancel message by default');
        $this->assertTrue($normalized['statuses'] === [], 'no statuses by default');
    }

    private function testNormalizeStatusesAndCancel(): void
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

        $this->assertTrue($normalized['statuses']['N']['enabled'] === true, 'status N enabled');
        $this->assertTrue(
            $normalized['statuses']['N']['message'] === 'Order #ORDER_ID#',
            'status message trimmed'
        );
        $this->assertTrue($normalized['statuses']['F']['enabled'] === false, 'status F disabled');
        $this->assertTrue(!isset($normalized['statuses']['']), 'empty status id dropped');
        $this->assertTrue($normalized['cancel']['enabled'] === true, 'cancel enabled');
        $this->assertTrue($normalized['cancel']['code'] === 'cn', 'cancel code lowercased');
        $this->assertTrue(
            $normalized['cancel']['message'] === 'Canceled #ACCOUNT_NUMBER#',
            'cancel message kept'
        );
    }

    private function testNormalizeCancelCode(): void
    {
        $this->assertTrue(
            StatusSyncSettings::normalizeCancelCode('') === 'cn',
            'empty cancel code falls back to cn'
        );
        $this->assertTrue(
            StatusSyncSettings::normalizeCancelCode('AbC') === 'abc',
            'cancel code lowercased'
        );
        $long = str_repeat('x', StatusSyncSettings::CODE_MAX + 5);
        $this->assertTrue(
            mb_strlen(StatusSyncSettings::normalizeCancelCode($long)) === StatusSyncSettings::CODE_MAX,
            'cancel code clipped'
        );
    }

    private function testIsCancelRequestCode(): void
    {
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('canceled'), 'canceled');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode(' cancelled '), 'cancelled trimmed');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('CANCELED'), 'canceled case-insensitive');
        $this->assertTrue(StatusSyncSettings::isCancelRequestCode('Cancelled'), 'cancelled case-insensitive');
        $this->assertTrue(!StatusSyncSettings::isCancelRequestCode('done'), 'done is not cancel');
        $this->assertTrue(!StatusSyncSettings::isCancelRequestCode('cn'), 'cn is outbound cancel code, not inbound');
    }

    private function testRenderTemplateFallbacksAndPlaceholders(): void
    {
        $placeholders = [
            '#ORDER_ID#' => '42',
            '#ACCOUNT_NUMBER#' => 'A-42',
        ];

        $this->assertTrue(
            StatusSyncSettings::renderTemplate('', $placeholders, 'Отменен') === 'Отменен',
            'empty template uses fallback'
        );
        $this->assertTrue(
            StatusSyncSettings::renderTemplate(
                'Заказ #ORDER_ID# / #ACCOUNT_NUMBER#',
                $placeholders,
                'Отменен'
            ) === 'Заказ 42 / A-42',
            'placeholders replaced'
        );
        $this->assertTrue(
            StatusSyncSettings::renderTemplate('   ', $placeholders, '') === '',
            'empty template and fallback stay empty'
        );
    }

    private function testMessageMaxLength(): void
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

        $this->assertTrue(
            mb_strlen($normalized['statuses']['N']['message']) === StatusSyncSettings::MESSAGE_MAX,
            'status message clipped'
        );
        $this->assertTrue(
            mb_strlen($normalized['cancel']['message']) === StatusSyncSettings::MESSAGE_MAX,
            'cancel message clipped'
        );
    }

    private function testToBool(): void
    {
        $this->assertTrue(StatusSyncSettings::toBool(true) === true, 'bool true');
        $this->assertTrue(StatusSyncSettings::toBool(false) === false, 'bool false');
        $this->assertTrue(StatusSyncSettings::toBool('Y') === true, 'string Y');
        $this->assertTrue(StatusSyncSettings::toBool('N') === false, 'string N is false');
        $this->assertTrue(StatusSyncSettings::toBool('false') === false, 'string false is false');
        $this->assertTrue(StatusSyncSettings::toBool('1') === true, 'string 1');
        $this->assertTrue(StatusSyncSettings::toBool(1) === true, 'int 1');
        $this->assertTrue(StatusSyncSettings::toBool(0) === false, 'int 0');
    }

    private function assertTrue(bool $condition, string $label): void
    {
        if ($condition) {
            ++$this->passed;
            echo "OK  {$label}\n";

            return;
        }

        ++$this->failed;
        echo "FAIL {$label}\n";
    }
}

exit((new StatusSyncSettingsTest())->run());
