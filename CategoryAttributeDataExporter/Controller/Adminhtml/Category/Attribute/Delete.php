<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;

use Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;

/**
 * Delete user-defined category attribute
 */
class Delete extends Attribute implements HttpPostActionInterface
{
    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $attribute = $this->loadAttribute((int)$this->getRequest()->getParam('attribute_id'));
        if (!$attribute) {
            $this->messageManager->addErrorMessage(__('We can\'t find an attribute to delete.'));
            return $result->setPath('*/*/');
        }

        try {
            $attribute->delete();
            $this->messageManager->addSuccessMessage(__('You deleted the category attribute.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $result->setPath('*/*/edit', ['attribute_id' => $attribute->getId()]);
        }
        return $result->setPath('*/*/');
    }
}
