<?php declare(strict_types=1);

namespace Loki\AdminSales\Test\Integration\Controller\Adminhtml;

use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class CreditmemoGridTest extends AbstractBackendController
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Magento_Sales::sales_creditmemo';
        $this->uri = 'backend/loki_sales/creditmemo/index';
    }

    public function testGridRendersTheCoreListing(): void
    {
        $this->dispatch($this->uri);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('name="namespace" value="sales_order_creditmemo_grid"', $body);
        $this->assertStringContainsString('id="grid-search"', $body);
        $this->assertStringContainsString('sales/creditmemo/pdfcreditmemos', $body);
    }
}
