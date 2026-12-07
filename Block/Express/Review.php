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
namespace Payone\CommercePlatform\Block\Express;

use Magento\Checkout\Model\Session;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Magento\Tax\Helper\Data as TaxHelper;

/**
 * Review page of PayPal Express (payone_cp/express/review): addresses from PayPal, items, shipping method, totals
 */
class Review extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Payone_CommercePlatform::express/review.phtml';

    /**
     * @param Template\Context $context
     * @param Session $checkoutSession
     * @param PriceCurrencyInterface $priceCurrency
     * @param TaxHelper $taxHelper
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        private readonly Session $checkoutSession,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly TaxHelper $taxHelper,
        array $data = [],
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Returns the quote of the checkout session
     *
     * @return Quote
     */
    public function getQuote(): Quote
    {
        return $this->checkoutSession->getQuote();
    }

    /**
     * Returns the email of the order (from PayPal for guests)
     *
     * @return string
     */
    public function getEmail(): string
    {
        $quote = $this->getQuote();
        return (string)($quote->getCustomerEmail() ?: $quote->getBillingAddress()->getEmail());
    }

    /**
     * Returns the address lines to display: name, company, street, zip and city, region, country
     *
     * @param Address $address
     * @return string[]
     */
    public function getAddressLines(Address $address): array
    {
        $name = trim(implode(' ', array_filter([
            $address->getPrefix(),
            $address->getFirstname(),
            $address->getLastname(),
        ])));
        $lines = [$name, (string)$address->getCompany()];
        foreach ((array)$address->getStreet() as $street) {
            $lines[] = (string)$street;
        }
        $lines[] = trim($address->getPostcode().' '.$address->getCity());
        $lines[] = (string)$address->getRegion();
        $lines[] = (string)$address->getCountryModel()->getName();

        return array_values(array_filter($lines, static fn (string $line) => trim($line) !== ''));
    }

    /**
     * Returns the visible items of the quote
     *
     * @return AbstractItem[]
     */
    public function getItems(): array
    {
        return $this->getQuote()->getAllVisibleItems();
    }

    /**
     * Returns the row total of an item as displayed in the cart (incl. or excl. tax)
     *
     * @param AbstractItem $item
     * @return string
     */
    public function getItemRowTotal(AbstractItem $item): string
    {
        $rowTotal = $this->taxHelper->displayCartPriceInclTax()
            ? (float)$item->getRowTotalInclTax()
            : (float)$item->getRowTotal();
        return $this->formatPrice($rowTotal);
    }

    /**
     * Returns the available shipping rates grouped by carrier title, rates with errors are skipped
     *
     * @return array [carrier title => Rate[]]
     */
    public function getShippingRateGroups(): array
    {
        $groups = [];
        foreach ($this->getQuote()->getShippingAddress()->getGroupedAllShippingRates() as $rates) {
            foreach ($rates as $rate) {
                if ($rate->getErrorMessage()) {
                    continue;
                }
                $groups[(string)$rate->getCarrierTitle()][] = $rate;
            }
        }
        return $groups;
    }

    /**
     * Returns the label of a shipping rate with its price, e.g. "Fixed - 5,00 €"
     *
     * @param Rate $rate
     * @return string
     */
    public function getShippingRateLabel(Rate $rate): string
    {
        $price = $this->taxHelper->getShippingPrice(
            $rate->getPrice(),
            $this->taxHelper->displayShippingPriceIncludingTax(),
            $this->getQuote()->getShippingAddress()
        );
        return $rate->getMethodTitle().' - '.$this->priceCurrency->convertAndFormat(
            $price,
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            $this->getQuote()->getStore()
        );
    }

    /**
     * Returns the chosen shipping method (carrier_method)
     *
     * @return string
     */
    public function getShippingMethod(): string
    {
        return (string)$this->getQuote()->getShippingAddress()->getShippingMethod();
    }

    /**
     * Returns the totals to display: [['code' => ..., 'title' => ..., 'value' => formatted value], ...]
     *
     * Totals with 0 are skipped, except subtotal and grand total.
     *
     * @return array
     */
    public function getTotals(): array
    {
        $totals = [];
        foreach ($this->getQuote()->getTotals() as $code => $total) {
            $value = $total->getValue();
            if (!is_numeric($value) || ((float)$value == 0 && !in_array($code, ['subtotal', 'grand_total'], true))) {
                continue;
            }
            $totals[] = [
                'code' => (string)$code,
                'title' => (string)$total->getTitle(),
                'value' => $this->formatPrice((float)$value),
            ];
        }
        return $totals;
    }

    /**
     * Formats an amount of the quote currency
     *
     * @param float $amount
     * @return string
     */
    public function formatPrice(float $amount): string
    {
        $quote = $this->getQuote();
        return $this->priceCurrency->format(
            $amount,
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            $quote->getStore(),
            $quote->getQuoteCurrencyCode()
        );
    }

    /**
     * Returns the URL of the shipping method form
     *
     * @return string
     */
    public function getShippingMethodUrl(): string
    {
        return $this->getUrl('payone_cp/express/saveShippingMethod');
    }

    /**
     * Returns the URL of the place order form
     *
     * @return string
     */
    public function getPlaceOrderUrl(): string
    {
        return $this->getUrl('payone_cp/express/placeOrder');
    }

    /**
     * Returns the URL of the cart
     *
     * @return string
     */
    public function getCartUrl(): string
    {
        return $this->getUrl('checkout/cart');
    }
}
