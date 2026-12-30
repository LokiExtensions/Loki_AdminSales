<?php
declare(strict_types=1);

use Loki\AdminSales\Test\Fixture\FixtureSafety;
use Loki\AdminSales\Test\Fixture\BrowserDataset;
use Loki\AdminSales\Test\Fixture\DatabaseGuard;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;

require_once __DIR__ . '/FixtureSafety.php';

try {
    $arguments = $_SERVER['argv'] ?? [];
    $root = (string)getenv('MAGENTO_ROOT');
    FixtureSafety::assertDisposable($root, (string)getenv('LOKI_ADMIN_SALES_DISPOSABLE'));
    FixtureSafety::assertDisposable((string)realpath($root), (string)getenv('LOKI_ADMIN_SALES_DISPOSABLE'));
    if (PHP_SAPI !== 'cli' || !in_array(count($arguments), [3, 4], true)
        || !in_array($arguments[1], ['seed', 'cleanup', 'inspect', 'restrict'], true)
        || (in_array($arguments[1], ['cleanup', 'inspect'], true) && count($arguments) !== 3)
        || ($arguments[1] === 'restrict' && count($arguments) !== 4)
    ) {
        throw new InvalidArgumentException('Usage: cli.php seed <run> [namespace] | restrict <run> <acl,acl> | cleanup <run> | inspect <run>');
    }
    FixtureSafety::identity($arguments[2], 0);
    require $root . '/app/bootstrap.php';
    $bootstrap = Bootstrap::create($root, $_SERVER);
    $objectManager = $bootstrap->getObjectManager();
    $objectManager->get(State::class)->setAreaCode('adminhtml');
    $objectManager->configure($objectManager->get(ConfigLoaderInterface::class)->load('adminhtml'));
    $objectManager->get(DatabaseGuard::class)->assertSafe();
    $fixture = $objectManager->create(BrowserDataset::class);
    $manifest = match ($arguments[1]) {
        'seed' => $fixture->seed($arguments[2], (string)getenv('LOKI_ADMIN_SALES_ADMIN_PASSWORD'), $arguments[3] ?? 'all'),
        'cleanup' => $fixture->cleanup($arguments[2]),
        'inspect' => $fixture->inspect($arguments[2]),
        'restrict' => $fixture->restrict($arguments[2], $arguments[3]),
    };
    echo json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
