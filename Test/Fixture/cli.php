<?php
declare(strict_types=1);

use Loki\AdminSales\Test\Fixture\FixtureSafety;
use Loki\AdminSales\Test\Fixture\BrowserDataset;
use Loki\AdminSales\Test\Fixture\DatabaseGuard;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;

require_once __DIR__ . '/FixtureSafety.php';

try {
    $root = (string)getenv('MAGENTO_ROOT');
    FixtureSafety::assertDisposable($root, (string)getenv('LOKI_ADMIN_SALES_DISPOSABLE'));
    FixtureSafety::assertDisposable((string)realpath($root), (string)getenv('LOKI_ADMIN_SALES_DISPOSABLE'));
    if (PHP_SAPI !== 'cli' || !in_array(count($argv), [3, 4], true)
        || !in_array($argv[1], ['seed', 'cleanup', 'inspect', 'restrict'], true)
        || (in_array($argv[1], ['cleanup', 'inspect'], true) && count($argv) !== 3)
        || ($argv[1] === 'restrict' && count($argv) !== 4)
    ) {
        throw new InvalidArgumentException('Usage: cli.php seed <run> [namespace] | restrict <run> <acl,acl> | cleanup <run> | inspect <run>');
    }
    FixtureSafety::identity($argv[2], 0);
    require $root . '/app/bootstrap.php';
    $bootstrap = Bootstrap::create(BP, $_SERVER);
    $objectManager = $bootstrap->getObjectManager();
    $objectManager->get(DatabaseGuard::class)->assertSafe();
    $objectManager->get(State::class)->setAreaCode('adminhtml');
    $fixture = $objectManager->create(BrowserDataset::class);
    $manifest = match ($argv[1]) {
        'seed' => $fixture->seed($argv[2], (string)getenv('LOKI_ADMIN_SALES_ADMIN_PASSWORD'), $argv[3] ?? 'all'),
        'cleanup' => $fixture->cleanup($argv[2]),
        'inspect' => $fixture->inspect($argv[2]),
        'restrict' => $fixture->restrict($argv[2], $argv[3]),
    };
    echo json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
