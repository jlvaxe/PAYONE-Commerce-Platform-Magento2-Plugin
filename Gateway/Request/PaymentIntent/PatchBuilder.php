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
use Payone\CommercePlatform\Gateway\SubjectReader;

/**
 * Request for PATCH /payment-intents/{paymentIntentId}: current amount and cart of the quote, e.g. after the shipping
 * method was chosen on the review page
 *
 * Subject: ['quote' => quote with the payment intent id in its payment, totals collected]
 */
class PatchBuilder implements BuilderInterface
{
    /**
     * @param SubjectReader $subjectReader
     * @param CartBuilder $cartBuilder
     */
    public function __construct(
        private readonly SubjectReader $subjectReader,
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

        return [
            'uri' => ['paymentIntentId' => $this->subjectReader->readPaymentIntentId($buildSubject)],
            'body' => $this->cartBuilder->build($quote),
            'store_id' => (int)$quote->getStoreId(),
            'order_increment_id' => (string)$quote->getReservedOrderId(),
            'payment_method' => (string)$quote->getPayment()->getMethod(),
        ];
    }
}
