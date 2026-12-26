<?php

namespace Bx\Imshop\Integration\Sale;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Web\Json;
use Bitrix\Sale\Internals\StatusTable;
use Bitrix\Sale\Order;
use Bitrix\Sale\OrderStatus;
use Bx\Imshop\Integration\Config;

/**
 * Outbound status sync toggles, cancel code, and push message templates.
 * Stored as one JSON option. Unconfigured Bitrix statuses stay disabled.
 */
final class StatusSyncSettings
{
    public const OPTION_NAME = 'status_sync_settings';

    public const DEFAULT_CANCEL_CODE = 'cn';

    public const CANCEL_FALLBACK_MESSAGE = 'Отменен';

    public const MESSAGE_MAX = 500;

    public const CODE_MAX = 32;

    /**
     * @return array{
     *     statuses: array<string, array{enabled: bool, message: string}>,
     *     cancel: array{enabled: bool, code: string, message: string}
     * }
     */
    public static function load(): array
    {
        $raw = trim((string) Option::get(Config::MODULE_ID, self::OPTION_NAME, ''));
        $decoded = [];
        if ($raw !== '') {
            try {
                $parsed = Json::decode($raw);
                if (is_array($parsed)) {
                    $decoded = $parsed;
                }
            } catch (\Throwable) {
                $decoded = [];
            }
        }

        return self::normalize($decoded);
    }

    /**
     * @param array<string, mixed> $posted
     * @param array<string, string> $knownStatuses status id => name
     */
    public static function saveFromRequest(array $posted, array $knownStatuses): void
    {
        $statuses = [];
        $postedStatuses = $posted['statuses'] ?? [];
        if (!is_array($postedStatuses)) {
            $postedStatuses = [];
        }

        foreach ($knownStatuses as $statusId => $_name) {
            $row = $postedStatuses[$statusId] ?? [];
            if (!is_array($row)) {
                $row = [];
            }
            $statuses[$statusId] = [
                'enabled' => self::toBool($row['enabled'] ?? false),
                'message' => self::clipMessage((string) ($row['message'] ?? '')),
            ];
        }

        // Keep rows for statuses removed from Sale so a later restore keeps the toggle.
        foreach (self::load()['statuses'] as $statusId => $row) {
            if (isset($statuses[$statusId]) || isset($knownStatuses[$statusId])) {
                continue;
            }
            $statuses[$statusId] = [
                'enabled' => self::toBool($row['enabled'] ?? false),
                'message' => self::clipMessage((string) ($row['message'] ?? '')),
            ];
        }

        $cancelPosted = $posted['cancel'] ?? [];
        if (!is_array($cancelPosted)) {
            $cancelPosted = [];
        }

        $normalized = self::normalize([
            'statuses' => $statuses,
            'cancel' => [
                'enabled' => self::toBool($cancelPosted['enabled'] ?? false),
                'code' => (string) ($cancelPosted['code'] ?? self::DEFAULT_CANCEL_CODE),
                'message' => self::clipMessage((string) ($cancelPosted['message'] ?? '')),
            ],
        ]);

        Option::set(Config::MODULE_ID, self::OPTION_NAME, Json::encode($normalized));
    }

    public static function isStatusEnabled(string $statusId): bool
    {
        $statusId = trim($statusId);
        if ($statusId === '') {
            return false;
        }

        $settings = self::load();

        return !empty($settings['statuses'][$statusId]['enabled']);
    }

    public static function statusMessageTemplate(string $statusId): string
    {
        $statusId = trim($statusId);
        if ($statusId === '') {
            return '';
        }

        $settings = self::load();

        return (string) ($settings['statuses'][$statusId]['message'] ?? '');
    }

    public static function isCancelEnabled(): bool
    {
        return !empty(self::load()['cancel']['enabled']);
    }

    public static function cancelCode(): string
    {
        return self::normalizeCancelCode((string) (self::load()['cancel']['code'] ?? self::DEFAULT_CANCEL_CODE));
    }

    public static function cancelMessageTemplate(): string
    {
        return (string) (self::load()['cancel']['message'] ?? '');
    }

