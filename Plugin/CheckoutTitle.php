<?php
declare(strict_types=1);

namespace KramKit\Checkout\Plugin;

use KramKit\Checkout\Model\Config;
use Magento\Checkout\Controller\Action;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;

/** Avoid building the native block tree just to set the checkout controller's page title. */
class CheckoutTitle
{
    private bool $armed = false;
    private ?PageConfig $observed = null;
    private ?Page $deferred = null;

    public function __construct(
        private readonly Config $config,
        private readonly Title $title
    ) {
    }

    public function aroundExecute(Action $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        $previous = [$this->armed, $this->observed];
        $this->observed = null;
        $this->deferred = null;
        try {
            $this->armed = $request instanceof Http
                && $request->getControllerName() === 'index'
                && $request->getActionName() === 'index'
                && Entry::matches($request)
                && $this->config->isEnabled()
                && $this->config->deferLayout();
            $result = $proceed();
            if ($this->observed && $result instanceof Page && $this->observed === $result->getConfig()) {
                $this->deferred = $result;
            }
            return $result;
        } finally {
            [$this->armed, $this->observed] = $previous;
        }
    }

    public function aroundGetTitle(PageConfig $subject, callable $proceed): Title
    {
        if (!$this->armed) {
            return $proceed();
        }
        // PageConfig normally builds the entire layout before returning this shared title.
        $this->armed = false;
        $this->observed = $subject;
        return $this->title;
    }

    public function consume(Page $page): bool
    {
        $deferred = $this->deferred;
        $this->deferred = null;
        return $deferred === $page;
    }
}
