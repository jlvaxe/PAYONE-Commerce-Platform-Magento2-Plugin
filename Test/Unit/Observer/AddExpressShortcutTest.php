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

namespace Payone\CommercePlatform\Test\Unit\Observer;

use Magento\Catalog\Block\ShortcutButtons;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\LayoutInterface;
use Payone\CommercePlatform\Block\Express\Button;
use Payone\CommercePlatform\Observer\AddExpressShortcut;
use PHPUnit\Framework\TestCase;

class AddExpressShortcutTest extends TestCase
{
    private function createObserver(array $eventData): Observer
    {
        return new Observer(['event' => new Event($eventData)]);
    }

    public function testAddsTheButtonToTheCart(): void
    {
        $button = $this->createStub(Button::class);
        $layout = $this->createMock(LayoutInterface::class);
        $layout->expects($this->once())->method('createBlock')
            ->with(Button::class, '', ['data' => ['location' => 'cart']])
            ->willReturn($button);
        $container = $this->createMock(ShortcutButtons::class);
        $container->method('getLayout')->willReturn($layout);
        $container->expects($this->once())->method('addShortcut')->with($button);

        (new AddExpressShortcut())->execute(
            $this->createObserver(['container' => $container, 'is_catalog_product' => false])
        );
    }

    public function testNotOnTheProductPage(): void
    {
        $container = $this->createMock(ShortcutButtons::class);
        $container->expects($this->never())->method('addShortcut');

        (new AddExpressShortcut())->execute(
            $this->createObserver(['container' => $container, 'is_catalog_product' => true])
        );
    }
}
