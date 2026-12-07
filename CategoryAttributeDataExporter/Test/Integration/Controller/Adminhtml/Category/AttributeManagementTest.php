<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CategoryAttributeDataExporter\Test\Integration\Controller\Adminhtml\Category;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\CategoryAttributeDataExporter\Test\Fixture\CategoryColorAttribute as CategoryColorAttributeFixture;
use Magento\DataExporter\Model\FeedInterface;
use Magento\DataExporter\Model\FeedPool;
use Magento\DataExporter\Test\Integration\DisablesFeedReadinessCheckers;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Indexer\Cron\UpdateMview;
use Magento\Indexer\Model\Indexer;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Verifies that category attributes managed through the admin controllers (create, edit label, delete)
 * and category values saved for them end up in the "categoryAttributes" and "categories" feeds
 * using scheduled indexers only (changelog drained by the mview cron, no manual reindex after the change).
 *
 * @magentoAppArea adminhtml
 */
#[DbIsolation(false)]
#[AppIsolation(true)]
class AttributeManagementTest extends AbstractBackendController
{
    use DisablesFeedReadinessCheckers;

    protected $resource = 'Magento_CategoryAttributeDataExporter::category_attributes';
    protected $uri = 'backend/catalog/category_attribute';

    private const ATTRIBUTE_CODE = 'admin_created_attr';
    private const STORE_VIEW = 'default';
    private const ATTRIBUTES_INDEXER = 'catalog_data_exporter_category_attributes';
    private const CATEGORIES_INDEXER = 'catalog_data_exporter_categories';
    private const INDEXERS = [self::ATTRIBUTES_INDEXER, self::CATEGORIES_INDEXER];

    /**
     * @var FeedInterface
     */
    private FeedInterface $attributesFeed;

    /**
     * @var FeedInterface
     */
    private FeedInterface $categoriesFeed;

    private array $scheduledModes = [];

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        self::disableFeedReadinessCheckers();
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->configure([
            'Magento\CategoryAttributeDataExporter\Model\Indexer\CategoryAttributeFeedIndexMetadata' => [
                'arguments' => ['persistExportedFeed' => true]
            ],
            'Magento\CatalogDataExporter\Model\Indexer\CategoryFeedIndexMetadata' => [
                'arguments' => ['persistExportedFeed' => true]
            ],
        ]);
        $feedPool = $objectManager->get(FeedPool::class);
        $this->attributesFeed = $feedPool->getFeed('categoryAttributes');
        $this->categoriesFeed = $feedPool->getFeed('categories');

