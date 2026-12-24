<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Checkout\Model\Cart;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;

class CartEditor
{
    public function __construct(
        private readonly Config $config,
        private readonly Cart $cart,
        private readonly StockRegistryInterface $stockRegistry,
        private readonly ManagerInterface $messages
    ) {
    }

    public function canEdit(Quote $quote, Item $item): bool
    {
        return $this->config->editCart((int)$quote->getStoreId())
            && !$item->getParentItemId()
            && !$item->getParentItem()
            && !$item->getData('kramkit_gift_id')
            && !$item->getOptionByCode('kramkit_gift')
            && !$item->getData('is_gift')
            && !$item->getData('is_qty_edit_disabled')
            && !in_array($item->getData('is_editable'), [false, 0, '0'], true);
    }

    public function update(Quote $quote, string $action, array $post): Quote
    {
        $id = $post['item'] ?? null;
        if (!is_scalar($id) || !preg_match('/^[1-9][0-9]*$/D', (string)$id)
            || !in_array($action, ['quantity', 'delete_item'], true)
            || (string)$quote->getId() !== (string)$this->cart->getQuote()->getId()) {
            throw new LocalizedException(__('Unable to update this cart item.'));
        }
        $item = $this->cart->getQuote()->getItemById((int)$id);
        if (!$item || !$this->canEdit($quote, $item)) {
            throw new LocalizedException(__('Unable to update this cart item.'));
        }
        if ($action === 'delete_item') {
            $this->cart->removeItem((int)$id)->save();
            return $this->cart->getQuote();
        }
        $quantities = $post['qty'] ?? null;
        if (!is_array($quantities) || !array_key_exists($id, $quantities)) {
            throw new LocalizedException(__('Enter a valid quantity greater than zero.'));
        }
        $visible = [];
        foreach ($this->cart->getQuote()->getAllVisibleItems() as $visibleItem) {
            $visible[(string)$visibleItem->getId()] = $visibleItem;
        }
        $data = [];
        $originals = [];
        foreach ($quantities as $itemId => $raw) {
            if (!preg_match('/^[1-9][0-9]*$/D', (string)$itemId)
                || (string)(int)$itemId !== (string)$itemId
                || !isset($visible[$itemId]) || !$this->canEdit($quote, $visible[$itemId])) {
                throw new LocalizedException(__('Unable to update this cart item.'));
            }
            if (!is_scalar($raw) || !preg_match('/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/D', (string)$raw)
                || !is_finite((float)$raw) || (float)$raw <= 0) {
                throw new LocalizedException(__('Enter a valid quantity greater than zero.'));
            }
            $qty = (float)$raw;
            $current = $visible[$itemId];
            if ($qty === (float)$current->getQty()) {
                continue;
            }
            $stock = $this->stockRegistry->getStockItem(
                (int)$current->getProductId(), (int)$quote->getStore()->getWebsiteId()
            );
            if (!$stock->getIsQtyDecimal() && floor($qty) !== $qty) {
                throw new LocalizedException(__('Enter a whole number for this item.'));
            }
            $data[(int)$itemId] = ['qty' => $qty];
            $originals[$itemId] = [$current, $current->getQty()];
        }
        if (!$data) {
            return $this->cart->getQuote();
        }
        $suggested = $this->cart->suggestItemsQty($data);
        foreach ($data as $itemId => $change) {
            if (!isset($suggested[$itemId]['qty'])
                || abs((float)$suggested[$itemId]['qty'] - $change['qty']) > 0.0000001) {
                throw new LocalizedException(__('Enter a quantity that meets the required increments.'));
            }
        }
        $before = count($this->messages->getMessages()->getItems());
        try {
            $this->cart->updateItems($data);
            foreach (array_slice($this->messages->getMessages()->getItems(), $before) as $message) {
                if (in_array($message->getType(), ['error', 'notice', 'warning'], true)) {
                    throw new LocalizedException(__('%1', $message->getText()));
                }
            }
            $this->cart->save();
        } catch (\Throwable $exception) {
            foreach ($originals as [$changedItem, $original]) {
                $changedItem->setData('qty', $original);
            }
            throw $exception;
        }
        return $this->cart->getQuote();
    }
}
