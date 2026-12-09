<?php declare(strict_types=1);

namespace Loki\AdminSales\Test\Integration\Controller\Adminhtml;

use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\ProviderHandler\UiComponentHandler;
use Loki\AdminComponents\UiComponent\ListingDefinitionProvider;
use Loki\AdminComponents\UiComponent\MuiParamsBuilder;
use Loki\AdminComponents\UiComponent\UiComponentProvider;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class OrderGridParityTest extends AbstractBackendController
{
    #[DbIsolation(true)]
    #[DataFixture('Magento/Sales/_files/order.php')]
    public function testLokiItemsMatchMuiIndexRender(): void
    {
        $this->getRequest()->setParams([
            'namespace' => 'sales_order_grid',
            'search' => '100000001',
            'filters' => ['placeholder' => 'true'],
            'paging' => ['pageSize' => 20, 'current' => 1],
            'isAjax' => 'true',
        ]);
        $this->getRequest()->getHeaders()->addHeaderLine('Accept', 'application/json');
        $this->dispatch('backend/mui/index/render');
        $muiData = Bootstrap::getObjectManager()->get(Json::class)->unserialize((string)$this->getResponse()->getBody());

        $state = Bootstrap::getObjectManager()->create(State::class, ['namespace' => 'loki_sales_parity']);
        $state->setSearch('100000001');
        $items = Bootstrap::getObjectManager()->create(UiComponentHandler::class)->getItems(
            new UiComponentProvider('sales_order_grid', 'sales/order'),
            $state
        );

        $this->assertNotEmpty($muiData['items']);
        $this->assertSame(
            array_column($muiData['items'], 'increment_id'),
            array_map(fn ($item) => $item->getData('increment_id'), $items)
        );
        $this->assertSame(
            array_column($muiData['items'], 'entity_id'),
            array_map(fn ($item) => $item->getId(), $items)
        );
        $this->assertSame((int)$muiData['totalRecords'], $state->getTotalItems());
    }

    #[DbIsolation(true)]
    #[DataFixture('Magento/Sales/_files/order.php')]
    public function testMassHoldAcceptsTheLokiPayloadAndReturnsToTheLokiGrid(): void
    {
        $om = Bootstrap::getObjectManager();
        $order = $om->get(OrderFactory::class)->create()->loadByIncrementId('100000001');

        $state = $om->create(State::class, ['namespace' => 'loki_sales_hold']);
        $definition = $om->create(ListingDefinitionProvider::class)->get('sales_order_grid', 'sales/order');
        $params = $om->create(MuiParamsBuilder::class)->buildSelectionParams($state, $definition);
        $params += [
            'namespace' => 'sales_order_grid',
            'selected' => [(string)$order->getId()],
            'loki_ui' => '1',
        ];

        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue($params);
        $this->dispatch('backend/sales/order/massHold');

        $this->assertRedirect($this->stringContains('/loki_sales/order/index/'));
        $reloadedOrder = $om->get(OrderFactory::class)->create()->load($order->getId());
        $this->assertSame(Order::STATE_HOLDED, $reloadedOrder->getState());
    }
}
