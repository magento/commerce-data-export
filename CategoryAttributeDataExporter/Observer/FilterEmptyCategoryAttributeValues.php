<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Observer;

use Magento\Catalog\Model\Category;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Avoid creating empty EAV values for new category attributes.
 */
class FilterEmptyCategoryAttributeValues implements ObserverInterface
{
    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        /** @var Category $category */
        $category = $observer->getEvent()->getCategory();
        $attributes = $category->getAttributes();
        $useDefaults = (array)$category->getData('use_default');

        foreach ($category->getData() as $attributeCode => $value) {
            $attribute = $attributes[$attributeCode] ?? null;
            // Existing values must reach EAV so its backend can delete them.
            if ($value !== ''
                || $category->getOrigData($attributeCode) !== null
                || (isset($useDefaults[$attributeCode]) && $useDefaults[$attributeCode] !== '1')
                || $attribute === null
                || (int)$attribute->getIsUserDefined() !== 1
                || (int)$attribute->getIsRequired() !== 0
            ) {
                continue;
            }

            $category->unsetData($attributeCode);
        }
    }
}
