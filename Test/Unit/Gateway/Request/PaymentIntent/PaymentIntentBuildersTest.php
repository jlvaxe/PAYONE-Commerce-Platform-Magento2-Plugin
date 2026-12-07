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

namespace Payone\CommercePlatform\Test\Unit\Gateway\Request\PaymentIntent;

use Magento\Quote\Model\Quote;
use Payone\CommercePlatform\Gateway\AmountConverter;
use Payone\CommercePlatform\Gateway\Config\GeneralConfig;
use Payone\CommercePlatform\Gateway\MerchantReference;
use Payone\CommercePlatform\Gateway\Request\LineItemsBuilder;
use Payone\CommercePlatform\Gateway\Request\PaymentIntent\CartBuilder;
use Payone\CommercePlatform\Gateway\Request\PaymentIntent\CreateBuilder;
use Payone\CommercePlatform\Gateway\Request\PaymentIntent\GetBuilder;
use Payone\CommercePlatform\Gateway\Request\PaymentIntent\PatchBuilder;
use Payone\CommercePlatform\Gateway\Request\ReturnUrl;
use Payone\CommercePlatform\Gateway\SubjectReader;
use Payone\CommercePlatform\Model\Method\PayPalExpress;
use Payone\CommercePlatform\Test\Unit\Helper\OrderMockTrait;
use Payone\CommercePlatform\Test\Unit\Helper\PaymentMethodTrait;
use Payone\CommercePlatform\Test\Unit\Helper\QuoteMockTrait;
use PHPUnit\Framework\TestCase;

class PaymentIntentBuildersTest extends TestCase
{
    use OrderMockTrait;
    use PaymentMethodTrait;
    use QuoteMockTrait;

    private function createCartBuilder(): CartBuilder
    {
        return new CartBuilder(new AmountConverter(), new LineItemsBuilder(new AmountConverter()));
    }

    private function createExpressQuote(array $additionalInformation = [], bool $isVirtual = false): Quote
    {
        $method = new PayPalExpress(
            ...$this->methodArguments(['automatic_capture' => '0']),
            returnUrl: $this->createStub(ReturnUrl::class)
        );
        $payment = $this->createQuotePayment('payone_cp_paypalexpress', $additionalInformation, $method);
        $address = $this->createQuoteAddress([
            'shipping_incl_tax' => 5.95,
            'shipping_tax_amount' => 0.95,
            'discount_amount' => -10.00,
        ]);
        $items = [
            $this->createQuoteItem(['name' => 'Shirt', 'sku' => 'shirt-m', 'qty' => 2, 'price_incl_tax' => 19.99, 'tax_amount' => 6.38]),
        ];
        return $this->createQuote(
            ['grand_total' => 35.93, 'coupon_code' => 'SAVE10', 'reserved_order_id' => '000000123'],
            $payment,
            $isVirtual ? $address : $this->createQuoteAddress(),
            $isVirtual ? $this->createQuoteAddress() : $address,
            $items,
            $isVirtual
        );
    }

    private const EXPECTED_CART = [
        'amountOfMoney' => ['amount' => 3593, 'currencyCode' => 'EUR'],
        'shoppingCart' => [
            'items' => [
                [
                    'invoiceData' => ['description' => 'Shirt'],
                    'orderLineDetails' => [
                        'productCode' => 'shirt-m',
                        'productPrice' => 1999,
                        'productType' => 'GOODS',
                        'quantity' => 2,
                        'taxAmount' => 638,
                    ],
                ],
                [
                    'invoiceData' => ['description' => 'Shipping Costs'],
                    'orderLineDetails' => [
                        'productCode' => 'shipping',
                        'productPrice' => 595,
                        'productType' => 'SHIPMENT',
                        'quantity' => 1,
                        'taxAmount' => 95,
                    ],
                ],
                [
                    'invoiceData' => ['description' => 'Coupon - SAVE10'],
                    'orderLineDetails' => [
                        'productCode' => 'discount',
                        'productPrice' => 1000,
                        'productType' => 'DISCOUNT',
                        'quantity' => 1,
                    ],
                ],
            ],
        ],
    ];

    public function testCartOfTheQuote(): void
    {
        $this->assertSame(self::EXPECTED_CART, $this->createCartBuilder()->build($this->createExpressQuote()));
    }

