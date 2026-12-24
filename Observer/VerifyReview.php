<?php
declare(strict_types=1);

namespace KramKit\Checkout\Observer;

use KramKit\Checkout\Model\OrderExtras;
use KramKit\Checkout\Model\Review;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class VerifyReview implements ObserverInterface
{
    public function __construct(private readonly Review $review, private readonly OrderExtras $extras)
    {
    }

    public function execute(Observer $observer): void
    {
        $quote = $observer->getEvent()->getQuote();
        $extras = $this->review->verifyBeforeSubmit($quote);
        if ($extras !== null) {
            $this->extras->applyAtSubmit($quote, $extras);
        }
    }
}
