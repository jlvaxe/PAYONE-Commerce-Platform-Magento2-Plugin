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

namespace Payone\CommercePlatform\Gateway\Request\PaymentIntent;

use Magento\Payment\Gateway\Request\BuilderInterface;
use Payone\CommercePlatform\Gateway\MerchantReference;
use Payone\CommercePlatform\Gateway\SubjectReader;
use Payone\CommercePlatform\Model\Method\PayPalExpress;

/**
 * Request for POST /payment-intents (start of PayPal Express)
 *
 * Subject: ['quote' => quote with reserved order id and the PayPal Express method, 'return_url' => URL after PayPal]
 */
class CreateBuilder implements BuilderInterface
{
    /**
     * @param SubjectReader $subjectReader
     * @param MerchantReference $merchantReference
     * @param CartBuilder $cartBuilder
     */
    public function __construct(
        private readonly SubjectReader $subjectReader,
        private readonly MerchantReference $merchantReference,
        private readonly CartBuilder $cartBuilder,
    ) {
    }

    /**
     * Builds the request
     *
     * @param array $buildSubject
     * @return array
     */
    public function build(array $buildSubject): array
    {
        $quote = $this->subjectReader->readQuote($buildSubject);
        $method = $quote->getPayment()->getMethodInstance();
        if (!$method instanceof PayPalExpress) {
            throw new \LogicException('The quote has no PayPal Express payment');
        }
        $returnUrl = (string)($buildSubject['return_url'] ?? '');

        $body = array_merge(
            [
                'references' => [
                    'merchantReference' => $this->merchantReference->getForQuote(
                        $quote,
                        MerchantReference::PREFIX_PAYMENT_INTENT
                    ),
                ],
            ],
            $this->cartBuilder->build($quote),
            [
                'paymentMethodSpecificInput' => [
                    'redirectPaymentMethodSpecificInput' => $method->getIntentInput($returnUrl, $quote->getStoreId()),
                ],
            ]
        );

        return [
            'uri' => [],
            'body' => $body,
            'store_id' => (int)$quote->getStoreId(),
            'order_increment_id' => (string)$quote->getReservedOrderId(),
            'payment_method' => $method->getCode(),
        ];
    }
}
