<?php declare(strict_types=1);

namespace Loki\AdminSales\Test\Integration\Controller\Adminhtml;

use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class OrderGridTest extends AbstractBackendController
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Magento_Sales::sales_order';
        $this->uri = 'backend/loki_sales/order/index';
    }

    public function testGridRendersTheCoreListing(): void
    {
        $this->dispatch($this->uri);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('name="namespace" value="sales_order_grid"', $body);
        $this->assertStringContainsString('id="grid-search"', $body);
        $this->assertStringContainsString('sales/order/massCancel', $body);
        $this->assertStringContainsString('sales/order/massHold', $body);
        $this->assertStringContainsString('sales/order/massUnhold', $body);
        $this->assertStringContainsString('sales/order/pdfinvoices', $body);
        $this->assertStringContainsString('mui/export/gridToCsv', $body);
        $this->assertStringContainsString('Create New Order', $body);
    }
}
