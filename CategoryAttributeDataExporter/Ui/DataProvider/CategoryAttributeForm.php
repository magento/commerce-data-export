<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Ui\DataProvider;

use Magento\Backend\Model\Session;
use Magento\Catalog\Model\ResourceModel\Category\Attribute\CollectionFactory;
use Magento\Framework\Api\Filter;
use Magento\Framework\App\RequestInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;

/**
 * Supplies editable category attribute data and restores failed submissions.
 */
class CategoryAttributeForm extends AbstractDataProvider
{
    /**
     * @var array|null
     */
    private ?array $loadedData = null;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param CollectionFactory $collectionFactory
     * @param RequestInterface $request
     * @param Session $session
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly RequestInterface $request,
        private readonly Session $session,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
        $this->collection = $collectionFactory->create();
        $this->collection->addFieldToFilter('main_table.is_user_defined', 1);
        $this->collection->addFieldToFilter(
            'main_table.attribute_id',
            (int)$this->request->getParam($this->requestFieldName)
        );
    }

    /**
     * @inheritdoc
     */
    public function addFilter(Filter $filter)
    {
        if ($filter->getField() === 'attribute_id') {
            $filter->setField('main_table.attribute_id');
        }
        parent::addFilter($filter);
    }

    /**
     * @inheritdoc
     */
    public function getData(): array
    {
        if ($this->loadedData !== null) {
            return $this->loadedData;
        }

        $attributeId = (int)$this->request->getParam($this->requestFieldName);
        $formData = $this->session->getAttributeData(true);
        $this->loadedData = [];
        if ($attributeId) {
            $attribute = $this->collection->getFirstItem();
            if (!$attribute->getId()) {
                return $this->loadedData;
            }
            $data = array_intersect_key(
                $attribute->getData(),
                array_flip(['attribute_id', 'attribute_code', 'frontend_label', 'frontend_input'])
            );
            if (is_array($formData) && (int)($formData['attribute_id'] ?? 0) === $attributeId) {
                $data['frontend_label'] = $formData['frontend_label'] ?? $data['frontend_label'];
            }
            $this->loadedData[$attributeId] = $data;
        } elseif (is_array($formData) && empty($formData['attribute_id'])) {
            $this->loadedData[''] = array_intersect_key(
                $formData,
                array_flip(['attribute_code', 'frontend_label', 'frontend_input'])
            );
        }

        return $this->loadedData;
    }

    /**
     * @inheritdoc
     */
    public function getMeta(): array
    {
        $meta = parent::getMeta();
        if ((int)$this->request->getParam($this->requestFieldName)) {
            foreach (['attribute_code', 'frontend_input'] as $field) {
                $meta['attribute_properties']['children'][$field]['arguments']['data']['config']['disabled'] = true;
            }
            $meta['attribute_properties']['children']['frontend_input']['arguments']['data']['config']['notice']
                = __('Data type cannot be changed after the attribute is created.');
        }
        return $meta;
    }
}
