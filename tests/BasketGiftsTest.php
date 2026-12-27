<?php

/**
 * Basket gift echo detection and onBasketCalculated result merging.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Sale\BasketGifts;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class BasketGiftsTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testIsEcho',
            'testApplyBasketCalculatedGiftsOverride',
            'testApplyBasketCalculatedBonusQuote',
            'testApplyBasketCalculatedIgnoresErrorsAndInvalidShapes',
            'testLastSuccessfulResultWins',
        ];
    }

    protected function testIsEcho(): void
    {
        $gifts = new BasketGifts();
        $this->assertTrue($gifts->isEcho(['gift' => 1]), 'gift flag marks echo');
        $this->assertTrue($gifts->isEcho(['price' => 0]), 'zero price marks echo');
        $this->assertTrue($gifts->isEcho(['price' => '0.00']), 'zero string price marks echo');
        $this->assertTrue($gifts->isEcho(['appliedDiscounts' => ['rule-1']]), 'applied discounts mark echo');
        $this->assertTrue(!$gifts->isEcho(['price' => 10, 'gift' => 0]), 'paid line is not echo');
        $this->assertTrue(!$gifts->isEcho([]), 'empty line is not echo');
    }

    protected function testApplyBasketCalculatedGiftsOverride(): void
    {
        $gifts = new BasketGifts();
        $base = ['groups' => [[['id' => 'old']]], 'lines' => [['id' => '1']]];
        $replacement = ['groups' => [[['id' => 'new']]], 'lines' => [['id' => '2', 'gift' => 1]]];

        $event = new Event(Config::MODULE_ID, 'onBasketCalculated', []);
        $event->addResult(new EventResult(EventResult::SUCCESS, ['GIFTS' => $replacement]));

        $merged = $gifts->applyBasketCalculatedResults($base, $event);
        $this->assertSame($replacement, $merged['gifts'], 'GIFTS replaced');
        $this->assertNull($merged['bonusQuote'], 'no bonus quote');
    }

    protected function testApplyBasketCalculatedBonusQuote(): void
    {
        $gifts = new BasketGifts();
        $base = ['groups' => [], 'lines' => []];
        $event = new Event(Config::MODULE_ID, 'onBasketCalculated', []);
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'BONUS_QUOTE' => [
                'canSpend' => '4.5',
                'lines' => ['9' => '1', 0 => 2, 'x' => 3],
            ],
        ]));

        $merged = $gifts->applyBasketCalculatedResults($base, $event);
        $this->assertSame(4.5, $merged['bonusQuote']['canSpend'], 'canSpend from event');
        $this->assertSame([9 => 1.0], $merged['bonusQuote']['lines'], 'lines normalized');
    }

    protected function testApplyBasketCalculatedIgnoresErrorsAndInvalidShapes(): void
    {
        $gifts = new BasketGifts();
        $base = ['groups' => [], 'lines' => [['id' => 'keep']]];
        $event = new Event(Config::MODULE_ID, 'onBasketCalculated', []);
        $event->addResult(new EventResult(EventResult::ERROR, [
            'GIFTS' => ['groups' => [], 'lines' => []],
            'BONUS_QUOTE' => ['canSpend' => 1, 'lines' => []],
        ]));
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'GIFTS' => ['lines' => []],
            'BONUS_QUOTE' => ['canSpend' => -2, 'lines' => []],
        ]));

        $merged = $gifts->applyBasketCalculatedResults($base, $event);
        $this->assertSame($base, $merged['gifts'], 'invalid GIFTS ignored');
        $this->assertNull($merged['bonusQuote'], 'invalid BONUS_QUOTE ignored');
    }

    protected function testLastSuccessfulResultWins(): void
    {
        $gifts = new BasketGifts();
        $base = ['groups' => [], 'lines' => []];
        $event = new Event(Config::MODULE_ID, 'onBasketCalculated', []);
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'BONUS_QUOTE' => ['canSpend' => 1, 'lines' => [1 => 1]],
        ]));
        $event->addResult(new EventResult(EventResult::SUCCESS, [
            'BONUS_QUOTE' => ['canSpend' => 9, 'lines' => [2 => 3]],
            'GIFTS' => ['groups' => [[['id' => 'g']]], 'lines' => [['id' => '7']]],
        ]));

        $merged = $gifts->applyBasketCalculatedResults($base, $event);
        $this->assertSame(9.0, $merged['bonusQuote']['canSpend'], 'last BONUS_QUOTE wins');
        $this->assertSame('g', $merged['gifts']['groups'][0][0]['id'], 'last GIFTS wins');
    }
}
