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

namespace Payone\CommercePlatform\Test\Unit\Controller\Express;

use Magento\Checkout\Api\AgreementsValidatorInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Quote\Model\Quote;
use Payone\CommercePlatform\Controller\Express\PlaceOrder;
use Payone\CommercePlatform\Controller\Express\Returned;
use Payone\CommercePlatform\Controller\Express\Review;
use Payone\CommercePlatform\Controller\Express\SaveShippingMethod;
use Payone\CommercePlatform\Controller\Express\Start;
use Payone\CommercePlatform\Model\Express\Checkout;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The doubles of setUp() are shared by all tests, each test sets expectations only on those it checks
 */
#[AllowMockObjectsWithoutExpectations]
class ExpressControllersTest extends TestCase
{
    use MockCreationTrait;

    private Quote $quote;
    private Session&MockObject $session;
    private Checkout&MockObject $checkout;
    private Redirect&MockObject $redirect;
    private RedirectFactory $redirectFactory;
    private ManagerInterface&MockObject $messageManager;

    protected function setUp(): void
    {
        $this->quote = $this->createStub(Quote::class);
        $this->session = $this->createPartialMockWithReflection(Session::class, ['getQuote', 'getPayoneCpRedirectUrl']);
        $this->session->method('getQuote')->willReturn($this->quote);
        $this->checkout = $this->createMock(Checkout::class);
        $this->redirect = $this->createMock(Redirect::class);
        $this->redirectFactory = $this->createStub(RedirectFactory::class);
        $this->redirectFactory->method('create')->willReturn($this->redirect);
        $this->messageManager = $this->createMock(ManagerInterface::class);
    }

    private function expectRedirectPath(string $path): void
    {
        $this->redirect->expects($this->once())->method('setPath')->with($path)->willReturnSelf();
    }

    private function createRequest(array $params): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $params[$key] ?? $default
        );
        return $request;
    }

    public function testStartRedirectsToPayPal(): void
    {
        $this->checkout->expects($this->once())->method('start')->with($this->quote)
            ->willReturn('https://paypal.test/checkoutnow');
        $this->redirect->expects($this->once())->method('setUrl')->with('https://paypal.test/checkoutnow')->willReturnSelf();

        $controller = new Start($this->session, $this->checkout, $this->redirectFactory, $this->messageManager, $this->createStub(LoggerInterface::class));
        $this->assertSame($this->redirect, $controller->execute());
    }

    public function testStartErrorBackToCart(): void
    {
        $this->checkout->method('start')->willThrowException(new LocalizedException(__('Not available')));
        $this->messageManager->expects($this->once())->method('addErrorMessage')->with('Not available');
        $this->expectRedirectPath('checkout/cart');

        $controller = new Start($this->session, $this->checkout, $this->redirectFactory, $this->messageManager, $this->createStub(LoggerInterface::class));
        $controller->execute();
    }

    public function testStartUnexpectedErrorIsLogged(): void
    {
        $this->checkout->method('start')->willThrowException(new \RuntimeException('curl'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('critical');
        $this->messageManager->expects($this->once())->method('addErrorMessage');
        $this->expectRedirectPath('checkout/cart');

        (new Start($this->session, $this->checkout, $this->redirectFactory, $this->messageManager, $logger))->execute();
    }

    public function testReturnedApprovedToReview(): void
    {
        $this->checkout->method('returnFromPayPal')->willReturn(true);
        $this->expectRedirectPath('payone_cp/express/review');

        (new Returned($this->session, $this->checkout, $this->redirectFactory, $this->messageManager, $this->createStub(LoggerInterface::class)))->execute();
    }

    public function testReturnedCancelledToCart(): void
    {
        $this->checkout->method('returnFromPayPal')->willReturn(false);
        $this->messageManager->expects($this->once())->method('addNoticeMessage');
        $this->expectRedirectPath('checkout/cart');

        (new Returned($this->session, $this->checkout, $this->redirectFactory, $this->messageManager, $this->createStub(LoggerInterface::class)))->execute();
    }

    public function testReviewWithoutApprovalToCart(): void
    {
        $this->checkout->method('isApproved')->willReturn(false);
        $this->expectRedirectPath('checkout/cart');

        $controller = new Review($this->session, $this->checkout, $this->createStub(PageFactory::class), $this->redirectFactory, $this->messageManager);
        $this->assertSame($this->redirect, $controller->execute());
    }

    public function testReviewShowsThePage(): void
    {
        $session = $this->createPartialMockWithReflection(Session::class, ['getQuote']);
        $quote = $this->createStub(Quote::class);
        $quote->method('hasItems')->willReturn(true);
        $session->method('getQuote')->willReturn($quote);
        $this->checkout->method('isApproved')->with($quote)->willReturn(true);
        $title = $this->createMock(Title::class);
        $title->expects($this->once())->method('set');
        $config = $this->createStub(Config::class);
        $config->method('getTitle')->willReturn($title);
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($config);
        $pageFactory = $this->createStub(PageFactory::class);
        $pageFactory->method('create')->willReturn($page);

        $controller = new Review($session, $this->checkout, $pageFactory, $this->redirectFactory, $this->messageManager);
        $this->assertSame($page, $controller->execute());
    }

    public function testSaveShippingMethod(): void
    {
        $this->checkout->expects($this->once())->method('setShippingMethod')->with($this->quote, 'flatrate_flatrate');
        $this->expectRedirectPath('payone_cp/express/review');

        (new SaveShippingMethod(
            $this->createRequest(['shipping_method' => 'flatrate_flatrate']),
            $this->session,
            $this->checkout,
            $this->redirectFactory,
            $this->messageManager,
            $this->createStub(LoggerInterface::class)
        ))->execute();
    }

    private function createPlaceOrder(bool $agreementsValid = true): PlaceOrder
    {
        $validator = $this->createStub(AgreementsValidatorInterface::class);
        $validator->method('isValid')->willReturn($agreementsValid);
        return new PlaceOrder(
            $this->createRequest(['agreement' => ['1' => '1']]),
            $this->session,
            $this->checkout,
            $validator,
            $this->redirectFactory,
            $this->messageManager,
            $this->createStub(LoggerInterface::class)
        );
    }

    public function testPlaceOrderToStatusCheck(): void
    {
        $this->checkout->expects($this->once())->method('place')->with($this->quote);
        $this->session->method('getPayoneCpRedirectUrl')->willReturn(null);
        $this->expectRedirectPath('payone_cp/onepage/returned');

        $this->createPlaceOrder()->execute();
    }

    public function testPlaceOrderToRedirectOfPayone(): void
    {
        $this->checkout->expects($this->once())->method('place');
        $this->session->method('getPayoneCpRedirectUrl')->willReturn('https://payone.test/redirect');
        $this->redirect->expects($this->once())->method('setUrl')->with('https://payone.test/redirect')->willReturnSelf();

        $this->createPlaceOrder()->execute();
    }

    public function testPlaceOrderWithoutAgreementsBackToReview(): void
    {
        $this->checkout->expects($this->never())->method('place');
        $this->messageManager->expects($this->once())->method('addErrorMessage');
        $this->expectRedirectPath('payone_cp/express/review');

        $this->createPlaceOrder(false)->execute();
    }

    public function testPlaceOrderErrorBackToReview(): void
    {
        $this->checkout->method('place')->willThrowException(new LocalizedException(__('Declined')));
        $this->messageManager->expects($this->once())->method('addErrorMessage')->with('Declined');
        $this->expectRedirectPath('payone_cp/express/review');

        $this->createPlaceOrder()->execute();
    }
}
