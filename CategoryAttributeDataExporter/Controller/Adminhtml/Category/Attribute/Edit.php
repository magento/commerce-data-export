<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;

use Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

/**
 * Category attribute edit form
 */
class Edit extends Attribute implements HttpGetActionInterface
{
    /**
     * @inheritdoc
     */
    public function execute()
    {
        $attributeId = (int)$this->getRequest()->getParam('attribute_id');
        if ($attributeId) {
            $attribute = $this->loadAttribute($attributeId);
            if (!$attribute) {
                $this->messageManager->addErrorMessage(__('This attribute no longer exists.'));
                return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');
            }
        }

        $title = $attributeId ? __('Edit Category Attribute') : __('New Category Attribute');
        return $this->createActionPage($title);
    }
}
