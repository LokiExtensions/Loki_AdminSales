<?php declare(strict_types=1);

namespace Loki\AdminSales\Controller\Adminhtml\Creditmemo;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::sales_creditmemo';

    public function execute(): Page
    {
        /** @var Page $resultPage */
        $resultPage = $this->resultFactory->create('page');
        $resultPage->setActiveMenu('Loki_AdminSales::creditmemos');
        $resultPage->getConfig()->getTitle()->prepend((string)__('Credit Memos'));

        return $resultPage;
    }
}
