/**
 * PAYONE Commerce Platform Magento 2 Connector
 *
 * Copyright (c) 2026 PAYONE GmbH
 *
 * This source file is subject to the MIT License that is bundled
 * with this package in the file LICENSE.
 *
 * @category  Payone
 * @package   Payone_CommercePlatform_Magento2_Plugin
 * @author    FATCHIP GmbH <support@fatchip.de>
 * @copyright 2026 PAYONE GmbH
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://www.payone.de
 */
define(
    [
        'Payone_CommercePlatform/js/view/payment/method-renderer/base',
        'jquery',
        'Magento_Checkout/js/model/quote',
        'Magento_Checkout/js/model/payment/additional-validators',
        'Magento_Checkout/js/model/full-screen-loader',
        'mage/url',
        'mage/translate',
        'mage/cookies'
    ],
    function (Component, $, quote, additionalValidators, fullScreenLoader, url, $t) {
        'use strict';

        var sdkPromise = null;

        /**
         * Loads the PayPal JavaScript SDK once per page (parameters see Model\Method\PayPal::getFrontendConfig())
         *
         * @param {Object} config
         * @param {string} currency
         * @returns {Promise}
         */
        function loadSdk(config, currency) {
            if (sdkPromise === null) {
                sdkPromise = new Promise(function (resolve, reject) {
                    var params = {
                        'client-id': config.clientId,
                        'merchant-id': config.merchantId,
                        'currency': currency,
                        'intent': config.intent,
                        'locale': config.locale,
                        'commit': 'true',
                        'vault': 'false',
                        'components': 'buttons'
                    },
                        script = document.createElement('script');

                    if (config.enableFunding) {
                        params['enable-funding'] = config.enableFunding;
                    }
                    if (config.disableFunding) {
                        params['disable-funding'] = config.disableFunding;
                    }
                    script.src = 'https://www.paypal.com/sdk/js?' + $.param(params);
                    script.async = true;
                    script.onload = function () {
                        if (window.paypal && window.paypal.Buttons) {
                            resolve(window.paypal);
                        } else {
                            reject(new Error('PayPal SDK not available'));
                        }
                    };
                    script.onerror = function () {
                        sdkPromise = null;
                        reject(new Error('PayPal SDK could not be loaded'));
                    };
                    document.head.appendChild(script);
                });
            }
            return sdkPromise;
        }

        return Component.extend({
            defaults: {
                template: 'Payone_CommercePlatform/payment/paypal',
                sdkFailed: false
            },

            /**
             * One PayPal attempt: Magento order placed (createOrder), URL to continue after an error
             */
            orderPlaced: false,
            fallbackUrl: null,

            initObservable: function () {
                this._super().observe(['sdkFailed']);
                return this;
            },

            /**
             * PayPal buttons instead of "Place Order" (JavaScript SDK enabled and loaded)
             *
             * @returns {boolean}
             */
            useSdk: function () {
                return this.getFrontendConfigParam('sdk', false) === true && !this.sdkFailed();
            },

            getSdkContainerId: function () {
                return this.getCode() + '_sdk_buttons';
            },

            getData: function () {
                var data = this._super();

                if (data.additional_data === null || data.additional_data === undefined) {
                    data.additional_data = {};
                }
                data.additional_data.paypal_sdk = this.useSdk();
                return data;
            },

            getReturnedUrl: function () {
                return url.build('payone_cp/onepage/returned/');
            },

            /**
             * Renders the PayPal buttons into the container (afterRender of the template)
             *
             * @param {HTMLElement} element
             */
            renderSdkButtons: function (element) {
                var self = this;

                if (this.getFrontendConfigParam('sdk', false) !== true) {
                    return;
                }
                loadSdk(this.getFrontendConfig(), this.getCurrency()).then(function (paypal) {
                    return paypal.Buttons({
                        style: {layout: 'vertical', color: 'gold', shape: 'rect', label: 'paypal'},
                        onClick: self.onSdkClick.bind(self),
                        createOrder: self.createSdkOrder.bind(self),
                        onApprove: self.completeSdkOrder.bind(self),
                        onCancel: self.completeSdkOrder.bind(self),
                        onError: self.onSdkError.bind(self)
                    }).render(element);
                }).catch(function () {
                    // SDK not available (blocked, wrong client ID): place the order with the redirect to PayPal
                    self.sdkFailed(true);
                });
            },

            /**
             * Validation of the checkout before the popup opens
             *
             * @param {Object} data
             * @param {Object} actions
             * @returns {Promise}
             */
            onSdkClick: function (data, actions) {
                this.selectPaymentMethod();
                if (this.isPlaceOrderActionAllowed() && this.validate() && additionalValidators.validate()) {
                    return actions.resolve();
                }
                return actions.reject();
            },

            /**
             * Places the Magento order and returns the PayPal order id PAYONE created for it
             *
             * @returns {Promise<string>}
             */
            createSdkOrder: function () {
                var self = this;

                this.orderPlaced = false;
                this.fallbackUrl = null;
                this.isPlaceOrderActionAllowed(false);

                return new Promise(function (resolve, reject) {
                    self.getPlaceOrderDeferredObject().done(function () {
                        self.orderPlaced = true;
                        self.afterPlaceOrder();
                        $.ajax({
                            url: url.build('payone_cp/paypal/sdkOrder'),
                            type: 'POST',
                            dataType: 'json',
                            data: {form_key: $.mage.cookies.get('form_key')}
                        }).done(function (response) {
                            if (response && response.orderId) {
                                resolve(response.orderId);
                                return;
                            }
                            self.fallbackUrl = response && response.redirectUrl ? response.redirectUrl : self.getReturnedUrl();
                            reject(new Error('No PayPal order id'));
                        }).fail(function () {
                            self.fallbackUrl = self.getReturnedUrl();
                            reject(new Error('No PayPal order id'));
                        });
                    }).fail(function () {
                        self.isPlaceOrderActionAllowed(true);
                        reject(new Error('Order not placed'));
                    });
                });
            },

            /**
             * End of the popup (approved or cancelled): completes the order, then the payment status is checked
             *
             * @returns {Promise}
             */
            completeSdkOrder: function () {
                var self = this;

                if (!this.orderPlaced) {
                    this.isPlaceOrderActionAllowed(true);
                    return Promise.resolve();
                }
                fullScreenLoader.startLoader();
                return new Promise(function (resolve) {
                    $.ajax({
                        url: url.build('payone_cp/paypal/sdkComplete'),
                        type: 'POST',
                        dataType: 'json',
                        data: {form_key: $.mage.cookies.get('form_key')}
                    }).always(function (response) {
                        window.location.replace(
                            response && response.redirectUrl ? response.redirectUrl : self.getReturnedUrl()
                        );
                        resolve();
                    });
                });
            },

            /**
             * Error of the popup or of createSdkOrder
             */
            onSdkError: function () {
                if (this.fallbackUrl) {
                    fullScreenLoader.startLoader();
                    window.location.replace(this.fallbackUrl);
                    return;
                }
                if (this.orderPlaced) {
                    this.completeSdkOrder();
                    return;
                }
                this.isPlaceOrderActionAllowed(true);
                if (!this.messageContainer.hasMessages()) {
                    this.messageContainer.addErrorMessage({
                        message: $t('PayPal could not be started. Please try again or choose another payment method.')
                    });
                }
            }
        });
    }
);
