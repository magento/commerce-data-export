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
 * Forward to the attribute edit form
 */
class NewAction extends Attribute implements HttpGetActionInterface
{
    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);
        return $result->forward('edit');
    }
}
