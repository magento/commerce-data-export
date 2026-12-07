<?php
/**
 * Copyright 2024 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogDataExporter\Plugin\Eav\Attribute;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\CatalogDataExporter\Model\Eav\AttributeDeleteResync;

/**
 * Plugin that triggers {@see AttributeDeleteResync} (configured for products via di.xml) after
 * an EAV attribute deletion commits, to keep the products feed in sync.
 */
class ProductAttributeDelete
{
    /**
     * @param AttributeDeleteResync $productAttributeDeleteResync
     */
    public function __construct(private readonly AttributeDeleteResync $productAttributeDeleteResync)
    {
    }

    /**
     * Capture affected products and schedule their update after deletion commits.
     *
     * @param Attribute $attribute
     * @param callable $proceed
     * @return Attribute
     */
    public function aroundDelete(Attribute $attribute, callable $proceed): Attribute
    {
        return $this->productAttributeDeleteResync->executeDelete($attribute, $proceed);
    }
}
