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
 * Request for GET /payment-intents/{paymentIntentId} - no payload
 *
 * Subject: ['quote' => quote with the payment intent id in its payment]
 */
class GetBuilder implements BuilderInterface
{
    /**
     * @param SubjectReader $subjectReader
     */
    public function __construct(
        private readonly SubjectReader $subjectReader,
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
            'body' => [],
            'store_id' => (int)$quote->getStoreId(),
            'order_increment_id' => (string)$quote->getReservedOrderId(),
            'payment_method' => (string)$quote->getPayment()->getMethod(),
        ];
    }
}
