<?php

namespace Bx\Imshop\Integration\Sale;

use Bitrix\Main\Application;
use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Bitrix\Main\Loader;
use Bitrix\Sale\Order;
use Bitrix\Sale\Payment;
use Bitrix\Sale\PaySystem\Manager as PaySystemManager;
use Bitrix\Sale\PaySystem\Service as PaySystemService;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Http\RequestException;

/**
 * Finds the IMSHOP payment and asks the site for a gateway result.
 * Order::save() stays in the site handler.
 */
final class PaymentCheckout
{
    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function create(array $payload): array
    {
        $this->assertSale();

        if (($payload['command'] ?? null) !== 'create') {
            return $this->failure('Ожидается команда create');
        }

        $paySystemId = $this->positiveId($payload['paymentMethodId'] ?? null);
        if ($paySystemId <= 0) {
            return $this->failure('Не указан способ оплаты');
        }

        $order = $this->findOrder($payload);
        if ($order === null) {
            return $this->failure('Заказ не найден');
        }

        if ($order->isCanceled()) {
            return $this->failure('Заказ отменён');
        }

        $payment = $this->findPayment($order, $paySystemId);
        if ($payment === null) {
            return $this->failure('Платёж не найден');
        }

        if ($this->isPaid($payment)) {
            return $this->failure('Заказ уже оплачен');
        }

        $service = PaySystemManager::getObjectById($paySystemId);
        if (!$service instanceof PaySystemService) {
            return $this->failure('Способ оплаты не поддерживает онлайн-оплату');
        }

        $lockName = $this->acquireOrderLock((int) $order->getId());
        if ($lockName === null) {
            return $this->failure('Не удалось создать платёж');
        }

        try {
            $current = $this->reloadPayment($order, $payment);
            if (!$current instanceof Payment) {
                return $this->failure('Платёж не найден');
            }

            if ($this->isPaid($current)) {
                return $this->failure('Заказ уже оплачен');
            }

            $freshOrder = $current->getCollection()->getOrder();
            $result = $this->eventResult('onPaymentCreate', [
                'ORDER' => $freshOrder,
                'PAYMENT' => $current,
                'SERVICE' => $service,
                'ACTION_FILE' => (string) $service->getField('ACTION_FILE'),
                'PAYLOAD' => $payload,
            ]);

            return $result ?? $this->failure('Способ оплаты не поддерживает онлайн-оплату');
        } finally {
            $this->releaseOrderLock($lockName);
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function capture(array $payload): array
    {
        $this->assertSale();

        $paymentId = $this->text($payload['paymentId'] ?? null);
        if (($payload['command'] ?? null) !== 'capture') {
            return $this->captureFailure($paymentId, 'Ожидается команда capture');
        }

        if ($paymentId === '') {
            return $this->captureFailure('', 'Не указан идентификатор платежа');
        }

        $loaded = $this->findPaymentByInvoice($paymentId);
        if ($loaded === null) {
            return $this->captureFailure($paymentId, 'Платёж не найден');
        }

        $order = $loaded['order'];
        $payment = $loaded['payment'];
        $paySystemId = $this->positiveId($payload['paymentMethodId'] ?? null);
        if ($paySystemId <= 0) {
            return $this->captureFailure($paymentId, 'Не указан способ оплаты');
        }

        if ((int) $payment->getPaymentSystemId() !== $paySystemId) {
            return $this->captureFailure($paymentId, 'Способ оплаты не совпадает с платежом');
        }

        if ($order->isCanceled()) {
            return $this->captureFailure($paymentId, 'Заказ отменён');
        }

        $lockName = $this->acquireOrderLock((int) $order->getId());
        if ($lockName === null) {
            return $this->captureFailure($paymentId, 'Не удалось проверить оплату');
        }

        try {
            $current = $this->reloadPayment($order, $payment);
            if (!$current instanceof Payment) {
                return $this->captureFailure($paymentId, 'Платёж не найден');
            }

            if ($this->isPaid($current)) {
                return $this->captured($paymentId);
            }

            $service = PaySystemManager::getObjectById((int) $current->getPaymentSystemId());
            if (!$service instanceof PaySystemService) {
                return $this->captureFailure($paymentId, 'Способ оплаты не поддерживает онлайн-оплату');
            }

            $freshOrder = $current->getCollection()->getOrder();
            $result = $this->eventResult('onPaymentCapture', [
                'ORDER' => $freshOrder,
                'PAYMENT' => $current,
                'SERVICE' => $service,
                'ACTION_FILE' => (string) $service->getField('ACTION_FILE'),
                'PAYLOAD' => $payload,
                'PAYMENT_ID' => $paymentId,
            ]);

            return $result ?? $this->captureFailure($paymentId, 'Способ оплаты не поддерживает онлайн-оплату');
        } finally {
            $this->releaseOrderLock($lockName);
        }
    }

    /**
     * The last successful RESULT array is the webhook body.
     *
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>|null
     */
    private function eventResult(string $eventName, array $parameters): ?array
    {
        $event = new Event(Config::MODULE_ID, $eventName, $parameters);
        $event->send();

        $result = null;
        foreach ($event->getResults() as $eventResult) {
            if (!$eventResult instanceof EventResult || $eventResult->getType() !== EventResult::SUCCESS) {
                continue;
            }

            $sent = $eventResult->getParameters();
            $next = is_array($sent) ? ($sent['RESULT'] ?? null) : null;
            if (!is_array($next) || !array_key_exists('success', $next)) {
                continue;
            }

            $result = $next;
        }

        return $result;
    }

    private function isPaid(Payment $payment): bool
    {
        return $payment->isPaid() || (string) $payment->getField('PS_STATUS') === 'Y';
    }

    private function lockName(int $orderId): string
    {
        $hash = substr(hash('sha256', Config::getSiteId() . ':' . $orderId), 0, 40);

        return 'bx_imshop_payment_' . $hash;
    }

    private function acquireOrderLock(int $orderId): ?string
    {
        $lockName = $this->lockName($orderId);
        if (!Application::getConnection()->lock($lockName, 15)) {
            return null;
        }

        return $lockName;
    }

    private function releaseOrderLock(string $lockName): void
    {
        Application::getConnection()->unlock($lockName);
    }

    private function reloadPayment(Order $order, Payment $payment): ?Payment
    {
        $reloaded = Order::load((int) $order->getId());
        if (!$reloaded instanceof Order) {
            return null;
        }

        $current = $reloaded->getPaymentCollection()->getItemById((int) $payment->getId());

        return $current instanceof Payment ? $current : null;
    }

    private function assertSale(): void
    {
        if (!Loader::includeModule('sale')) {
            throw new RequestException('Модули магазина недоступны', 503);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function findOrder(array $payload): ?Order
    {
        $uuid = $this->text($payload['orderUuid'] ?? null);
        if ($uuid !== '') {
            $byUuid = $this->loadByFilter([
                '=XML_ID' => $uuid,
                '=LID' => Config::getSiteId(),
            ]);
            if ($byUuid !== null) {
                return $byUuid;
            }
        }

        $orderId = $this->text($payload['orderId'] ?? null);
        if ($orderId === '') {
            return null;
        }

        if (ctype_digit($orderId)) {
            $byId = Order::load((int) $orderId);
            if (
                $byId instanceof Order
                && (string) $byId->getField('LID') === Config::getSiteId()
            ) {
                return $byId;
            }
        }

        return $this->loadByFilter([
            '=ACCOUNT_NUMBER' => $orderId,
            '=LID' => Config::getSiteId(),
        ]);
    }

    /**
     * @param array<string, mixed> $filter
     */
    private function loadByFilter(array $filter): ?Order
    {
        $row = Order::getList([
            'select' => ['ID'],
            'filter' => $filter,
            'order' => ['ID' => 'ASC'],
            'limit' => 1,
        ])->fetch();

        if (!is_array($row)) {
            return null;
        }

        $id = (int) ($row['ID'] ?? 0);
        if ($id <= 0) {
            return null;
        }

        $order = Order::load($id);

        return $order instanceof Order ? $order : null;
    }

    private function findPayment(Order $order, int $paySystemId): ?Payment
    {
        $paid = null;
        foreach ($order->getPaymentCollection() as $payment) {
            if (!$payment instanceof Payment) {
                continue;
            }

            if ((int) $payment->getPaymentSystemId() !== $paySystemId) {
                continue;
            }

            if (!$payment->isPaid()) {
                return $payment;
            }

            $paid ??= $payment;
        }

        return $paid;
    }

    /**
     * @return array{order: Order, payment: Payment}|null
     */
    private function findPaymentByInvoice(string $paymentId): ?array
    {
        $row = Payment::getList([
            'select' => ['ID', 'ORDER_ID'],
            'filter' => ['=PS_INVOICE_ID' => $paymentId],
            'order' => ['ID' => 'DESC'],
            'limit' => 1,
        ])->fetch();

        if (!is_array($row)) {
            return null;
        }

        $orderId = (int) ($row['ORDER_ID'] ?? 0);
        $paymentRowId = (int) ($row['ID'] ?? 0);
        if ($orderId <= 0 || $paymentRowId <= 0) {
            return null;
        }

        $order = Order::load($orderId);
        if (!$order instanceof Order || (string) $order->getField('LID') !== Config::getSiteId()) {
            return null;
        }

        $payment = $order->getPaymentCollection()->getItemById($paymentRowId);

        return $payment instanceof Payment ? ['order' => $order, 'payment' => $payment] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $error): array
    {
        return [
            'success' => false,
            'error' => $error,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function captureFailure(string $paymentId, string $error): array
    {
        return [
            'success' => false,
            'paymentId' => $paymentId,
            'paymentCaptured' => false,
            'error' => $error,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function captured(string $paymentId): array
    {
        return [
            'success' => true,
            'paymentId' => $paymentId,
            'paymentCaptured' => true,
        ];
    }

    private function text(mixed $raw): string
    {
        if (!is_string($raw) && !is_numeric($raw)) {
            return '';
        }

        return trim((string) $raw);
    }

    private function positiveId(mixed $raw): int
    {
        $value = $this->text($raw);
        if (str_starts_with($value, 'webhook/')) {
            $value = substr($value, strlen('webhook/'));
        }

        if ($value === '' || !ctype_digit($value)) {
            return 0;
        }

        $id = (int) $value;

        return $id > 0 ? $id : 0;
    }
}
