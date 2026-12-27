<?php

/**
 * Phone digit extraction and normalization.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Main\UserPhoneAuthTable;
use Bx\Imshop\Integration\Tests\Support\TestCase;
use Bx\Imshop\Integration\User\PhoneUserFinder;

final class PhoneUserFinderTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testDigits',
            'testNormalizeUsesBitrixHelper',
            'testNormalizeEmptyAndErrors',
        ];
    }

    protected function testDigits(): void
    {
        $phones = new PhoneUserFinder();
        $this->assertSame('79001234567', $phones->digits('+7 (900) 123-45-67'), 'digits stripped');
        $this->assertSame('', $phones->digits('abc'), 'no digits stay empty');
        $this->assertSame('123', $phones->digits('1-2-3'), 'keeps order');
    }

    protected function testNormalizeUsesBitrixHelper(): void
    {
        UserPhoneAuthTable::$normalizeResult = '+79001234567';
        $phones = new PhoneUserFinder();
        $this->assertSame(
            '+79001234567',
            $phones->normalize('+7 900 123-45-67'),
            'normalize delegates to UserPhoneAuthTable'
        );
    }

    protected function testNormalizeEmptyAndErrors(): void
    {
        $phones = new PhoneUserFinder();
        $this->assertSame('', $phones->normalize(''), 'empty raw');
        $this->assertSame('', $phones->normalize('---'), 'no digits');

        UserPhoneAuthTable::$normalizeError = new \RuntimeException('bad phone');
        $this->assertSame('', $phones->normalize('7900'), 'errors become empty');
    }
}
