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

use Magento\Checkout\Api\AgreementsValidatorInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Payone\CommercePlatform\Model\Express\Checkout;
use Psr\Log\LoggerInterface;

/**
 * Places the PayPal Express order (payone_cp/express/placeOrder, form key checked by Magento)
 *
 * Afterwards like the other redirect methods: to a redirect URL of PAYONE if there is one, otherwise to the return
 * controller that checks the payment status (payone_cp/onepage/returned).
 */
class PlaceOrder implements HttpPostActionInterface
{
    /**
     * @param RequestInterface $request
     * @param Session $checkoutSession
     * @param Checkout $checkout
     * @param AgreementsValidatorInterface $agreementsValidator
     * @param RedirectFactory $resultRedirectFactory
     * @param ManagerInterface $messageManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Session $checkoutSession,
        private readonly Checkout $checkout,
        private readonly AgreementsValidatorInterface $agreementsValidator,
        private readonly RedirectFactory $resultRedirectFactory,
        private readonly ManagerInterface $messageManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Places the order, back to the review page on errors
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $agreements = $this->request->getParam('agreement', []);
        if (!$this->agreementsValidator->isValid(array_keys(is_array($agreements) ? $agreements : []))) {
            $this->messageManager->addErrorMessage(
                __('The order wasn\'t placed. First, agree to the terms and conditions, then try placing your order again.')
            );
            return $this->resultRedirectFactory->create()->setPath('payone_cp/express/review');
        }

        try {
            $this->checkout->place($this->checkoutSession->getQuote());
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $this->resultRedirectFactory->create()->setPath('payone_cp/express/review');
        } catch (\Exception $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(
                __('A server error stopped your order from being placed. Please try to place your order again.')
            );
            return $this->resultRedirectFactory->create()->setPath('payone_cp/express/review');
        }

        $redirectUrl = (string)$this->checkoutSession->getPayoneCpRedirectUrl();
        if ($redirectUrl !== '') {
            return $this->resultRedirectFactory->create()->setUrl($redirectUrl);
        }
        return $this->resultRedirectFactory->create()->setPath('payone_cp/onepage/returned');
    }
}
