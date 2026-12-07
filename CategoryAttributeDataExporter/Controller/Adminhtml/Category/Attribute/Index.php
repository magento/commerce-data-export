<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;

use Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;
use Magento\Framework\App\Action\HttpGetActionInterface;

/**
 * Category attributes grid
 */
class Index extends Attribute implements HttpGetActionInterface
{
    /**
     * @inheritdoc
     */
    public function execute()
    {
        return $this->createActionPage();
    }
}
