<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Model\Category;

use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Eav\Model\ReservedAttributeCheckerInterface;

/**
 * Adapter for the category reserved attribute list.
 */
class ReservedAttributeCheckerAdapter implements ReservedAttributeCheckerInterface
{
    public function __construct(
        private readonly ReservedAttributeList $reservedAttributeList
    ) {
    }

    /**
     * @inheritdoc
     */
    public function isReservedAttribute(AbstractAttribute $attribute): bool
    {
        return $this->reservedAttributeList->isReservedAttribute($attribute);
    }
}
