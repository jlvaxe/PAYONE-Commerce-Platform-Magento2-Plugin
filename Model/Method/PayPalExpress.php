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
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Command\CommandPoolInterface;
use Magento\Payment\Gateway\Config\ValueHandlerPoolInterface;
use Magento\Payment\Gateway\Data\PaymentDataObjectFactory;
use Magento\Payment\Gateway\Validator\ValidatorPoolInterface;
use Magento\Payment\Model\InfoInterface;
use Magento\Sales\Model\Order\Payment;
use Payone\CommercePlatform\Gateway\Request\ReturnUrl;
use Payone\CommercePlatform\Model\Payone;
use Psr\Log\LoggerInterface;

/**
 * PayPal Express (Express Checkout Shortcut): the customer starts at PayPal from the cart or the minicart and chooses
 * the address there
 *
 * Flow (Model\Express\Checkout, Controller\Express\*):
 * 1. POST /payment-intents with addressSelectionAtPayPal → redirect to PayPal
 * 2. back from PayPal: GET /payment-intents/{id} → addresses and email of the PayPal account into the quote
 * 3. review page in the shop: shipping method, terms, place order
 * 4. the order is placed with the normal payment request (initialize, like PayPal) - with the paymentId of the payment
 *    intent, which links it to the approval at PayPal (paymentProduct840SpecificInput.paymentId)
 *
 * Not offered in the normal checkout (can_use_checkout = 0), only through the PayPal Express buttons.
 */
class PayPalExpress extends PayoneMethod
{
    protected const CODE = Payone::METHOD_PAYPAL_EXPRESS;
    protected const PAYONE_METHOD_TYPE = 'redirectPaymentMethod';
    protected const PAYONE_PRODUCT_ID = 840;

    /**
     * additional_information keys of the payment: the payment intent created at the start of PayPal Express
     */
    public const KEY_PAYMENT_INTENT_ID = 'payone_cp_payment_intent_id';
    public const KEY_INTENT_PAYMENT_ID = 'payone_cp_intent_payment_id';

    /**
     * additional_information key of the quote payment: amount and currency last sent to the payment intent, e.g.
     * "12345 EUR" - the intent is only updated (PATCH) if they changed, e.g. by the shipping method
     */
    public const KEY_INTENT_AMOUNT = 'payone_cp_intent_amount';

    /**
     * additional_information key of the quote payment: the customer approved the payment at PayPal
     */
    public const KEY_APPROVED = 'payone_cp_express_approved';

    /**
     * Places where the PayPal Express button can be shown (config show_<location>)
     */
    public const LOCATION_CART = 'cart';
    public const LOCATION_MINICART = 'minicart';

    /**
     * @param ManagerInterface $eventManager
     * @param ValueHandlerPoolInterface $valueHandlerPool
     * @param PaymentDataObjectFactory $paymentDataObjectFactory
     * @param string $formBlockType
     * @param string $infoBlockType
     * @param CommandPoolInterface $commandPool
     * @param LoggerInterface $logger
     * @param ReturnUrl $returnUrl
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
     * Returns if the PayPal Express button is shown at the given place (LOCATION_*)
     *
     * @param string $location
     * @param int|string|null $storeId
     * @return bool
     */
    public function isShortcutEnabled(string $location, int|string|null $storeId = null): bool
    {
        return (bool)$this->getConfigData('active', $storeId)
            && (bool)$this->getConfigData('show_in_'.$location, $storeId);
    }

    /**
     * PayPal specific input of the payment intent (POST /payment-intents): the address is chosen at PayPal
     *
     * @param string $returnUrl
     * @param int|string|null $storeId
     * @return array
     */
    public function getIntentInput(string $returnUrl, int|string|null $storeId = null): array
    {
        return [
            'requiresApproval' => !$this->isAutomaticCapture($storeId),
            'paymentProductId' => self::PAYONE_PRODUCT_ID,
            'paymentProduct840SpecificInput' => [
                'addressSelectionAtPayPal' => true,
                'javaScriptSdkFlow' => false,
            ],
            'redirectionData' => [
                'returnUrl' => $returnUrl,
            ],
        ];
    }

    /**
     * PayPal Express specific input of the payment request: like PayPal, linked to the approved payment intent
     *
     * @param Payment $payment
     * @return array
     * @throws LocalizedException if the payment intent is missing (not started through PayPal Express)
     */
    public function getSpecificInput(Payment $payment): array
    {
        $order = $payment->getOrder();
        $intentPaymentId = (string)$payment->getAdditionalInformation(self::KEY_INTENT_PAYMENT_ID);
        if ($intentPaymentId === '') {
            throw new LocalizedException(
                __('The PayPal Express payment was not approved. Please start PayPal Express again.')
            );
        }

        return [
            'requiresApproval' => !$this->isAutomaticCapture($order->getStoreId()),
            'tokenize' => false,
            'productSpecificInput' => [
                'addressSelectionAtPayPal' => true,
                'paymentId' => $intentPaymentId,
            ],
            'redirectionData' => [
                'returnUrl' => $this->returnUrl->get($order),
            ],
        ];
    }

    /**
     * Removes the state of the express checkout which is only needed until the order is placed
     *
     * The payment intent ids are kept as reference.
     *
     * @param InfoInterface $payment
     * @return void
     */
    public function reduceCheckoutInput(InfoInterface $payment): void
    {
        parent::reduceCheckoutInput($payment);
        $payment->unsAdditionalInformation(self::KEY_INTENT_AMOUNT);
        $payment->unsAdditionalInformation(self::KEY_APPROVED);
    }
}
