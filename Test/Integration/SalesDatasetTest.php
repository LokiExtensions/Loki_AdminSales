<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Integration;

use Loki\AdminSales\Test\Fixture\SalesDataset;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SalesDatasetTest extends TestCase
{
    #[DbIsolation(true)]
    public function testDatasetContainsRealRelatedDocumentsAndOfflinePayments(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixture = $om->create(SalesDataset::class);
        $manifest = $fixture->seed('relations');
        $this->assertCount(8, $manifest['orders']);
        $this->assertCount(5, $manifest['invoices']);
        $this->assertCount(4, $manifest['shipments']);
        $this->assertCount(2, $manifest['creditmemos']);
        $expected = ['pending', 'processing', 'complete', 'closed', 'canceled', 'holded', 'complete', 'closed'];
        $this->assertSame($expected, array_column($manifest['orders'], 'status'));
        foreach ($manifest['orders'] as $index => $record) {
            $state = $om->get(OrderRepositoryInterface::class)->get($record['id'])->getState();
            $this->assertSame($expected[$index] === 'pending' ? 'new' : $expected[$index], $state);
        }

        foreach ($manifest['orders'] as $record) {
            $order = $om->get(OrderRepositoryInterface::class)->get($record['id']);
            $this->assertCount(1, $order->getAllItems());
            $this->assertGreaterThan(0, (int)$order->getAllItems()[0]->getProductId());
            $this->assertSame('checkmo', $order->getPayment()->getMethod());
            $this->assertSame('NL', $order->getBillingAddress()->getCountryId());
            $this->assertNotEmpty($order->getShippingAddress()->getStreet());
            $this->assertSame($record['created_at'], $order->getCreatedAt());
            $this->assertEquals($record['grand_total'], $order->getGrandTotal());
        }

        foreach ($manifest['shipments'] as $record) {
            $shipment = $om->get(ShipmentRepositoryInterface::class)->get($record['id']);
            $order = $om->get(OrderRepositoryInterface::class)->get($record['order_id']);
            $orderItems = $order->getAllItems();
            $shipmentItems = array_values($shipment->getItems());
            $this->assertCount(1, $shipmentItems);
            $this->assertSame((int)$orderItems[0]->getId(), (int)$shipmentItems[0]->getOrderItemId());
            $this->assertSame(2.0, (float)$shipmentItems[0]->getQty());
            $this->assertSame(2.0, (float)$orderItems[0]->getQtyShipped());
            $this->assertSame(0.0, (float)$orderItems[0]->getQtyToShip());
        }

        $resource = $om->get(ResourceConnection::class);
        foreach (['invoices' => 'invoice', 'shipments' => 'shipment', 'creditmemos' => 'creditmemo'] as $key => $type) {
            foreach ($manifest[$key] as $document) {
                $connection = $resource->getConnection();
                $row = $connection->fetchRow(
                    $connection->select()->from($resource->getTableName('sales_' . $type))
                        ->where('entity_id = ?', $document['id'])
                );
                $this->assertSame($document['order_id'], (int)$row['order_id']);
                $this->assertGreaterThan(0, (int)$connection->fetchOne(
                    $connection->select()->from($resource->getTableName('sales_' . $type . '_item'), ['COUNT(*)'])
                        ->where('parent_id = ?', $document['id'])
                ));
            }
        }
    }

    #[DbIsolation(true)]
    public function testCleanupIsRunScopedAndIdempotent(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixture = $om->create(SalesDataset::class);
        $first = $fixture->seed('cleanupone');
        $second = $fixture->seed('cleanuptwo');
        $fixture->cleanup('cleanupone');
        $fixture->cleanup('cleanupone');
        $resource = $om->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        foreach (['orders' => 'order', 'invoices' => 'invoice', 'shipments' => 'shipment',
            'creditmemos' => 'creditmemo'] as $key => $type) {
            foreach (['', '_grid'] as $suffix) {
                $this->assertSame(0, (int)$connection->fetchOne(
                    $connection->select()->from($resource->getTableName('sales_' . $type . $suffix), ['COUNT(*)'])
                        ->where('entity_id IN (?)', array_column($first[$key], 'id'))
                ));
                $this->assertSame(count($second[$key]), (int)$connection->fetchOne(
                    $connection->select()->from($resource->getTableName('sales_' . $type . $suffix), ['COUNT(*)'])
                        ->where('entity_id IN (?)', array_column($second[$key], 'id'))
                ));
            }
        }
    }

    #[DbIsolation(true)]
    public function testOwnershipCollisionAbortsCleanupWithoutDeletingEarlierOrders(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixture = $om->create(SalesDataset::class);
        $manifest = $fixture->seed('collision');
        $repository = $om->get(OrderRepositoryInterface::class);
        $order = $repository->get($manifest['orders'][7]['id']);
        $order->setCustomerEmail('not-owned@example.invalid');
        $repository->save($order);
        try {
            $fixture->cleanup('collision');
            $this->fail('Cleanup must reject ownership collisions.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ownership marker', $exception->getMessage());
        }
        $resource = $om->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $this->assertSame(8, (int)$connection->fetchOne(
            $connection->select()->from($resource->getTableName('sales_order'), ['COUNT(*)'])
                ->where('entity_id IN (?)', array_column($manifest['orders'], 'id'))
        ));
    }

    #[DbIsolation(true)]
    public function testDuplicateSeedIsRejectedWithoutReplacingRecords(): void
    {
        $fixture = Bootstrap::getObjectManager()->create(SalesDataset::class);
        $manifest = $fixture->seed('duplicate');
        try {
            $fixture->seed('duplicate');
            $this->fail('A duplicate run must not replace existing orders.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Run already exists', $exception->getMessage());
        }
        $result = $fixture->cleanup('duplicate');
        $this->assertSame(array_column($manifest['orders'], 'id'), $result['deleted_order_ids']);
    }
}
