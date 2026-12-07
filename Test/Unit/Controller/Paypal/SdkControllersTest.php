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

namespace Payone\CommercePlatform\Test\Unit\Controller\Paypal;

use Magento\Checkout\Model\Session;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use Payone\CommercePlatform\Controller\Paypal\SdkComplete;
use Payone\CommercePlatform\Controller\Paypal\SdkOrder;
use Payone\CommercePlatform\Model\PayPal\SdkCheckout;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The session is a mock because of its magic getters, also where nothing is expected of it
 */
#[AllowMockObjectsWithoutExpectations]
class SdkControllersTest extends TestCase
{
    use MockCreationTrait;

    private Order $order;
    private Session&MockObject $session;
    private Json $json;
    private JsonFactory $jsonFactory;
    private UrlInterface $url;

    protected function setUp(): void
    {
        $this->order = $this->createStub(Order::class);
        $this->session = $this->createPartialMockWithReflection(
            Session::class,
            ['getLastRealOrder', 'getPayoneCpRedirectUrl']
        );
        $this->session->method('getLastRealOrder')->willReturn($this->order);
        $this->json = new class extends Json {
            public array $data = [];
            public int $code = 200;

            public function __construct()
            {
            }

            public function setData($data, $cycleCheck = false, $options = [])
            {
                $this->data = $data;
                return $this;
            }

            public function setHttpResponseCode($httpCode)
            {
                $this->code = $httpCode;
                return $this;
            }
        };
        $this->jsonFactory = $this->createStub(JsonFactory::class);
        $this->jsonFactory->method('create')->willReturn($this->json);
        $this->url = $this->createStub(UrlInterface::class);
        $this->url->method('getUrl')->willReturnCallback(static fn (string $path) => 'https://shop.test/'.$path.'/');
    }

    public function testOrderIdForThePopup(): void
    {
        $sdkCheckout = $this->createStub(SdkCheckout::class);
        $sdkCheckout->method('getPayPalOrderId')->willReturn('9A1');

        (new SdkOrder($this->session, $sdkCheckout, $this->jsonFactory, $this->url))->execute();

        $this->assertSame(['orderId' => '9A1'], $this->json->data);
    }

    public function testRedirectIfPayoneReturnedNoOrderId(): void
    {
        $sdkCheckout = $this->createStub(SdkCheckout::class);
        $sdkCheckout->method('getPayPalOrderId')->willReturn('');
        $this->session->method('getPayoneCpRedirectUrl')->willReturn('https://paypal.test/checkoutnow');

        (new SdkOrder($this->session, $sdkCheckout, $this->jsonFactory, $this->url))->execute();

        $this->assertSame(['redirectUrl' => 'https://paypal.test/checkoutnow'], $this->json->data);
    }

    public function testStatusCheckIfThereIsNeitherOrderIdNorRedirect(): void
    {
        $sdkCheckout = $this->createStub(SdkCheckout::class);
        $sdkCheckout->method('getPayPalOrderId')->willReturn('');

        (new SdkOrder($this->session, $sdkCheckout, $this->jsonFactory, $this->url))->execute();

        $this->assertSame(['redirectUrl' => 'https://shop.test/payone_cp/onepage/returned/'], $this->json->data);
    }

    public function testNoPayPalOrder(): void
    {
        $sdkCheckout = $this->createStub(SdkCheckout::class);
        $sdkCheckout->method('getPayPalOrderId')->willThrowException(new LocalizedException(__('No PayPal order was found.')));

        (new SdkOrder($this->session, $sdkCheckout, $this->jsonFactory, $this->url))->execute();

        $this->assertSame(400, $this->json->code);
        $this->assertSame(['error' => 'No PayPal order was found.'], $this->json->data);
    }

    public function testCompleteContinuesToTheStatusCheck(): void
    {
        $sdkCheckout = $this->createMock(SdkCheckout::class);
        $sdkCheckout->expects($this->once())->method('complete')->with($this->order)->willReturn(false);

        (new SdkComplete($this->session, $sdkCheckout, $this->jsonFactory, $this->url))->execute();

        $this->assertSame(['redirectUrl' => 'https://shop.test/payone_cp/onepage/returned/'], $this->json->data);
    }

    public function testCompleteWithoutPayPalOrderAlsoContinues(): void
    {
        $sdkCheckout = $this->createStub(SdkCheckout::class);
        $sdkCheckout->method('complete')->willThrowException(new LocalizedException(__('No PayPal order was found.')));

        (new SdkComplete($this->session, $sdkCheckout, $this->jsonFactory, $this->url))->execute();

        $this->assertSame(['redirectUrl' => 'https://shop.test/payone_cp/onepage/returned/'], $this->json->data);
    }
}
