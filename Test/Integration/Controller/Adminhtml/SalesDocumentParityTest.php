<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Integration\Controller\Adminhtml;

use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\ProviderHandler\UiComponentHandler;
use Loki\AdminComponents\UiComponent\UiComponentProvider;
use Loki\AdminSales\Test\Fixture\SalesDataset;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class SalesDocumentParityTest extends AbstractBackendController
{
    #[DbIsolation(true)]
    public function testOrdersHaveMatchingFilteredSortedSecondPage(): void
    {
        $this->assertDocumentParity('sales_order_grid', 'sales/order', 'orders');
    }

    #[DbIsolation(true)]
    public function testInvoicesHaveMatchingFilteredSortedSecondPage(): void
    {
        $this->assertDocumentParity('sales_order_invoice_grid', 'sales/invoice', 'invoices');
    }

    #[DbIsolation(true)]
    public function testShipmentsHaveMatchingFilteredSortedSecondPage(): void
    {
        $this->assertDocumentParity('sales_order_shipment_grid', 'sales/shipment', 'shipments');
    }

    #[DbIsolation(true)]
    public function testCreditmemosHaveMatchingFilteredSortedSecondPage(): void
    {
        $this->assertDocumentParity('sales_order_creditmemo_grid', 'sales/creditmemo', 'creditmemos');
    }

    private function assertDocumentParity(string $namespace, string $route, string $key): void
    {
        $om = Bootstrap::getObjectManager();
        $manifest = $om->create(SalesDataset::class)->seed('docparity');
        $records = array_reverse($manifest[$key]);
        $this->getRequest()->setParams([
            'namespace' => $namespace,
            'filters' => ['placeholder' => 'true', 'increment_id' => 'LAS-docparity-'],
            'sorting' => ['field' => 'created_at', 'direction' => 'desc'],
            'paging' => ['pageSize' => 1, 'current' => 2],
            'isAjax' => 'true',
        ]);
        $this->getRequest()->getHeaders()->addHeaderLine('Accept', 'application/json');
        $this->dispatch('backend/mui/index/render');
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $mui = $om->get(Json::class)->unserialize((string)$this->getResponse()->getBody());
        $this->assertArrayHasKey('items', $mui);
        $this->assertCount(1, $mui['items']);
        $this->assertSame(count($records), (int)$mui['totalRecords']);
        $this->assertSame($records[1]['increment_id'], $mui['items'][0]['increment_id']);

        $state = $om->create(State::class, ['namespace' => 'fixture_' . $namespace]);
        $state->setSearch('');
        $state->setFilter('increment_id', 'LAS-docparity-');
        $state->setSortBy('created_at');
        $state->setSortDirection('DESC');
        $state->setLimit(1);
        $state->setTotalItems(count($records));
        $state->setPage(2);
        $items = $om->create(UiComponentHandler::class)->getItems(
            new UiComponentProvider($namespace, $route),
            $state
        );
        $this->assertSame(
            array_map('intval', array_column($mui['items'], 'entity_id')),
            array_map(static fn ($item): int => (int)$item->getId(), $items)
        );
        $this->assertSame((int)$mui['totalRecords'], $state->getTotalItems());
    }
}
