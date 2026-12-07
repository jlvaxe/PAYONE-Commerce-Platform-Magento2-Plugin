<?php
/**
 * PAYONE Commerce Platform Magento 2 Connector
 *
 * Copyright (c) 2026 PAYONE GmbH
 *
 * This source file is subject to the MIT License that is bundled
 * with this package in the file LICENSE.
 *
 * PHP version 8
 *
 * @category  Payone
 * @package   Payone_CommercePlatform_Magento2_Plugin
 * @author    FATCHIP GmbH <support@fatchip.de>
 * @copyright 2026 PAYONE GmbH
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://www.payone.de
 */

declare(strict_types=1);
namespace Payone\CommercePlatform\Controller\Express;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Payone\CommercePlatform\Model\Express\Checkout;

/**
 * Review page of PayPal Express (payone_cp/express/review, layout payone_cp_express_review.xml)
 */
class Review implements HttpGetActionInterface
{
    /**
     * @param Session $checkoutSession
     * @param Checkout $checkout
     * @param PageFactory $resultPageFactory
     * @param RedirectFactory $resultRedirectFactory
     * @param ManagerInterface $messageManager
     */
    public function __construct(
        private readonly Session $checkoutSession,
        private readonly Checkout $checkout,
        private readonly PageFactory $resultPageFactory,
        private readonly RedirectFactory $resultRedirectFactory,
        private readonly ManagerInterface $messageManager,
    ) {
    }

    /**
     * Shows the review page, redirects to the cart without approved PayPal Express payment
     *
     * @return Page|Redirect
     */
    public function execute(): Page|Redirect
    {
        $quote = $this->checkoutSession->getQuote();
        if (!$quote->hasItems() || !$this->checkout->isApproved($quote)) {
            $this->messageManager->addNoticeMessage(
                __('Your PayPal Express session has expired. Please start PayPal Express again.')
            );
            return $this->resultRedirectFactory->create()->setPath('checkout/cart');
        }

        $page = $this->resultPageFactory->create();
        $page->getConfig()->getTitle()->set(__('Review Order'));
        return $page;
    }
}
