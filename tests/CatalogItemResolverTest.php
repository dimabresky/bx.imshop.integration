<?php

/**
 * Offer id preference and catalog resolution.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Catalog\ProductTable;
use Bitrix\Main\Loader;
use Bx\Imshop\Integration\Sale\CatalogItemResolver;
use Bx\Imshop\Integration\Tests\Support\TestCase;

final class CatalogItemResolverTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testOfferIdOrder',
            'testOfferIdRejectsNonPositive',
            'testCatalogProductIdRequiresModuleAndRow',
            'testResolveSkipsUnknownAndZeroQuantity',
        ];
    }

    protected function testOfferIdOrder(): void
    {
        $resolver = new CatalogItemResolver();
        $this->assertSame(
            11,
            $resolver->offerId(['configurationId' => 11, 'privateId' => 22, 'id' => 33]),
            'configurationId first'
        );
        $this->assertSame(
            22,
            $resolver->offerId(['privateId' => 22, 'id' => 33]),
            'privateId second'
        );
        $this->assertSame(33, $resolver->offerId(['id' => 33]), 'id last');
        $this->assertSame(44, $resolver->offerId(['configurationId' => '44']), 'numeric strings accepted');
    }

    protected function testOfferIdRejectsNonPositive(): void
    {
        $resolver = new CatalogItemResolver();
        $this->assertSame(0, $resolver->offerId(['id' => 0]), 'zero rejected');
        $this->assertSame(0, $resolver->offerId(['id' => -1]), 'negative rejected');
        $this->assertSame(0, $resolver->offerId(['id' => 'abc']), 'non-numeric rejected');
        $this->assertSame(0, $resolver->offerId([]), 'missing rejected');
    }

    protected function testCatalogProductIdRequiresModuleAndRow(): void
    {
        $resolver = new CatalogItemResolver();
        $this->assertSame(0, $resolver->catalogProductId(['id' => 5]), 'catalog module off');

        Loader::setModule('catalog', true);
        $this->assertSame(0, $resolver->catalogProductId(['id' => 5]), 'missing product row');

        ProductTable::seed(5);
        $this->assertSame(5, $resolver->catalogProductId(['id' => 5]), 'known product');
        $this->assertSame(
            0,
            $resolver->catalogProductId(['configurationId' => 7, 'id' => 5]),
            'missing configurationId wins over existing id'
        );
        ProductTable::seed(7);
        $this->assertSame(
            7,
            $resolver->catalogProductId(['configurationId' => 7, 'id' => 5]),
            'configurationId preferred when present'
        );
    }

    protected function testResolveSkipsUnknownAndZeroQuantity(): void
    {
        Loader::setModule('catalog', true);
        ProductTable::seed(10);
        ProductTable::seed(20);
        $resolver = new CatalogItemResolver();

        $resolved = $resolver->resolve([
            'items' => [
                ['id' => 10, 'quantity' => 2, 'lineKey' => 'a'],
                ['id' => 99, 'quantity' => 1],
                ['id' => 20, 'quantity' => 0],
                ['id' => 20, 'quantity' => 1.5],
                'skip',
            ],
        ]);

        $this->assertSame(
            [
                ['productId' => 10, 'quantity' => 2.0, 'lineKey' => 'a'],
                ['productId' => 20, 'quantity' => 1.5],
            ],
            $resolved,
            'only known positive-quantity lines kept'
        );
        $this->assertSame([], $resolver->resolve([]), 'missing items');
    }
}
