<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\SourceItemRepositoryInterface;
use Magento\InventoryInStorePickupApi\Api\Data\PickupLocationInterface;
use Magento\InventoryInStorePickupApi\Api\Data\SearchRequest\ProductInfoInterfaceFactory;
use Magento\InventoryInStorePickupApi\Api\Data\SearchRequestExtensionFactory;
use Magento\InventoryInStorePickupApi\Api\GetPickupLocationsInterface;
use Magento\InventoryInStorePickupApi\Model\SearchRequestBuilderInterfaceFactory;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\Quote\Model\Quote;

class PickupSearch
{
    public function __construct(
        private readonly SearchRequestBuilderInterfaceFactory $builders,
        private readonly SearchRequestExtensionFactory $extensions,
        private readonly ProductInfoInterfaceFactory $products,
        private readonly GetPickupLocationsInterface $locations,
        private readonly AddressForm $form,
        private readonly SourceItemRepositoryInterface $sources,
        private readonly SearchCriteriaBuilder $criteria
    ) {
    }

    public function find(Quote $quote): array
    {
        $required = [];
        foreach ($quote->getAllItems() as $item) {
            if ($item->getChildren() || $item->getIsVirtual() || !$item->getSku()) {
                continue;
            }
            $sku = (string)$item->getSku();
            $required[$sku] = ($required[$sku] ?? 0) + $item->getTotalQty();
        }
        if (!$required) {
            return [];
        }
        $productInfo = [];
        foreach (array_keys($required) as $sku) {
            $productInfo[] = $this->products->create(['sku' => (string)$sku]);
        }
        $extension = $this->extensions->create();
        $extension->setProductsInfo($productInfo);
        $website = $quote->getStore()->getWebsite()->getCode();
        $locations = [];
        $page = 1;
        do {
            $request = $this->builders->create()->setScopeType(SalesChannelInterface::TYPE_WEBSITE)
                ->setScopeCode($website)->setSearchRequestExtension($extension)
                ->setPageSize(100)->setCurrentPage($page)->create();
            $response = $this->locations->execute($request);
            $items = $response->getItems();
            foreach ($items as $item) {
                if ($this->hasAddress($item)) {
                    $locations[$item->getPickupLocationCode()] = $item;
                }
            }
        } while ($items && $page++ * 100 < $response->getTotalCount());

        if (!$locations) {
            return [];
        }
        // The location search matches SKUs only. Also check physical quantities at each source.
        $criteria = $this->criteria->addFilter(SourceItemInterface::SKU, array_keys($required), 'in')
            ->addFilter(SourceItemInterface::SOURCE_CODE, array_keys($locations), 'in')->create();
        $available = [];
        foreach ($this->sources->getList($criteria)->getItems() as $source) {
            if ($source->getStatus() === SourceItemInterface::STATUS_IN_STOCK
                && $source->getQuantity() >= $required[$source->getSku()]) {
                $available[$source->getSourceCode()][$source->getSku()] = true;
            }
        }
        return array_filter($locations, static fn ($location) =>
            !array_diff_key($required, $available[$location->getPickupLocationCode()] ?? []));
    }

    private function hasAddress(PickupLocationInterface $location): bool
    {
        $country = $location->getCountryId();
        return $country && $location->getStreet() && $location->getCity()
            && ($location->getPostcode() || in_array($country, $this->form->optionalPostcodes(), true))
            && ($location->getRegionId() || !in_array($country, $this->form->requiredRegions(), true));
    }
}
