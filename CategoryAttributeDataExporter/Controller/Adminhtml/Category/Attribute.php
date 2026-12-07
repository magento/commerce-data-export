<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as CategoryAttribute;
use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\View\Result\PageFactory;

/**
 * Base class of the category attribute management controllers
 */
abstract class Attribute extends Action
{
    public const ADMIN_RESOURCE = 'Magento_CategoryAttributeDataExporter::category_attributes';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param AttributeFactory $attributeFactory
     * @param EavConfig $eavConfig
     */
    public function __construct(
        Context $context,
        protected readonly PageFactory $resultPageFactory,
        protected readonly AttributeFactory $attributeFactory,
        protected readonly EavConfig $eavConfig
    ) {
        parent::__construct($context);
    }

    /**
     * Create result page with common configuration
     *
     * @param \Magento\Framework\Phrase|null $title
     * @return Page
     */
    protected function createActionPage($title = null): Page
    {
        /** @var Page $resultPage */
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Magento_CategoryAttributeDataExporter::category_attributes');
        $resultPage->addBreadcrumb(__('Category Attributes'), __('Category Attributes'));
        $resultPage->getConfig()->getTitle()->prepend(__('Category Attributes'));
        if ($title) {
            $resultPage->addBreadcrumb($title, $title);
            $resultPage->getConfig()->getTitle()->prepend($title);
        }
        return $resultPage;
    }

    /**
     * Load user-defined category attribute by id; returns null if not found or not manageable
     *
     * @param int $attributeId
     * @return CategoryAttribute|null
     */
    protected function loadAttribute(int $attributeId): ?CategoryAttribute
    {
        $attribute = $this->attributeFactory->create();
        $attribute->load($attributeId);
        $entityTypeId = (int)$this->eavConfig->getEntityType(Category::ENTITY)->getId();
        if (!$attribute->getId()
            || (int)$attribute->getEntityTypeId() !== $entityTypeId
            || !$attribute->getIsUserDefined()
        ) {
            return null;
        }
        return $attribute;
    }
}
