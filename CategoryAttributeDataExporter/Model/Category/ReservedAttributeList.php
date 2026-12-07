<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Model\Category;

use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;

/**
 * Reserved attribute codes for the catalog category entity.
 */
class ReservedAttributeList
{
    private array $reservedAttributes;

    /**
     * @param string $categoryModel
     * @param string[] $reservedAttributes
     * @param string[] $allowedAttributes
     */
    public function __construct(
        string $categoryModel,
        array $reservedAttributes = [],
        array $allowedAttributes = []
    ) {
        foreach (get_class_methods($categoryModel) as $method) {
            if (preg_match('/^get([A-Z]{1}.+)/', $method, $matches)) {
                $methodName = $matches[1];
                $reservedAttributes[] = strtolower(preg_replace('/(.)([A-Z])/', '$1_$2', $methodName));
            }
        }
        $this->reservedAttributes = array_diff($reservedAttributes, $allowedAttributes);
    }

    /**
     * Check whether an attribute code is reserved by the category model.
     */
    public function isReservedAttribute(AbstractAttribute $attribute): bool
    {
        return (bool)$attribute->getIsUserDefined()
            && in_array($attribute->getAttributeCode(), $this->reservedAttributes, true);
    }
}
