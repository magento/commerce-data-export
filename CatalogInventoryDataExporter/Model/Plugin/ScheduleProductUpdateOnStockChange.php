<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogInventoryDataExporter\Model\Plugin;

use Magento\DataExporter\Model\Logging\CommerceDataExportLoggerInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Indexer\IndexerRegistry;

/**
 * Schedule partial product updates or invalidate the feed when too many products are affected.
 */
class ScheduleProductUpdateOnStockChange
{
    private const PRODUCTS_FEED_INDEXER = 'catalog_data_exporter_products';
    private const AFFECTED_PRODUCTS_THRESHOLD = 1000;

    /**
     * @param ResourceConnection $resourceConnection
     * @param IndexerRegistry $indexerRegistry
     * @param CommerceDataExportLoggerInterface $logger
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly CommerceDataExportLoggerInterface $logger
    ) {
    }

    /**
     * Schedule updates for products belonging to the affected websites.
     *
     * @param string[] $websiteCodes
     * @return void
     */
    public function execute(array $websiteCodes): void
    {
        if (!$websiteCodes) {
            return;
        }

        $indexer = $this->indexerRegistry->get(self::PRODUCTS_FEED_INDEXER);
        if (!$indexer->getView()->isEnabled()) {
            $indexer->invalidate();
            $this->logger->info(
                'Stock assignment change detected. Full resync scheduled because product feed is not in schedule mode'
            );
            return;
        }

        $connection = $this->resourceConnection->getConnection();
        $productIds = $this->getProductIdsSelect($websiteCodes);
        $countQuery = $connection->select()->from(
            ['products' => (clone $productIds)->limit(self::AFFECTED_PRODUCTS_THRESHOLD + 1)],
            [new Expression('COUNT(1)')]
        );
        $affectedProductCount = (int) $connection->fetchOne($countQuery);
        if ($affectedProductCount === 0) {
            return;
        }

        if ($affectedProductCount > self::AFFECTED_PRODUCTS_THRESHOLD) {
            $indexer->invalidate();
        } else {
            $changelog = $indexer->getView()->getChangelog();
            $connection->query($connection->insertFromSelect(
                $productIds,
                $this->resourceConnection->getTableName($changelog->getName()),
                [$changelog->getColumnName()]
            ));
        }

        $this->logger->info(sprintf(
            'Stock assignment change detected for websites "%s". %s.',
            implode(', ', $websiteCodes),
            $affectedProductCount > self::AFFECTED_PRODUCTS_THRESHOLD
                ? 'Full resync scheduled'
                : 'Partial resync scheduled'
        ));
    }

    /**
     * Select each affected product once, including products shared by websites.
     *
     * @param string[] $websiteCodes
     * @return Select
     */
    private function getProductIdsSelect(array $websiteCodes): Select
    {
        return $this->resourceConnection->getConnection()->select()
            ->distinct()
            ->from(
                ['product_website' => $this->resourceConnection->getTableName('catalog_product_website')],
                ['product_id']
            )
            ->join(
                ['website' => $this->resourceConnection->getTableName('store_website')],
                'website.website_id = product_website.website_id',
                []
            )
            ->where('website.code IN (?)', $websiteCodes);
    }
}
