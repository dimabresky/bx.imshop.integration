<?php

/**
 * Technical email detection and onTechnicalEmailCheck override.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests;

use Bitrix\Main\Event;
use Bitrix\Main\EventManager;
use Bitrix\Main\EventResult;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Tests\Support\TestCase;
use Bx\Imshop\Integration\User\TechnicalEmail;

final class TechnicalEmailTest extends TestCase
{
    protected function cases(): array
    {
        return [
            'testBuyerPattern',
            'testEventMarksTechnical',
            'testEventFalseDoesNotMarkOrdinaryEmail',
            'testLastSuccessfulTechnicalFlagWins',
        ];
    }

    protected function testBuyerPattern(): void
    {
        $this->assertTrue(TechnicalEmail::matches('buyer123@example.com'), 'buyer digits prefix');
        $this->assertTrue(TechnicalEmail::matches('BUYER9@shop.local'), 'case-insensitive buyer');
        $this->assertTrue(TechnicalEmail::matches('  buyer42@x.ru '), 'trimmed buyer');
        $this->assertTrue(!TechnicalEmail::matches('buyer@example.com'), 'buyer without digits is normal');
        $this->assertTrue(!TechnicalEmail::matches('user@example.com'), 'ordinary email');
    }

    protected function testEventMarksTechnical(): void
    {
        EventManager::getInstance()->addEventHandler(
            Config::MODULE_ID,
            'onTechnicalEmailCheck',
            static function (Event $event): EventResult {
                return new EventResult(EventResult::SUCCESS, [
                    'TECHNICAL' => $event->getParameter('EMAIL') === 'hidden@shop.local',
                ]);
            }
        );

        $this->assertTrue(TechnicalEmail::matches('hidden@shop.local'), 'handler marks technical');
        $this->assertTrue(!TechnicalEmail::matches('visible@shop.local'), 'other emails stay normal');
    }

    protected function testEventFalseDoesNotMarkOrdinaryEmail(): void
    {
        EventManager::getInstance()->addEventHandler(
            Config::MODULE_ID,
            'onTechnicalEmailCheck',
            static fn (): EventResult => new EventResult(EventResult::SUCCESS, ['TECHNICAL' => false])
        );

        $this->assertTrue(!TechnicalEmail::matches('person@example.com'), 'TECHNICAL false ignored');
    }

    protected function testLastSuccessfulTechnicalFlagWins(): void
    {
        $manager = EventManager::getInstance();
        $manager->addEventHandler(
            Config::MODULE_ID,
            'onTechnicalEmailCheck',
            static fn (): EventResult => new EventResult(EventResult::SUCCESS, ['TECHNICAL' => true])
        );
        $manager->addEventHandler(
            Config::MODULE_ID,
            'onTechnicalEmailCheck',
            static fn (): EventResult => new EventResult(EventResult::SUCCESS, ['TECHNICAL' => false])
        );

        $this->assertTrue(
            !TechnicalEmail::matches('person@example.com'),
            'last successful TECHNICAL wins'
        );
    }
}