    public static function normalizeCancelCode(string $code): string
    {
        $code = mb_strtolower(trim($code));
        if ($code === '') {
            return self::DEFAULT_CANCEL_CODE;
        }
        if (mb_strlen($code) > self::CODE_MAX) {
            $code = mb_substr($code, 0, self::CODE_MAX);
        }

        return $code;
    }

    public static function isCancelRequestCode(string $code): bool
    {
        $code = mb_strtolower(trim($code));

        return $code === 'canceled' || $code === 'cancelled';
    }

    /**
     * @param array<string, string> $placeholders
     */
    public static function renderTemplate(string $template, array $placeholders, string $fallback): string
    {
        $text = trim($template);
        if ($text === '') {
            $text = trim($fallback);
        }
        if ($text === '') {
            return '';
        }

        $search = [];
        $replace = [];
        foreach ($placeholders as $token => $value) {
            $search[] = (string) $token;
            $replace[] = (string) $value;
        }

        return str_replace($search, $replace, $text);
    }

    /**
     * @return array<string, string>
     */
    public static function orderPlaceholders(Order $order): array
    {
        return [
            '#ORDER_ID#' => (string) $order->getId(),
            '#ACCOUNT_NUMBER#' => trim((string) $order->getField('ACCOUNT_NUMBER')),
        ];
    }

    public static function renderStatusMessage(Order $order, string $statusId, string $fallbackName): string
    {
        return self::renderTemplate(
            self::statusMessageTemplate($statusId),
            self::orderPlaceholders($order),
            $fallbackName
        );
    }

    public static function renderCancelMessage(Order $order): string
    {
        return self::renderTemplate(
            self::cancelMessageTemplate(),
            self::orderPlaceholders($order),
            self::CANCEL_FALLBACK_MESSAGE
        );
    }

    /**
     * Order statuses (type O) for the admin table.
     *
     * @return array<string, string> status id => name
     */
    public static function orderStatusNames(): array
    {
        if (!Loader::includeModule('sale')) {
            return [];
        }

        $names = OrderStatus::getAllStatusesNames();
        if (!is_array($names) || $names === []) {
            return self::orderStatusNamesFromTable();
        }

        $statuses = [];
        foreach ($names as $id => $name) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $statuses[$id] = trim((string) $name);
        }

        return $statuses;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{
     *     statuses: array<string, array{enabled: bool, message: string}>,
     *     cancel: array{enabled: bool, code: string, message: string}
     * }
     */
    public static function normalize(array $raw): array
    {
        $statuses = [];
        $rawStatuses = $raw['statuses'] ?? [];
        if (is_array($rawStatuses)) {
            foreach ($rawStatuses as $statusId => $row) {
                $statusId = trim((string) $statusId);
                if ($statusId === '' || !is_array($row)) {
                    continue;
                }
                $statuses[$statusId] = [
                    'enabled' => self::toBool($row['enabled'] ?? false),
                    'message' => self::clipMessage((string) ($row['message'] ?? '')),
                ];
            }
        }

        $rawCancel = is_array($raw['cancel'] ?? null) ? $raw['cancel'] : [];

        return [
            'statuses' => $statuses,
            'cancel' => [
                'enabled' => self::toBool($rawCancel['enabled'] ?? false),
                'code' => self::normalizeCancelCode((string) ($rawCancel['code'] ?? self::DEFAULT_CANCEL_CODE)),
                'message' => self::clipMessage((string) ($rawCancel['message'] ?? '')),
            ],
        ];
    }

    public static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }
        if (is_string($value)) {
            $value = trim($value);

            return $value === 'Y' || $value === '1' || strcasecmp($value, 'true') === 0;
        }

        return false;
    }

    private static function clipMessage(string $message): string
    {
        $message = trim($message);
        if (mb_strlen($message) > self::MESSAGE_MAX) {
            return mb_substr($message, 0, self::MESSAGE_MAX);
        }

        return $message;
    }

    /**
     * @return array<string, string>
     */
    private static function orderStatusNamesFromTable(): array
    {
        $statuses = [];
        $rows = StatusTable::getList([
            'select' => ['ID'],
            'filter' => ['=TYPE' => OrderStatus::TYPE],
            'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
        ]);
        while ($row = $rows->fetch()) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['ID'] ?? ''));
            if ($id !== '') {
                $statuses[$id] = $id;
            }
        }

        return $statuses;
    }
}
