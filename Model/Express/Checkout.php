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

namespace Payone\CommercePlatform\Model\Express;

use Magento\Checkout\Model\Session;
use Magento\Checkout\Model\Type\Onepage;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Directory\Model\RegionFactory;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\Command\CommandPoolInterface;
use Magento\Payment\Model\Checks\SpecificationFactory;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\QuoteManagement;
use Magento\Sales\Model\Order;
use Payone\CommercePlatform\Gateway\Request\PaymentIntent\CartBuilder;
use Payone\CommercePlatform\Model\Method\PayPalExpress;
use Payone\CommercePlatform\Model\Payone;

/**
 * PayPal Express checkout of a quote: payment intent, addresses from PayPal, shipping method and order placement
 *
 * The state is kept in the additional_information of the quote payment (PayPalExpress::KEY_*): the express checkout
 * is in progress while the quote has the PayPal Express method and a payment intent, approved after the customer
 * returned from PayPal with an address (PayPalExpress::KEY_APPROVED).
 */
class Checkout
{
    /**
     * Checks of the payment method before PayPal is started - the country is only known after PayPal
     */
    private const METHOD_CHECKS = [
        MethodInterface::CHECK_USE_FOR_CURRENCY,
        MethodInterface::CHECK_ORDER_TOTAL_MIN_MAX,
        MethodInterface::CHECK_ZERO_TOTAL,
    ];

    /**
     * @param CommandPoolInterface $commandPool PayoneCPServiceCommandPool
     * @param CartRepositoryInterface $quoteRepository
     * @param QuoteManagement $quoteManagement
     * @param Session $checkoutSession
     * @param SpecificationFactory $specificationFactory
     * @param RegionFactory $regionFactory
     * @param ManagerInterface $eventManager
     * @param UrlInterface $url
     * @param CartBuilder $cartBuilder
     */
    public function __construct(
        private readonly CommandPoolInterface $commandPool,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly QuoteManagement $quoteManagement,
        private readonly Session $checkoutSession,
        private readonly SpecificationFactory $specificationFactory,
        private readonly RegionFactory $regionFactory,
        private readonly ManagerInterface $eventManager,
        private readonly UrlInterface $url,
        private readonly CartBuilder $cartBuilder,
    ) {
    }

    /**
     * Returns if PayPal Express can be started for the quote: method active, items, currency and order total
     *
     * @param Quote $quote
     * @param PayPalExpress $method
     * @return bool
     */
    public function canStart(Quote $quote, PayPalExpress $method): bool
    {
        if (!$quote->getId() || !$quote->hasItems() || $quote->getHasError() || $quote->getIsMultiShipping()) {
            return false;
        }
        return $method->isAvailable($quote)
            && $this->specificationFactory->create(self::METHOD_CHECKS)->isApplicable($method, $quote);
    }

