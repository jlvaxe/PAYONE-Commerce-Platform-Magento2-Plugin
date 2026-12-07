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

namespace Payone\CommercePlatform\Gateway;

use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Payone\CommercePlatform\Gateway\Config\GeneralConfig;

/**
 * Builds the merchant references: <type prefix><reference prefix><order increment id>, e.g. "cp000000207"
 */
class MerchantReference
{
    public const PREFIX_COMMERCE_CASE = 'cc';
    public const PREFIX_CHECKOUT = 'ck';
    public const PREFIX_ORDER = 'od';
    public const PREFIX_CAPTURE = 'cp';
    public const PREFIX_REFUND = 'rf';
    public const PREFIX_MANDATE = 'md'; // SEPA mandate reference
    public const PREFIX_PAYMENT_INTENT = 'pi'; // PayPal Express

    /**
     * Key in additional_information of the payment: reference prefix the references of the order are built with
     */
    public const REF_PREFIX_KEY = 'payone_cp_ref_prefix';

    /**
     * @param GeneralConfig $generalConfig
     */
    public function __construct(
        private readonly GeneralConfig $generalConfig,
    ) {
    }

    /**
     * Returns the merchant reference of the order for the given request type
     *
     * @param Order $order
     * @param string $typePrefix one of the PREFIX_* constants
     * @return string
     */
    public function get(Order $order, string $typePrefix): string
    {
        return $typePrefix.$this->getRefPrefix($order).$order->getIncrementId();
    }

    /**
     * Returns the merchant reference of a quote for the given request type - with the reserved order id, which
     * becomes the increment id of the order
     *
     * The reference prefix is stored on the quote payment like on the order payment (getRefPrefix()), it is copied to
     * the order payment when the order is placed.
     *
     * @param Quote $quote
     * @param string $typePrefix one of the PREFIX_* constants
     * @return string
     */
    public function getForQuote(Quote $quote, string $typePrefix): string
    {
        $payment = $quote->getPayment();
        $refPrefix = $payment->getAdditionalInformation(self::REF_PREFIX_KEY);
        if ($refPrefix === null) {
            $refPrefix = $this->generalConfig->getRefPrefix($quote->getStoreId());
            $payment->setAdditionalInformation(self::REF_PREFIX_KEY, $refPrefix);
        }
        return $typePrefix.$refPrefix.$quote->getReservedOrderId();
    }

    /**
     * Returns the reference prefix of the order
     *
     * The configured prefix is stored on the payment with the first reference (payment request), so all later
     * references of the order (captures, refunds with the capture reference) keep it if the setting is changed.
     *
     * @param Order $order
     * @return string
     */
    private function getRefPrefix(Order $order): string
    {
        $payment = $order->getPayment();
        $refPrefix = $payment->getAdditionalInformation(self::REF_PREFIX_KEY);
        if ($refPrefix === null) {
            $refPrefix = $this->generalConfig->getRefPrefix($order->getStoreId());
            $payment->setAdditionalInformation(self::REF_PREFIX_KEY, $refPrefix);
        }
        return (string)$refPrefix;
    }

    /**
     * Returns the merchant reference of the capture of the given invoice
     *
     * Invoices are numbered by creation: 1st invoice cp<increment_id>, 2nd cp<increment_id>-2, ...
     * Works for the invoice which is currently captured (not saved yet) and for saved invoices (refund)
     *
     * @param Order $order
     * @param Invoice $invoice
     * @return string
     */
    public function getForCapture(Order $order, Invoice $invoice): string
    {
        $position = 1;
        foreach ($order->getInvoiceCollection() as $orderInvoice) {
            if (empty($orderInvoice->getId()) || $orderInvoice->getId() == $invoice->getId()) {
                continue;
            }
            if (empty($invoice->getId()) || $orderInvoice->getId() < $invoice->getId()) {
                $position++; // invoice created before the given one
            }
        }

        $suffix = $position > 1 ? '-'.$position : '';
        return $this->get($order, self::PREFIX_CAPTURE).$suffix;
    }
}
