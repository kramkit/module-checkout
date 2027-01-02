<?php
declare(strict_types=1);

namespace KramKit\Checkout\Plugin;

use KramKit\Checkout\Model\AvailabilityFactory;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\RendererFactory;
use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\Result\Page;
use Psr\Log\LoggerInterface;

class Entry
{
    public function __construct(
        private readonly Config $config,
        private readonly AvailabilityFactory $availability,
        private readonly RendererFactory $rendererFactory,
        private readonly LoggerInterface $logger,
        private readonly CheckoutTitle $title,
        private readonly LayoutFactory $layouts
    ) {
    }

    public static function matches(Http $request): bool
    {
        return $request->isGet()
            && in_array(trim($request->getOriginalPathInfo(), '/'), ['checkout', 'checkout/index', 'checkout/index/index'], true)
            && $request->getParam('standard') !== '1';
    }

    /** Respect redirects, access checks and the store's configured checkout route. */
    public function afterDispatch(object $subject, mixed $result, RequestInterface $request): mixed
    {
        if (!$subject instanceof FrontControllerInterface || !$result instanceof Page || !$request instanceof Http
            || !self::matches($request) || !$this->config->isEnabled()) {
            return $result;
        }
        $deferred = $this->title->consume($result);
        try {
            $quote = $this->availability->create()->current();
            if ($quote) {
                // Do not attach the standalone block to the deferred page's layout builder.
                $arguments = $deferred ? ['layout' => $this->layouts->create()] : [];
                return $this->rendererFactory->create($arguments)->render($quote);
            }
        } catch (\Throwable $error) {
            $this->logger->error('Checkout view initialization failed.', ['type' => $error::class]);
        }
        if ($deferred) {
            $result->getConfig()->publicBuild();
        }
        return $result;
    }
}