    /**
     * Starts PayPal Express: creates the payment intent and returns the URL of PayPal
     *
     * A payment intent of a previous attempt is replaced.
     *
     * @param Quote $quote
     * @return string
     * @throws LocalizedException
     */
    public function start(Quote $quote): string
    {
        if (!$quote->getId() || !$quote->hasItems() || $quote->getHasError()) {
            throw new LocalizedException(__('Your shopping cart is empty or contains errors.'));
        }
        if ($quote->getIsMultiShipping()) {
            throw new LocalizedException(__('PayPal Express is not available for orders to multiple addresses.'));
        }

        $quote->reserveOrderId();
        $payment = $quote->getPayment();
        $payment->setQuote($quote);
        $payment->importData(['method' => Payone::METHOD_PAYPAL_EXPRESS, 'checks' => self::METHOD_CHECKS]);
        $this->resetState($quote);

        try {
            $intent = $this->commandPool->get('create_payment_intent')->execute([
                'quote' => $quote,
                'return_url' => $this->url->getUrl('payone_cp/express/returned'),
            ])->get();
        } catch (CommandException $e) {
            throw new LocalizedException(__('PayPal Express could not be started. Please try again or choose another payment method.'), $e);
        }

        $output = $intent['paymentIntentOutput'] ?? [];
        $paymentIntentId = (string)($output['paymentIntentId'] ?? '');
        $redirectUrl = (string)($output['redirectPaymentMethodSpecificOutput']['redirectData']['redirectURL'] ?? '');
        if ($paymentIntentId === '' || $redirectUrl === '') {
            throw new LocalizedException(__('PayPal Express could not be started. Please try again or choose another payment method.'));
        }

        $payment->setAdditionalInformation(PayPalExpress::KEY_PAYMENT_INTENT_ID, $paymentIntentId);
        $payment->setAdditionalInformation(PayPalExpress::KEY_INTENT_PAYMENT_ID, (string)($output['paymentId'] ?? ''));
        $payment->setAdditionalInformation(PayPalExpress::KEY_INTENT_AMOUNT, $this->getAmountKey($quote));
        $this->quoteRepository->save($quote);

        return $redirectUrl;
    }

    /**
     * Customer returned from PayPal: takes email and addresses of the payment intent into the quote
     *
     * @param Quote $quote
     * @return bool false if the payment was not approved at PayPal (cancelled), the express state is reset then
     * @throws LocalizedException
     */
    public function returnFromPayPal(Quote $quote): bool
    {
        if (!$this->isStarted($quote)) {
            throw new LocalizedException(__('Your PayPal Express session has expired. Please start PayPal Express again.'));
        }

        try {
            $intent = $this->commandPool->get('get_payment_intent')->execute(['quote' => $quote])->get();
        } catch (CommandException $e) {
            throw new LocalizedException(__('The PayPal Express data could not be loaded. Please try again.'), $e);
        }

        $payment = $quote->getPayment();
        $paymentId = (string)($intent['paymentId'] ?? '');
        if ($paymentId !== '') {
            $payment->setAdditionalInformation(PayPalExpress::KEY_INTENT_PAYMENT_ID, $paymentId);
        }

        $payPal = $intent['redirectPaymentMethodSpecificOutput']['paymentProduct840SpecificOutput'] ?? [];
        $email = (string)($payPal['customerAccount']['emailAddress'] ?? '');
        if (empty($payPal['shippingAddress']) && empty($payPal['billingAddress']) && $email === '') {
            $this->cancel($quote);
            return false;
        }
        if ((string)$payment->getAdditionalInformation(PayPalExpress::KEY_INTENT_PAYMENT_ID) === '') {
            throw new LocalizedException(__('The PayPal Express data could not be loaded. Please try again.'));
        }

        $this->importAddresses($quote, $payPal);
        $payment->setAdditionalInformation(PayPalExpress::KEY_APPROVED, true);

        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        if (!$quote->isVirtual()) {
            $this->preselectShippingMethod($quote);
        }
        $this->quoteRepository->save($quote);
        return true;
    }

    /**
     * Sets the shipping method chosen on the review page
     *
     * @param Quote $quote
     * @param string $shippingMethod carrier_method
     * @return void
     * @throws LocalizedException
     */
    public function setShippingMethod(Quote $quote, string $shippingMethod): void
    {
        $this->assertApproved($quote);
        if ($quote->isVirtual()) {
            return;
        }

        $shippingAddress = $quote->getShippingAddress();
        $shippingAddress->setCollectShippingRates(true);
        $shippingAddress->collectShippingRates();
        if (!$shippingAddress->getShippingRateByCode($shippingMethod)) {
            throw new LocalizedException(__('The requested shipping method is not available.'));
        }
        $shippingAddress->setShippingMethod($shippingMethod);
        $shippingAddress->setCollectShippingRates(true);

        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        $this->quoteRepository->save($quote);
    }

