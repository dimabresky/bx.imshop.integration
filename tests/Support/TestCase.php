<?php

/**
 * Tiny assertion helpers for the zero-dependency runner.
 */

declare(strict_types=1);

namespace Bx\Imshop\Integration\Tests\Support;

abstract class TestCase
{
    private int $passed = 0;

    private int $failed = 0;

    /**
     * @return list<string>
     */
    abstract protected function cases(): array;

    public function run(): int
    {
        bx_imshop_test_reset();

        foreach ($this->cases() as $method) {
            bx_imshop_test_reset();
            $this->{$method}();
        }

        $name = (new \ReflectionClass($this))->getShortName();
        echo "{$name}: passed {$this->passed}, failed {$this->failed}\n";

        return $this->failed;
    }

    public function passedCount(): int
    {
        return $this->passed;
    }

    public function failedCount(): int
    {
        return $this->failed;
    }

    protected function assertTrue(bool $condition, string $message): void
    {
        if ($condition) {
            ++$this->passed;
            echo "  OK  {$message}\n";

            return;
        }

        ++$this->failed;
        echo "  FAIL {$message}\n";
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected === $actual) {
            $this->assertTrue(true, $message);

            return;
        }

        $this->assertTrue(
            false,
            $message . ' (expected ' . $this->export($expected) . ', got ' . $this->export($actual) . ')'
        );
    }

    protected function assertNull(mixed $actual, string $message): void
    {
        $this->assertTrue($actual === null, $message);
    }

    protected function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertTrue($actual !== null, $message);
    }

    private function export(mixed $value): string
    {
        return str_replace("\n", ' ', var_export($value, true));
    }
}
