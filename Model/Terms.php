<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\CheckoutAgreements\Api\CheckoutAgreementsListInterface;
use Magento\CheckoutAgreements\Model\AgreementModeOptions;
use Magento\CheckoutAgreements\Model\AgreementsProvider;
use Magento\CheckoutAgreements\Model\Api\SearchCriteria\ActiveStoreAgreementsFilter;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Terms
{
    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly CheckoutAgreementsListInterface $agreements,
        private readonly ActiveStoreAgreementsFilter $filter
    ) {
    }

    public function active(): array
    {
        if (!$this->scope->isSetFlag(AgreementsProvider::PATH_ENABLED, ScopeInterface::SCOPE_STORE)) {
            return [];
        }
        $list = [];
        foreach ($this->agreements->getList($this->filter->buildSearchCriteria()) as $agreement) {
            $list[(int)$agreement->getAgreementId()] = [
                'label' => (string)$agreement->getCheckboxText(),
                'content' => (string)$agreement->getContent(),
                'html' => (bool)$agreement->getIsHtml(),
                'manual' => (int)$agreement->getMode() === AgreementModeOptions::MODE_MANUAL,
            ];
        }
        return $list;
    }
}
