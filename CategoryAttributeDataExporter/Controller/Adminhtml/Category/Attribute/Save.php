<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as CategoryAttribute;
use Magento\CategoryAttributeDataExporter\Controller\Adminhtml\Category\Attribute;
use Magento\CategoryAttributeDataExporter\Model\Category\Attribute\Source\DataType;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Backend\Datetime as DatetimeBackend;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Model\Entity\Attribute\SetFactory as AttributeSetFactory;
use Magento\Eav\Model\Entity\Attribute\Source\Boolean as BooleanSource;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;

/**
 * Create or update user-defined category attribute (label and data type only)
 */
class Save extends Attribute implements HttpPostActionInterface
{
    private const CODE_PATTERN = '/^[a-z][a-z_0-9]{0,59}$/';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param AttributeFactory $attributeFactory
     * @param EavConfig $eavConfig
     * @param DataType $dataType
     * @param AttributeSetFactory $attributeSetFactory
     */
    public function __construct(
        Context $context,
        PageFactory $resultPageFactory,
        AttributeFactory $attributeFactory,
        EavConfig $eavConfig,
        private readonly DataType $dataType,
        private readonly AttributeSetFactory $attributeSetFactory
    ) {
        parent::__construct($context, $resultPageFactory, $attributeFactory, $eavConfig);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $data = $this->getRequest()->getPostValue();
        if (!$data) {
            return $result->setPath('*/*/');
        }

        $attributeId = (int)($data['attribute_id'] ?? 0);
        try {
            if ($attributeId) {
                $attribute = $this->loadAttribute($attributeId);
                if (!$attribute) {
                    throw new LocalizedException(__('This attribute no longer exists.'));
                }
                $attribute->setFrontendLabel($this->getLabel($data));
            } else {
                $attribute = $this->createAttribute($data);
            }
            $attribute->save();
            $this->messageManager->addSuccessMessage(__('You saved the category attribute.'));
            $this->_getSession()->setAttributeData(false);

            if ($this->getRequest()->getParam('back')) {
                return $result->setPath('*/*/edit', ['attribute_id' => $attribute->getId()]);
            }
            return $result->setPath('*/*/');
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->_getSession()->setAttributeData($data);
            return $result->setPath('*/*/edit', $attributeId ? ['attribute_id' => $attributeId] : []);
        }
    }

    /**
     * Build a new attribute from the submitted data
     *
     * @param array $data
     * @return CategoryAttribute
     * @throws LocalizedException
     */
    private function createAttribute(array $data): CategoryAttribute
    {
        $code = trim((string)($data['attribute_code'] ?? ''));
        if (!preg_match(self::CODE_PATTERN, $code)) {
            throw new LocalizedException(
                __('Attribute code is invalid. Use only lowercase letters, numbers and underscores, '
                    . 'starting with a letter (maximum 60 characters).')
            );
        }

        $frontendInput = (string)($data['frontend_input'] ?? '');
        $backendType = $this->dataType->getBackendType($frontendInput);
        if ($backendType === null) {
            throw new LocalizedException(__('Please select a valid data type.'));
        }

        $entityType = $this->eavConfig->getEntityType(Category::ENTITY);
        if ($this->eavConfig->getAttribute($entityType->getId(), $code)->getId()) {
            throw new LocalizedException(__('An attribute with code "%1" already exists.', $code));
        }

        $attributeSetId = (int)$entityType->getDefaultAttributeSetId();
        $attribute = $this->attributeFactory->create();
        $attribute->setData([
            'attribute_code' => $code,
            'entity_type_id' => (int)$entityType->getId(),
            'attribute_set_id' => $attributeSetId,
            'attribute_group_id' => $this->getDefaultGroupId($attributeSetId),
            'frontend_label' => $this->getLabel($data),
            'frontend_input' => $frontendInput,
            'backend_type' => $backendType,
            'is_global' => ScopedAttributeInterface::SCOPE_STORE,
            'is_user_defined' => 1,
            'is_visible' => 1,
            'is_required' => 0,
            'is_unique' => 0,
        ]);
        if ($frontendInput === DataType::TYPE_BOOLEAN) {
            $attribute->setSourceModel(BooleanSource::class);
        } elseif ($frontendInput === DataType::TYPE_DATE) {
            $attribute->setBackendModel(DatetimeBackend::class);
        }
        return $attribute;
    }

    /**
     * Get submitted attribute label
     *
     * @param array $data
     * @return string
     * @throws LocalizedException
     */
    private function getLabel(array $data): string
    {
        $label = trim((string)($data['frontend_label'] ?? ''));
        if ($label === '') {
            throw new LocalizedException(__('Default Label is required.'));
        }
        return $label;
    }

    /**
     * Get default attribute group of the attribute set
     *
     * @param int $attributeSetId
     * @return int
     */
    private function getDefaultGroupId(int $attributeSetId): int
    {
        $set = $this->attributeSetFactory->create();
        $set->load($attributeSetId);
        return (int)$set->getDefaultGroupId();
    }
}
