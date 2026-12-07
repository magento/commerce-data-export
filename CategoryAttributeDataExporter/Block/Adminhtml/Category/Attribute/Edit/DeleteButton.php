<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Block\Adminhtml\Category\Attribute\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * Delete an existing attribute using Magento's POST confirmation dialog.
 */
class DeleteButton implements ButtonProviderInterface
{
    /**
     * @param Context $context
     */
    public function __construct(private readonly Context $context)
    {
    }

    /**
     * @inheritdoc
     */
    public function getButtonData(): array
    {
        $attributeId = (int)$this->context->getRequest()->getParam('attribute_id');
        if (!$attributeId) {
            return [];
        }

        $message = $this->context->getEscaper()->escapeJs(
            $this->context->getEscaper()->escapeHtml(__('Are you sure you want to delete this attribute?'))
        );
        $url = $this->context->getUrlBuilder()->getUrl('*/*/delete', ['attribute_id' => $attributeId]);
        return [
            'label' => __('Delete Attribute'),
            'class' => 'delete',
            'on_click' => "deleteConfirm('" . $message . "', '" . $url . "', {\"data\": {}})",
            'sort_order' => 20,
        ];
    }
}