    public function testCartOfAVirtualQuoteUsesTheBillingAddress(): void
    {
        $this->assertSame(
            self::EXPECTED_CART,
            $this->createCartBuilder()->build($this->createExpressQuote([], true))
        );
    }

    public function testCreateRequest(): void
    {
        $generalConfig = $this->createStub(GeneralConfig::class);
        $generalConfig->method('getRefPrefix')->willReturn('dev');
        $builder = new CreateBuilder(new SubjectReader(), new MerchantReference($generalConfig), $this->createCartBuilder());
        $quote = $this->createExpressQuote();

        $request = $builder->build(['quote' => $quote, 'return_url' => 'https://shop.test/payone_cp/express/returned/']);

        $this->assertSame([], $request['uri']);
        $this->assertSame(1, $request['store_id']);
        $this->assertSame('000000123', $request['order_increment_id']);
        $this->assertSame('payone_cp_paypalexpress', $request['payment_method']);
        $this->assertSame(['merchantReference' => 'pidev000000123'], $request['body']['references']);
        $this->assertSame(self::EXPECTED_CART['amountOfMoney'], $request['body']['amountOfMoney']);
        $this->assertSame(self::EXPECTED_CART['shoppingCart'], $request['body']['shoppingCart']);
        $this->assertSame([
            'redirectPaymentMethodSpecificInput' => [
                'requiresApproval' => true,
                'paymentProductId' => 840,
                'paymentProduct840SpecificInput' => [
                    'addressSelectionAtPayPal' => true,
                    'javaScriptSdkFlow' => false,
                ],
                'redirectionData' => ['returnUrl' => 'https://shop.test/payone_cp/express/returned/'],
            ],
        ], $request['body']['paymentMethodSpecificInput']);
        // the reference prefix is kept for the order
        $this->assertSame('dev', $quote->getPayment()->getAdditionalInformation(MerchantReference::REF_PREFIX_KEY));
    }

    public function testCreateRequestKeepsTheStoredReferencePrefix(): void
    {
        $generalConfig = $this->createStub(GeneralConfig::class);
        $generalConfig->method('getRefPrefix')->willReturn('new-');
        $quote = $this->createExpressQuote([MerchantReference::REF_PREFIX_KEY => 'old-']);

        $this->assertSame('piold-000000123', (new MerchantReference($generalConfig))->getForQuote($quote, MerchantReference::PREFIX_PAYMENT_INTENT));
    }

    public function testGetRequest(): void
    {
        $quote = $this->createExpressQuote([PayPalExpress::KEY_PAYMENT_INTENT_ID => 'a547/49ff']);

        $this->assertSame([
            'uri' => ['paymentIntentId' => 'a547%2F49ff'],
            'body' => [],
            'store_id' => 1,
            'order_increment_id' => '000000123',
            'payment_method' => 'payone_cp_paypalexpress',
        ], (new GetBuilder(new SubjectReader()))->build(['quote' => $quote]));
    }

    public function testPatchRequest(): void
    {
        $quote = $this->createExpressQuote([PayPalExpress::KEY_PAYMENT_INTENT_ID => 'a54749ff']);

        $request = (new PatchBuilder(new SubjectReader(), $this->createCartBuilder()))->build(['quote' => $quote]);

        $this->assertSame(['paymentIntentId' => 'a54749ff'], $request['uri']);
        $this->assertSame(self::EXPECTED_CART, $request['body']);
    }

    public function testWithoutPaymentIntentNoRequest(): void
    {
        $this->expectException(\LogicException::class);

        (new GetBuilder(new SubjectReader()))->build(['quote' => $this->createExpressQuote()]);
    }

    public function testCreateNeedsTheExpressMethod(): void
    {
        $quote = $this->createQuote([], $this->createQuotePayment('payone_cp_paypal', [], $this->createMethodInstance([], 'payone_cp_paypal')));
        $builder = new CreateBuilder(
            new SubjectReader(),
            new MerchantReference($this->createStub(GeneralConfig::class)),
            $this->createCartBuilder()
        );

        $this->expectException(\LogicException::class);
        $builder->build(['quote' => $quote, 'return_url' => 'https://shop.test/']);
    }
}
