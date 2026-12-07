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

namespace Payone\CommercePlatform\Model\Method;

use Magento\Framework\Event\ManagerInterface;
use Magento\Payment\Gateway\Command\CommandPoolInterface;
use Magento\Payment\Gateway\Config\ValueHandlerPoolInterface;
use Magento\Payment\Gateway\Data\PaymentDataObjectFactory;
use Magento\Payment\Gateway\Validator\ValidatorPoolInterface;
use Magento\Payment\Model\InfoInterface;
use Magento\Sales\Model\Order\Payment;
use Payone\CommercePlatform\Gateway\Config\GeneralConfig;
use Payone\CommercePlatform\Gateway\Request\ReturnUrl;
use Payone\CommercePlatform\Model\Payone;
use Psr\Log\LoggerInterface;

/**
 * PayPal - redirect to PayPal, or with the PayPal JavaScript SDK (button with popup in the checkout)
 *
 * JavaScript SDK (config sdk_active, needs the PayPal client ID of PAYONE and the PayPal merchant ID): the checkout
 * renders the PayPal buttons instead of "Place Order". A click places the order, the payment request contains
 * javaScriptSdkFlow and PAYONE returns the PayPal order id (payPalTransactionId) for the popup instead of a redirect
 * URL. After the popup the order is completed (complete-order, Model\PayPal\SdkCheckout) and the payment status is
 * checked like after a redirect. The "Pay Later" button of PayPal can only be switched on and off with the SDK
 * (config paylater_active).
 */
class PayPal extends PayoneMethod
{
    protected const CODE = Payone::METHOD_PAYPAL;
    protected const PAYONE_METHOD_TYPE = 'redirectPaymentMethod';
    protected const PAYONE_PRODUCT_ID = 840;

    /**
     * Checkout input: the order was placed with the PayPal button of the JavaScript SDK
     */
    public const KEY_SDK = 'paypal_sdk';

    /**
     * additional_information keys of the payment: PayPal order id returned by PAYONE for the JavaScript SDK, order
     * completed after the popup
     */
    public const KEY_PAYPAL_ORDER_ID = 'payone_cp_paypal_order_id';
    public const KEY_SDK_COMPLETED = 'payone_cp_paypal_sdk_completed';

    protected const ADDITIONAL_DATA_KEYS = [self::KEY_SDK];

    /**
     * Funding sources of the JavaScript SDK PAYONE does not support with PayPal
     */
    private const DISABLED_FUNDING = ['card', 'sepa'];

    /**
     * @param ManagerInterface $eventManager
     * @param ValueHandlerPoolInterface $valueHandlerPool
     * @param PaymentDataObjectFactory $paymentDataObjectFactory
     * @param string $formBlockType
     * @param string $infoBlockType
     * @param CommandPoolInterface $commandPool
     * @param LoggerInterface $logger
     * @param ReturnUrl $returnUrl
     * @param GeneralConfig $generalConfig
     * @param ValidatorPoolInterface|null $validatorPool
     */
    public function __construct(
        ManagerInterface $eventManager,
        ValueHandlerPoolInterface $valueHandlerPool,
        PaymentDataObjectFactory $paymentDataObjectFactory,
        string $formBlockType,
        string $infoBlockType,
        CommandPoolInterface $commandPool,
        LoggerInterface $logger,
        private readonly ReturnUrl $returnUrl,
        private readonly GeneralConfig $generalConfig,
        ?ValidatorPoolInterface $validatorPool = null,
    ) {
        parent::__construct(
            $eventManager,
            $valueHandlerPool,
            $paymentDataObjectFactory,
            $formBlockType,
            $infoBlockType,
            $commandPool,
            $logger,
            $validatorPool
        );
    }

    /**
     * PayPal specific input: capture mode, return URL, JavaScript SDK flow if the order was placed with the PayPal
     * button
     *
     * @param Payment $payment
     * @return array
     */
    public function getSpecificInput(Payment $payment): array
    {
        $order = $payment->getOrder();
        $productSpecificInput = [
            'addressSelectionAtPayPal' => false,
        ];
        if ($this->usesSdk($payment, $order->getStoreId())) {
            $productSpecificInput['javaScriptSdkFlow'] = true;
        }

        return [
            'requiresApproval' => !$this->isAutomaticCapture($order->getStoreId()),
            'tokenize' => false,
            'productSpecificInput' => $productSpecificInput,
            'redirectionData' => [
                'returnUrl' => $this->returnUrl->get($order),
            ],
        ];
    }

    /**
     * Returns if the JavaScript SDK is used: enabled with client ID and merchant ID
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isSdkEnabled(int|string|null $storeId = null): bool
    {
        return (bool)$this->getConfigData('sdk_active', $storeId)
            && trim((string)$this->getConfigData('sdk_client_id', $storeId)) !== ''
            && trim((string)$this->getConfigData('sdk_merchant_id', $storeId)) !== '';
    }

    /**
     * Returns if the payment was placed with the PayPal button of the JavaScript SDK - only if the SDK is still enabled
     *
     * @param InfoInterface $payment
     * @param int|string|null $storeId
     * @return bool
     */
    public function usesSdk(InfoInterface $payment, int|string|null $storeId = null): bool
    {
        return (bool)$payment->getAdditionalInformation(self::KEY_SDK) && $this->isSdkEnabled($storeId);
    }

    /**
     * JavaScript SDK parameters for the checkout, empty without SDK (redirect)
     *
     * intent matches requiresApproval of the payment request. Pay Later: enable-funding or disable-funding.
     *
     * @return array
     */
    public function getFrontendConfig(): array
    {
        if (!$this->isSdkEnabled()) {
            return ['sdk' => false];
        }

        $disabledFunding = self::DISABLED_FUNDING;
        $enabledFunding = [];
        if ($this->getConfigData('paylater_active')) {
            $enabledFunding[] = 'paylater';
        } else {
            $disabledFunding[] = 'paylater';
        }

        return [
            'sdk' => true,
            'clientId' => trim((string)$this->getConfigData('sdk_client_id')),
            'merchantId' => trim((string)$this->getConfigData('sdk_merchant_id')),
            'intent' => $this->isAutomaticCapture() ? 'capture' : 'authorize',
            'locale' => $this->generalConfig->getLocale(),
            'enableFunding' => implode(',', $enabledFunding),
            'disableFunding' => implode(',', $disabledFunding),
        ];
    }
}
