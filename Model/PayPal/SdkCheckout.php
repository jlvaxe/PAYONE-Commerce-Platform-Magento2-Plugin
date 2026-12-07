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
namespace Payone\CommercePlatform\Model\PayPal;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\Command\CommandPoolInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Payone\CommercePlatform\Model\Method\PayPal;
use Payone\CommercePlatform\Model\Payone;
use Psr\Log\LoggerInterface;

/**
 * PayPal with the JavaScript SDK after the order was placed: PayPal order id for the popup, completion afterwards
 */
class SdkCheckout
{
    /**
     * @param CommandPoolInterface $commandPool PayoneCPServiceCommandPool
     * @param OrderRepositoryInterface $orderRepository
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CommandPoolInterface $commandPool,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Returns the PayPal order id PAYONE returned for the order, empty if there is none (e.g. a redirect instead)
     *
     * @param Order $order
     * @return string
     * @throws LocalizedException if the order was not placed with the PayPal button
     */
    public function getPayPalOrderId(Order $order): string
    {
        $payment = $this->getSdkPayment($order);
        return (string)$payment->getAdditionalInformation(PayPal::KEY_PAYPAL_ORDER_ID);
    }

    /**
     * Completes the order after the PayPal popup (approved, cancelled or failed) - once per order
     *
     * PAYONE then checks the status at PayPal. The result is not evaluated here: the customer goes to the return
     * controller which waits for the payment status like after a redirect. Errors are logged.
     *
     * @param Order $order
     * @return bool false if the completion failed
     * @throws LocalizedException if the order was not placed with the PayPal button
     */
    public function complete(Order $order): bool
    {
        $payment = $this->getSdkPayment($order);
        if ($payment->getAdditionalInformation(PayPal::KEY_SDK_COMPLETED)
            || (string)$payment->getAdditionalInformation(PayPal::KEY_PAYPAL_ORDER_ID) === ''
        ) {
            return true;
        }

        try {
            $this->commandPool->get('complete_order')->execute(['order' => $order]);
        } catch (CommandException $e) {
            $this->logger->error(
                'PAYONE PayPal: order '.$order->getIncrementId().' could not be completed: '.$e->getMessage()
            );
            return false;
        }

        $payment->setAdditionalInformation(PayPal::KEY_SDK_COMPLETED, true);
        $this->orderRepository->save($order);
        return true;
    }

    /**
     * Returns the payment of an order placed with the PayPal button
     *
     * @param Order $order
     * @return Order\Payment
     * @throws LocalizedException
     */
    private function getSdkPayment(Order $order): Order\Payment
    {
        $payment = $order->getPayment();
        if (!$order->getId()
            || !$payment
            || $payment->getMethod() !== Payone::METHOD_PAYPAL
            || !$payment->getAdditionalInformation(PayPal::KEY_SDK)
        ) {
            throw new LocalizedException(__('No PayPal order was found.'));
        }
        return $payment;
    }
}
