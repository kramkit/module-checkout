<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\CartEditor;
use KramKit\Checkout\Model\Config;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Checkout\Model\Cart;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use PHPUnit\Framework\TestCase;

class CartEditorTest extends TestCase
{
    public function testChildAndGiftItemsCannotBeEdited(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('editCart')->willReturn(true);
        $editor = new CartEditor($config, $this->createStub(Cart::class),
            $this->createStub(StockRegistryInterface::class), $this->createStub(ManagerInterface::class));
        $quote = $this->createStub(Quote::class);
        $item = $this->createStub(Item::class);
        $item->method('getData')->willReturnCallback(static fn ($key) => $key === 'kramkit_gift_id' ? 12 : null);
        self::assertFalse($editor->canEdit($quote, $item));
    }

    public function testInvalidItemCannotBeUpdated(): void
    {
        $cart = $this->createMock(Cart::class);
        $cart->expects(self::never())->method('save');
        $editor = new CartEditor($this->createStub(Config::class), $cart,
            $this->createStub(StockRegistryInterface::class), $this->createStub(ManagerInterface::class));
        $this->expectException(LocalizedException::class);
        $editor->update($this->createStub(Quote::class), 'quantity', ['item' => '0', 'qty' => ['0' => 0]]);
    }
    public function testZeroQuantityDoesNotRemoveItem(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('editCart')->willReturn(true);
        $item = $this->createStub(Item::class);
        $quote = $this->createStub(Quote::class);
        $quote->method('getItemById')->willReturn($item);
        $quote->method('getAllVisibleItems')->willReturn([$item]);
        $cart = $this->createMock(Cart::class);
        $cart->method('getQuote')->willReturn($quote);
        $cart->expects(self::never())->method('removeItem');
        $cart->expects(self::never())->method('save');
        $editor = new CartEditor($config, $cart, $this->createStub(StockRegistryInterface::class),
            $this->createStub(ManagerInterface::class));
        $this->expectException(LocalizedException::class);
        $editor->update($quote, 'quantity', ['item' => '1', 'qty' => ['1' => '0']]);
    }

    private function quantityFixture(): array
    {
        $config = $this->createStub(Config::class);
        $config->method('editCart')->willReturn(true);
        $items = [];
        foreach ([1 => 2, 2 => 3] as $id => $qty) {
            $item = (new \ReflectionClass(Item::class))->newInstanceWithoutConstructor();
            $item->setData(['item_id' => $id, 'qty' => $qty, 'product_id' => $id]);
            $item->setId($id);
            $items[$id] = $item;
        }
        $store = $this->createStub(\Magento\Store\Model\Store::class);
        $store->method('getWebsiteId')->willReturn(1);
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(42);
        $quote->method('getStore')->willReturn($store);
        $quote->method('getAllVisibleItems')->willReturn(array_values($items));
        $quote->method('getItemById')->willReturnCallback(static fn ($id) => $items[$id] ?? null);
        $cart = $this->createMock(Cart::class);
        $cart->method('getQuote')->willReturn($quote);
        $stock = $this->createStub(\Magento\CatalogInventory\Api\Data\StockItemInterface::class);
        $stock->method('getIsQtyDecimal')->willReturn(false);
        $stocks = $this->createStub(StockRegistryInterface::class);
        $stocks->method('getStockItem')->willReturn($stock);
        $messages = $this->createStub(ManagerInterface::class);
        $messages->method('getMessages')->willReturn(new \Magento\Framework\Message\Collection());
        return [new CartEditor($config, $cart, $stocks, $messages), $quote, $cart, $items];
    }

    public function testQuantityUpdateAppliesAllChangesInOneSave(): void
    {
        [$editor, $quote, $cart] = $this->quantityFixture();
        $changes = [1 => ['qty' => 4.0], 2 => ['qty' => 5.0]];
        $cart->expects(self::once())->method('suggestItemsQty')->with($changes)->willReturn($changes);
        $cart->expects(self::once())->method('updateItems')->with($changes)->willReturnSelf();
        $cart->expects(self::once())->method('save')->willReturnSelf();
        self::assertSame($quote, $editor->update($quote, 'quantity', ['item' => '1', 'qty' => [1 => '4', 2 => '5']]));
    }

    public function testUnchangedQuantitiesDoNotSave(): void
    {
        [$editor, $quote, $cart] = $this->quantityFixture();
        $cart->expects(self::never())->method('suggestItemsQty');
        $cart->expects(self::never())->method('updateItems');
        $cart->expects(self::never())->method('save');
        self::assertSame($quote, $editor->update($quote, 'quantity', ['item' => '1', 'qty' => [1 => '2', 2 => '3']]));
    }

    public function testEveryQuantityIsValidatedBeforeMutation(): void
    {
        foreach ([[1 => '4', 2 => '0'], [1 => '4', 2 => '1.5'], [1 => '4', 99 => '5'],
            [1 => '4', 2 => '1e2'], [1 => '4', 2 => ['5']]] as $quantities) {
            [$editor, $quote, $cart] = $this->quantityFixture();
            $cart->expects(self::never())->method('updateItems');
            $cart->expects(self::never())->method('save');
            try {
                $editor->update($quote, 'quantity', ['item' => '1', 'qty' => $quantities]);
                self::fail('Every posted quantity must be valid before updating the cart.');
            } catch (LocalizedException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    public function testGiftQuantityCannotBeChangedAlongsideEditableItem(): void
    {
        [$editor, $quote, $cart, $items] = $this->quantityFixture();
        $items[2]->setData('is_gift', true);
        $cart->expects(self::never())->method('updateItems');
        $cart->expects(self::never())->method('save');
        $this->expectException(LocalizedException::class);
        $editor->update($quote, 'quantity', ['item' => '1', 'qty' => [1 => '4', 2 => '5']]);
    }

    public function testIncrementAdjustmentRejectsWholeUpdate(): void
    {
        [$editor, $quote, $cart] = $this->quantityFixture();
        $cart->method('suggestItemsQty')->willReturn([1 => ['qty' => 4], 2 => ['qty' => 6]]);
        $cart->expects(self::never())->method('updateItems');
        $cart->expects(self::never())->method('save');
        $this->expectException(LocalizedException::class);
        $editor->update($quote, 'quantity', ['item' => '1', 'qty' => [1 => '4', 2 => '5']]);
    }

    public function testSaveFailureRestoresEveryChangedQuantity(): void
    {
        [$editor, $quote, $cart, $items] = $this->quantityFixture();
        $changes = [1 => ['qty' => 4.0], 2 => ['qty' => 5.0]];
        $cart->method('suggestItemsQty')->willReturn($changes);
        $cart->expects(self::once())->method('updateItems')->willReturnCallback(static function () use ($cart, $items) {
            $items[1]->setData('qty', 4);
            $items[2]->setData('qty', 5);
            return $cart;
        });
        $cart->expects(self::once())->method('save')->willThrowException(new \RuntimeException('Save failed'));
        try {
            $editor->update($quote, 'quantity', ['item' => '1', 'qty' => [1 => '4', 2 => '5']]);
            self::fail('Save failures must be propagated.');
        } catch (\RuntimeException $error) {
            self::assertSame('Save failed', $error->getMessage());
            self::assertSame(2, $items[1]->getQty());
            self::assertSame(3, $items[2]->getQty());
        }
    }

}
