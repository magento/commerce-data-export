<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogDataExporter\Model\Eav;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\DataExporter\Model\Indexer\FeedIndexMetadata;
use Magento\DataExporter\Model\Logging\CommerceDataExportLoggerInterface;
use Magento\DataExporter\Service\IndexInvalidationManager;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Store\Model\Store;

/**
 * MySQL trigger does not call in case of cascade deleting (by FK), as a result an entity is not
 * re-indexed when its attribute is deleted (attribute deleted from eav_attribute table directly)
 * @see https://bugs.mysql.com/bug.php?id=11472
 *
 * Schedules a reindex of entities affected by an attribute deletion, if the feed indexer mode is
 * set to "Update On Schedule". Since the operation is triggered from Admin UI we cannot allow a
 * long-running operation, so this works in 2 modes:
 * - invalidate the feed indexer if the amount of affected entities exceeds the configured threshold
 * - add affected entities to the changelog for partial reindex otherwise
 *
 * Affected IDs are captured before deletion removes the attribute values. Notifications are
 * published only after the deletion commits, so a concurrent cron cannot consume them too early.
 *
 * Entity specifics (entity interface, feed metadata, invalidation event name) are injected via
 * DI. Configured for products and categories via separate virtual types (see di.xml); the
 * concrete `Plugin\Eav\Attribute\*AttributeDelete` plugins each inject the matching configured
 * instance. The feed's main table and indexer id are read from the already-configured
 * `ProductFeedIndexMetadata`/`CategoryFeedIndexMetadata` instead of being duplicated here, and
 * the target EAV entity type code is derived from `entityInterface` via `MetadataPool`.
 */
class AttributeDeleteResync
{
    private const MAX_ENTITIES_FOR_INSERT = 10000;

    /**
     * @param ResourceConnection $resourceConnection
     * @param MetadataPool $metadataPool
     * @param IndexerRegistry $indexerRegistry
     * @param CommerceDataExportLoggerInterface $logger
     * @param IndexInvalidationManager $invalidationManager
     * @param EavConfig $eavConfig
     * @param FeedIndexMetadata $feedMetadata
     * @param string $entityInterface
     * @param string $invalidationEvent
     * @param int $maxEntitiesPerInsert
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly MetadataPool $metadataPool,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly CommerceDataExportLoggerInterface $logger,
        private readonly IndexInvalidationManager $invalidationManager,
        private readonly EavConfig $eavConfig,
        private readonly FeedIndexMetadata $feedMetadata,
        private readonly string $entityInterface,
        private readonly string $invalidationEvent,
        private readonly int $maxEntitiesPerInsert = self::MAX_ENTITIES_FOR_INSERT
    ) {
    }

    /**
     * Delete an attribute and schedule affected entities after the deletion commits.
     *
     * @param Attribute $attribute
     * @param callable $proceed
     * @return Attribute
     */
    public function executeDelete(Attribute $attribute, callable $proceed): Attribute
    {
        if (!$this->isTargetEntityAttribute($attribute) || $attribute->isStatic()) {
            return $proceed();
        }

        $indexer = $this->indexerRegistry->get((string) $this->feedMetadata->getIndexerId());
        if (!$indexer->isScheduled()) {
            return $proceed();
        }

        $resource = $attribute->getResource();
        $connection = $resource->getConnection();
        $attributeCode = (string)$attribute->getAttributeCode();
        $entityIds = [];
        try {
            $entityIds = $this->getAffectedEntityIds($attribute, $connection);
            $invalidate = count($entityIds) > $this->maxEntitiesPerInsert;
        } catch (\Throwable $e) {
            $this->logSchedulingError($attributeCode, $e);
            $invalidate = true;
        }

        $result = $proceed();
        if ($entityIds === [] && !$invalidate) {
            return $result;
        }

        $callback = function () use ($entityIds, $invalidate, $attributeCode): void {
            $this->scheduleResync($entityIds, $invalidate, $attributeCode);
        };
        if ($connection->getTransactionLevel() > 0) {
            $resource->addCommitCallback($callback);
        } else {
            $callback();
        }
        return $result;
    }

    /**
     * Capture a bounded list while the attribute values still exist.
     *
     * @param Attribute $attribute
     * @param AdapterInterface $connection
     * @return array
     * @throws \Exception
     */
    private function getAffectedEntityIds(Attribute $attribute, AdapterInterface $connection): array
    {
        $linkField = $this->metadataPool->getMetadata($this->entityInterface)->getLinkField();
        $query = $connection->select()
            ->distinct()
            ->from(['attribute' => $attribute->getBackendTable()], [])
            ->where('attribute.attribute_id=?', $attribute->getId())
            ->where('attribute.store_id=?', Store::DEFAULT_STORE_ID)
            ->joinInner(
                ['entity' => $this->resourceConnection->getTableName($this->feedMetadata->getSourceTableName())],
                \sprintf('attribute.%1$s = entity.%1$s', $linkField),
                ['entity.entity_id']
            )
            ->limit($this->maxEntitiesPerInsert + 1);
        return $connection->fetchCol($query);
    }

    /**
     * Publish captured IDs or invalidate the indexers only after successful commit.
     *
     * @param array $entityIds
     * @param bool $invalidate
     * @param string $attributeCode
     */
    private function scheduleResync(array $entityIds, bool $invalidate, string $attributeCode): void
    {
        try {
            if ($invalidate) {
                $this->invalidationManager->invalidate($this->invalidationEvent);
            } else {
                $indexer = $this->indexerRegistry->get((string)$this->feedMetadata->getIndexerId());
                $connection = $this->resourceConnection->getConnection('indexer');
                $connection->insertArray(
                    $this->resourceConnection->getTableName($indexer->getView()->getChangelog()->getName()),
                    ['entity_id'],
                    array_map(static fn ($entityId): array => [$entityId], $entityIds)
                );
            }
        } catch (\Throwable $e) {
            $this->logSchedulingError($attributeCode, $e);
        }
    }

    /**
     * Report a scheduling failure without hiding an exception from the deletion itself.
     *
     * @param string $attributeCode
     * @param \Throwable $exception
     */
    private function logSchedulingError(string $attributeCode, \Throwable $exception): void
    {
        $this->logger->error(
            sprintf(
                'CDE03-06 Feed sync scheduling error on attribute "%s" deletion. Run full resync. Error: %s',
                $attributeCode,
                $exception->getMessage()
            ),
            ['exception' => $exception]
        );
    }

    /**
     * Whether the attribute belongs to the configured target entity type.
     *
     * @param Attribute $attribute
     * @return bool
     */
    private function isTargetEntityAttribute(Attribute $attribute): bool
    {
        $entityTypeId = (int) $attribute->getEntityTypeId();
        if ($entityTypeId <= 0) {
            return false;
        }
        try {
            $entityTypeCode = $this->metadataPool->getMetadata($this->entityInterface)->getEavEntityType();
            $targetEntityTypeId = (int) $this->eavConfig->getEntityType($entityTypeCode)->getId();
        } catch (\Throwable) {
            return false;
        }
        return $entityTypeId === $targetEntityTypeId;
    }
}
