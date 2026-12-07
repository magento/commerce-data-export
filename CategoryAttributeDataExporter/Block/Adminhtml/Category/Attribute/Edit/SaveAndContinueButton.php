<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Block\Adminhtml\Category\Attribute\Edit;

/**
 * Save the category attribute and return to its edit form.
 */
class SaveAndContinueButton extends SaveButton
{
    /**
     * @inheritdoc
     */
    public function getButtonData(): array
    {
        $data = parent::getButtonData();
        $data['label'] = __('Save and Continue Edit');
        $data['class'] = 'save';
        $data['sort_order'] = 100;
        $data['data_attribute']['mage-init']['buttonAdapter']['actions'][0]['params'] = [true, ['back' => 1]];
        return $data;
    }
}
