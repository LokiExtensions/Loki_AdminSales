<?php declare(strict_types=1);

namespace Loki\AdminSales\Controller\Adminhtml\Invoice;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::sales_invoice';

    public function execute(): Page
    {
        /** @var Page $resultPage */
        $resultPage = $this->resultFactory->create('page');
        $resultPage->setActiveMenu('Loki_AdminSales::invoices');
        $resultPage->getConfig()->getTitle()->prepend((string)__('Invoices'));

        return $resultPage;
    }
}
