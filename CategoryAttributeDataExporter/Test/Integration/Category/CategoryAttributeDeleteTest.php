<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Test\Integration\Category;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute as CatalogEavAttribute;
use Magento\Catalog\Model\ResourceModel\Attribute as AttributeResource;
use Magento\CatalogDataExporter\Model\Eav\AttributeDeleteResync;
use Magento\CategoryAttributeDataExporter\Test\Fixture\CategoryColorAttribute as CategoryColorAttributeFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Verifies that deleting a category attribute schedules a partial reindex for categories that
 * were using it, via Magento\CategoryAttributeDataExporter\Plugin\Eav\Attribute\CategoryAttributeDelete.
 *
 * @magentoAppArea adminhtml
 */
class CategoryAttributeDeleteTest extends AbstractCategoryAttributeValueTestCase
{
    private const ATTRIBUTE_CODE = CategoryColorAttributeFixture::ATTRIBUTE_CODE;

    /**
     * After the attribute is deleted, categories that carried it must be scheduled for partial
     * reindex, so the deleted attribute no longer appears in their feed row.
     */
    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    public function testCategoryFeedReflectsAttributeDeletion(): void
    {
        $blueCategoryId = CategoryColorAttributeFixture::BLUE_CATEGORY_ID;

        // Sanity check: the attribute value is present before deletion.
        $item = $this->findCategoryEntry($blueCategoryId, 'default');
        $this->assertNotEmpty($item, 'No feed entry for the fixture category before attribute deletion.');
        $this->assertNotNull(
            $this->getAttributeValues($item, self::ATTRIBUTE_CODE),
            sprintf('%s entry missing in feedData.attributes before deletion.', self::ATTRIBUTE_CODE)
        );

        $objectManager = Bootstrap::getObjectManager();

        /** @var CatalogEavAttribute $attribute */
        $attribute = $objectManager->create(CatalogEavAttribute::class);
        $attribute->loadByCode('catalog_category', self::ATTRIBUTE_CODE);
        $this->assertNotEmpty($attribute->getId(), self::ATTRIBUTE_CODE . ' attribute must exist.');

        $attribute->delete();

        $this->runMviewCron();

        $item = $this->findCategoryEntry($blueCategoryId, 'default');
        $this->assertNotEmpty($item, 'Category feed row must still exist after attribute deletion.');
        $this->assertNull(
            $this->getAttributeValues($item, self::ATTRIBUTE_CODE),
            sprintf(
                '%s must no longer appear in feedData.attributes after the attribute is deleted.',
                self::ATTRIBUTE_CODE
            )
        );
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    public function testCronBeforeDeletionCannotConsumeTheDeletionNotification(): void
    {
        $attribute = $this->loadAttribute();
        $version = $this->getChangelogVersion();
        $this->getResync()->executeDelete($attribute, function () use ($attribute, $version) {
            self::assertSame([], $this->getChangelogEntriesAfter($version));
            $this->runMviewCron();
            self::assertSame(['blue'], $this->getAttributeValues(
                $this->findCategoryEntry(CategoryColorAttributeFixture::BLUE_CATEGORY_ID, 'default'),
                self::ATTRIBUTE_CODE
            ));
            Bootstrap::getObjectManager()->get(AttributeResource::class)->delete($attribute);
            return $attribute;
        });

        self::assertNotEmpty($this->getChangelogEntriesAfter($version));
        $this->runMviewCron();
        self::assertNull($this->getAttributeValues(
            $this->findCategoryEntry(CategoryColorAttributeFixture::BLUE_CATEGORY_ID, 'default'),
            self::ATTRIBUTE_CODE
        ));
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    #[DataProvider('transactionOutcomes')]
    public function testNotificationWaitsForOuterCommit(bool $commit): void
    {
        $attribute = $this->loadAttribute();
        $connection = $attribute->getResource()->getConnection();
        $version = $this->getChangelogVersion();
        $connection->beginTransaction();
        try {
            $attribute->delete();
            self::assertSame([], $this->getChangelogEntriesAfter($version));
            if ($commit) {
                $connection->commit();
                self::assertNotEmpty($this->getChangelogEntriesAfter($version));
                self::assertEmpty($this->loadAttribute()->getId());
            } else {
                $connection->rollBack();
                // A later unrelated commit must not invoke a rolled-back deletion callback.
                $connection->beginTransaction();
                $connection->commit();
                self::assertSame([], $this->getChangelogEntriesAfter($version));
                self::assertNotEmpty($this->loadAttribute()->getId());
            }
        } finally {
            if ($connection->getTransactionLevel() > 0) {
                $connection->rollBack();
            }
        }
        $this->runMviewCron();
        $values = $this->getAttributeValues(
            $this->findCategoryEntry(CategoryColorAttributeFixture::BLUE_CATEGORY_ID, 'default'),
            self::ATTRIBUTE_CODE
        );
        self::assertSame($commit ? null : ['blue'], $values);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    public function testFailedDeletionDoesNotScheduleAnUpdate(): void
    {
        $attribute = $this->loadAttribute();
        $version = $this->getChangelogVersion();
        $failure = new \RuntimeException('Deletion failed.');
        try {
            $this->getResync()->executeDelete($attribute, static function () use ($failure) {
                throw $failure;
            });
            self::fail('The deletion exception must propagate.');
        } catch (\RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertSame([], $this->getChangelogEntriesAfter($version));
        self::assertNotEmpty($this->loadAttribute()->getId());
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    #[DataProvider('transactionOutcomes')]
    public function testLargeDeletionInvalidationWaitsForOuterCommit(bool $commit): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $indexer = $objectManager->get(IndexerRegistry::class)->get('catalog_data_exporter_categories');
        self::assertFalse($indexer->isInvalid());
        $metadataIndexer = $objectManager->get(IndexerRegistry::class)
            ->get('catalog_data_exporter_category_attributes');
        $originalStatus = $indexer->getStatus();
        $originalMetadataStatus = $metadataIndexer->getStatus();
        $attribute = $this->loadAttribute();
        $connection = $attribute->getResource()->getConnection();
        $resync = $objectManager->create(
            'Magento\CategoryAttributeDataExporter\Model\Eav\CategoryAttributeDeleteResync',
            ['maxEntitiesPerInsert' => 0]
        );
        $connection->beginTransaction();
        try {
            $resync->executeDelete($attribute, static function () use ($attribute) {
                Bootstrap::getObjectManager()->get(AttributeResource::class)->delete($attribute);
                return $attribute;
            });
            $indexer->getState()->loadByIndexer($indexer->getId());
            self::assertFalse($indexer->isInvalid());
            if ($commit) {
                $connection->commit();
            } else {
                $connection->rollBack();
            }
            $indexer->getState()->loadByIndexer($indexer->getId());
            self::assertSame($commit, $indexer->isInvalid());
        } finally {
            if ($connection->getTransactionLevel() > 0) {
                $connection->rollBack();
            }
            $indexer->getState()->setStatus($originalStatus)->save();
            $metadataIndexer->getState()->setStatus($originalMetadataStatus)->save();
        }
    }

    /**
     * @return array
     */
    public static function transactionOutcomes(): array
    {
        return ['commit' => [true], 'rollback' => [false]];
    }

    /**
     * @return CatalogEavAttribute
     */
    private function loadAttribute(): CatalogEavAttribute
    {
        return Bootstrap::getObjectManager()->create(CatalogEavAttribute::class)
            ->loadByCode('catalog_category', self::ATTRIBUTE_CODE);
    }

    /**
     * @return AttributeDeleteResync
     */
    private function getResync(): AttributeDeleteResync
    {
        return Bootstrap::getObjectManager()->get(
            'Magento\CategoryAttributeDataExporter\Model\Eav\CategoryAttributeDeleteResync'
        );
    }

    /**
     * @return int
     */
    private function getChangelogVersion(): int
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection('indexer');
        return (int)$connection->fetchOne(
            $connection->select()->from($resource->getTableName('cde_categories_feed_cl'), 'MAX(version_id)')
        );
    }

    /**
     * @param int $version
     * @return array
     */
    private function getChangelogEntriesAfter(int $version): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection('indexer');
        return $connection->fetchCol(
            $connection->select()->from($resource->getTableName('cde_categories_feed_cl'), 'entity_id')
                ->where('version_id > ?', $version)
                ->where('entity_id = ?', CategoryColorAttributeFixture::BLUE_CATEGORY_ID)
        );
    }
}
