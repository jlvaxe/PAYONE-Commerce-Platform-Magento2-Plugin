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

namespace Payone\CommercePlatform\Test\Unit\Model\PayPal;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\Command\CommandPoolInterface;
use Magento\Payment\Gateway\Command\Result\ArrayResult;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Payone\CommercePlatform\Gateway\Request\CompleteOrderBuilder;
use Payone\CommercePlatform\Gateway\Request\GetCheckoutDetailsBuilder;
use Payone\CommercePlatform\Gateway\Response\PayPalOrderIdHandler;
use Payone\CommercePlatform\Gateway\SubjectReader;
use Payone\CommercePlatform\Model\Method\PayPal;
use Payone\CommercePlatform\Model\PayPal\SdkCheckout;
use Payone\CommercePlatform\Test\Unit\Helper\OrderMockTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * PayPal with the JavaScript SDK: PayPal order id from the payment response, complete-order after the popup
 */
class PayPalSdkTest extends TestCase
{
    use OrderMockTrait;

    /**
     * @var array subjects of the executed complete_order commands
     */
    private array $completed = [];

    private function createSdkOrder(array $additionalInformation = [], string $methodCode = 'payone_cp_paypal'): Order
    {
        $order = $this->createOrder(
            ['payone_cp_commerce_case_id' => 'CC1', 'payone_cp_checkout_id' => 'CK1'],
            ['getId']
        );
        $order->method('getId')->willReturn(9);
        $this->createPayment($order, $additionalInformation, [], $methodCode);
        return $order;
    }

    private function createSdkCheckout(
        ?\Exception $error = null,
        ?OrderRepositoryInterface $orderRepository = null,
        ?LoggerInterface $logger = null
    ): SdkCheckout {
        $command = $this->createStub(CommandInterface::class);
        $command->method('execute')->willReturnCallback(function (array $subject) use ($error) {
            if ($error) {
                throw $error;
            }
            $this->completed[] = $subject;
            return new ArrayResult([]);
        });
        $commandPool = $this->createStub(CommandPoolInterface::class);
        $commandPool->method('get')->willReturnMap([['complete_order', $command]]);

        return new SdkCheckout(
            $commandPool,
            $orderRepository ?? $this->createStub(OrderRepositoryInterface::class),
            $logger ?? $this->createStub(LoggerInterface::class)
        );
    }

    public function testHandlerStoresThePayPalOrderId(): void
    {
        $order = $this->createOrder();
        $payment = $this->createPayment($order, [], [], 'payone_cp_paypal');
        $response = ['body' => ['checkout' => ['paymentResponse' => ['payment' => ['paymentOutput' => [
            'redirectPaymentMethodSpecificOutput' => [
                'paymentProductId' => 840,
                'paymentProduct840SpecificOutput' => ['payPalTransactionId' => '9A1234567890123'],
            ],
        ]]]]]];

        (new PayPalOrderIdHandler(new SubjectReader()))->handle(
            ['payment' => $this->createPaymentDataObject($payment)],
            $response
        );

        $this->assertSame('9A1234567890123', $payment->getAdditionalInformation(PayPal::KEY_PAYPAL_ORDER_ID));
    }

    public function testHandlerIgnoresOtherMethodsAndRedirects(): void
    {
        $order = $this->createOrder();
        $creditcard = $this->createPayment($order, [], [], 'payone_cp_creditcard');
        $handler = new PayPalOrderIdHandler(new SubjectReader());

        $handler->handle(
            ['payment' => $this->createPaymentDataObject($creditcard)],
            ['body' => ['payPalTransactionId' => 'X']]
        );
        $this->assertNull($creditcard->getAdditionalInformation(PayPal::KEY_PAYPAL_ORDER_ID));

        $payPal = $this->createPayment($this->createOrder(), [], [], 'payone_cp_paypal');
        $handler->handle(
            ['payment' => $this->createPaymentDataObject($payPal)],
            ['body' => ['redirectURL' => 'https://paypal.test']]
        );
        $this->assertNull($payPal->getAdditionalInformation(PayPal::KEY_PAYPAL_ORDER_ID));
    }

    public function testCompleteOrderRequest(): void
    {
        $order = $this->createSdkOrder();

        $this->assertSame([
            'uri' => ['commerceCaseId' => 'CC1', 'checkoutId' => 'CK1'],
            'body' => [
                'completePaymentMethodSpecificInput' => [
                    'paymentProduct840SpecificInput' => [
                        'javaScriptSdkFlow' => true,
                        'action' => 'CONFIRM_ORDER_STATUS',
                    ],
                ],
            ],
            'store_id' => 1,
            'order_increment_id' => '000000100',
            'payment_method' => 'payone_cp_paypal',
        ], (new CompleteOrderBuilder(new GetCheckoutDetailsBuilder(new SubjectReader())))->build(['order' => $order]));
    }

    public function testPayPalOrderIdOfTheOrder(): void
    {
        $checkout = $this->createSdkCheckout();

        $this->assertSame('9A1', $checkout->getPayPalOrderId(
            $this->createSdkOrder([PayPal::KEY_SDK => true, PayPal::KEY_PAYPAL_ORDER_ID => '9A1'])
        ));
        $this->assertSame('', $checkout->getPayPalOrderId($this->createSdkOrder([PayPal::KEY_SDK => true])));
    }

    public function testNoPayPalOrderIdWithoutSdk(): void
    {
        $this->expectException(LocalizedException::class);
        $this->createSdkCheckout()->getPayPalOrderId($this->createSdkOrder([PayPal::KEY_PAYPAL_ORDER_ID => '9A1']));
    }

    public function testNoPayPalOrderIdForOtherMethods(): void
    {
        $this->expectException(LocalizedException::class);
        $this->createSdkCheckout()->getPayPalOrderId(
            $this->createSdkOrder([PayPal::KEY_SDK => true], 'payone_cp_creditcard')
        );
    }

    public function testCompleteOnce(): void
    {
        $order = $this->createSdkOrder([PayPal::KEY_SDK => true, PayPal::KEY_PAYPAL_ORDER_ID => '9A1']);
        $orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $orderRepository->expects($this->once())->method('save')->with($order);
        $checkout = $this->createSdkCheckout(null, $orderRepository);

        $this->assertTrue($checkout->complete($order));
        $this->assertTrue($checkout->complete($order)); // e.g. onApprove and onCancel

        $this->assertCount(1, $this->completed);
        $this->assertSame($order, $this->completed[0]['order']);
        $this->assertTrue($order->getPayment()->getAdditionalInformation(PayPal::KEY_SDK_COMPLETED));
    }

    public function testCompleteWithoutPayPalOrderDoesNothing(): void
    {
        $this->assertTrue($this->createSdkCheckout()->complete($this->createSdkOrder([PayPal::KEY_SDK => true])));
        $this->assertSame([], $this->completed);
    }

    public function testCompleteErrorIsLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');
        $orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $orderRepository->expects($this->never())->method('save');
        $order = $this->createSdkOrder([PayPal::KEY_SDK => true, PayPal::KEY_PAYPAL_ORDER_ID => '9A1']);

        $this->assertFalse(
            $this->createSdkCheckout(new CommandException(__('ORDER_NOT_APPROVED')), $orderRepository, $logger)
                ->complete($order)
        );
        $this->assertNull($order->getPayment()->getAdditionalInformation(PayPal::KEY_SDK_COMPLETED));
    }
}
