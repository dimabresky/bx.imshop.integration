<?php

/**
 * Pay system row mapping without Bitrix file APIs.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bx\Imshop\Integration\Sale\ImshopPaymentMapper;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class ImshopPaymentMapperTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testMapTypesAndTitle',
            'testRejectsInvalidRows',
        ];
    }

    protected function testMapTypesAndTitle(): void
    {
        $mapper = new ImshopPaymentMapper();

        $cash = $mapper->map([
            'ID' => 1,
            'PSA_NAME' => '  Наличные  ',
            'IS_CASH' => 'Y',
            'DESCRIPTION' => '<b>В магазине</b>',
        ]);
        $this->assertSame('1', $cash['id'] ?? null, 'cash id');
        $this->assertSame('Наличные', $cash['title'] ?? null, 'cash title trimmed');
        $this->assertSame('cash', $cash['type'] ?? null, 'cash type');
        $this->assertSame('В магазине', $cash['description'] ?? null, 'description stripped');

        $card = $mapper->map(['ID' => 2, 'NAME' => 'Card', 'IS_CASH' => 'A']);
        $this->assertSame('card', $card['type'] ?? null, 'acquiring type');

        $onDelivery = $mapper->map(['ID' => 3, 'NAME' => 'COD', 'IS_CASH' => 'N']);
        $this->assertSame('card_on_delivery', $onDelivery['type'] ?? null, 'default type');
    }

    protected function testRejectsInvalidRows(): void
    {
        $mapper = new ImshopPaymentMapper();
        $this->assertNull($mapper->map(['ID' => 0, 'NAME' => 'X']), 'zero id');
        $this->assertNull($mapper->map(['ID' => 1, 'NAME' => '']), 'empty title');
        $this->assertNull($mapper->map([]), 'empty row');
    }
}
