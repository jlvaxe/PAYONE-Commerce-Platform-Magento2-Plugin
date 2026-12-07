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

use Magento\Framework\DataObject;
use Payone\CommercePlatform\Gateway\Config\GeneralConfig;
use Payone\CommercePlatform\Gateway\Request\ReturnUrl;
use Payone\CommercePlatform\Model\Method\PayPal;
use Payone\CommercePlatform\Model\Payone;
use Payone\CommercePlatform\Test\Unit\Helper\OrderMockTrait;
use Payone\CommercePlatform\Test\Unit\Helper\PaymentMethodTrait;
use PHPUnit\Framework\TestCase;

class PayPalTest extends TestCase
{
    use OrderMockTrait;
    use PaymentMethodTrait;

    private const RETURN_URL = 'https://shop.test/payone_cp/onepage/returned/?incrementId=000000100';

    private const SDK_CONFIG = [
        'sdk_active' => '1',
        'sdk_client_id' => ' AVNBclient ',
        'sdk_merchant_id' => 'MERCHANT123',
        'paylater_active' => '1',
    ];

    private function createMethod(bool $automaticCapture, array $configData = []): PayPal
    {
        $returnUrl = $this->createStub(ReturnUrl::class);
        $returnUrl->method('get')->willReturn(self::RETURN_URL);
        $generalConfig = $this->createStub(GeneralConfig::class);
        $generalConfig->method('getLocale')->willReturn('de_DE');

        return new PayPal(
            ...$this->methodArguments(
                array_merge(['automatic_capture' => $automaticCapture ? '1' : '0'], $configData)
            ),
            returnUrl: $returnUrl,
            generalConfig: $generalConfig
        );
    }

    public function testIdentity(): void
    {
        $method = $this->createMethod(false);

        $this->assertSame(Payone::METHOD_PAYPAL, $method->getCode());
        $this->assertSame('redirectPaymentMethod', $method->getPayoneMethodType());
        $this->assertSame(840, $method->getPayoneProductId());
    }

    public function testSpecificInput(): void
    {
        $payment = $this->createPayment($this->createOrder());

        $this->assertSame([
            'requiresApproval' => true,
            'tokenize' => false,
            'productSpecificInput' => ['addressSelectionAtPayPal' => false],
            'redirectionData' => ['returnUrl' => self::RETURN_URL],
        ], $this->createMethod(false)->getSpecificInput($payment));

        $this->assertFalse($this->createMethod(true)->getSpecificInput($payment)['requiresApproval']);
    }

    public function testSpecificInputWithJavaScriptSdk(): void
    {
        $payment = $this->createPayment($this->createOrder(), [PayPal::KEY_SDK => true]);

        $this->assertSame(
            ['addressSelectionAtPayPal' => false, 'javaScriptSdkFlow' => true],
            $this->createMethod(false, self::SDK_CONFIG)->getSpecificInput($payment)['productSpecificInput']
        );
        // SDK switched off in the meantime: redirect
        $this->assertSame(
            ['addressSelectionAtPayPal' => false],
            $this->createMethod(false, ['sdk_active' => '0'] + self::SDK_CONFIG)
                ->getSpecificInput($payment)['productSpecificInput']
        );
    }

    public function testCheckoutInputMarksTheSdk(): void
    {
        $method = $this->createMethod(false, self::SDK_CONFIG);
        $payment = $this->createPayment($this->createOrder());
        $method->setInfoInstance($payment);

        $method->assignData(new DataObject(['additional_data' => ['paypal_sdk' => true, 'other' => 'x']]));

        $this->assertSame([PayPal::KEY_SDK => true], $payment->getAdditionalInformation());
        $this->assertTrue($method->usesSdk($payment));
    }

    public function testSdkNeedsClientAndMerchantId(): void
    {
        $this->assertTrue($this->createMethod(false, self::SDK_CONFIG)->isSdkEnabled());
        $this->assertFalse($this->createMethod(false, ['sdk_client_id' => ''] + self::SDK_CONFIG)->isSdkEnabled());
        $this->assertFalse($this->createMethod(false, ['sdk_merchant_id' => ' '] + self::SDK_CONFIG)->isSdkEnabled());
        $this->assertFalse($this->createMethod(false)->isSdkEnabled());
    }

    public function testFrontendConfigWithPayLater(): void
    {
        $this->assertSame([
            'sdk' => true,
            'clientId' => 'AVNBclient',
            'merchantId' => 'MERCHANT123',
            'intent' => 'authorize',
            'locale' => 'de_DE',
            'enableFunding' => 'paylater',
            'disableFunding' => 'card,sepa',
        ], $this->createMethod(false, self::SDK_CONFIG)->getFrontendConfig());
    }

    public function testFrontendConfigWithoutPayLater(): void
    {
        $config = $this->createMethod(true, ['paylater_active' => '0'] + self::SDK_CONFIG)->getFrontendConfig();

        $this->assertSame('capture', $config['intent']);
        $this->assertSame('', $config['enableFunding']);
        $this->assertSame('card,sepa,paylater', $config['disableFunding']);
    }

    public function testFrontendConfigWithoutSdk(): void
    {
        $this->assertSame(['sdk' => false], $this->createMethod(false)->getFrontendConfig());
    }
}
