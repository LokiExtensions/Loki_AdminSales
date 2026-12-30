<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Fixture;

use Magento\Framework\App\ResourceConnection;

class DatabaseGuard
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function assertSafe(): void
    {
        FixtureSafety::assertDisposable((string)realpath(BP), (string)getenv('LOKI_ADMIN_SALES_DISPOSABLE'));
        $identity = $this->resource->getConnection()->fetchRow(
            'SELECT @@hostname AS fixture_hostname, DATABASE() AS fixture_database'
        );
        FixtureSafety::assertDatabaseIdentity(
            (string)($identity['fixture_hostname'] ?? ''),
            (string)($identity['fixture_database'] ?? ''),
            (string)getenv('LOKI_ADMIN_SALES_DB_HOSTNAME'),
            (string)getenv('LOKI_ADMIN_SALES_DB_NAME')
        );
    }
}
