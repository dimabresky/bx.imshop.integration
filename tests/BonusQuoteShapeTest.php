<?php

/**
 * Lightweight tests for BONUS_QUOTE shape accepted by onBasketCalculated.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

final class BonusQuoteShapeTest
{
    private int $passed = 0;

    private int $failed = 0;

    public function run(): int
    {
        $this->testValidQuote();
        $this->testRejectsMissingKeys();
        $this->testNormalizesLineIds();

        echo "Passed: {$this->passed}; Failed: {$this->failed}\n";

        return $this->failed === 0 ? 0 : 1;
    }

    private function testValidQuote(): void
    {
        $quote = $this->normalize([
            'canSpend' => 12.5,
            'lines' => [10 => 5, 11 => 7.5],
        ]);
        $this->assertTrue($quote !== null, 'valid quote accepted');
        $this->assertTrue($quote['canSpend'] === 12.5, 'canSpend kept');
        $this->assertTrue($quote['lines'][10] === 5.0, 'line 10 kept');
        $this->assertTrue($quote['lines'][11] === 7.5, 'line 11 kept');
    }

    private function testRejectsMissingKeys(): void
    {
        $this->assertTrue($this->normalize(null) === null, 'null rejected');
        $this->assertTrue($this->normalize([]) === null, 'empty rejected');
        $this->assertTrue($this->normalize(['canSpend' => 1]) === null, 'missing lines rejected');
        $this->assertTrue($this->normalize(['lines' => []]) === null, 'missing canSpend rejected');
        $this->assertTrue($this->normalize(['canSpend' => 'x', 'lines' => []]) === null, 'non-numeric canSpend rejected');
        $this->assertTrue($this->normalize(['canSpend' => -1, 'lines' => []]) === null, 'negative canSpend rejected');
    }

    private function testNormalizesLineIds(): void
    {
        $quote = $this->normalize([
            'canSpend' => '3',
            'lines' => [
                '15' => '1.5',
                0 => 9,
                'bad' => 1,
                16 => 'nope',
            ],
        ]);
        $this->assertTrue($quote !== null, 'coercible quote accepted');
        $this->assertTrue($quote['canSpend'] === 3.0, 'canSpend cast');
        $this->assertTrue($quote['lines'] === [15 => 1.5], 'only positive numeric line ids kept');
    }

    /**
     * Mirrors BasketGifts::notifyCalculated BONUS_QUOTE normalization.
     *
     * @return array{canSpend: float, lines: array<int, float>}|null
     */
    private function normalize(mixed $value): ?array
    {
        if (
            !is_array($value)
            || !isset($value['canSpend'], $value['lines'])
            || !is_numeric($value['canSpend'])
            || (float) $value['canSpend'] < 0
            || !is_array($value['lines'])
        ) {
            return null;
        }

        $lines = [];
        foreach ($value['lines'] as $basketItemId => $amount) {
            if (!is_numeric($basketItemId) || !is_numeric($amount)) {
                continue;
            }
            $id = (int) $basketItemId;
            if ($id > 0) {
                $lines[$id] = (float) $amount;
            }
        }

        return [
            'canSpend' => (float) $value['canSpend'],
            'lines' => $lines,
        ];
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if ($condition) {
            ++$this->passed;
            echo "OK: {$message}\n";

            return;
        }

        ++$this->failed;
        echo "FAIL: {$message}\n";
    }
}

if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    exit((new BonusQuoteShapeTest())->run());
}
