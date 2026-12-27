<?php

/**
 * BONUS_QUOTE normalization via BasketGifts::normalizeBonusQuote.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bx\Imshop\Integration\Sale\BasketGifts;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class BonusQuoteShapeTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testValidQuote',
            'testRejectsMissingKeys',
            'testNormalizesLineIds',
        ];
    }

    protected function testValidQuote(): void
    {
        $quote = BasketGifts::normalizeBonusQuote([
            'canSpend' => 12.5,
            'lines' => [10 => 5, 11 => 7.5],
        ]);
        $this->assertNotNull($quote, 'valid quote accepted');
        $this->assertSame(12.5, $quote['canSpend'], 'canSpend kept');
        $this->assertSame(5.0, $quote['lines'][10], 'line 10 kept');
        $this->assertSame(7.5, $quote['lines'][11], 'line 11 kept');
    }

    protected function testRejectsMissingKeys(): void
    {
        $this->assertNull(BasketGifts::normalizeBonusQuote(null), 'null rejected');
        $this->assertNull(BasketGifts::normalizeBonusQuote([]), 'empty rejected');
        $this->assertNull(BasketGifts::normalizeBonusQuote(['canSpend' => 1]), 'missing lines rejected');
        $this->assertNull(BasketGifts::normalizeBonusQuote(['lines' => []]), 'missing canSpend rejected');
        $this->assertNull(
            BasketGifts::normalizeBonusQuote(['canSpend' => 'x', 'lines' => []]),
            'non-numeric canSpend rejected'
        );
        $this->assertNull(
            BasketGifts::normalizeBonusQuote(['canSpend' => -1, 'lines' => []]),
            'negative canSpend rejected'
        );
    }

    protected function testNormalizesLineIds(): void
    {
        $quote = BasketGifts::normalizeBonusQuote([
            'canSpend' => '3',
            'lines' => [
                '15' => '1.5',
                0 => 9,
                'bad' => 1,
                16 => 'nope',
            ],
        ]);
        $this->assertNotNull($quote, 'coercible quote accepted');
        $this->assertSame(3.0, $quote['canSpend'], 'canSpend cast');
        $this->assertSame([15 => 1.5], $quote['lines'], 'only positive numeric line ids kept');
    }
}
