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

namespace Payone\CommercePlatform\Test\Unit\Helper;

use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Payment;

/**
 * Quote doubles with real data handling (setData/getData) and stubbed collaborators
 *
 * Needs OrderMockTrait (createPartialStub()).
 */
trait QuoteMockTrait
{
    /**
     * @param array $data
     * @param Payment|null $payment
     * @param Address|null $billingAddress
     * @param Address|null $shippingAddress
     * @param Item[] $items
     * @param bool $isVirtual
     * @param array $methods additional stubbed methods
     * @return Quote
     */
    protected function createQuote(
        array $data = [],
        ?Payment $payment = null,
        ?Address $billingAddress = null,
        ?Address $shippingAddress = null,
        array $items = [],
        bool $isVirtual = false,
        array $methods = []
    ): Quote {
        $quote = $this->createPartialStub(Quote::class, array_merge([
            'getPayment',
            'getBillingAddress',
            'getShippingAddress',
            'getAllVisibleItems',
            'isVirtual',
            'collectTotals',
            'hasItems',
            'reserveOrderId',
            'getId',
        ], $methods));
        $quote->setData(array_merge([
            'entity_id' => 7,
            'store_id' => 1,
            'reserved_order_id' => '000000100',
            'quote_currency_code' => 'EUR',
        ], $data));
        $quote->method('getPayment')->willReturn($payment ?? $this->createQuotePayment());
        $quote->method('getBillingAddress')->willReturn($billingAddress ?? $this->createQuoteAddress());
        $quote->method('getShippingAddress')->willReturn($shippingAddress ?? $this->createQuoteAddress());
        $quote->method('getAllVisibleItems')->willReturn($items);
        $quote->method('isVirtual')->willReturn($isVirtual);
        $quote->method('collectTotals')->willReturnSelf();
        $quote->method('hasItems')->willReturn(true);
        $quote->method('reserveOrderId')->willReturnSelf();
        $quote->method('getId')->willReturnCallback(static fn () => $quote->getData('entity_id'));
        return $quote;
    }

    /**
     * @param string|null $methodCode
     * @param array $additionalInformation
     * @param MethodInterface|null $methodInstance
     * @param array $methods additional stubbed methods
     * @return Payment
     */
    protected function createQuotePayment(
        ?string $methodCode = null,
        array $additionalInformation = [],
        ?MethodInterface $methodInstance = null,
        array $methods = []
    ): Payment {
        $payment = $this->createPartialStub(Payment::class, array_merge(['getMethodInstance', 'importData'], $methods));
        $payment->setData('method', $methodCode);
        $payment->setData('additional_information', $additionalInformation);
        if ($methodInstance !== null) {
            $payment->method('getMethodInstance')->willReturn($methodInstance);
        }
        $payment->method('importData')->willReturnCallback(
            static function (array $data) use ($payment) {
                $payment->setData('method', $data['method']);
                return $payment;
            }
        );
        return $payment;
    }

    /**
     * @param array $data
     * @param array $methods additional stubbed methods
     * @return Address
     */
    protected function createQuoteAddress(array $data = [], array $methods = []): Address
    {
        $address = $this->createPartialStub(Address::class, array_merge(['getCountryModel'], $methods));
        $address->setData($data);
        return $address;
    }

    /**
     * @param array $data
     * @return Item
     */
    protected function createQuoteItem(array $data): Item
    {
        $item = $this->createPartialStub(Item::class, ['getQuote']);
        $item->setData($data);
        return $item;
    }
}
