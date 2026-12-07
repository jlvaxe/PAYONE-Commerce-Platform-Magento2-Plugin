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

use Magento\Quote\Model\Quote;
use Payone\CommercePlatform\Gateway\AmountConverter;
use Payone\CommercePlatform\Gateway\Request\LineItemsBuilder;

/**
 * Amount and shopping cart of a quote for the payment intent (POST and PATCH /payment-intents)
 */
class CartBuilder
{
    /**
     * @param AmountConverter $amountConverter
     * @param LineItemsBuilder $lineItemsBuilder
     */
    public function __construct(
        private readonly AmountConverter $amountConverter,
        private readonly LineItemsBuilder $lineItemsBuilder,
    ) {
    }

    /**
     * Returns amountOfMoney and shoppingCart of the quote (totals must be collected)
     *
     * @param Quote $quote
     * @return array
     */
    public function build(Quote $quote): array
    {
        return [
            'amountOfMoney' => $this->getAmountOfMoney($quote),
            'shoppingCart' => [
                'items' => $this->lineItemsBuilder->buildForQuote($quote),
            ],
        ];
    }

    /**
     * Returns the grand total of the quote in minor units with its currency
     *
     * @param Quote $quote
     * @return array
     */
    public function getAmountOfMoney(Quote $quote): array
    {
        return [
            'amount' => $this->amountConverter->toMinorUnits((float)$quote->getGrandTotal()),
            'currencyCode' => (string)$quote->getQuoteCurrencyCode(),
        ];
    }
}
