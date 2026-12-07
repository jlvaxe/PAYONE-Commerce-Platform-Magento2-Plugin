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
namespace Payone\CommercePlatform\Controller\Paypal;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Payone\CommercePlatform\Model\PayPal\SdkCheckout;

/**
 * End of the PayPal popup of the JavaScript SDK (payone_cp/paypal/sdkComplete, AJAX - approved, cancelled or failed)
 *
 * Completes the last order and returns the URL of the return controller, which checks the payment status: paid →
 * success page, cancelled → back to the checkout with the restored cart. Response: {"redirectUrl": "..."}.
 */
class SdkComplete implements HttpPostActionInterface
{
    /**
     * @param Session $checkoutSession
     * @param SdkCheckout $sdkCheckout
     * @param JsonFactory $jsonFactory
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly Session $checkoutSession,
        private readonly SdkCheckout $sdkCheckout,
        private readonly JsonFactory $jsonFactory,
        private readonly UrlInterface $url,
    ) {
    }

    /**
     * Completes the order, the customer always continues to the status check
     *
     * @return Json
     */
    public function execute(): Json
    {
        try {
            $this->sdkCheckout->complete($this->checkoutSession->getLastRealOrder());
        } catch (LocalizedException $e) {
            // no PayPal order in the session (e.g. second tab) - the return controller handles it
            unset($e);
        }
        return $this->jsonFactory->create()->setData([
            'redirectUrl' => $this->url->getUrl('payone_cp/onepage/returned'),
        ]);
    }
}