    /**
     * Places the order with PayPal Express
     *
     * The payment intent is updated before if the order total changed since PayPal (e.g. shipping costs).
     * Like for the other redirect methods, the order stays in pending_payment until PAYONE authorizes the payment.
     *
     * @param Quote $quote
     * @return Order
     * @throws LocalizedException
     */
    public function place(Quote $quote): Order
    {
        $this->assertApproved($quote);
        if (!$quote->isVirtual() && !$quote->getShippingAddress()->getShippingMethod()) {
            throw new LocalizedException(__('Please choose a shipping method.'));
        }

        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        $this->updatePaymentIntent($quote);

        if (!$quote->getCustomerId()) {
            $this->prepareGuestQuote($quote);
        }
        $this->ignoreAddressValidation($quote);

        $this->eventManager->dispatch('checkout_submit_before', ['quote' => $quote]);
        $order = $this->quoteManagement->submit($quote);
        if (!$order instanceof Order) {
            throw new LocalizedException(
                __('A server error stopped your order from being placed. Please try to place your order again.')
            );
        }

        $this->checkoutSession->setLastQuoteId($quote->getId());
        $this->checkoutSession->setLastSuccessQuoteId($quote->getId());
        $this->checkoutSession->setLastOrderId($order->getId());
        $this->checkoutSession->setLastRealOrderId($order->getIncrementId());
        $this->checkoutSession->setLastOrderStatus($order->getStatus());
        $this->eventManager->dispatch('checkout_submit_all_after', ['order' => $order, 'quote' => $quote]);

        return $order;
    }

    /**
     * Ends PayPal Express without order (cancelled at PayPal or by the customer): removes the payment intent
     *
     * @param Quote $quote
     * @return void
     */
    public function cancel(Quote $quote): void
    {
        if ($quote->getPayment()->getMethod() !== Payone::METHOD_PAYPAL_EXPRESS) {
            return;
        }
        $this->resetState($quote);
        $quote->getPayment()->setMethod(null);
        $this->quoteRepository->save($quote);
    }

    /**
     * Returns if PayPal Express was started for the quote (payment intent created)
     *
     * @param Quote $quote
     * @return bool
     */
    public function isStarted(Quote $quote): bool
    {
        $payment = $quote->getPayment();
        return $payment->getMethod() === Payone::METHOD_PAYPAL_EXPRESS
            && (string)$payment->getAdditionalInformation(PayPalExpress::KEY_PAYMENT_INTENT_ID) !== '';
    }

    /**
     * Returns if the customer approved the payment at PayPal - the review page can be shown
     *
     * @param Quote $quote
     * @return bool
     */
    public function isApproved(Quote $quote): bool
    {
        return $this->isStarted($quote) && (bool)$quote->getPayment()->getAdditionalInformation(PayPalExpress::KEY_APPROVED);
    }

    /**
     * Throws an exception if the PayPal Express payment of the quote is not approved
     *
     * @param Quote $quote
     * @return void
     * @throws LocalizedException
     */
    private function assertApproved(Quote $quote): void
    {
        if (!$this->isApproved($quote)) {
            throw new LocalizedException(__('Your PayPal Express session has expired. Please start PayPal Express again.'));
        }
    }

    /**
     * Removes the payment intent and the approval of a previous PayPal Express attempt from the quote payment
     *
     * @param Quote $quote
     * @return void
     */
    private function resetState(Quote $quote): void
    {
        $payment = $quote->getPayment();
        $payment->unsAdditionalInformation(PayPalExpress::KEY_PAYMENT_INTENT_ID);
        $payment->unsAdditionalInformation(PayPalExpress::KEY_INTENT_PAYMENT_ID);
        $payment->unsAdditionalInformation(PayPalExpress::KEY_INTENT_AMOUNT);
        $payment->unsAdditionalInformation(PayPalExpress::KEY_APPROVED);
    }

