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

namespace Payone\CommercePlatform\Test\Unit\Model\Method;

use Magento\Framework\Exception\LocalizedException;
use Payone\CommercePlatform\Gateway\Request\ReturnUrl;
use Payone\CommercePlatform\Model\Method\PayPalExpress;
use Payone\CommercePlatform\Model\Payone;
use Payone\CommercePlatform\Test\Unit\Helper\OrderMockTrait;
use Payone\CommercePlatform\Test\Unit\Helper\PaymentMethodTrait;
use PHPUnit\Framework\TestCase;

class PayPalExpressTest extends TestCase
{
    use OrderMockTrait;
    use PaymentMethodTrait;

    private const RETURN_URL = 'https://shop.test/payone_cp/onepage/returned/?incrementId=000000100';

    private function createMethod(array $configData = []): PayPalExpress
    {
        $returnUrl = $this->createStub(ReturnUrl::class);
        $returnUrl->method('get')->willReturn(self::RETURN_URL);

        return new PayPalExpress(...$this->methodArguments($configData), returnUrl: $returnUrl);
    }

    public function testIdentity(): void
    {
        $method = $this->createMethod();

        $this->assertSame(Payone::METHOD_PAYPAL_EXPRESS, $method->getCode());
        $this->assertContains(Payone::METHOD_PAYPAL_EXPRESS, Payone::METHODS);
        $this->assertSame('redirectPaymentMethod', $method->getPayoneMethodType());
        $this->assertSame(840, $method->getPayoneProductId());
    }

    public function testSpecificInputIsLinkedToThePaymentIntent(): void
    {
        $payment = $this->createPayment($this->createOrder(), [PayPalExpress::KEY_INTENT_PAYMENT_ID => 'PP2000A6CC1A9R00']);

        $this->assertSame([
            'requiresApproval' => true,
            'tokenize' => false,
            'productSpecificInput' => [
                'addressSelectionAtPayPal' => true,
                'paymentId' => 'PP2000A6CC1A9R00',
            ],
            'redirectionData' => ['returnUrl' => self::RETURN_URL],
        ], $this->createMethod()->getSpecificInput($payment));

        $this->assertFalse(
            $this->createMethod(['automatic_capture' => '1'])->getSpecificInput($payment)['requiresApproval']
        );
    }

    public function testSpecificInputWithoutPaymentIntentFails(): void
    {
        $this->expectException(LocalizedException::class);

        $this->createMethod()->getSpecificInput($this->createPayment($this->createOrder()));
    }

    public function testIntentInputLetsTheCustomerChooseTheAddressAtPayPal(): void
    {
        $this->assertSame([
            'requiresApproval' => false,
            'paymentProductId' => 840,
            'paymentProduct840SpecificInput' => [
                'addressSelectionAtPayPal' => true,
                'javaScriptSdkFlow' => false,
            ],
            'redirectionData' => ['returnUrl' => 'https://shop.test/payone_cp/express/returned/'],
        ], $this->createMethod(['automatic_capture' => '1'])->getIntentInput('https://shop.test/payone_cp/express/returned/'));
    }

    public function testShortcutNeedsActiveMethodAndLocation(): void
    {
        $method = $this->createMethod(['active' => '1', 'show_in_cart' => '1', 'show_in_minicart' => '0']);
        $this->assertTrue($method->isShortcutEnabled(PayPalExpress::LOCATION_CART));
        $this->assertFalse($method->isShortcutEnabled(PayPalExpress::LOCATION_MINICART));

        $inactive = $this->createMethod(['active' => '0', 'show_in_cart' => '1']);
        $this->assertFalse($inactive->isShortcutEnabled(PayPalExpress::LOCATION_CART));
    }

    public function testReduceCheckoutInputKeepsThePaymentIntentIds(): void
    {
        $payment = $this->createPayment($this->createOrder(), [
            PayPalExpress::KEY_PAYMENT_INTENT_ID => 'a54749ff',
            PayPalExpress::KEY_INTENT_PAYMENT_ID => 'PP2000A6CC1A9R00',
            PayPalExpress::KEY_INTENT_AMOUNT => '1000 EUR',
            PayPalExpress::KEY_APPROVED => true,
        ]);

        $this->createMethod()->reduceCheckoutInput($payment);

        $this->assertSame([
            PayPalExpress::KEY_PAYMENT_INTENT_ID => 'a54749ff',
            PayPalExpress::KEY_INTENT_PAYMENT_ID => 'PP2000A6CC1A9R00',
        ], $payment->getAdditionalInformation());
    }
}
