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
namespace Payone\CommercePlatform\Gateway\Request;

use Magento\Payment\Gateway\Request\BuilderInterface;

/**
 * Request for POST /commerce-cases/{commerceCaseId}/checkouts/{checkoutId}/complete-order after the PayPal popup of
 * the JavaScript SDK: PAYONE checks the order status at PayPal
 *
 * Subject: ['order' => order]
 */
class CompleteOrderBuilder implements BuilderInterface
{
    /**
     * @param GetCheckoutDetailsBuilder $checkoutBuilder
     */
    public function __construct(
        private readonly GetCheckoutDetailsBuilder $checkoutBuilder,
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
        $request = $this->checkoutBuilder->build($buildSubject);
        $request['body'] = [
            'completePaymentMethodSpecificInput' => [
                'paymentProduct840SpecificInput' => [
                    'javaScriptSdkFlow' => true,
                    'action' => 'CONFIRM_ORDER_STATUS',
                ],
            ],
        ];
        return $request;
    }
}
