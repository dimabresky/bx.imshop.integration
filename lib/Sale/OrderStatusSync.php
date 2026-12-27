<?php

namespace Bx\Imshop\Integration\Sale;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Event;
use Bitrix\Main\EventManager;
use Bitrix\Main\EventResult;
use Bitrix\Main\Loader;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;
use Bitrix\Sale\Internals\StatusLangTable;
use Bitrix\Sale\Order;
use Bitrix\Sale\Payment;
use Bitrix\Sale\Shipment;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Http\RequestException;
use Bx\Imshop\Integration\Http\RequestLogger;

/**
 * Inbound POST cancels the order by default. Site status and cancel changes
 * are posted to IMSHOP when enabled in the statuses settings.
 */
final class OrderStatusSync
{
    private const LANGUAGE_ID = 'ru';

    private const REASON_MAX = 255;

    private static bool $pushing = false;

    /**
     * Sale events still run under DisableEventsCheck. This blocks the echo back to IMSHOP.
     */
    private static bool $applying = false;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function apply(array $payload): array
    {
        self::$applying = true;
        try {
            return $this->change($payload);
        } finally {
            self::$applying = false;
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function change(array $payload): array
    {
        if (!Loader::includeModule('sale')) {
            throw new RequestException('Модули магазина недоступны', 503);
        }

        $id = trim((string) ($payload['id'] ?? ''));
        $code = trim((string) ($payload['status'] ?? ''));
        if ($id === '') {
            throw new RequestException('Не передан номер заказа', 400);
        }
        if ($code === '') {
            throw new RequestException('Не передан статус', 400);
        }

        $order = $this->find($id);
        if ($order === null) {
            throw new RequestException('Заказ не найден', 200);
        }

        $isCancel = StatusSyncSettings::isCancelRequestCode($code);
        $response = null;
        if ($isCancel) {
            $response = $this->cancelOrder($order, $payload);
        }

        $response = $this->applyIncomingEvent($order, $payload, $response);
        if (!is_array($response)) {
            if ($isCancel) {
                throw new RequestException('Не удалось изменить статус заказа', 200);
            }

            throw new RequestException('Поддерживается только отмена заказа', 200);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function cancelOrder(Order $order, array $payload): array
    {
        if ((string) $order->getField('CANCELED') !== 'Y') {
            if (!self::canCancel($order)) {
                throw new RequestException('Не удалось отменить заказ', 200);
            }
            $cancelResult = $order->setField('CANCELED', 'Y');
            if (!$cancelResult->isSuccess()) {
                throw new RequestException('Не удалось отменить заказ', 200);
            }
            $reason = trim((string) ($payload['reason'] ?? ''));
            if ($reason !== '') {
                $order->setField('REASON_CANCELED', mb_substr($reason, 0, self::REASON_MAX));
            }
            $saved = $order->save();
            if (!$saved->isSuccess()) {
                throw new RequestException('Не удалось отменить заказ', 200);
            }
        }

        $response = [
            'success' => true,
            'status' => StatusSyncSettings::cancelCode(),
        ];
        $message = StatusSyncSettings::renderCancelMessage($order);
        if ($message !== '') {
            $response['message'] = $message;
        }

        return $response;
    }

    /**
     * Last successful RESPONSE array replaces the webhook answer.
     * Site handlers use this for non-cancel IMSHOP statuses or to override cancel.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $response
     * @return array<string, mixed>|null
     */
    public function applyIncomingEvent(Order $order, array $payload, ?array $response): ?array
    {
        $event = new Event(Config::MODULE_ID, 'onOrderStatusIncoming', [
            'ORDER' => $order,
            'PAYLOAD' => $payload,
            'RESPONSE' => $response,
        ]);
        $event->send();

        return self::mergeIncomingResponse($event, $response);
    }

    /**
     * @param array<string, mixed>|null $response
     * @return array<string, mixed>|null
     */
    public static function mergeIncomingResponse(Event $event, ?array $response): ?array
    {
        foreach ($event->getResults() as $result) {
            if (!$result instanceof EventResult || $result->getType() !== EventResult::SUCCESS) {
                continue;
            }

            $parameters = $result->getParameters();
            if (!is_array($parameters) || !array_key_exists('RESPONSE', $parameters)) {
                continue;
            }

            $next = $parameters['RESPONSE'];
            if ($next === null) {
                $response = null;
                continue;
            }
            if (is_array($next)) {
                $response = $next;
            }
        }

        return $response;
    }

    /**
     * Persistent sale handlers. Bitrix loads this module when the order changes.
     * Re-registering is safe and upgrades already-installed modules.
     */
    public static function installHandler(): void
    {
        $manager = EventManager::getInstance();
        $manager->registerEventHandler(
            'sale',
            'OnSaleStatusOrderChange',
            Config::MODULE_ID,
            self::class,
            'onSaleStatusOrderChange'
        );
        $manager->registerEventHandler(
            'sale',
            'OnSaleOrderCanceled',
            Config::MODULE_ID,
            self::class,
            'onSaleOrderCanceled'
        );
        Option::set(Config::MODULE_ID, 'status_handler', 'Y');
        Option::set(Config::MODULE_ID, 'status_handler_canceled', 'Y');
    }

    public static function uninstallHandler(): void
    {
        $manager = EventManager::getInstance();
        $manager->unRegisterEventHandler(
            'sale',
            'OnSaleStatusOrderChange',
            Config::MODULE_ID,
            self::class,
            'onSaleStatusOrderChange'
        );
        $manager->unRegisterEventHandler(
            'sale',
            'OnSaleOrderCanceled',
            Config::MODULE_ID,
            self::class,
            'onSaleOrderCanceled'
        );
        Option::set(Config::MODULE_ID, 'status_handler', 'N');
        Option::set(Config::MODULE_ID, 'status_handler_canceled', 'N');
    }

    public static function onSaleStatusOrderChange(Event $event): void
    {
        if (self::$pushing || self::$applying || !Config::isEnabled()) {
            return;
        }

        $order = $event->getParameter('ENTITY');
        if (!$order instanceof Order) {
            return;
        }
        if ((string) $order->getField('LID') !== Config::getSiteId()) {
            return;
        }

        $statusId = trim((string) $event->getParameter('VALUE'));
        if ($statusId === '') {
            return;
        }
        if (!StatusSyncSettings::isStatusEnabled($statusId)) {
            return;
        }

        // While the order is canceled and cancel sync is on, OnSaleOrderCanceled owns the push
        // (avoids a status POST and a cancel POST from the same save).
        if (
            (string) $order->getField('CANCELED') === 'Y'
            && StatusSyncSettings::isCancelEnabled()
        ) {
            return;
        }

        // Status changes always send the status code. Cancel payloads belong to OnSaleOrderCanceled.
        self::pushSafely($order, $statusId, false);
    }

    public static function onSaleOrderCanceled(Event $event): void
    {
        if (self::$pushing || self::$applying || !Config::isEnabled()) {
            return;
        }

        $order = $event->getParameter('ENTITY');
        if (!$order instanceof Order) {
            return;
        }
        if ((string) $order->getField('LID') !== Config::getSiteId()) {
            return;
        }

        // Official docs expose ENTITY only; VALUE is read when Sale provides it.
        $value = $event->getParameter('VALUE');
        if (!is_string($value) || ($value !== 'Y' && $value !== 'N')) {
            $value = (string) $order->getField('CANCELED');
        }

        if ($value === 'Y') {
            if (!StatusSyncSettings::isCancelEnabled()) {
                return;
            }
            self::pushSafely($order, '', true);

            return;
        }

        if ($value !== 'N') {
            return;
        }

        $statusId = trim((string) $order->getField('STATUS_ID'));
        if ($statusId === '' || !StatusSyncSettings::isStatusEnabled($statusId)) {
            return;
        }

        self::pushSafely($order, $statusId, false);
    }

    private static function pushSafely(Order $order, string $statusId, bool $canceled): void
    {
        self::$pushing = true;
        try {
            (new self())->push($order, $statusId, $canceled);
        } catch (\Throwable $exception) {
            RequestLogger::error('status-sync', [
                'orderId' => $order->getId(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        } finally {
            self::$pushing = false;
        }
    }

    private function push(Order $order, string $statusId, bool $canceled): void
    {
        $url = Config::statusSyncUrl();
        if ($url === '') {
            return;
        }
        if (!self::isHttpsSyncUrl($url)) {
            RequestLogger::warning('status-sync', [
                'orderId' => $order->getId(),
                'message' => 'URL синхронизации должен начинаться с https://',
            ]);

            return;
        }

        if ($canceled) {
            $code = StatusSyncSettings::cancelCode();
            $message = StatusSyncSettings::renderCancelMessage($order);
        } else {
            $code = mb_strtolower($statusId);
            $message = StatusSyncSettings::renderStatusMessage(
                $order,
                $statusId,
                $this->statusName($statusId)
            );
        }

        $body = [
            'id' => (string) $order->getId(),
            'code' => $code,
        ];
        if ($message !== '') {
            $body['message'] = $message;
        }

        $userId = (int) $order->getUserId();
        if ($userId > 0) {
            $body['userId'] = (string) $userId;
        } else {
            $phone = $this->digits($this->propertyText($order->getPropertyCollection()->getPhone()));
            if ($phone !== '') {
                $body['userId'] = $phone;
            }
        }

        $paymentId = $order->isPaid() ? $this->paymentId($order) : '';
        if ($paymentId !== '') {
            $body['payment'] = [
                'paid' => true,
                'paymentId' => $paymentId,
            ];
        }

        $send = true;
        $built = $this->applySyncBuildEvent($order, $statusId, $canceled, $body, $send);
        $body = $built['PAYLOAD'];
        $send = $built['SEND'];
        if (!$send || !is_array($body)) {
            return;
        }

        $client = new HttpClient([
            'socketTimeout' => 10,
            'streamTimeout' => 10,
            'disableSslVerification' => false,
        ]);
        $client->setHeader('Content-Type', 'application/json');
        $client->setHeader('Accept', 'application/json');
        $client->setHeader('app-locale', self::LANGUAGE_ID);
        $token = Config::statusSyncToken();
        if ($token !== '') {
            $client->setHeader('Authorization', 'Bearer ' . $token);
        }

        $client->post($url, Json::encode($body));
        $statusCode = (int) $client->getStatus();
        if ($statusCode < 200 || $statusCode >= 300) {
            RequestLogger::warning('status-sync', [
                'orderId' => $order->getId(),
                'status' => $statusCode,
            ]);
        }
    }

    /**
     * Last successful PAYLOAD / SEND replace the outbound request.
     *
     * @param array<string, mixed> $payload
     * @return array{PAYLOAD: array<string, mixed>, SEND: bool}
     */
    public function applySyncBuildEvent(
        Order $order,
        string $statusId,
        bool $canceled,
        array $payload,
        bool $send,
    ): array {
        $event = new Event(Config::MODULE_ID, 'onOrderStatusSyncBuild', [
            'ORDER' => $order,
            'STATUS_ID' => $statusId !== '' ? $statusId : (string) $order->getField('STATUS_ID'),
            'CANCELED' => $canceled ? 'Y' : 'N',
            'PAYLOAD' => $payload,
            'SEND' => $send,
        ]);
        $event->send();

        return self::mergeSyncBuildResults($event, $payload, $send);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{PAYLOAD: array<string, mixed>, SEND: bool}
     */
    public static function mergeSyncBuildResults(Event $event, array $payload, bool $send): array
    {
        foreach ($event->getResults() as $result) {
            if (!$result instanceof EventResult || $result->getType() !== EventResult::SUCCESS) {
                continue;
            }

            $parameters = $result->getParameters();
            if (!is_array($parameters)) {
                continue;
            }
            if (isset($parameters['PAYLOAD']) && is_array($parameters['PAYLOAD'])) {
                $payload = $parameters['PAYLOAD'];
            }
            if (array_key_exists('SEND', $parameters)) {
                $send = StatusSyncSettings::toBool($parameters['SEND']);
            }
        }

        return [
            'PAYLOAD' => $payload,
            'SEND' => $send,
        ];
    }

    /**
     * Outbound status sync accepts HTTPS URLs only.
     */
    public static function isHttpsSyncUrl(string $url): bool
    {
        return preg_match('#^https://#i', $url) === 1;
    }

    /**
     * Sale refuses CANCELED while a payment is paid or a shipment is shipped.
     */
    public static function canCancel(Order $order): bool
    {
        foreach ($order->getPaymentCollection() as $payment) {
            if ($payment instanceof Payment && $payment->isPaid()) {
                return false;
            }
        }

        foreach ($order->getShipmentCollection() as $shipment) {
            if ($shipment instanceof Shipment && !$shipment->isSystem() && $shipment->isShipped()) {
                return false;
            }
        }

        return true;
    }

    private function find(string $id): ?Order
    {
        $siteId = Config::getSiteId();
        if (preg_match('/^[1-9]\d*$/', $id) === 1) {
            $loaded = Order::load((int) $id);
            if ($loaded instanceof Order && (string) $loaded->getField('LID') === $siteId) {
                return $loaded;
            }
        }

        $row = Order::getList([
            'select' => ['ID'],
            'filter' => [
                '=ACCOUNT_NUMBER' => $id,
                '=LID' => $siteId,
            ],
            'limit' => 1,
        ])->fetch();
        $orderId = is_array($row) ? (int) ($row['ID'] ?? 0) : 0;
        if ($orderId <= 0) {
            return null;
        }

        $order = Order::load($orderId);

        return $order instanceof Order ? $order : null;
    }

    private function paymentId(Order $order): string
    {
        foreach ($order->getPaymentCollection() as $payment) {
            if (!$payment instanceof Payment || $payment->isInner() || !$payment->isPaid()) {
                continue;
            }
            $invoice = trim((string) $payment->getField('PS_INVOICE_ID'));

            return $invoice !== '' ? $invoice : (string) $payment->getId();
        }

        return '';
    }

    private function propertyText(mixed $property): string
    {
        if (!$property instanceof \Bitrix\Sale\EntityPropertyValue) {
            return '';
        }

        $value = $property->getValue();
        if (is_array($value)) {
            $value = reset($value);
        }

        return trim((string) $value);
    }

    private function digits(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    private function statusName(string $statusId): string
    {
        $row = StatusLangTable::getRow([
            'select' => ['NAME'],
            'filter' => [
                '=STATUS_ID' => $statusId,
                '=LID' => self::LANGUAGE_ID,
            ],
        ]);

        return is_array($row) ? trim((string) ($row['NAME'] ?? '')) : '';
    }
}