    /**
     * Sends the current amount and cart to the payment intent if the amount changed since the last call
     *
     * @param Quote $quote
     * @return void
     * @throws LocalizedException
     */
    private function updatePaymentIntent(Quote $quote): void
    {
        $payment = $quote->getPayment();
        $amountKey = $this->getAmountKey($quote);
        if ($payment->getAdditionalInformation(PayPalExpress::KEY_INTENT_AMOUNT) === $amountKey) {
            return;
        }

        try {
            $this->commandPool->get('patch_payment_intent')->execute(['quote' => $quote]);
        } catch (CommandException $e) {
            throw new LocalizedException(__('The PayPal Express payment could not be updated. Please try again.'), $e);
        }
        $payment->setAdditionalInformation(PayPalExpress::KEY_INTENT_AMOUNT, $amountKey);
        $this->quoteRepository->save($quote);
    }

    /**
     * Returns amount and currency of the quote as compared with the payment intent, e.g. "12345 EUR"
     *
     * @param Quote $quote
     * @return string
     */
    private function getAmountKey(Quote $quote): string
    {
        $amountOfMoney = $this->cartBuilder->getAmountOfMoney($quote);
        return $amountOfMoney['amount'].' '.$amountOfMoney['currencyCode'];
    }

    /**
     * Takes email and addresses of the PayPal account into the quote
     *
     * The billing address of the intent has no name, it gets the name of the PayPal account. Without billing address
     * (depends on the PayPal account) the shipping address is used for both.
     *
     * @param Quote $quote
     * @param array $payPal paymentProduct840SpecificOutput of the payment intent
     * @return void
     */
    private function importAddresses(Quote $quote, array $payPal): void
    {
        $account = $payPal['customerAccount'] ?? [];
        $email = (string)($account['emailAddress'] ?? '');
        $shippingData = $payPal['shippingAddress'] ?? [];
        $billingData = $payPal['billingAddress'] ?? [];
        if (empty($billingData['countryCode'])) {
            $billingData = $shippingData;
        }

        $accountName = [
            'firstName' => (string)($account['firstName'] ?? ''),
            'surname' => (string)($account['surname'] ?? ''),
        ];
        if ($accountName['firstName'] === '' && $accountName['surname'] === '') {
            $accountName = $shippingData['name'] ?? [];
        }
        $shippingName = !empty($shippingData['name']) ? $shippingData['name'] : $accountName;

        if ($email === '') {
            $email = (string)($quote->getCustomerEmail() ?: $quote->getBillingAddress()->getEmail());
        }
        if (!$quote->getCustomerId()) {
            $quote->setCustomerEmail($email);
        }

        $billingAddress = $quote->getBillingAddress();
        $this->fillAddress($quote, $billingAddress, $billingData, $accountName, (string)($account['companyName'] ?? ''));
        $billingAddress->setEmail($email);

        if (!$quote->isVirtual()) {
            $shippingAddress = $quote->getShippingAddress();
            $this->fillAddress(
                $quote,
                $shippingAddress,
                !empty($shippingData['countryCode']) ? $shippingData : $billingData,
                $shippingName,
                (string)($shippingData['companyName'] ?? $account['companyName'] ?? '')
            );
            $shippingAddress->setEmail($email);
            $shippingAddress->setSameAsBilling(0);
            $shippingAddress->setCollectShippingRates(true);
        }
    }

