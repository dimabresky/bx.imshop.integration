<?php

/**
 * Minimal Bitrix D7 stubs for unit tests. Not a Bitrix runtime.
 */

declare(strict_types=1);

namespace Bitrix\Main {
    final class Event
    {
        /** @var list<\Bitrix\Main\EventResult> */
        private array $results = [];

        /**
         * @param array<string, mixed> $parameters
         */
        public function __construct(
            private readonly string $moduleId,
            private readonly string $eventName,
            private array $parameters = [],
        ) {
        }

        public function send(): void
        {
            EventManager::getInstance()->send($this);
        }

        /**
         * @return list<\Bitrix\Main\EventResult>
         */
        public function getResults(): array
        {
            return $this->results;
        }

        public function addResult(EventResult $result): void
        {
            $this->results[] = $result;
        }

        public function getParameter(string $key): mixed
        {
            return $this->parameters[$key] ?? null;
        }

        /**
         * @return array<string, mixed>
         */
        public function getParameters(): array
        {
            return $this->parameters;
        }

        public function getModuleId(): string
        {
            return $this->moduleId;
        }

        public function getEventType(): string
        {
            return $this->eventName;
        }
    }

    final class EventResult
    {
        public const SUCCESS = 1;

        public const ERROR = 2;

        public const UNDEFINED = 0;

        /**
         * @param array<string, mixed>|null $parameters
         */
        public function __construct(
            private readonly int $type,
            private readonly ?array $parameters = null,
        ) {
        }

        public function getType(): int
        {
            return $this->type;
        }

        /**
         * @return array<string, mixed>|null
         */
        public function getParameters(): ?array
        {
            return $this->parameters;
        }
    }

    final class EventManager
    {
        private static ?self $instance = null;

        /** @var array<string, list<callable>> */
        private array $handlers = [];

        public static function getInstance(): self
        {
            return self::$instance ??= new self();
        }

        public static function reset(): void
        {
            self::$instance = null;
        }

        public function addEventHandler(string $moduleId, string $eventName, callable $callback): void
        {
            $this->handlers[$moduleId . ':' . $eventName][] = $callback;
        }

        public function send(Event $event): void
        {
            $key = $event->getModuleId() . ':' . $event->getEventType();
            foreach ($this->handlers[$key] ?? [] as $handler) {
                $result = $handler($event);
                if ($result instanceof EventResult) {
                    $event->addResult($result);
                }
            }
        }
    }

    final class Loader
    {
        /** @var array<string, bool> */
        private static array $modules = [];

        public static function includeModule(string $moduleName): bool
        {
            return self::$modules[$moduleName] ?? false;
        }

        public static function setModule(string $moduleName, bool $loaded = true): void
        {
            self::$modules[$moduleName] = $loaded;
        }

        public static function reset(): void
        {
            self::$modules = [];
        }
    }

    final class Application
    {
        private static ?self $instance = null;

        private Context $context;

        private function __construct()
        {
            $this->context = new Context();
        }

        public static function getInstance(): self
        {
            return self::$instance ??= new self();
        }

        public static function reset(): void
        {
            self::$instance = null;
        }

        public function getContext(): Context
        {
            return $this->context;
        }
    }

    final class Context
    {
        private mixed $request = null;

        public function getRequest(): mixed
        {
            return $this->request;
        }

        public function setRequest(mixed $request): void
        {
            $this->request = $request;
        }
    }

    final class HttpRequest
    {
        /** @var array<string, string> */
        private array $headers = [];

        public function setHeader(string $name, string $value): void
        {
            $this->headers[strtolower($name)] = $value;
        }

        public function getHeader(string $name): ?string
        {
            return $this->headers[strtolower($name)] ?? null;
        }
    }
}

namespace Bitrix\Main\Config {
    final class Option
    {
        /** @var array<string, array<string, string>> */
        private static array $values = [];

        public static function get(string $moduleId, string $name, string $default = ''): string
        {
            return self::$values[$moduleId][$name] ?? $default;
        }

        public static function set(string $moduleId, string $name, string $value): void
        {
            self::$values[$moduleId][$name] = $value;
        }

        public static function reset(): void
        {
            self::$values = [];
        }
    }
}

namespace Bitrix\Main\Web {
    final class Json
    {
        public static function encode(mixed $data): string
        {
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($json)) {
                throw new \RuntimeException('JSON encode failed');
            }

            return $json;
        }

        public static function decode(string $json): mixed
        {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        }
    }
}

namespace Bitrix\Catalog {
    final class ProductTable
    {
        /** @var array<int, array<string, mixed>> */
        private static array $rows = [];

        /**
         * @param array<string, mixed> $row
         */
        public static function seed(int $id, array $row = []): void
        {
            $row['ID'] = $id;
            self::$rows[$id] = $row;
        }

        public static function reset(): void
        {
            self::$rows = [];
        }

        /**
         * @param array<string, mixed> $_select
         */
        public static function getByPrimary(int $id, array $_select = []): ProductResult
        {
            return new ProductResult(self::$rows[$id] ?? null);
        }
    }

    final class ProductResult
    {
        /**
         * @param array<string, mixed>|null $row
         */
        public function __construct(private readonly ?array $row)
        {
        }

        /**
         * @return array<string, mixed>|false
         */
        public function fetch(): array|false
        {
            return $this->row ?? false;
        }
    }
}

namespace Bitrix\Main {
    final class UserPhoneAuthTable
    {
        public static ?string $normalizeResult = null;

        public static ?\Throwable $normalizeError = null;

        public static function reset(): void
        {
            self::$normalizeResult = null;
            self::$normalizeError = null;
        }

        public static function normalizePhoneNumber(string $phone): string
        {
            if (self::$normalizeError !== null) {
                throw self::$normalizeError;
            }

            if (self::$normalizeResult !== null) {
                return self::$normalizeResult;
            }

            return $phone;
        }
    }
}

namespace Bitrix\Sale {
    /**
     * Tiny stand-in for event payload tests.
     */
    final class Order
    {
        /**
         * @param array<string, mixed> $fields
         */
        public function __construct(
            private readonly int $id = 1,
            private array $fields = [],
        ) {
            $this->fields += [
                'STATUS_ID' => 'N',
                'CANCELED' => 'N',
                'ACCOUNT_NUMBER' => (string) $id,
                'LID' => 's1',
            ];
        }

        public function getId(): int
        {
            return $this->id;
        }

        public function getField(string $name): mixed
        {
            return $this->fields[$name] ?? null;
        }

        public function getUserId(): int
        {
            return (int) ($this->fields['USER_ID'] ?? 0);
        }
    }
}
