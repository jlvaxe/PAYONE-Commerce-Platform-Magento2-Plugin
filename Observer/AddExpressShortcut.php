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
namespace Payone\CommercePlatform\Observer;

use Magento\Catalog\Block\ShortcutButtons;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Payone\CommercePlatform\Block\Express\Button;
use Payone\CommercePlatform\Model\Method\PayPalExpress;

/**
 * Adds the PayPal Express button to the shortcut buttons of the cart (event shortcut_buttons_container)
 *
 * Not on the product page: PayPal Express is started for the existing cart. Whether the button is shown at all is
 * decided by the block (configuration, availability for the quote).
 */
class AddExpressShortcut implements ObserverInterface
{
    /**
     * Adds the button
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        if ($event->getData('is_catalog_product')) {
            return;
        }
        $container = $event->getData('container');
        if (!$container instanceof ShortcutButtons) {
            return;
        }

        $button = $container->getLayout()->createBlock(
            Button::class,
            '',
            ['data' => ['location' => PayPalExpress::LOCATION_CART]]
        );
        $container->addShortcut($button);
    }
}
