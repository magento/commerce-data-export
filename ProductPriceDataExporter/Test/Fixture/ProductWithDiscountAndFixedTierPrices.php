<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ProductPriceDataExporter\Test\Fixture;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\Data\ProductTierPriceExtensionFactory;
use Magento\Catalog\Api\Data\ProductTierPriceInterface;
use Magento\Catalog\Api\Data\ProductTierPriceInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Customer\Model\Group;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Store\Api\WebsiteRepositoryInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;

class ProductWithDiscountAndFixedTierPrices implements RevertibleDataFixtureInterface
{
    private const PRODUCT_SKU = 'simple_product_with_discount_and_fixed_tier_prices';

    public function __construct(
        private readonly ProductInterfaceFactory $productFactory,
        private readonly ProductTierPriceExtensionFactory $tierPriceExtensionFactory,
        private readonly ProductTierPriceInterfaceFactory $tierPriceFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly WebsiteRepositoryInterface $websiteRepository,
        private readonly ResourceConnection $resourceConnection,
        private readonly MetadataPool $metadataPool,
        private readonly Registry $registry
    ) {
    }

    public function apply(array $data = []): ?DataObject
    {
        $websiteId = (int)$this->websiteRepository->get('base')->getId();
        $tierPrices = [
            $this->createTierPrice($websiteId, 1, 172.1),
            $this->createTierPrice($websiteId, 10, 0, 5),
            $this->createTierPrice($websiteId, 20, 100),
            $this->createTierPrice($websiteId, 30, 0),
            $this->createTierPrice($websiteId, 40, 0, 100),
            $this->createTierPrice($websiteId, 50, 90, 25),
        ];

        $product = $this->productFactory->create();
        $product->setTypeId(Type::TYPE_SIMPLE)
            ->setAttributeSetId(4)
            ->setName('Simple Product With Discount And Fixed Tier Prices')
            ->setSku(self::PRODUCT_SKU)
            ->setPrice(200)
            ->setWebsiteIds([$websiteId])
            ->setStatus(Status::STATUS_ENABLED)
            ->setTierPrices($tierPrices);
        $product = $this->productRepository->save($product);

        $this->updateTierPriceValue((int)$product->getId(), $websiteId, 10, 0, 5);
        $this->updateTierPriceValue((int)$product->getId(), $websiteId, 50, 90, 25);

        return new DataObject(['sku' => self::PRODUCT_SKU]);
    }

    public function revert(DataObject $data): void
    {
        $this->registry->unregister('isSecureArea');
        $this->registry->register('isSecureArea', true);
        try {
            $product = $this->productRepository->get((string)$data->getData('sku'), false, null, true);
            $this->productRepository->delete($product);
        } catch (NoSuchEntityException) {
            // Product was already removed.
        } finally {
            $this->registry->unregister('isSecureArea');
            $this->registry->register('isSecureArea', false);
        }
    }

    private function createTierPrice(
        int $websiteId,
        int $quantity,
        float $value,
        ?float $percentage = null
    ): ProductTierPriceInterface {
        $tierPrice = $this->tierPriceFactory->create([
            'data' => [
                'customer_group_id' => Group::NOT_LOGGED_IN_ID,
                'qty' => $quantity,
                'value' => $value,
                'percentage_value' => null,
            ],
        ]);
        $extensionAttributes = $this->tierPriceExtensionFactory->create()->setWebsiteId($websiteId);
        if ($percentage !== null) {
            $extensionAttributes->setPercentageValue($percentage);
        }

        return $tierPrice->setExtensionAttributes($extensionAttributes);
    }

    private function updateTierPriceValue(
        int $productId,
        int $websiteId,
        int $quantity,
        float $value,
        float $percentage
    ): void {
        $metadata = $this->metadataPool->getMetadata(ProductInterface::class);
        $this->resourceConnection->getConnection()->update(
            $this->resourceConnection->getTableName('catalog_product_entity_tier_price'),
            ['value' => $value, 'percentage_value' => $percentage],
            [
                $metadata->getLinkField() . ' = ?' => $productId,
                'customer_group_id = ?' => Group::NOT_LOGGED_IN_ID,
                'qty = ?' => $quantity,
                'website_id = ?' => $websiteId,
            ]
        );
    }
}
