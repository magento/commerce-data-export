<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Plugin\Eav\Attribute;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\CatalogDataExporter\Model\Eav\AttributeDeleteResync;

/**
 * Plugin that triggers {@see AttributeDeleteResync} (configured for categories via di.xml)
 * after an EAV attribute deletion commits, to keep the categories feed in sync.
 */
class CategoryAttributeDelete
{
    /**
     * @param AttributeDeleteResync $categoryAttributeDeleteResync
     */
    public function __construct(private readonly AttributeDeleteResync $categoryAttributeDeleteResync)
    {
    }

    /**
     * Capture affected categories and schedule their update after deletion commits.
     *
     * @param Attribute $attribute
     * @param callable $proceed
     * @return Attribute
     */
    public function aroundDelete(Attribute $attribute, callable $proceed): Attribute
    {
        return $this->categoryAttributeDeleteResync->executeDelete($attribute, $proceed);
    }
}
