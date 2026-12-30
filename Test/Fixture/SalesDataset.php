<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Fixture;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\CreditmemoFactory;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\Order\ShipmentFactory;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use Magento\Sales\Model\Service\CreditmemoService;
use Magento\Sales\Model\Service\InvoiceService;
use Magento\Store\Model\StoreManagerInterface;
use RuntimeException;

class SalesDataset
{
    private const STATES = ['pending', 'processing', 'complete', 'closed', 'canceled', 'holded', 'complete', 'closed'];

    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager,
        private readonly OrderRepositoryInterface $orders,
        private readonly Registry $registry,
        private readonly ProductRepositoryInterface $products
    ) {
    }

    public function seed(string $run, string $namespace = 'all'): array
    {
        $this->assertSafe($run);
        $indices = [
            'all' => range(0, 7),
            'sales_order_grid' => range(0, 7),
            'sales_order_invoice_grid' => [1, 2, 3, 6, 7],
            'sales_order_shipment_grid' => [2, 3, 6, 7],
            'sales_order_creditmemo_grid' => [3, 7],
        ];
        if (!isset($indices[$namespace])) {
            throw new \InvalidArgumentException('Unsupported sales grid namespace.');
        }
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            foreach (array_keys(self::STATES) as $index) {
                if ($this->findOrder($run, $index)->getId()) {
                    throw new RuntimeException('Run already exists; cleanup that exact run before reseeding.');
                }
            }
            $manifest = [
                'run' => $run,
                'namespace' => $namespace,
                'orders' => [],
                'invoices' => [],
                'shipments' => [],
                'creditmemos' => [],
            ];
            $productId = $this->createProduct($run);
            foreach (self::STATES as $index => $state) {
                if (!in_array($index, $indices[$namespace], true)) {
                    continue;
                }
                $order = $this->createOrder($run, $index, $productId);
                $this->createDocuments($order, $state, $manifest);
                $this->orders->save($order);
                $this->refreshGrid('order', (int)$order->getId());
                $manifest['orders'][] = $this->record($order);
            }
            $connection->commit();
            return $manifest;
        } catch (\Throwable $exception) {
            try {
                $connection->rollBack();
            } catch (\Throwable) {
                throw $exception;
            }
            throw $exception;
        }
    }

    public function cleanup(string $run, ?array $ownedIds = null): array
    {
        $this->assertSafe($run);
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            $orders = [];
            foreach (array_keys(self::STATES) as $index) {
                $order = $this->findOrder($run, $index);
                if (!$order->getId()) {
                    continue;
                }
                if ($ownedIds !== null && !in_array((int)$order->getId(), $ownedIds, true)) {
                    throw new RuntimeException('Order ID is not in the fixture ownership manifest.');
                }
                $identity = FixtureSafety::identity($run, $index);
                if ($order->getCustomerEmail() !== $identity['email']) {
                    throw new RuntimeException('Refusing to delete an order whose ownership marker does not match.');
                }
                $orders[] = $order;
            }
            $ids = [];
            foreach ($orders as $order) {
                $id = (int)$order->getId();
                foreach (['invoice', 'shipment', 'creditmemo'] as $type) {
                    $connection->delete(
                        $this->resource->getTableName('sales_' . $type . '_grid'),
                        ['order_id = ?' => $id]
                    );
                }
                $connection->delete($this->resource->getTableName('sales_order_grid'), ['entity_id = ?' => $id]);
                $this->inSecureArea(fn () => $this->objectManager->get(OrderResource::class)->delete($order));
                $ids[] = $id;
            }
            $this->deleteProduct($run);
            $connection->commit();
            return ['run' => $run, 'deleted_order_ids' => $ids];
        } catch (\Throwable $exception) {
            try {
                $connection->rollBack();
            } catch (\Throwable) {
                throw $exception;
            }
            throw $exception;
        }
    }

    private function productSku(string $run): string
    {
        return 'loki-preview-' . $run;
    }

    private function createProduct(string $run): int
    {
        $product = $this->objectManager->create(Product::class);
        $product->addData([
            'sku' => $this->productSku($run),
            'name' => 'Sales preview fixture ' . $run,
            'url_key' => $this->productSku($run),
            'type_id' => 'simple',
            'attribute_set_id' => $product->getDefaultAttributeSetId(),
            'website_ids' => array_keys($this->storeManager->getWebsites()),
            'visibility' => Visibility::VISIBILITY_NOT_VISIBLE,
            'status' => 1,
            'price' => 15,
            'weight' => 1,
            'stock_data' => ['qty' => 100, 'is_in_stock' => 1],
        ]);
        return (int)$this->products->save($product)->getId();
    }

    private function deleteProduct(string $run): void
    {
        try {
            $product = $this->products->get($this->productSku($run), false, null, true);
        } catch (NoSuchEntityException) {
            return;
        }
        $this->inSecureArea(fn () => $this->products->delete($product));
        $connection = $this->resource->getConnection();
        $reservations = $this->resource->getTableName('inventory_reservation');
        if ($connection->isTableExists($reservations)) {
            $connection->delete($reservations, ['sku = ?' => $this->productSku($run)]);
        }
    }

    public function inSecureArea(callable $callback): void
    {
        $previous = $this->registry->registry('isSecureArea');
        $this->registry->unregister('isSecureArea');
        $this->registry->register('isSecureArea', true);
        try {
            $callback();
        } finally {
            $this->registry->unregister('isSecureArea');
            if ($previous !== null) {
                $this->registry->register('isSecureArea', $previous);
            }
        }
    }

    private function assertSafe(string $run): void
    {
        $this->objectManager->get(DatabaseGuard::class)->assertSafe();
        FixtureSafety::identity($run, 0);
    }

    private function findOrder(string $run, int $index): Order
    {
        return $this->objectManager->create(Order::class)
            ->loadByIncrementId(FixtureSafety::identity($run, $index)['increment_id']);
    }

    private function createOrder(string $run, int $index, int $productId): Order
    {
        $identity = FixtureSafety::identity($run, $index);
        $stores = array_values($this->storeManager->getStores());
        if ($stores === []) {
            throw new RuntimeException('A frontend store is required.');
        }
        $store = $stores[$index % count($stores)];
        $price = 15.0 + $index * 11.25;
        $subtotal = 2 * $price;
        $date = sprintf('2026-01-%02d 12:00:00', $index + 2);
        $order = $this->objectManager->create(Order::class);
        $order->addData([
            'increment_id' => $identity['increment_id'],
            'store_id' => $store->getId(),
            'store_name' => $store->getName(),
            'customer_email' => $identity['email'],
            'customer_firstname' => 'Preview',
            'customer_lastname' => 'Fixture ' . $index,
            'customer_is_guest' => 1,
            'customer_group_id' => 0,
            'state' => Order::STATE_NEW,
            'status' => 'pending',
            'created_at' => $date,
            'updated_at' => $date,
            'base_currency_code' => 'EUR',
            'global_currency_code' => 'EUR',
            'store_currency_code' => 'EUR',
            'order_currency_code' => 'EUR',
            'base_to_global_rate' => 1,
            'base_to_order_rate' => 1,
            'store_to_base_rate' => 1,
            'store_to_order_rate' => 1,
            'subtotal' => $subtotal,
            'base_subtotal' => $subtotal,
            'subtotal_incl_tax' => $subtotal,
            'base_subtotal_incl_tax' => $subtotal,
            'grand_total' => $subtotal + 5,
            'base_grand_total' => $subtotal + 5,
            'shipping_amount' => 5,
            'base_shipping_amount' => 5,
            'shipping_incl_tax' => 5,
            'base_shipping_incl_tax' => 5,
            'shipping_method' => 'flatrate_flatrate',
            'shipping_description' => 'Fixture shipping',
            'total_qty_ordered' => 2,
            'total_item_count' => 1,
            'is_virtual' => 0,
        ]);
        foreach (['billing', 'shipping'] as $type) {
            $address = $this->objectManager->create(Address::class);
            $address->addData([
                'address_type' => $type,
                'firstname' => 'Preview',
                'lastname' => 'Fixture ' . $index,
                'email' => $identity['email'],
                'street' => 'Fixturestraat 10',
                'city' => 'Utrecht',
                'postcode' => '3511AA',
                'country_id' => 'NL',
                'telephone' => '0301234567',
            ]);
            $order->addAddress($address);
        }
        $item = $this->objectManager->create(Item::class);
        $item->addData([
            'product_id' => $productId,
            'sku' => $this->productSku($run),
            'name' => 'Sales preview fixture ' . $index,
            'product_type' => 'simple',
            'is_virtual' => 0,
            'qty_ordered' => 2,
            'price' => $price,
            'base_price' => $price,
            'original_price' => $price,
            'base_original_price' => $price,
            'price_incl_tax' => $price,
            'base_price_incl_tax' => $price,
            'row_total' => $subtotal,
            'base_row_total' => $subtotal,
            'row_total_incl_tax' => $subtotal,
            'base_row_total_incl_tax' => $subtotal,
            'weight' => 1,
        ]);
        $order->addItem($item);
        $payment = $this->objectManager->create(Payment::class);
        $payment->setMethod('checkmo');
        $order->setPayment($payment);
        $this->orders->save($order);
        return $order;
    }

    private function createDocuments(Order $order, string $state, array &$manifest): void
    {
        if ($state === 'holded') {
            $order->hold();
            return;
        }
        if ($state === 'canceled') {
            $order->cancel();
            return;
        }
        if ($state === 'pending') {
            return;
        }
        $invoice = $this->objectManager->get(InvoiceService::class)->prepareInvoice($order);
        $invoice->setRequestedCaptureCase(Invoice::CAPTURE_OFFLINE);
        $invoice->setIncrementId('I' . $order->getIncrementId());
        $invoice->setCreatedAt($order->getCreatedAt());
        $invoice->register();
        $invoice->save();
        $order->setState(Order::STATE_PROCESSING)->setStatus(Order::STATE_PROCESSING);
        $this->orders->save($order);
        $this->refreshGrid('invoice', (int)$invoice->getId());
        $manifest['invoices'][] = $this->record($invoice);
        if ($state === 'processing') {
            return;
        }
        $quantities = [];
        foreach ($order->getAllItems() as $item) {
            if (!$item->getIsVirtual() && (float)$item->getQtyToShip() > 0) {
                $quantities[(int)$item->getId()] = (float)$item->getQtyToShip();
            }
        }
        $shipment = $this->objectManager->get(ShipmentFactory::class)->create($order, $quantities);
        $shipment->setIncrementId('S' . $order->getIncrementId());
        $shipment->setCreatedAt($order->getCreatedAt());
        $shipment->register();
        $shipment->save();
        $this->orders->save($order);
        $this->refreshGrid('shipment', (int)$shipment->getId());
        $manifest['shipments'][] = $this->record($shipment);
        if ($state !== 'closed') {
            return;
        }
        $creditmemo = $this->objectManager->get(CreditmemoFactory::class)->createByInvoice($invoice);
        $creditmemo->setIncrementId('C' . $order->getIncrementId());
        $creditmemo->setCreatedAt($order->getCreatedAt());
        $this->objectManager->get(CreditmemoService::class)->refund($creditmemo, true);
        $this->refreshGrid('creditmemo', (int)$creditmemo->getId());
        $manifest['creditmemos'][] = $this->record($creditmemo);
    }

    private function refreshGrid(string $type, int $id): void
    {
        $grids = [
            'order' => 'Magento\\Sales\\Model\\ResourceModel\\Order\\Grid',
            'invoice' => 'Magento\\Sales\\Model\\ResourceModel\\Order\\Invoice\\Grid',
            'shipment' => 'ShipmentGridAggregator',
            'creditmemo' => 'CreditmemoGridAggregator',
        ];
        $this->objectManager->get($grids[$type])->refresh($id);
    }

    private function record(DataObject $entity): array
    {
        $order = $entity instanceof Order ? $entity : $entity->getOrder();
        $incrementId = (string)$order->getIncrementId();
        return [
            'id' => (int)$entity->getId(),
            'increment_id' => (string)$entity->getIncrementId(),
            'order_id' => (int)($entity->getOrderId() ?: $entity->getId()),
            'status' => (string)($entity->getStatus() ?: $entity->getState()),
            'created_at' => (string)$entity->getCreatedAt(),
            'grand_total' => (float)$entity->getGrandTotal(),
            'order_increment_id' => $incrementId,
            'store_id' => (int)$order->getStoreId(),
            'currency' => (string)$order->getOrderCurrencyCode(),
            'fixture_index' => (int)substr($incrementId, -1),
        ];
    }
}
