<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Plugin\Catalog\Category;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Category\DataProvider;
use Magento\Catalog\Model\ResourceModel\Category\Attribute\CollectionFactory;
use Magento\CategoryAttributeDataExporter\Model\Category\Attribute\Source\DataType;
use Magento\Eav\Model\Config as EavConfig;

/**
 * Adds user-defined category attributes to the "Custom Attributes" fieldset of the category edit form
 */
class DataProviderCustomAttributes
{
    public const FIELDSET = 'custom_attributes';

    /**
     * @param CollectionFactory $collectionFactory
     * @param EavConfig $eavConfig
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * Add custom attribute fields to the form meta
     *
     * @param DataProvider $subject
     * @param array $meta
     * @return array
     */
    public function afterPrepareMeta(DataProvider $subject, array $meta): array
    {
        $attributesMeta = $subject->getAttributesMeta($this->eavConfig->getEntityType(Category::ENTITY));

        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('main_table.is_user_defined', 1)
            ->addFieldToFilter('additional_table.is_visible', 1)
            ->setOrder('main_table.attribute_id', 'ASC');

        $sortOrder = 10;
        foreach ($collection as $attribute) {
            $code = $attribute->getAttributeCode();
            if (!isset($attributesMeta[$code])) {
                continue;
            }
            $config = $attributesMeta[$code];
            $config['sortOrder'] = $sortOrder;
            $sortOrder += 10;
            if ($attribute->getFrontendInput() === DataType::TYPE_BOOLEAN) {
                $config['formElement'] = 'select';
                $config['dataType'] = 'text';
                $config['caption'] = __('-- Please Select --');
            }
            $meta[self::FIELDSET]['children'][$code]['arguments']['data']['config'] = $config;
        }

        if (empty($meta[self::FIELDSET]['children'])) {
            $meta[self::FIELDSET]['arguments']['data']['config']['visible'] = false;
        }

        return $meta;
    }
}
