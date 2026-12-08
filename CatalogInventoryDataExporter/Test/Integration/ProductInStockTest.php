<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogInventoryDataExporter\Test\Integration;

use Magento\CatalogDataExporter\Test\Integration\AbstractProductTestHelper;
use Magento\CatalogInventory\Model\Stock\Item;
use Magento\CatalogInventoryDataExporter\Model\InventoryHelper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Indexer\Cron\UpdateMview;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\TestFramework\Helper\Bootstrap;

class ProductInStockTest extends AbstractProductTestHelper
{
    /**
     * Validate inStock status
     *
     * @magentoDbIsolation disabled
     * @magentoAppIsolation enabled
     * @magentoDataFixture Magento_CatalogInventoryDataExporter::Test/_files/setup_is_in_stock.php
     *
     * @return void
     * @throws NoSuchEntityException
     * @throws LocalizedException
     * @throws \Zend_Db_Statement_Exception
     * @throws \Throwable
     */
    public function testProductInStock() : void
    {
        $sku = 'simple5';
        $storeViewCode = 'default';

        $productId = $this->getProductId($sku);

        $this->changeInStockStatus($productId);

        $this->emulatePartialReindexBehavior([$productId]);
        $extractedProduct = $this->getExtractedProduct($sku, $storeViewCode);
        $this->validateProductInStock($extractedProduct);
    }

    /**
     * @magentoDbIsolation disabled
     * @magentoAppIsolation enabled
     * @magentoDataFixture Magento_CatalogInventoryDataExporter::Test/_files/setup_is_in_stock.php
     */
    public function testStockReassignmentUpdatesProductFeed(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager->get(InventoryHelper::class)->isMSIEnabled()) {
            $this->markTestSkipped('MSI is required to change website stock assignments.');
        }

        $stockRepository = $objectManager->get(StockRepositoryInterface::class);
        $defaultStockId = $objectManager->get(DefaultStockProviderInterface::class)->getId();
        $defaultStock = $stockRepository->get($defaultStockId);
        $defaultStockName = $defaultStock->getName();
        $originalChannels = $defaultStock->getExtensionAttributes()->getSalesChannels();
        $websiteCode = $this->storeManager->getWebsite(1)->getCode();
        $salesChannel = $objectManager->create(SalesChannelInterface::class);
        $salesChannel->setType(SalesChannelInterface::TYPE_WEBSITE);
        $salesChannel->setCode($websiteCode);
        $stock = $objectManager->create(StockInterface::class);
        $stock->setName('Products feed stock reassignment');
        $stockId = $stockRepository->save($stock);
        $wasScheduled = $this->indexer->isScheduled();
        $mviewCron = $objectManager->get(UpdateMview::class);

        try {
            $this->indexer->setScheduled(true);
            $mviewCron->execute();
            $product = $this->getExtractedProduct('simple5', 'default');
            $this->assertTrue($product['feedData']['inStock']);

            $stock = $stockRepository->get($stockId);
            $stock->getExtensionAttributes()->setSalesChannels([$salesChannel]);
            $stockRepository->save($stock);
            $mviewCron->execute();
            $product = $this->getExtractedProduct('simple5', 'default');
            $this->assertFalse($product['feedData']['inStock']);

            // Removing the website from a custom stock assigns it back to the default stock.
            $stock = $stockRepository->get($stockId);
            $stock->getExtensionAttributes()->setSalesChannels([]);
            $stockRepository->save($stock);
            $mviewCron->execute();
            $product = $this->getExtractedProduct('simple5', 'default');
            $this->assertTrue($product['feedData']['inStock']);

            $changelog = $this->indexer->getView()->getChangelog();
            $version = $changelog->getVersion();
            $stock = $stockRepository->get($defaultStockId);
            $stock->setName($stock->getName() . ' unchanged assignment');
            $stockRepository->save($stock);
            $this->assertSame($version, $changelog->getVersion(), 'Unchanged links must not schedule products.');
        } finally {
            $stock = $stockRepository->get($stockId);
            $stock->getExtensionAttributes()->setSalesChannels([]);
            $stockRepository->save($stock);
            $defaultStock = $stockRepository->get($defaultStockId);
            $defaultStock->getExtensionAttributes()->setSalesChannels($originalChannels);
            $defaultStock->setName($defaultStockName);
            $stockRepository->save($defaultStock);
            $stockRepository->deleteById($stockId);
            $this->indexer->setScheduled($wasScheduled);
        }
    }

    /**
     * Change inStock status of product
     *
     * @param int $productId
     * @return void
     * @throws \Exception
     */
    protected function changeInStockStatus(int $productId) : void
    {
        /** @var \Magento\CatalogInventory\Model\Stock\Item $stockItem */
        $stockItem = Bootstrap::getObjectManager()->create(Item::class);
        $stockItem->load($productId, 'product_id');
        $stockItem->setIsInStock(false);
        $stockItem->save();
    }

    /**
     * Validate inStock status of product in extracted product data
     *
     * @param array $extractedProduct
     * @return void
     */
    protected function validateProductInStock(array $extractedProduct) : void
    {
        $this->assertEquals(false, $extractedProduct['feedData']['inStock']);
    }
}
