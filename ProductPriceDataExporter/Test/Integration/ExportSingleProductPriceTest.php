<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ProductPriceDataExporter\Test\Integration;

use Magento\CatalogRule\Api\CatalogRuleRepositoryInterface;
use Magento\CatalogRule\Api\Data\RuleInterface;
use Magento\CatalogRule\Model\Indexer\Rule\RuleProductProcessor;
use Magento\CatalogRule\Model\ResourceModel\RuleFactory as ResourceRuleFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;
use Magento\Indexer\Model\Indexer;
use Magento\ProductPriceDataExporter\Model\Query\DateWebsiteProvider;
use Magento\ProductPriceDataExporter\Test\Fixture\ProductWithDiscountAndFixedTierPrices;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Check prices for single (non-complex) products
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation enabled
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 */
class ExportSingleProductPriceTest extends AbstractProductPriceTestHelper
{
    /**
     * @var CatalogRuleRepositoryInterface $catalogRuleRepository
     */
    private CatalogRuleRepositoryInterface $catalogRuleRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogRuleRepository = Bootstrap::getObjectManager()->get(CatalogRuleRepositoryInterface::class);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products.php
     * @param array $expectedSimpleProductPrices
     * @throws NoSuchEntityException
     * @dataProvider expectedSimpleProductPricesDataProvider
     */
    #[DataProvider('expectedSimpleProductPricesDataProvider')]
    public function testExportSimpleProductsPrices(array $expectedSimpleProductPrices): void
    {
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductPrices);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products.php
     * @param array $expectedSimpleProductPrices
     * @throws NoSuchEntityException
     * @dataProvider expectedSimpleProductPricesAfterDeleteDataProvider
     */
    #[DataProvider('expectedSimpleProductPricesAfterDeleteDataProvider')]
    public function testExportDeletedSimpleProductsPrices(array $expectedSimpleProductPrices): void
    {
        // Delete product with regular price
        $skuToDelete = 'simple_product_with_regular_price';
        $deletedProductId = $this->productRepository->get($skuToDelete)->getId();
        $this->deleteProduct($skuToDelete);

        $this->checkExportedDeletedItems([$deletedProductId]);
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductPrices);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products.php
     * @param array $expectedSimpleProductPrices
     * @throws CouldNotSaveException
     * @throws NoSuchEntityException
     * @throws InputException
     * @throws StateException
     * @dataProvider expectedSimpleProductPricesReplaceSkuDataProvider
     */
    #[DataProvider('expectedSimpleProductPricesReplaceSkuDataProvider')]
    public function testExportSimpleProductsPricesReplaceSku(array $expectedSimpleProductPrices): void
    {
        // Delete product with regular price
        $skuToReplace = 'simple_product_with_regular_price';
        $this->deleteProduct($skuToReplace);

        // Replace special price product with regular price product sku
        $productToChange = $this->productRepository->get('simple_product_with_special_price');
        $productToChange->setSku($skuToReplace);
        $this->productRepository->save($productToChange);
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductPrices);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products.php
     * @magentoDataFixture Magento/CatalogRule/_files/catalog_rule_25_customer_group_all.php
     * @param array $expectedSimpleProductPrices
     * @throws NoSuchEntityException
     * @dataProvider expectedSimpleProductPricesWithCatalogRuleDataProvider
     */
    #[DataProvider('expectedSimpleProductPricesWithCatalogRuleDataProvider')]
    public function testExportSimpleProductsWithCatalogPriceRulePrices(array $expectedSimpleProductPrices): void
    {
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductPrices);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products.php
     * @magentoDataFixture Magento/CatalogRule/_files/catalog_rule_25_customer_group_all.php
     * @param array $expectedSimpleProductPrices
     * @throws NoSuchEntityException
     * @throws CouldNotSaveException
     * @dataProvider expectedSimpleProductPricesWithCatalogRuleDisabledDataProvider
     */
    #[DataProvider('expectedSimpleProductPricesWithCatalogRuleDisabledDataProvider')]
    public function testExportSimpleProductsWithDisabledCatalogPriceRulePrices(array $expectedSimpleProductPrices): void
    {
        $ruleProductProcessor = Bootstrap::getObjectManager()->get(RuleProductProcessor::class);
        $rule = $this->getRuleByName('Test Catalog Rule With 25 Percent Off');
        $rule->setIsActive(0);
        $this->catalogRuleRepository->save($rule);
        $ruleProductProcessor->getIndexer()->reindexAll();
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductPrices);
    }

    /**
     * Catalog rule price must still be exported for a website whose local date differs from the
     * default scope date, when catalogrule_product_price holds only the default-scope date - the
     * state left by the indexer with useWebsiteTimezone=false (CatalogRuleStaging) after midnight
     * UTC for UTC-negative stores.
     *
     * The default scope timezone (Kiritimati, UTC+14) and the base store timezone (Pago_Pago,
     * UTC-11) are 25h apart, so the website-local date is always different from the default scope
     * date and the export has to fall back to the default scope date to find the rule price.
     *
     * getDefaultScopeDate() reads the timezone via store scope 0 (the admin store), so the
     * config fixture must also be applied to admin_store - a plain default-scope fixture only
     * patches the "default" config branch and leaves the admin store's cached value stale.
     *
     * @magentoConfigFixture general/locale/timezone Pacific/Kiritimati
     * @magentoConfigFixture admin_store general/locale/timezone Pacific/Kiritimati
     * @magentoConfigFixture default_store general/locale/timezone Pacific/Pago_Pago
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products.php
     * @magentoDataFixture Magento/CatalogRule/_files/catalog_rule_25_customer_group_all.php
     * @throws NoSuchEntityException
     */
    public function testExportCatalogRulePriceWhenWebsiteDateDiffersFromDefaultScope(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resourceConnection = $objectManager->get(ResourceConnection::class);
        $dateProvider = $objectManager->get(DateWebsiteProvider::class);

        $baseWebsiteId = (int)$this->websiteRepository->get('base')->getId();
        $defaultScopeDate = $dateProvider->getDefaultScopeDate();
        $websiteDate = $dateProvider->getWebsitesDate()[$baseWebsiteId] ?? null;

        // Guard the test premise: with a >24h timezone spread these must never be equal,
        // otherwise the default-scope fallback would not be exercised.
        self::assertNotSame(
            $defaultScopeDate,
            $websiteDate,
            'Website local date must differ from the default scope date for this test to be meaningful'
        );

        // Reproduce useWebsiteTimezone=false state: the rule price exists only under the
        // default-scope date, not under the base website's local date.
        $productId = (int)$this->productRepository->get('simple_product_with_regular_price')->getId();
        $connection = $resourceConnection->getConnection();
        $table = $resourceConnection->getTableName('catalogrule_product_price');
        $connection->delete($table, ['product_id = ?' => $productId]);
        $connection->insert($table, [
            'rule_date' => $defaultScopeDate,
            'customer_group_id' => 0,
            'product_id' => $productId,
            'rule_price' => self::getPriceForVersion(41.6625),
            'website_id' => $baseWebsiteId,
        ]);

        // Force the price feed to be rebuilt from the manipulated rule price table.
        $feedIndexer = $objectManager->create(Indexer::class);
        $feedIndexer->load('catalog_data_exporter_product_prices');
        $feedIndexer->invalidate();

        $this->checkExpectedItemsAreExportedInFeed([
            'simple_product_with_regular_price_base_0' => [
                'sku' => 'simple_product_with_regular_price',
                'type' => 'SIMPLE',
                'customerGroupCode' => '0',
                'websiteCode' => 'base',
                'regular' => 55.55,
                'discounts' => null,
                'deleted' => false
            ],
            'simple_product_with_regular_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                'sku' => 'simple_product_with_regular_price',
                'type' => 'SIMPLE',
                'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                'websiteCode' => 'base',
                'regular' => 55.55,
                'discounts' => [0 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(41.6625)]],
                'deleted' => false
            ],
            'simple_product_with_regular_price_test_0' => [
                'sku' => 'simple_product_with_regular_price',
                'type' => 'SIMPLE',
                'customerGroupCode' => '0',
                'websiteCode' => 'test',
                'regular' => 55.55,
                'discounts' => null,
                'deleted' => false
            ],
        ]);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/downloadable_products.php
     * @param array $expectedDownloadableProductPricesDataProvider
     * @throws NoSuchEntityException
     * @dataProvider expectedDownloadableProductPricesDataProvider
     */
    #[DataProvider('expectedDownloadableProductPricesDataProvider')]
    public function testExportDownloadableProductsPrices(array $expectedDownloadableProductPricesDataProvider): void
    {
        $this->checkExpectedItemsAreExportedInFeed($expectedDownloadableProductPricesDataProvider);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products_with_tier_prices.php
     * @param array $expectedSimpleProductWithTierPrices
     * @return void
     * @throws NoSuchEntityException
     * @dataProvider expectedSimpleProductWithTierPricesDataProvider
     */
    #[DataProvider('expectedSimpleProductWithTierPricesDataProvider')]
    public function testExportSimpleProductsWithTierPrices(array $expectedSimpleProductWithTierPrices): void
    {
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductWithTierPrices);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products_with_tier_and_group_prices.php
     * @param array $expectedSimpleProductWithGroupAndTierPrices
     * @return void
     * @throws NoSuchEntityException
     * @dataProvider expectedSimpleProductWithGroupAndTierPricesDataProvider
     */
    #[DataProvider('expectedSimpleProductWithGroupAndTierPricesDataProvider')]
    public function testExportSimpleProductsWithGroupedAndTierPrices(
        array $expectedSimpleProductWithGroupAndTierPrices
    ): void {
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductWithGroupAndTierPrices);
    }

    /**
     * @throws NoSuchEntityException
     */
    #[DataFixture(ProductWithDiscountAndFixedTierPrices::class)]
    public function testExportDiscountWithFixedTierPriceInSameCustomerGroup(): void
    {
        $this->checkExpectedItemsAreExportedInFeed([
            'simple_product_with_discount_and_fixed_tier_prices_base_0' => [
                'sku' => 'simple_product_with_discount_and_fixed_tier_prices',
                'type' => 'SIMPLE',
                'customerGroupCode' => '0',
                'websiteCode' => 'base',
                'regular' => 200,
                'discounts' => null,
                'deleted' => false,
            ],
            'simple_product_with_discount_and_fixed_tier_prices_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                'sku' => 'simple_product_with_discount_and_fixed_tier_prices',
                'type' => 'SIMPLE',
                'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                'websiteCode' => 'base',
                'regular' => 200,
                'discounts' => [['code' => 'group', 'price' => 172.1]],
                'tierPrices' => [
                    ['qty' => 10, 'percentage' => 5],
                    ['qty' => 20, 'price' => 100],
                    ['qty' => 30, 'price' => 0],
                    ['qty' => 40, 'percentage' => 100],
                    ['qty' => 50, 'percentage' => 25],
                ],
                'deleted' => false,
            ],
        ]);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products_with_tier_and_group_prices.php
     * @magentoDataFixture Magento/CatalogRule/_files/catalog_rule_25_customer_group_all.php
     * @param array $expectedSimpleProductWithGroupAndTierPricesAndCatalogRules
     * @return void
     * @throws NoSuchEntityException
     * @dataProvider expectedSimpleProductWithTierPricesAndCatalogRulesDataProvider
     */
    #[DataProvider('expectedSimpleProductWithTierPricesAndCatalogRulesDataProvider')]
    public function testExportSimpleProductsWithGroupedAndTierPricesAndCatalogRules(
        array $expectedSimpleProductWithGroupAndTierPricesAndCatalogRules
    ): void {
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductWithGroupAndTierPricesAndCatalogRules);
    }

    /**
     * @magentoDataFixture Magento_ProductPriceDataExporter::Test/_files/simple_products_with_tier_and_group_prices_on_all_websites.php
     * @magentoDataFixture Magento/CatalogRule/_files/catalog_rule_25_customer_group_all.php
     * @param array $expectedSimpleProductWithGroupAndTierPricesAndCatalogRules
     * @return void
     * @throws NoSuchEntityException
     * @dataProvider expectedSimpleProductWithTierPricesOnAllWebsitesAndCatalogRulesDataProvider
     */
    #[DataProvider('expectedSimpleProductWithTierPricesOnAllWebsitesAndCatalogRulesDataProvider')]
    public function testExportSimpleProductsWithGroupedAndTierPricesOnAllWebsitesAndCatalogRules(
        array $expectedSimpleProductWithGroupAndTierPricesAndCatalogRules
    ): void {
        $this->checkExpectedItemsAreExportedInFeed($expectedSimpleProductWithGroupAndTierPricesAndCatalogRules);
    }

    /**
     * @return \array[][]
     */
    public static function expectedSimpleProductPricesDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_regular_price_base_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false
                    ],
                    'simple_product_with_regular_price_test_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false
                    ],
                    'simple_product_with_special_price_base_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false,
                    ],
                    'simple_product_with_special_price_test_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false,
                    ],
                    'virtual_product_with_special_price_base_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'virtual_product_with_special_price_test_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_base_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'percentage' => 10]],
                        'deleted' => false                    ],
                    'simple_product_with_tier_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 15.15]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 13.13]],
                        'deleted' => false
                    ],
                ]
            ]
        ];
    }

    /**
     * @return \array[][]
     */
    public static function expectedSimpleProductPricesAfterDeleteDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_special_price_base_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false,
                    ],
                    'simple_product_with_special_price_test_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false,
                    ],
                    'virtual_product_with_special_price_base_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'virtual_product_with_special_price_test_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_base_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'percentage' => 10]],
                        'deleted' => false                    ],
                    'simple_product_with_tier_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 15.15]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 13.13]],
                        'deleted' => false
                    ],
                ]
            ]
        ];
    }

    /**
     * @return \array[][]
     */
    public static function expectedSimpleProductPricesReplaceSkuDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_special_price_base_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => true,
                    ],
                    'simple_product_with_special_price_test_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => true,
                    ],
                    'simple_product_with_regular_price_base_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false,
                    ],
                    'simple_product_with_regular_price_test_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false,
                    ]
                ]
            ]
        ];
    }

    /**
     * @return \array[][]
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public static function expectedSimpleProductPricesWithCatalogRuleDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_regular_price_base_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false
                    ],
                    'simple_product_with_regular_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 55.55,
                        'discounts' => [0 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(41.6625)]],
                        'deleted' => false
                    ],
                    'simple_product_with_regular_price_test_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false
                    ],
                    'simple_product_with_special_price_base_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'simple_product_with_special_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            0 => ['code' => 'special_price', 'price' => 55.55],
                            1 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(75.075)]
                        ],
                        'deleted' => false
                    ],
                    'simple_product_with_special_price_test_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'virtual_product_with_special_price_base_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'virtual_product_with_special_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            0 => ['code' => 'special_price', 'price' => 55.55],
                            1 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(75.075)]
                        ],
                        'deleted' => false
                    ],
                    'virtual_product_with_special_price_test_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_base_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'percentage' => 10]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            0 => ['code' => 'group', 'price' => 15.15],
                            1 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(75.075)]
                        ],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 13.13]],
                        'deleted' => false
                    ]
                ]
            ]
        ];
    }

    /**
     * @return \array[][]
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public static function expectedSimpleProductPricesWithCatalogRuleDisabledDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_regular_price_base_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false,
                    ],
                    'simple_product_with_regular_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 55.55,
                        'discounts' => [0 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(41.6625)]],
                        'deleted' => true,
                    ],
                    'simple_product_with_regular_price_test_0' => [
                        'sku' => 'simple_product_with_regular_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false
                    ],
                    'simple_product_with_special_price_base_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'simple_product_with_special_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            0 => ['code' => 'special_price', 'price' => 55.55],
                            1 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(75.075)]
                        ],
                        'deleted' => true
                    ],
                    'simple_product_with_special_price_test_0' => [
                        'sku' => 'simple_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'virtual_product_with_special_price_base_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'virtual_product_with_special_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            0 => ['code' => 'special_price', 'price' => 55.55],
                            1 => ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(75.075)]
                        ],
                        'deleted' => true
                    ],
                    'virtual_product_with_special_price_test_0' => [
                        'sku' => 'virtual_product_with_special_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_base_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'percentage' => 10]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            0 => ['code' => 'group', 'price' => 15.15]
                        ],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_0' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_price_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_price',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 13.13]],
                        'deleted' => false
                    ]
                ]
            ]
        ];
    }

    /**
     * @return array[]
     */
    public static function expectedDownloadableProductPricesDataProvider(): array
    {
        return [
            [
                [
                    'downloadable_product_with_regular_price_base_0' => [
                        'sku' => 'downloadable_product_with_regular_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false
                    ],
                    'downloadable_product_with_regular_price_test_0' => [
                        'sku' => 'downloadable_product_with_regular_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 55.55,
                        'discounts' => null,
                        'deleted' => false
                    ],
                    'downloadable_product_with_special_price_base_0' => [
                        'sku' => 'downloadable_product_with_special_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 150.15,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'downloadable_product_with_special_price_test_0' => [
                        'sku' => 'downloadable_product_with_special_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 150.15,
                        'discounts' => [0 => ['code' => 'special_price', 'price' => 55.55]],
                        'deleted' => false
                    ],
                    'downloadable_product_with_tier_price_base_0' => [
                        'sku' => 'downloadable_product_with_tier_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 150.15,
                        'discounts' => [0 => ['code' => 'group', 'price' => 16.16]],
                        'deleted' => false
                    ],
                    'downloadable_product_with_tier_price_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'downloadable_product_with_tier_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 150.15,
                        'discounts' => [0 => ['code' => 'group', 'price' => 15.15]],
                        'deleted' => false
                    ],
                    'downloadable_product_with_tier_price_test_0' => [
                        'sku' => 'downloadable_product_with_tier_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 150.15,
                        'discounts' => [0 => ['code' => 'group', 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'downloadable_product_with_tier_price_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'downloadable_product_with_tier_price',
                        'type' => 'DOWNLOADABLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 150.15,
                        'discounts' => [0 => ['code' => 'group', 'price' => 13.13]],
                        'deleted' => false
                    ],
                ]
            ]
        ];
    }

    /**
     * @return array[]
     */
    public static function expectedSimpleProductWithGroupAndTierPricesDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_tier_and_grouped_prices_base_0' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'percentage' => 10]],
                        'tierPrices' => [0 => ['qty' => 2, 'percentage' => 20]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            0 => ['code' => 'group', 'percentage' => 10]
                        ],
                        'tierPrices' => [
                            ['qty' => 2, 'percentage' => 20],
                            ['qty' => 3, 'price' => 15.15],
                            ['qty' => 4, 'price' => 14.15],
                        ],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_test_0' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 15.14]],
                        'tierPrices' => [0 => ['qty' => 2, 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [0 => ['code' => 'group', 'price' => 15.14]],
                        'tierPrices' => [
                            ['qty' => 2, 'price' => 14.14],
                            ['qty' => 3, 'price' => 13.13],
                            ['qty' => 4, 'price' => 12.13],
                        ],
                        'deleted' => false
                    ]
                ]
            ]
        ];
    }

    /**
     * @return array[]
     */
    public static function expectedSimpleProductWithTierPricesDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_tier_prices_base_0' => [
                        'sku' => 'simple_product_with_tier_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => null,
                        'tierPrices' => [0 => ['qty' => 2, 'percentage' => 20]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_prices_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => null,
                        'tierPrices' => [
                            ['qty' => 2, 'percentage' => 20],
                            ['qty' => 3, 'price' => 15.15],
                            ['qty' => 4, 'price' => 14.15],
                        ],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_prices_test_0' => [
                        'sku' => 'simple_product_with_tier_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => null,
                        'tierPrices' => [0 => ['qty' => 2, 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_prices_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => null,
                        'tierPrices' => [
                            ['qty' => 2, 'price' => 14.14],
                            ['qty' => 3, 'price' => 13.13],
                            ['qty' => 4, 'price' => 12.13],
                        ],
                        'deleted' => false
                    ]
                ]
            ]
        ];
    }

    /**
     * @return array[]
     */
    public static function expectedSimpleProductWithTierPricesAndCatalogRulesDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_tier_and_grouped_prices_base_0' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'percentage' => 10]
                        ],
                        'tierPrices' => [0 => ['qty' => 2, 'percentage' => 20]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'percentage' => 10],
                            ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(75.075)]
                        ],
                        'tierPrices' => [
                            ['qty' => 2, 'percentage' => 20],
                            ['qty' => 3, 'price' => 15.15],
                            ['qty' => 4, 'price' => 14.15],
                        ],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_test_0' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'price' => 15.14]
                        ],
                        'tierPrices' => [0 => ['qty' => 2, 'price' => 14.14]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'price' => 15.14]
                        ],
                        'tierPrices' => [
                            ['qty' => 2, 'price' => 14.14],
                            ['qty' => 3, 'price' => 13.13],
                            ['qty' => 4, 'price' => 12.13],
                        ],
                        'deleted' => false
                    ]
                ]
            ]
        ];
    }

    /**
     * @return array[]
     */
    public static function expectedSimpleProductWithTierPricesOnAllWebsitesAndCatalogRulesDataProvider(): array
    {
        return [
            [
                [
                    'simple_product_with_tier_and_grouped_prices_base_0' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'percentage' => 10]
                        ],
                        'tierPrices' => [0 => ['qty' => 2, 'percentage' => 20]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_base_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'base',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'percentage' => 10],
                            ['code' => 'catalog_rule', 'price' => self::getPriceForVersion(75.075)]
                        ],
                        'tierPrices' => [
                            ['qty' => 2, 'percentage' => 20],
                            ['qty' => 3, 'price' => 15.15],
                            ['qty' => 4, 'price' => 14.15],
                        ],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_test_0' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => '0',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'percentage' => 10]
                        ],
                        'tierPrices' => [0 => ['qty' => 2, 'percentage' => 20]],
                        'deleted' => false
                    ],
                    'simple_product_with_tier_and_grouped_prices_test_b6589fc6ab0dc82cf12099d1c2d40ab994e8410c' => [
                        'sku' => 'simple_product_with_tier_and_grouped_prices',
                        'type' => 'SIMPLE',
                        'customerGroupCode' => 'b6589fc6ab0dc82cf12099d1c2d40ab994e8410c',
                        'websiteCode' => 'test',
                        'regular' => 100.1,
                        'discounts' => [
                            ['code' => 'group', 'percentage' => 10]
                        ],
                        'tierPrices' => [
                            ['qty' => 2, 'percentage' => 20],
                            ['qty' => 3, 'price' => 15.15],
                            ['qty' => 4, 'price' => 14.15],
                        ],
                        'deleted' => false
                    ]
                ]
            ]
        ];
    }

    /**
     * Retrieve catalog rule by name from db.
     *
     * @param string $name
     * @return RuleInterface
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    private function getRuleByName(string $name): RuleInterface
    {
        $catalogRuleResource = Bootstrap::getObjectManager()->get(ResourceRuleFactory::class)->create();
        $select = $catalogRuleResource->getConnection()->select();
        $select->from($catalogRuleResource->getMainTable(), RuleInterface::RULE_ID);
        $select->where(RuleInterface::NAME . ' = ?', $name);
        $ruleId = $catalogRuleResource->getConnection()->fetchOne($select);

        return $this->catalogRuleRepository->get((int)$ruleId);
    }
}
