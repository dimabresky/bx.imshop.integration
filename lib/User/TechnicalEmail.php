<?php

namespace Bx\Imshop\Integration\User;

use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Bx\Imshop\Integration\Config;

/**
 * Standard buyer* emails are technical. Site handlers may mark more via onTechnicalEmailCheck.
 */
final class TechnicalEmail
{
    public static function matches(string $email): bool
    {
        if (preg_match('/^buyer[0-9]+/i', trim($email)) === 1) {
            return true;
        }

        $event = new Event(Config::MODULE_ID, 'onTechnicalEmailCheck', [
            'EMAIL' => $email,
        ]);
        $event->send();

        $technical = false;
        foreach ($event->getResults() as $result) {
            if (!$result instanceof EventResult || $result->getType() !== EventResult::SUCCESS) {
                continue;
            }

            $parameters = $result->getParameters();
            if (!is_array($parameters) || !array_key_exists('TECHNICAL', $parameters)) {
                continue;
            }

            $technical = $parameters['TECHNICAL'] === true;
        }

        return $technical;
    }
}
