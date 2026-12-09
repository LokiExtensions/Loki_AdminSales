<?php declare(strict_types=1);

namespace Loki\AdminSales\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::sales_order';

    public function execute(): Page
    {
        /** @var Page $resultPage */
        $resultPage = $this->resultFactory->create('page');
        $resultPage->setActiveMenu('Loki_AdminSales::orders');
        $resultPage->getConfig()->getTitle()->prepend((string)__('Orders'));

        return $resultPage;
    }
}
