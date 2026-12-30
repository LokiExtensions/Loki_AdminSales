<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Fixture;

use InvalidArgumentException;

final class FixtureSafety
{
    public static function assertDisposable(string $root, string $optIn): void
    {
        if ($root !== '/tmp/magento' || $optIn !== '1') {
            throw new InvalidArgumentException('Sales fixtures require explicitly opted-in disposable /tmp/magento.');
        }
    }

    public static function identity(string $run, int $index): array
    {
        if ($run === '' || strlen($run) > 12
            || strspn($run, 'abcdefghijklmnopqrstuvwxyz0123456789') !== strlen($run)
            || $index < 0 || $index > 7
        ) {
            throw new InvalidArgumentException('Expected a 1–12 lowercase alphanumeric run token and index 0–7.');
        }

        return [
            'increment_id' => 'LAS-' . $run . '-' . $index,
            'email' => 'loki-sales-' . $run . '@example.invalid',
        ];
    }

    public static function assertDatabaseIdentity(
        string $actualHostname,
        string $actualDatabase,
        string $expectedHostname,
        string $expectedDatabase
    ): void {
        if ($expectedHostname === '' || $expectedDatabase === ''
            || $actualHostname !== $expectedHostname || $actualDatabase !== $expectedDatabase
        ) {
            throw new InvalidArgumentException('Disposable database identity is missing or does not match.');
        }
    }
}
