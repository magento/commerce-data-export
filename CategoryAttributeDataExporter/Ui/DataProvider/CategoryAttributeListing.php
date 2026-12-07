<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Ui\DataProvider;

use Magento\Catalog\Model\ResourceModel\Category\Attribute\Collection;
use Magento\Catalog\Model\ResourceModel\Category\Attribute\CollectionFactory;
use Magento\Framework\Api\Filter;
use Magento\Ui\DataProvider\AbstractDataProvider;

/**
 * Data provider of the category attributes grid (user-defined attributes only)
 */
class CategoryAttributeListing extends AbstractDataProvider
{
    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param CollectionFactory $collectionFactory
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
        /** @var Collection $collection */
        $collection = $collectionFactory->create();
        $collection->addFieldToFilter('main_table.is_user_defined', 1);
        $this->collection = $collection;
    }

    /**
     * @inheritdoc
     */
    public function addFilter(Filter $filter)
    {
        // attribute_id exists in both joined tables
        if ($filter->getField() === 'attribute_id') {
            $filter->setField('main_table.attribute_id');
        }
        parent::addFilter($filter);
    }

    /**
     * @inheritdoc
     */
    public function addOrder($field, $direction)
    {
        if ($field === 'attribute_id') {
            $field = 'main_table.attribute_id';
        }
        parent::addOrder($field, $direction);
    }

    /**
     * @inheritdoc
     */
    public function getData()
    {
        $data = parent::getData();
        $data['items'] = array_values($data['items'] ?? []);
        return $data;
    }
}