    /**
     * Fills a quote address with a PAYONE address
     *
     * Magento has no fields for house number and additional info: street line 1 is "street house number", line 2 the
     * additional info. The address is not linked to the customer's address book.
     *
     * @param Quote $quote
     * @param Address $address
     * @param array $data PAYONE address: street, houseNumber, additionalInfo, zip, city, state, countryCode
     * @param array $name PAYONE name: firstName, surname, title
     * @param string $company
     * @return void
     */
    private function fillAddress(Quote $quote, Address $address, array $data, array $name, string $company): void
    {
        $street = [trim(($data['street'] ?? '').' '.($data['houseNumber'] ?? ''))];
        if (!empty($data['additionalInfo'])) {
            $street[] = (string)$data['additionalInfo'];
        }
        $countryId = strtoupper((string)($data['countryCode'] ?? ''));

        $address->setCustomerAddressId(null);
        $address->setSaveInAddressBook(0);
        if ($quote->getCustomerId()) {
            $address->setCustomerId($quote->getCustomerId());
        }
        $address->setPrefix(!empty($name['title']) ? (string)$name['title'] : null);
        $address->setFirstname((string)($name['firstName'] ?? ''));
        $address->setMiddlename(null);
        $address->setLastname((string)($name['surname'] ?? ''));
        $address->setCompany($company !== '' ? $company : null);
        $address->setStreet($street);
        $address->setPostcode((string)($data['zip'] ?? ''));
        $address->setCity((string)($data['city'] ?? ''));
        $address->setCountryId($countryId);
        $this->setRegion($address, (string)($data['state'] ?? ''), $countryId);
    }

    /**
     * Sets region id and name from the state code of PAYONE (ISO 3166-2 subdivision without country)
     *
     * @param Address $address
     * @param string $state
     * @param string $countryId
     * @return void
     */
    private function setRegion(Address $address, string $state, string $countryId): void
    {
        $address->setRegionId(null);
        $address->setRegion($state !== '' ? $state : null);
        if ($state === '' || $countryId === '') {
            return;
        }
        $region = $this->regionFactory->create();
        $region->loadByCode($state, $countryId);
        if ($region->getId()) {
            $address->setRegionId((int)$region->getId());
            $address->setRegion((string)$region->getName());
        }
    }

    /**
     * Keeps the chosen shipping method if it is still available for the PayPal address, otherwise the only
     * available one is chosen - with several the customer chooses on the review page
     *
     * @param Quote $quote
     * @return void
     */
    private function preselectShippingMethod(Quote $quote): void
    {
        $shippingAddress = $quote->getShippingAddress();
        $rates = [];
        foreach ($shippingAddress->getGroupedAllShippingRates() as $carrierRates) {
            foreach ($carrierRates as $rate) {
                if (!$rate->getErrorMessage()) {
                    $rates[] = (string)$rate->getCode();
                }
            }
        }

        $current = (string)$shippingAddress->getShippingMethod();
        if ($current !== '' && in_array($current, $rates, true)) {
            return;
        }
        $shippingAddress->setShippingMethod(count($rates) === 1 ? $rates[0] : null);
        $shippingAddress->setCollectShippingRates(true);
        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
    }

    /**
     * Guest order: customer data from the billing address (the email of PayPal is already set)
     *
     * @param Quote $quote
     * @return void
     */
    private function prepareGuestQuote(Quote $quote): void
    {
        $billingAddress = $quote->getBillingAddress();
        $quote->setCheckoutMethod(Onepage::METHOD_GUEST);
        $quote->setCustomerId(null);
        $quote->setCustomerEmail($quote->getCustomerEmail() ?: $billingAddress->getEmail());
        $quote->setCustomerFirstname($billingAddress->getFirstname());
        $quote->setCustomerLastname($billingAddress->getLastname());
        $quote->setCustomerIsGuest(true);
        $quote->setCustomerGroupId(GroupInterface::NOT_LOGGED_IN_ID);
    }

    /**
     * PayPal does not return all fields Magento requires (e.g. the phone number), the addresses are verified by PayPal
     *
     * @param Quote $quote
     * @return void
     */
    private function ignoreAddressValidation(Quote $quote): void
    {
        $quote->getBillingAddress()->setShouldIgnoreValidation(true);
        if (!$quote->isVirtual()) {
            $quote->getShippingAddress()->setShouldIgnoreValidation(true);
        }
    }
}
