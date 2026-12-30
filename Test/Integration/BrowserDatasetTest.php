<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Integration;

use Loki\AdminSales\Test\Fixture\BrowserDataset;
use Loki\AdminSales\Test\Fixture\SalesDataset;
use Magento\Catalog\Model\ProductRepository;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Validator\Exception as ValidatorException;
use Magento\Framework\FlagManager;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Ui\Model\Bookmark;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;

class BrowserDatasetTest extends TestCase
{
    #[DbIsolation(true)]
    public function testInspectionReadsCurrentStatesWithoutChangingOwnershipManifest(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixture = $om->create(BrowserDataset::class);
        $manifest = $fixture->seed('inspection', 'Fixture-Only-492!');
        $repository = $om->get(OrderRepositoryInterface::class);
        $order = $repository->get($manifest['orders'][0]['id']);
        $order->hold();
        $repository->save($order);
        $bookmark = $om->create(Bookmark::class);
        $bookmark->setUserId($manifest['admin']['id']);
        $bookmark->setNamespace('sales_order_grid');
        $bookmark->setIdentifier('current');
        $bookmark->setCurrent(true);
        $bookmark->setConfig('{}');
        $bookmark->save();

        $snapshot = $fixture->inspect('inspection');
        $this->assertSame('holded', $snapshot['orders'][0]['status']);
        $this->assertSame('processing', $snapshot['orders'][1]['status']);
        $this->assertSame($manifest['admin']['id'], $snapshot['admin']['id']);
        $this->assertSame([$manifest['admin']['role_id']], $snapshot['admin']['role_ids']);
        $this->assertSame([(int)$bookmark->getId()], array_column($snapshot['bookmarks'], 'id'));
        $this->assertSame(
            [$manifest['admin']['id']],
            array_column($snapshot['bookmarks'], 'user_id')
        );
        $this->assertEquals(
            $manifest,
            $om->get(FlagManager::class)->getFlagData('loki_admin_sales_fixture_inspection')
        );
        foreach (['invoices', 'shipments', 'creditmemos'] as $key) {
            $this->assertSame(array_column($manifest[$key], 'id'), array_column($snapshot[$key], 'id'));
        }
    }

    #[DbIsolation(true)]
    public function testCleanupPreservesOtherAdministratorBookmarksAndOrders(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixture = $om->create(BrowserDataset::class);
        $first = $fixture->seed('browserone', 'Fixture-Only-492!');
        $second = $fixture->seed('browsertwo', 'Fixture-Only-492!');
        $bookmarkIds = [];
        foreach ([$first, $second] as $manifest) {
            $bookmark = $om->create(Bookmark::class);
            $bookmark->setUserId($manifest['admin']['id']);
            $bookmark->setNamespace('sales_order_grid');
            $bookmark->setIdentifier('fixture-view');
            $bookmark->setCurrent(false);
            $bookmark->setTitle('Owned fixture bookmark');
            $bookmark->setConfig('{"current":{"filters":{"status":"pending"}}}');
            $bookmark->save();
            $bookmarkIds[] = (int)$bookmark->getId();
        }
        $fixture->cleanup('browserone');
        $fixture->cleanup('browserone');
        $this->assertFalse((bool)$om->create(User::class)->load($first['admin']['id'])->getId());
        $this->assertSame(
            $second['admin']['username'],
            $om->create(User::class)->load($second['admin']['id'])->getUsername()
        );
        $this->assertFalse((bool)$om->create(Bookmark::class)->load($bookmarkIds[0])->getId());
        $this->assertSame(
            $second['admin']['id'],
            (int)$om->create(Bookmark::class)->load($bookmarkIds[1])->getUserId()
        );
        $resource = $om->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $this->assertSame(8, (int)$connection->fetchOne(
            $connection->select()->from($resource->getTableName('sales_order'), ['COUNT(*)'])
                ->where('entity_id IN (?)', array_column($second['orders'], 'id'))
        ));
        $this->assertNull($om->get(FlagManager::class)->getFlagData('loki_admin_sales_fixture_browserone'));
    }

    #[DbIsolation(false)]
    public function testFailedAdministratorSetupRollsBackSalesAndCanBeRetried(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixture = $om->create(BrowserDataset::class);
        try {
            $fixture->seed('partial', 'aaaaaaaaaaaa');
            $this->fail('Invalid administrator password should abort setup.');
        } catch (ValidatorException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
        $om->get(ProductRepository::class)->cleanCache();
        $this->assertSame([], $fixture->cleanup('partial')['deleted_order_ids']);
        $manifest = $fixture->seed('partial', 'Fixture-Only-492!');
        $this->assertCount(8, $manifest['orders']);
        $this->assertGreaterThan(0, $manifest['admin']['id']);
        $fixture->cleanup('partial');
    }

    #[DbIsolation(true)]
    public function testCleanupWithoutOwnershipManifestDoesNotDeleteMatchingSales(): void
    {
        $om = Bootstrap::getObjectManager();
        $sales = $om->create(SalesDataset::class);
        $manifest = $sales->seed('unowned');
        $fixture = $om->create(BrowserDataset::class);
        $this->assertSame([], $fixture->cleanup('unowned')['deleted_order_ids']);
        $resource = $om->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $this->assertSame(8, (int)$connection->fetchOne(
            $connection->select()->from($resource->getTableName('sales_order'), ['COUNT(*)'])
                ->where('entity_id IN (?)', array_column($manifest['orders'], 'id'))
        ));
    }
}