        foreach (self::INDEXERS as $indexerId) {
            $indexer = $objectManager->create(Indexer::class)->load($indexerId);
            $this->scheduledModes[$indexerId] = $indexer->isScheduled();
            $indexer->reindexAll();
            $indexer->setScheduled(true);
        }
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $attribute = $objectManager->create(Attribute::class);
        $attribute->loadByCode(Category::ENTITY, self::ATTRIBUTE_CODE);
        if ($attribute->getId()) {
            $attribute->delete();
        }
        $objectManager->create(UpdateMview::class)->execute();
        foreach (self::INDEXERS as $indexerId) {
            $objectManager->create(Indexer::class)->load($indexerId)
                ->setScheduled($this->scheduledModes[$indexerId]);
        }
        $connection = $objectManager->get(\Magento\Framework\App\ResourceConnection::class)->getConnection();
        $connection->truncateTable($connection->getTableName('cde_category_attributes_feed'));
        $connection->truncateTable($connection->getTableName('cde_categories_feed'));
        parent::tearDown();
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    public function testCreateAttributeAndSaveCategoryValueSyncsFeeds(): void
    {
        $this->assertNull($this->findAttributeFeedRow(), 'Attribute must not be exported before creation.');

        $this->createAttribute('Admin Created', 'text');
        $this->runMviewCron();

        $row = $this->findAttributeFeedRow();
        $this->assertNotNull($row, 'Attribute created in admin must reach the categoryAttributes feed.');
        $this->assertSame('Admin Created', $row['label']);
        $this->assertSame('varchar', $row['dataType']);

        $this->saveCategoryValue('first value');
        $this->runMviewCron();
        $this->assertSame(['first value'], $this->getCategoryAttributeValues());

        $this->saveCategoryValue('second value');
        $this->runMviewCron();
        $this->assertSame(['second value'], $this->getCategoryAttributeValues());

        $this->saveCategoryValue('');
        $this->runMviewCron();
        $this->assertNull($this->getCategoryAttributeValues());
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    public function testEmptyCategoryAttributeWithoutExistingValueIsNotPersisted(): void
    {
        $this->createAttribute('Admin Created', 'text');
        $this->saveCategoryValue('');
        $this->runMviewCron();

        $this->assertNull($this->getCategoryAttributeValues());
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    public function testEditAttributeLabelSyncsFeed(): void
    {
        $this->createAttribute('Initial Label', 'text');
        $this->runMviewCron();
        $this->assertSame('Initial Label', $this->findAttributeFeedRow()['label'] ?? null);

        $attributeId = $this->loadAttribute()->getId();
        $this->postToController('save', [
            'attribute_id' => $attributeId,
            'frontend_label' => 'Updated Label',
        ]);
        $this->assertSessionMessages(
            $this->equalTo([(string)__('You saved the category attribute.')]),
            \Magento\Framework\Message\MessageInterface::TYPE_SUCCESS
        );
        $this->runMviewCron();

        $this->assertSame('Updated Label', $this->findAttributeFeedRow()['label'] ?? null);
    }

    #[DataFixture(CategoryColorAttributeFixture::class)]
    #[Config('commerce_data_export/feeds/categoryAttributes/batch_size', 1)]
    public function testBatchFlushDoesNotDeleteLiveAttribute(): void
    {
        $this->createAttribute('Initial Label', 'text');
        $this->runMviewCron();
        $this->assertLiveAttributeFeedRows('Initial Label');

        $this->postToController('save', [
            'attribute_id' => $this->loadAttribute()->getId(),
            'frontend_label' => 'Updated Label',
        ]);
        $this->runMviewCron();
        $this->assertLiveAttributeFeedRows('Updated Label');
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[DataFixture(CategoryColorAttributeFixture::class)]
    public function testDeleteAttributeSyncsFeeds(): void
    {
        $this->createAttribute('To Delete', 'text');
        $this->saveCategoryValue('value');
        $this->runMviewCron();
        $this->assertNotNull($this->findAttributeFeedRow());
        $this->assertSame(['value'], $this->getCategoryAttributeValues());

        $attributeId = $this->loadAttribute()->getId();
        $this->postToController('delete', ['attribute_id' => $attributeId]);
        $this->assertSessionMessages(
            $this->equalTo([(string)__('You deleted the category attribute.')]),
            \Magento\Framework\Message\MessageInterface::TYPE_SUCCESS
        );
        $this->assertEmpty($this->loadAttribute()->getId(), 'Attribute must be deleted.');
        $this->emulateCustomersBehaviorAfterDeleteAction();
        $this->runMviewCron();

        $this->assertNull($this->findAttributeFeedRow(), 'Deleted attribute must disappear from categoryAttributes.');
        $this->assertNull($this->getCategoryAttributeValues(), 'Deleted attribute must disappear from categories.');
    }

    /**
     * Wait one second before test execution after fixtures created.
     *
     * @return void
     */
    private function emulateCustomersBehaviorAfterDeleteAction(): void
    {
        // Avoid getFeed right after entity was created.
        // \Magento\DataExporter\Model\Query\RemovedEntitiesByModifiedAtQuery::getQuery
        sleep(1);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    public function testSystemAttributeCannotBeDeleted(): void
    {
        $attribute = Bootstrap::getObjectManager()->create(Attribute::class);
        $attribute->loadByCode(Category::ENTITY, 'name');

        $this->postToController('delete', ['attribute_id' => $attribute->getId()]);

        $attribute = Bootstrap::getObjectManager()->create(Attribute::class);
        $attribute->loadByCode(Category::ENTITY, 'name');
        $this->assertNotEmpty($attribute->getId(), 'System attribute must not be deletable via category attribute UI.');
    }

    #[DataProvider('reservedCategoryAttributeCodes')]
    public function testReservedAttributeCodeCannotBeCreated(string $code): void
    {
        $this->postToController('save', [
            'attribute_code' => $code,
            'frontend_label' => 'Reserved Attribute',
            'frontend_input' => 'text',
        ]);

        $this->assertSessionMessages(
            $this->callback(static function (array $messages) use ($code): bool {
                return count($messages) === 1
                    && str_contains($messages[0], $code)
                    && str_contains($messages[0], 'reserved by system');
            }),
            \Magento\Framework\Message\MessageInterface::TYPE_ERROR
        );

        $attribute = Bootstrap::getObjectManager()->create(Attribute::class);
        $attribute->loadByCode(Category::ENTITY, $code);
        $this->assertEmpty($attribute->getId(), sprintf('Reserved attribute "%s" must not be created.', $code));
    }

    public static function reservedCategoryAttributeCodes(): array
    {
        return [['store_id'], ['parent']];
    }

    /**
     * @param string $label
     * @param string $type
     */
    private function createAttribute(string $label, string $type): void
    {
        $this->postToController('save', [
            'attribute_code' => self::ATTRIBUTE_CODE,
            'frontend_label' => $label,
            'frontend_input' => $type,
        ]);
        $this->assertNotEmpty($this->loadAttribute()->getId(), 'Attribute must be created by the Save controller.');
    }

    /**
     * Dispatch a category attribute controller action as a POST request
     *
     * @param string $action
     * @param array $data
     */
    private function postToController(string $action, array $data): void
    {
        $this->resetRequest();
        $request = $this->getRequest();
        $data['form_key'] = Bootstrap::getObjectManager()->get(FormKey::class)->getFormKey();
        $request->setMethod(Http::METHOD_POST)->setPostValue($data);
        $uri = 'backend/catalog/category_attribute/' . $action;
        $request->setPathInfo($uri)->setActionName('');
        $this->dispatch($uri);
        Bootstrap::getObjectManager()->get(EavConfig::class)->clear();
        $this->resetAttributeMetadataCache();
    }

    /**
     * @return Attribute
     */
    private function loadAttribute(): Attribute
    {
        $attribute = Bootstrap::getObjectManager()->create(Attribute::class);
        $attribute->loadByCode(Category::ENTITY, self::ATTRIBUTE_CODE);
        return $attribute;
    }

    /**
     * @param string $value
     */
    private function saveCategoryValue(string $value): void
    {
        $category = Bootstrap::getObjectManager()->create(Category::class);
        $category->setStoreId(0)->load(CategoryColorAttributeFixture::NO_ATTR_CATEGORY_ID);
        $category->setData(self::ATTRIBUTE_CODE, $value);
        Bootstrap::getObjectManager()->get(EventManagerInterface::class)->dispatch(
            'catalog_category_prepare_save',
            ['category' => $category, 'request' => $this->getRequest()]
        );
        $category->save();
    }

    /**
     * @return array|null
     */
    private function findAttributeFeedRow(): ?array
    {
        foreach ($this->attributesFeed->getFeedSince('1')['feed'] as $item) {
            if (($item['attributeCode'] ?? null) === self::ATTRIBUTE_CODE
                && ($item['storeViewCode'] ?? null) === self::STORE_VIEW
                && empty($item['deleted'])
            ) {
                return $item;
            }
        }
        return null;
    }

    private function assertLiveAttributeFeedRows(string $expectedLabel): void
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()->from($resource->getTableName('cde_category_attributes_feed'))
                ->where('source_entity_id = ?', $this->loadAttribute()->getId())
        );
        $this->assertCount(2, $rows, 'The attribute must be exported for both store views.');
        foreach ($rows as $row) {
            $this->assertSame(0, (int)$row['is_deleted'], 'Flushing a batch must not delete live attributes.');
            $this->assertSame($expectedLabel, json_decode($row['feed_data'], true, 512, JSON_THROW_ON_ERROR)['label']);
        }
    }

    /**
     * @return string[]|null null if category row has no such attribute
     */
    private function getCategoryAttributeValues(): ?array
    {
        foreach ($this->categoriesFeed->getFeedSince('1')['feed'] as $item) {
            if (($item['categoryId'] ?? null) == CategoryColorAttributeFixture::NO_ATTR_CATEGORY_ID
                && ($item['storeViewCode'] ?? null) === self::STORE_VIEW
                && empty($item['deleted'])
            ) {
                foreach ($item['attributes'] ?? [] as $entry) {
                    if (($entry['attributeCode'] ?? null) === self::ATTRIBUTE_CODE) {
                        return $entry['value'] ?? null;
                    }
                }
            }
        }
        return null;
    }

    private function runMviewCron(): void
    {
        Bootstrap::getObjectManager()->create(UpdateMview::class)->execute();
    }

    private function resetAttributeMetadataCache(): void
    {
        $provider = Bootstrap::getObjectManager()->get(
            'Magento\CategoryAttributeDataExporter\Model\Provider\EavAttributes\CategoryEavAttributeOptionValueResolver'
        );
        $prop = (new \ReflectionClass($provider))->getProperty('attributeMetadata');
        $prop->setValue($provider, null);

        $provider = Bootstrap::getObjectManager()->get(
            'Magento\CategoryAttributeDataExporter\Model\Provider\EavAttributes\CategoryCustomAttributesProvider'
        );
        $attributeQueryProp = (new \ReflectionClass($provider))->getProperty('attributeQuery');
        $attributeQuery = $attributeQueryProp->getValue($provider);
        $userDefinedAttributesProp = (new \ReflectionClass($attributeQuery))->getProperty('userDefinedAttributes');
        $userDefinedAttributesProp->setValue($attributeQuery, null);
    }
}
