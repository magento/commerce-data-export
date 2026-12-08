<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogInventoryDataExporter\Model\Plugin;

use Magento\DataExporter\Model\Logging\CommerceDataExportLoggerInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Model\ReplaceSalesChannelsForStockInterface;

/**
 * Schedule product feed updates only for websites whose stock assignment changes.
 */
class StockSalesChannelUpdate
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param ScheduleProductUpdateOnStockChange $productUpdateScheduler
     * @param CommerceDataExportLoggerInterface $logger
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ScheduleProductUpdateOnStockChange $productUpdateScheduler,
        private readonly CommerceDataExportLoggerInterface $logger
    ) {
    }

    /**
     * Compare website assignments around MSI link replacement.
     *
     * @param ReplaceSalesChannelsForStockInterface $subject
     * @param callable $proceed
     * @param SalesChannelInterface[] $salesChannels
     * @param int $stockId
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(
        ReplaceSalesChannelsForStockInterface $subject,
        callable $proceed,
        array $salesChannels,
        int $stockId
    ): void {
        $websiteCodes = [];
        foreach ($salesChannels as $salesChannel) {
            if ($salesChannel->getType() === SalesChannelInterface::TYPE_WEBSITE) {
                $websiteCodes[] = $salesChannel->getCode();
            }
        }
        $originalAssignments = $this->getWebsiteStockIds($stockId, $websiteCodes);

        $proceed($salesChannels, $stockId);

        try {
            $websiteCodes = array_unique(array_merge($websiteCodes, array_keys($originalAssignments)));
            $currentAssignments = $this->getWebsiteStockIds($stockId, $websiteCodes);
            $changedAssignments = array_diff_assoc($originalAssignments, $currentAssignments)
                + array_diff_assoc($currentAssignments, $originalAssignments);
            if ($changedAssignments) {
                $this->productUpdateScheduler->execute(array_keys($changedAssignments));
            }
        } catch (\Throwable $e) {
            $this->logger->error(
                sprintf(
                    'CDE03-30 Product sync scheduling error on stock "%s" assignment change. Run resync. Error: %s',
                    $stockId,
                    $e->getMessage()
                ),
                ['exception' => $e]
            );
        }
    }

    /**
     * Include both existing stock websites and websites being reassigned from another stock.
     *
     * @param int $stockId
     * @param string[] $websiteCodes
     * @return array
     */
    private function getWebsiteStockIds(int $stockId, array $websiteCodes): array
    {
        $connection = $this->resourceConnection->getConnection();
        $conditions = [$connection->quoteInto('stock_id = ?', $stockId)];
        if ($websiteCodes) {
            $conditions[] = $connection->quoteInto('code IN (?)', $websiteCodes);
        }
        $select = $connection->select()
            ->from(
                $this->resourceConnection->getTableName('inventory_stock_sales_channel'),
                ['code', 'stock_id']
            )
            ->where('type = ?', SalesChannelInterface::TYPE_WEBSITE)
            ->where(implode(' OR ', $conditions));

        return $connection->fetchPairs($select);
    }
}
