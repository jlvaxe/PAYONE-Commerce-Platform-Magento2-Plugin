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
 * PayPal order id for the popup of the JavaScript SDK (payone_cp/paypal/sdkOrder, AJAX after the order was placed)
 *
 * Response: {"orderId": "..."} or, if PAYONE returned a redirect instead, {"redirectUrl": "..."}.
 */
class SdkOrder implements HttpPostActionInterface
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
     * Returns the PayPal order id of the last order
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        try {
            $payPalOrderId = $this->sdkCheckout->getPayPalOrderId($this->checkoutSession->getLastRealOrder());
        } catch (LocalizedException $e) {
            return $result->setHttpResponseCode(400)->setData(['error' => $e->getMessage()]);
        }

        if ($payPalOrderId !== '') {
            return $result->setData(['orderId' => $payPalOrderId]);
        }
        $redirectUrl = (string)$this->checkoutSession->getPayoneCpRedirectUrl();
        return $result->setData([
            'redirectUrl' => $redirectUrl !== '' ? $redirectUrl : $this->url->getUrl('payone_cp/onepage/returned'),
        ]);
    }
}
