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

use Magento\Catalog\Block\ShortcutInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\View\Element\Template;
use Magento\Payment\Helper\Data as PaymentHelper;
use Payone\CommercePlatform\Model\Express\Checkout;
use Payone\CommercePlatform\Model\Method\PayPalExpress;
use Payone\CommercePlatform\Model\Payone;

/**
 * PayPal Express button - in the cart (shortcut_buttons_container, Observer\AddExpressShortcut) and in the minicart
 * (layout default.xml)
 *
 * Data "location": PayPalExpress::LOCATION_* - the minicart is cached with the page, so there only the configuration
 * is checked and the template hides the button for an empty cart.
 */
class Button extends Template implements ShortcutInterface
{
    /**
     * @var string
     */
    protected $_template = 'Payone_CommercePlatform::express/button.phtml';

    /**
     * @param Template\Context $context
     * @param PaymentHelper $paymentHelper
     * @param Checkout $checkout
     * @param Session $checkoutSession
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        private readonly PaymentHelper $paymentHelper,
        private readonly Checkout $checkout,
        private readonly Session $checkoutSession,
        array $data = [],
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @inheritdoc
     */
    public function getAlias()
    {
        return 'payone_cp.express.button.'.$this->getLocation();
    }

    /**
     * Returns where the button is shown: PayPalExpress::LOCATION_*
     *
     * @return string
     */
    public function getLocation(): string
    {
        return (string)($this->getData('location') ?: PayPalExpress::LOCATION_CART);
    }

    /**
     * Returns if the button is shown in the minicart
     *
     * @return bool
     */
    public function isInMinicart(): bool
    {
        return $this->getLocation() === PayPalExpress::LOCATION_MINICART;
    }

    /**
     * Returns the URL that starts PayPal Express
     *
     * @return string
     */
    public function getStartUrl(): string
    {
        return $this->getUrl('payone_cp/express/start');
    }

    /**
     * Returns if the button is shown: enabled for the location, in the cart also available for the current quote
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        $method = $this->paymentHelper->getMethodInstance(Payone::METHOD_PAYPAL_EXPRESS);
        if (!$method instanceof PayPalExpress) {
            return false;
        }
        $storeId = $this->_storeManager->getStore()->getId();
        if (!$method->isShortcutEnabled($this->getLocation(), $storeId)) {
            return false;
        }
        if ($this->isInMinicart()) {
            return true;
        }
        return $this->checkout->canStart($this->checkoutSession->getQuote(), $method);
    }

    /**
     * Renders nothing if the button is not shown
     *
     * @return string
     */
    protected function _toHtml()
    {
        if (!$this->isEnabled()) {
            return '';
        }
        return parent::_toHtml();
    }
}
