<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Model\Category\Attribute\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Data types supported for category attributes managed from the admin panel
 */
class DataType implements OptionSourceInterface
{
    public const TYPE_TEXT = 'text';
    public const TYPE_TEXTAREA = 'textarea';
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_DATE = 'date';

    /**
     * Frontend input => backend type
     */
    private const BACKEND_TYPES = [
        self::TYPE_TEXT => 'varchar',
        self::TYPE_TEXTAREA => 'text',
        self::TYPE_BOOLEAN => 'int',
        self::TYPE_DATE => 'datetime',
    ];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::TYPE_TEXT, 'label' => __('Text Field')],
            ['value' => self::TYPE_TEXTAREA, 'label' => __('Text Area')],
            ['value' => self::TYPE_BOOLEAN, 'label' => __('Yes/No')],
            ['value' => self::TYPE_DATE, 'label' => __('Date')],
        ];
    }

    /**
     * Get EAV backend type for the given frontend input
     *
     * @param string $frontendInput
     * @return string|null
     */
    public function getBackendType(string $frontendInput): ?string
    {
        return self::BACKEND_TYPES[$frontendInput] ?? null;
    }
}
