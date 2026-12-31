<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BaserCore\Test\TestCase\Model\Table;

use BaserCore\Error\BcBadRequestException;
use ArrayObject;
use BaserCore\Service\BcDatabaseService;
use BaserCore\Service\ContentFoldersService;
use BaserCore\Service\ContentsService;
use BaserCore\Service\PagesService;
use BaserCore\Service\SitesService;
use BaserCore\Service\UtilitiesService;
use BaserCore\Test\Factory\ContentFactory;
use BaserCore\Test\Factory\ContentFolderFactory;
use BaserCore\Test\Factory\SiteConfigFactory;
use BaserCore\Test\Factory\SiteFactory;
use BaserCore\Test\Factory\UserFactory;
use BaserCore\Test\Scenario\ContentsScenario;
use BaserCore\Test\Scenario\InitAppScenario;
use BaserCore\Test\Scenario\SitesScenario;
use BaserCore\Test\Scenario\SmallSetContentsScenario;
use CakephpFixtureFactories\Scenario\ScenarioAwareTrait;
use ReflectionClass;
use Cake\I18n\FrozenTime;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\Routing\Router;
use Cake\Validation\Validator;
use BaserCore\Model\Entity\Content;
use BaserCore\Service\BcDatabaseServiceInterface;
use BaserCore\TestSuite\BcTestCase;
use BaserCore\Model\Table\ContentsTable;

/**
 * Class ContentTest
 *
 * @property ContentsTable $Contents
 */
class ContentsTableTest extends BcTestCase
{

    /**
     * Trait
     */
    use ScenarioAwareTrait;

    /**
     * set up
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadFixtureScenario(ContentsScenario::class);
        $this->Contents = $this->getTableLocator()->get('BaserCore.Contents');
    }

    /**
     * Tear Down
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->Contents);
        parent::tearDown();
    }

    /**
     * Test initialize
     *
     * @return void
     */
    public function testInitialize()
    {
        $this->assertEquals('contents', $this->Contents->getTable());
        $this->assertTrue($this->Contents->hasBehavior('Tree'));
        $this->assertTrue($this->Contents->hasBehavior('Timestamp'));
        $this->assertTrue($this->Contents->hasAssociation('Sites'));
        $this->assertTrue($this->Contents->hasAssociation('Users'));
    }

    /**
     * testGetTrash
     *
     * @return void
     */
    public function testGetTrash(): void
    {
        $result = $this->Contents->getTrash(15);
        $this->assertEquals("BcAdminContentsテスト(deleted)", $result->title);
    }

    /**
     * Test validationDefault
     *
     * @return void
     */
    public function testValidationDefault()
    {
        $validator = $this->Contents->validationDefault(new Validator());
        $fields = [];
        foreach($validator->getIterator() as $key => $value) {
            $fields[] = $key;
        }
        $this->assertEquals(['id', 'site_id', 'parent_id', 'name', 'title', 'eyecatch', 'self_publish_begin', 'self_publish_end', 'created_date', 'modified_date', 'plugin', 'type'], $fields);
    }

    /**
     * test registeredContentType
     * 新規作成時、プラグインと種類が登録済みのコンテンツの種類か確かめる
     */
    public function testRegisteredContentType()
    {
        $base = ['site_id' => 1, 'parent_id' => 1, 'name' => 'test-type', 'title' => 'test', 'created_date' => '2026-11-30 00:00:00'];
        $content = $this->Contents->newEntity($base + ['plugin' => 'BaserCore', 'type' => 'Page']);
        $this->assertArrayNotHasKey('plugin', $content->getErrors());
        $this->assertArrayNotHasKey('type', $content->getErrors());

        $message = 'コンテンツのプラグインまたは種類に不正な値が指定されています。';
        $content = $this->Contents->newEntity($base + ['plugin' => "BcContentLink<script>", 'type' => 'ContentLink']);
        $this->assertSame($message, $content->getError('plugin')['registeredContentType']);
        $content = $this->Contents->newEntity($base + ['plugin' => 'BaserCore', 'type' => "Page'"]);
        $this->assertSame($message, $content->getError('type')['registeredContentType']);
        $content = $this->Contents->newEntity($base + ['plugin' => 'BaserCore.Page', 'type' => 'Page']);
        $this->assertSame($message, $content->getError('plugin')['registeredContentType']);
        $content = $this->Contents->newEntity($base + ['plugin' => ['BaserCore'], 'type' => 'Page']);
        $this->assertNotEmpty($content->getError('plugin'));
    }

    /**
     * testValidationDefaultWithEntity
     *
     * @param mixed $fields
     * @param mixed $messages
     * @return void
     * @dataProvider validationDefaultWithEntityDataProvider
     */
    public function testValidationDefaultWithEntity($fields, $messages): void
    {
        $contents = $this->Contents->newEntity($fields);
        $this->assertSame($messages, $contents->getErrors());
    }

    public static function validationDefaultWithEntityDataProvider()
    {
        return [
            [
                [
                    'name' => '',
                    'title' => '',
                    'created_date' => '',
                ],
                [
                    'site_id' => ['_required' => 'content[site_id] フィールドが存在しません。'],
                    'parent_id' => ['_required' => 'content[parent_id] フィールドが存在しません。'],
                    'title' => ['_empty' => 'タイトルを入力してください。'],
                    'created_date' => ['_empty' => '作成日が空になってます。'],
                ]
            ],
            [
                [
                    'site_id' => '1',
                    'parent_id' => '1'
                ],
                [
                    'name' => ['_required' => 'content[name] フィールドが存在しません。'],
                    'title' => ['_required' => 'content[title] フィールドが存在しません。'],
                ]
            ],
        ];
    }

    /**
     * 不適切な値がvalueとして渡される場合
     *
     * @return void
     */
    public function testInvalidIdSupplied(): void
    {
        // 数字以外の ID は、入力の誤りとして BcBadRequestException とする
        $this->expectException(BcBadRequestException::class);
        $this->expectExceptionMessage('コンテンツの ID に不正な値が指定されています。');
        $this->Contents->newEntity(['id' => 'aaa']);
    }

    /**
     * 親フォルダの ID・タイトル・名前に不正な値を指定した場合は BcBadRequestException とする
     *
     * @param array $data
     * @param string $message
     * @dataProvider invalidValueSuppliedDataProvider
     */
    public function testInvalidValueSupplied(array $data, string $message): void
    {
        $this->expectException(BcBadRequestException::class);
        $this->expectExceptionMessage($message);
        $this->Contents->newEntity($data);
    }

    public static function invalidValueSuppliedDataProvider(): array
    {
        return [
            [['title' => 'test', 'parent_id' => "1'"], '親フォルダの ID に不正な値が指定されています。'],
            [['title' => 'test', 'parent_id' => ['1']], '親フォルダの ID に不正な値が指定されています。'],
            [['id' => 'abs(1)', 'name' => 'test'], 'コンテンツの ID に不正な値が指定されています。'],
            [['title' => ['test']], 'タイトルに不正な値が指定されています。'],
            [['title' => 'test', 'name' => ['test']], '名前に不正な値が指定されています。'],
        ];
    }


    /**
     * Implemented Events
     */
    public function testImplementedEvents()
    {
        $result = $this->Contents->implementedEvents();
        $this->assertTrue(is_array($result));
        $this->assertGreaterThanOrEqual(3, count($result));
    }

    /**
     * サイト設定にて、エイリアスを利用してメインサイトと自動連携するオプションを利用時に、
     * 関連するサブサイトで、関連コンテンツを作成する際、URL が重複するコンテンツがないか確認する
     *
     *    - 新規の際は、存在するだけでエラー
     *    - 編集の際は、名前か親フォルダを変えるときだけ確認し、
     *      alias_id と main_site_content_id のどちらも自身のIDでない場合エラー
     *    - フォルダ同士はそのまま連携するため、エラーとしない
     */
    public function testDuplicateRelatedSiteContent()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        // メインサイトの /foo/ と /linked は、サブサイトにも /s/foo/ とエイリアス /s/linked ができる
        $folderId = $this->createContentInNewRequest('ContentFolder', 'foo', 1, 1);
        $linkedId = $this->createContentInNewRequest('Page', 'linked', 1, 1);
        // サブサイト独自のページ /s/own・/s/foo/own を作る
        $this->createContentInNewRequest('Page', 'own', $siteRootId, $siteId);
        $this->newRequest();
        $subFolder = $this->getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['site_id' => $siteId, 'main_site_content_id' => $folderId])
            ->firstOrFail();
        $this->createContentInNewRequest('Page', 'own', $subFolder->id, $siteId);
        // メインサイトの /moved と、サブサイト独自のページ /s/foo/moved を作る
        $this->createContentInNewRequest('Page', 'moved', $subFolder->id, $siteId);
        $this->createContentInNewRequest('Page', 'moved', 1, 1);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $check = function(string $name, array $data) use ($contentsTable) {
            $data += ['name' => $name, 'site_id' => 1, 'parent_id' => 1, 'plugin' => 'BaserCore', 'type' => 'Page'];
            return $contentsTable->duplicateRelatedSiteContent($name, ['data' => $data]);
        };
        // 新規
        $this->assertTrue($check('hoge', []));
        $this->assertFalse($check('own', []));
        $this->assertFalse($check('linked', []));
        $this->assertFalse($check('own', ['parent_id' => $folderId]));
        // 編集（自身と連携しているコンテンツはエラーとしない）
        $this->assertTrue($check('linked', ['id' => $linkedId]));
        $this->assertFalse($check('own', ['id' => $linkedId]));
        // 編集（親フォルダだけを変える場合）
        $movedId = $contentsTable->find()->where(['site_id' => 1, 'name' => 'moved'])->firstOrFail()->id;
        $this->assertTrue($check('moved', ['id' => $movedId]));
        $this->assertFalse($check('moved', ['id' => $movedId, 'parent_id' => $folderId]));
        // 編集（名前だけを更新する場合は、保存済みの値で確認する）
        $this->assertFalse($contentsTable->duplicateRelatedSiteContent('own', ['data' => ['id' => $linkedId, 'name' => 'own']]));
        // フォルダ同士は連携するため、エラーとしない
        $this->assertTrue($check('foo', ['type' => 'ContentFolder']));
        // URL の末尾の / が異なる場合は、連携時に作成・更新が見送られるため、エラーとしない
        $this->assertTrue($check('own', ['type' => 'ContentFolder']));
        // メインサイトでない場合はエラーとしない
        $this->assertTrue($check('own', ['site_id' => $siteId, 'parent_id' => $siteRootId]));

        // 自動連携していないサイトや、非公開のサイトは確認しない
        $sitesTable = $this->getTableLocator()->get('BaserCore.Sites');
        $sitesTable->updateAll(['status' => false], ['id' => $siteId]);
        $this->assertTrue($check('own', []));
        $sitesTable->updateAll(['status' => true, 'relate_main_site' => false], ['id' => $siteId]);
        $this->assertTrue($check('own', []));
    }

    /**
     * 連携しているサブサイトに同じ URL のページがある場合、メインサイトのページのスラッグを変えられず、
     * サブサイトのページもメインサイトに連携されない
     */
    public function testDuplicateRelatedSiteContent_onUpdate()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        $subPageId = $this->createContentInNewRequest('Page', 'own', $siteRootId, $siteId);
        $pageId = $this->createContentInNewRequest('Page', 'about', 1, 1);

        try {
            $this->updateContentInNewRequest($pageId, ['name' => 'own']);
            $this->fail('入力エラーになりませんでした。');
        } catch (PersistenceFailedException $e) {
            $this->assertArrayHasKey('duplicateRelatedSiteContent', $e->getEntity()->getError('name'));
        }

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertEquals('/about', $contentsTable->get($pageId)->url);
        $subPage = $contentsTable->get($subPageId);
        $this->assertEquals('/s/own', $subPage->url);
        $this->assertNull($subPage->main_site_content_id);
    }

    /**
     * testBeforeMarshal
     *
     * @param array $content
     * @param array $expected
     * @return void
     * @dataProvider beforeMarshalDataProvider
     */
    public function testBeforeMarshal($content, $expected)
    {
        $this->loadFixtureScenario(InitAppScenario::class);
        $this->loginAdmin($this->getRequest());
        // beforeMarshal は引数の ArrayObject を直接書き換えるため、その結果を検証する
        $data = new ArrayObject($content);
        $this->Contents->dispatchEvent('Model.beforeMarshal', ['data' => $data, 'options' => new ArrayObject()]);
        $content = (array)$data;
        if (array_key_exists('title', $content)) {
            // title が254文字、name が230文字に切られているか
            $this->assertEquals($expected['limit'][0], mb_strlen($content['title']));
            $this->assertEquals($expected['limit'][1], mb_strlen($content['name']));
            // 初期データが挿入されているか
            foreach($expected['auto'] as $field => $value) {
                if ($field === "created_date") {
                    $this->assertInstanceOf($value, $content[$field]);
                } else {
                    $this->assertEquals($value, $content[$field]);
                }
            }
        }
        if (array_key_exists('modified_date', $content)) {
            // 更新日が入れられているか
            $this->assertInstanceOf($expected[0], $content['modified_date']);
        }
    }

    public static function beforeMarshalDataProvider()
    {
        return [
            // idがない場合
            [
                ["title" => str_repeat("a", 300), 'parent_id' => '1'],
                [
                    // titleが254文字&&nameが230文字に切られてるか
                    'limit' => [254, 230],
                    // 初期データが挿入されるか
                    'auto' => [
                        "self_status" => false,
                        "self_publish_begin" => null,
                        "created_date" => FrozenTime::class,
                        "site_root" => 0,
                        "author_id" => 1,
                    ]
                ]
            ],
            // idがある場合更新日が入れられてるか
            [
                ["id" => '1'],
                [FrozenTime::class]
            ],
        ];
    }

    /**
     * After Validate
     */
    public function testAfterValidate()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * 一意の name 値を取得する
     *
     * @dataProvider getUniqueNameDataProvider
     */
    public function testGetUniqueName($name, $parent_id, $expected)
    {
        $result = $this->Contents->getUniqueName($name, $parent_id);
        $this->assertEquals($expected, $result);
    }

    public static function getUniqueNameDataProvider()
    {
        return [
            ['', 1, ''],
            ['hoge', 1, 'hoge'],
            ['index', 0, 'index'],
            ['index', 1, 'index_2'],
            ['service1', 0, 'service1'],
            ['service1', 6, 'service1_2'],
        ];
    }

    /**
     * Before Save
     */
    public function testBeforeSave()
    {
        $value = "テスト";
        ContentFactory::make([
            'id' => 100,
            'parent_id' => 6,
            'name' => $value,
        ])->persist();
        $data = ContentFactory::get(100);
        $result = $this->Contents->dispatchEvent('Model.beforeSave', ['entity' => $data, 'options' => new ArrayObject()]);
        // nameフィールドがエンコードされてるかをテスト
        $entity = $result->getData('entity');
        $this->assertEquals(urlencode($value), $entity->name);
    }

    /**
     * After Save
     */
    public function testAfterSave()
    {
        $content = $this->Contents->get(6); // サービスフォルダ
        $content->self_status = false;
        $this->Contents->dispatchEvent('Model.afterSave', [$content, new ArrayObject()]);
        $content = $this->Contents->get(6);
        // updateSystemDataが適応されてるかテスト
        $this->assertFalse($content->status);
    }

    /**
     * Before Delete
     */
    public function testBeforeDelete()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * 自データのエイリアスを削除する
     *
     * 全サイトにおけるエイリアスを全て削除
     */
    public function testDeleteAlias()
    {
        $alias = $this->Contents->find()->where(['alias_id IS NOT' => null])->first();
        $aliased = $this->Contents->get($alias->alias_id);
        $this->execPrivateMethod($this->Contents, 'deleteAlias', [$aliased]);
        // エイリアスが削除されてるか確認
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->Contents->get($alias->id);
    }

    /**
     * メインサイトの場合、連携設定がされている子サイトのエイリアス削除する
     * ※ 自身のエイリアスだった場合削除する
     */
    public function testDeleteRelateSubSiteContentWithAlias()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        // PostgreSQL では id を指定したデータの登録でシーケンスが進まないため、合わせておく
        $this->getService(BcDatabaseServiceInterface::class)->updateSequence();
        $content = $this->Contents->get(6);
        $mockContent = $this->Contents->save(new Content(['site_id' => 6, 'main_site_content_id' => 6, 'alias_id' => 28, 'plugin' => 'BaserCore', 'type' => 'test']));
        $this->execPrivateMethod($this->Contents, 'deleteRelateSubSiteContent', [$content]);
        $this->expectException('Cake\Datasource\Exception\RecordNotFoundException');
        $this->Contents->get($mockContent->id);
    }

    /**
     * メインサイトの場合、連携設定がされている子サイトのエイリアス削除する
     * ※ コンテンツフォルダだった場合子要素をupdateChildrenする
     */
    public function testDeleteRelateSubSiteContentWithChildren()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
        $content = $this->Contents->get(6);
        $mockContent = $this->Contents->save(new Content(['site_id' => 6, 'main_site_content_id' => 6, 'plugin' => 'BaserCore', 'type' => 'ContentFolder']));
        $$this->execPrivateMethod($this->Contents, 'deleteRelateSubSiteContent', [$content]);
    }

    /**
     * メインサイトの場合、連携設定がされている子サイトのエイリアスを追加・更新する
     */
    public function testUpdateRelateSubSiteContent()
    {
        $id = 1;
        $content = $this->Contents->get($id);
        $result = $this->execPrivateMethod($this->Contents, 'updateRelateSubSiteContent', [$content]);
        $this->assertTrue($result);
        // content ID1のデータが反映されてるかテスト
        $contents = $this->Contents->find()->contain('Sites')->where(['Contents.main_site_content_id' => $id, 'Sites.relate_main_site' => true, 'Sites.status' => true]);
        foreach($contents as $relatedContent) {
            $this->assertEquals($content->title, $relatedContent->title);
        }
    }

    /**
     * メインサイトの site_root 更新時、連携先サブサイトのURL名を維持する
     */
    public function testUpdateRelateSubSiteContentKeepsRelatedSiteRootName()
    {
        $this->loadFixtureScenario(SitesScenario::class);

        $sitesTable = $this->getTableLocator()->get('BaserCore.Sites');
        $sitesTable->updateAll([
            'status' => true,
            'relate_main_site' => true,
            'alias' => 's',
        ], ['id' => 2]);
        $relatedRootContentId = $sitesTable->getRootContentId(2);
        $this->Contents->updateAll(['name' => 's'], ['id' => $relatedRootContentId]);

        $content = $this->Contents->get(1);
        $content->title = 'メインサイト2';
        $content->modified_date = FrozenTime::now();

        $result = $this->execPrivateMethod($this->Contents, 'updateRelateSubSiteContent', [$content]);

        $this->assertTrue($result);

        $relatedRoot = $this->Contents->get($relatedRootContentId);
        $this->assertEquals('s', $relatedRoot->name);
        $this->assertEquals('メインサイト2', $relatedRoot->title);
    }

    /**
     * メインサイトで新規コンテンツ作成時、連携先サブサイトの関連コンテンツにも URL を設定する
     */
    public function testUpdateRelateSubSiteContentSetsUrlOnCreatedRelatedContent()
    {
        $this->loadFixtureScenario(SitesScenario::class);

        $sitesTable = $this->getTableLocator()->get('BaserCore.Sites');
        $sitesTable->updateAll(['status' => true], ['id' => 2]);

        $content = $this->Contents->createContent([
            'name' => 'issue4325',
            'title' => 'Issue4325',
            'parent_id' => 1,
            'site_id' => 1,
            'self_status' => true,
            'created_date' => FrozenTime::now(),
        ], 'BaserCore', 'Page', 999, false);

        $relatedContent = $this->Contents->find()
            ->where([
                'site_id' => 2,
                'alias_id' => $content->id,
            ])
            ->first();

        $this->assertNotNull($relatedContent);
        $this->assertNotEmpty($relatedContent->url);
    }

    /**
     * 連携先のサブサイトにエイリアスがないページを編集したとき、エイリアスを作成する
     *
     * 編集画面と同じく、コンテンツと一緒にサイトの情報も読み込んだ状態で保存する
     */
    public function testUpdateRelateSubSiteContent_createsMissingAliasOnEdit()
    {
        [$siteId] = $this->setUpRelatedSubSiteWithTrash();
        $sitesTable = $this->getTableLocator()->get('BaserCore.Sites');
        // 連携を始める前に、メインサイトのページを作る
        $sitesTable->updateAll(['relate_main_site' => false], ['id' => $siteId]);
        $pageId = $this->createContentInNewRequest('Page', 'foo', 1, 1);
        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue($contentsTable->find()->where(['site_id' => $siteId, 'alias_id' => $pageId])->all()->isEmpty());
        $sitesTable = $this->getTableLocator()->get('BaserCore.Sites');
        $sitesTable->updateAll(['relate_main_site' => true], ['id' => $siteId]);
        $siteCount = $sitesTable->find()->count();

        $content = $contentsTable->get($pageId, contain: ['Sites']);
        $contentsTable->saveOrFail($contentsTable->patchEntity($content, ['id' => $pageId, 'title' => 'foo2']));

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $alias = $contentsTable->find()->where(['site_id' => $siteId, 'alias_id' => $pageId])->first();
        $this->assertNotNull($alias);
        $this->assertEquals('foo2', $alias->title);
        $this->assertEquals('/s/foo', $alias->url);
        $this->assertEquals($pageId, $alias->main_site_content_id);
        // サイトが余分に登録されない
        $this->assertEquals($siteCount, $this->getTableLocator()->get('BaserCore.Sites')->find()->count());
    }

    /**
     * メインサイトで作成したコンテンツの連携先を決められない場合、
     * そのサブサイトにはエイリアスやフォルダを作らず、ツリー構造も壊さない
     *
     * 連携先のサブサイトの同じ場所に、フォルダと同名のページなどがあると、
     * copyContentFolderPath() が false を返す。そのページが非公開でも同じ
     */
    public function testUpdateRelateSubSiteContent_skipsCreatingWhenParentFolderCannotBeCopied()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        // サブサイトのルートに、非公開のページ /s/foo を作る
        $pageId = $this->createContentInNewRequest('Page', 'foo', $siteRootId, $siteId, false);
        // メインサイトにフォルダ /foo/ と、その中のページ /foo/bar を作る
        $folderId = $this->createContentInNewRequest('ContentFolder', 'foo', 1, 1);
        $mainPageId = $this->createContentInNewRequest('Page', 'bar', $folderId, 1);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        // サブサイトのルートには、もとからあるページ foo だけが残る
        $sameNames = $contentsTable->find()->where(['site_id' => $siteId, 'parent_id' => $siteRootId, 'name' => 'foo'])->all();
        $this->assertEquals([$pageId], $sameNames->extract('id')->toList());
        $this->assertTrue($contentsTable->find()->where(['site_id' => $siteId, 'alias_id' => $mainPageId])->all()->isEmpty());
    }

    /**
     * メインサイトの非公開のフォルダの中にページを作成したとき、
     * 連携先のサブサイトにある非公開のフォルダの中にエイリアスを作り、同名のフォルダを作らない
     */
    public function testUpdateRelateSubSiteContent_createsAliasInUnpublishedFolder()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        // メインサイトに非公開のフォルダ /foo/ を作ると、サブサイトにも非公開の /s/foo/ ができる
        $folderId = $this->createContentInNewRequest('ContentFolder', 'foo', 1, 1, false);
        $this->newRequest();
        $subFolder = $this->getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['site_id' => $siteId, 'main_site_content_id' => $folderId])
            ->firstOrFail();
        $this->assertFalse($subFolder->self_status);
        // メインサイトの /foo/ の中に、ページ /foo/bar を作る
        $pageId = $this->createContentInNewRequest('Page', 'bar', $folderId, 1);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        $sameNames = $contentsTable->find()->where(['site_id' => $siteId, 'parent_id' => $siteRootId, 'name' => 'foo'])->all();
        $this->assertEquals([$subFolder->id], $sameNames->extract('id')->toList());
        $alias = $contentsTable->find()->where(['site_id' => $siteId, 'alias_id' => $pageId])->firstOrFail();
        $this->assertEquals($subFolder->id, $alias->parent_id);
    }

    /**
     * メインサイトでフォルダを作成したとき、連携先のサブサイトの同じ場所に同名のページなどがある場合、
     * 同名のフォルダが並ばないよう、そのサブサイトにはフォルダを作らない
     */
    public function testUpdateRelateSubSiteContent_skipsCreatingFolderWhenSameNameExists()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        // サブサイトのルートに、公開中のページ /s/foo を作る
        $pageId = $this->createContentInNewRequest('Page', 'foo', $siteRootId, $siteId);
        // メインサイトにフォルダ /foo/ を作る
        $folderId = $this->createContentInNewRequest('ContentFolder', 'foo', 1, 1);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        // サブサイトのルートには、もとからあるページ foo だけが残る
        $sameNames = $contentsTable->find()->where(['site_id' => $siteId, 'parent_id' => $siteRootId, 'name' => 'foo'])->all();
        $this->assertEquals([$pageId], $sameNames->extract('id')->toList());
        $this->assertTrue($contentsTable->find()->where(['site_id' => $siteId, 'main_site_content_id' => $folderId])->all()->isEmpty());
    }

    /**
     * メインサイトでページを作成したとき、連携先のサブサイトの同じ場所に同名のフォルダがある場合、
     * 同名のコンテンツが並ばないよう、そのサブサイトにはエイリアスを作らない
     */
    public function testUpdateRelateSubSiteContent_skipsCreatingAliasWhenSameNameFolderExists()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        // サブサイトのルートに、フォルダ /s/bar/ を作る
        $folderId = $this->createContentInNewRequest('ContentFolder', 'bar', $siteRootId, $siteId);
        // メインサイトのルートに、ページ /bar を作る
        $pageId = $this->createContentInNewRequest('Page', 'bar', 1, 1);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        // サブサイトのルートには、もとからあるフォルダ bar だけが残る
        $sameNames = $contentsTable->find()->where(['site_id' => $siteId, 'parent_id' => $siteRootId, 'name' => 'bar'])->all();
        $this->assertEquals([$folderId], $sameNames->extract('id')->toList());
        $this->assertTrue($contentsTable->find()->where(['site_id' => $siteId, 'alias_id' => $pageId])->all()->isEmpty());
    }

    /**
     * メインサイトでコンテンツの名前を変えたとき、連携先のサブサイトの同じ場所に同名のコンテンツがある場合、
     * 同名のコンテンツが並ばないよう、そのサブサイトのエイリアスは更新しない
     *
     * 重なりが解消すれば、次の更新で連携される
     */
    public function testUpdateRelateSubSiteContent_skipsUpdatingAliasWhenSameNameExists()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        // サブサイトのルートにフォルダ /s/baz/ を、メインサイトのルートにページ /bar を作ると、エイリアス /s/bar ができる
        $folderId = $this->createContentInNewRequest('ContentFolder', 'baz', $siteRootId, $siteId);
        $pageId = $this->createContentInNewRequest('Page', 'bar', 1, 1);
        $this->newRequest();
        $alias = $this->getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['site_id' => $siteId, 'alias_id' => $pageId])
            ->firstOrFail();

        // メインサイトの /bar の名前を baz に、タイトルを baz2 に変える
        $this->updateContentInNewRequest($pageId, ['name' => 'baz', 'title' => 'baz2']);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        $this->assertEquals('/baz', $contentsTable->get($pageId)->url);
        // サブサイトのルートには、もとからあるフォルダ baz だけが残る
        $sameNames = $contentsTable->find()->where(['site_id' => $siteId, 'parent_id' => $siteRootId, 'name' => 'baz'])->all();
        $this->assertEquals([$folderId], $sameNames->extract('id')->toList());
        // エイリアスは更新されず、メインサイトとの結び付きも残る
        $skippedAlias = $contentsTable->get($alias->id);
        $this->assertEquals('/s/bar', $skippedAlias->url);
        $this->assertEquals('bar', $skippedAlias->title);
        $this->assertEquals($pageId, $skippedAlias->main_site_content_id);

        // サブサイトのフォルダ /s/baz/ をゴミ箱に入れてから、メインサイトの /baz のタイトルを変えると、エイリアスも連携される
        $this->newRequest();
        (new ContentsService())->deleteRecursive($folderId);
        $this->updateContentInNewRequest($pageId, ['title' => 'baz3']);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        $updatedAlias = $contentsTable->get($alias->id);
        $this->assertEquals('/s/baz', $updatedAlias->url);
        $this->assertEquals('baz3', $updatedAlias->title);
    }

    /**
     * メインサイトのコンテンツの場所が変わり、連携先のサブサイトの移動先に同名のコンテンツがある場合、
     * 同名のコンテンツが並ばないよう、そのサブサイトのエイリアスは更新しない
     *
     * 通常の移動では isMovable() が先に断るため、サブサイト側の移動が行われなかった場合を再現する
     */
    public function testUpdateRelateSubSiteContent_skipsMovingAliasWhenSameNameExists()
    {
        [$siteId] = $this->setUpRelatedSubSiteWithTrash();
        // メインサイトにフォルダ /foo/ とページ /bar を作ると、サブサイトに /s/foo/ とエイリアス /s/bar ができる
        $folderId = $this->createContentInNewRequest('ContentFolder', 'foo', 1, 1);
        $pageId = $this->createContentInNewRequest('Page', 'bar', 1, 1);
        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $subFolder = $contentsTable->find()->where(['site_id' => $siteId, 'main_site_content_id' => $folderId])->firstOrFail();
        $alias = $contentsTable->find()->where(['site_id' => $siteId, 'alias_id' => $pageId])->firstOrFail();
        // サブサイトの /s/foo/ の中に、サブサイト独自のページ /s/foo/bar を作る
        $subPageId = $this->createContentInNewRequest('Page', 'bar', $subFolder->id, $siteId);

        // サブサイト側の連携を止めたまま、メインサイトの /bar を /foo/ へ移す
        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $contentsTable->updatingRelated = false;
        $page = $contentsTable->get($pageId);
        $page->parent_id = $folderId;
        $contentsTable->save($page);
        // その後、メインサイトの /foo/bar のタイトルを変える
        $this->updateContentInNewRequest($pageId, ['title' => 'bar2']);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        $this->assertEquals('/foo/bar', $contentsTable->get($pageId)->url);
        // サブサイトの /s/foo/ には、もとからあるページ bar だけが残る
        $sameNames = $contentsTable->find()->where(['site_id' => $siteId, 'parent_id' => $subFolder->id, 'name' => 'bar'])->all();
        $this->assertEquals([$subPageId], $sameNames->extract('id')->toList());
        // エイリアスは更新されない
        $skippedAlias = $contentsTable->get($alias->id);
        $this->assertEquals('/s/bar', $skippedAlias->url);
        $this->assertEquals('bar', $skippedAlias->title);
    }

    /**
     * メインサイトのフォルダをゴミ箱から中身ごと戻したとき、連携先のサブサイトがあっても、
     * ツリー構造が壊れず、フォルダを公開するまで中身が公開されない
     */
    public function testRestoreFolderWithRelatedSubSite()
    {
        [$siteId] = $this->setUpRelatedSubSiteWithTrash();
        $folderId = $this->createContentInNewRequest('ContentFolder', 'foo', 1, 1);
        $pageIds = [];
        foreach(['b', 'a', 'c'] as $name) {
            $pageIds[] = $this->createContentInNewRequest('Page', $name, $folderId, 1);
        }
        foreach(array_merge([$folderId], $pageIds) as $id) {
            $this->newRequest();
            (new ContentsService())->publish($id);
        }

        $this->newRequest();
        (new ContentsService())->deleteRecursive($folderId);
        $this->newRequest();
        (new ContentsService())->restore($folderId);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        $children = $contentsTable->find()->where(['parent_id' => $folderId])->orderBy('lft')->all();
        $this->assertEquals($pageIds, $children->extract('id')->toList());
        $this->assertEquals(['/foo/b', '/foo/a', '/foo/c'], $children->extract('url')->toList());
        $this->assertEquals([false], array_unique($children->extract('status')->toList()));
        // 連携先のサブサイトでも公開されない
        $aliases = $contentsTable->find()->where(['site_id' => $siteId, 'alias_id IN' => $pageIds])->all();
        $this->assertEquals([false], array_unique($aliases->extract('status')->toList()));

        // フォルダを公開すると、中身も公開される
        (new ContentsService())->publish($folderId);
        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        $statuses = $contentsTable->find()->where(['id IN' => $pageIds])->all()->extract('status')->toList();
        $this->assertEquals([true], array_unique($statuses));
    }

    /**
     * メインサイトのコンテンツを更新したとき、既存のエイリアスの連携先を決められない場合、
     * エイリアスを今の場所に残したまま、タイトルや公開状態は連携する
     */
    public function testUpdateRelateSubSiteContent_keepsAliasParentWhenParentFolderCannotBeCopied()
    {
        [$siteId, $siteRootId] = $this->setUpRelatedSubSiteWithTrash();
        // メインサイトにフォルダ /foo/ と、その中のページ /foo/bar を作ると、サブサイトに /s/foo/bar のエイリアスができる
        $folderId = $this->createContentInNewRequest('ContentFolder', 'foo', 1, 1);
        $pageId = $this->createContentInNewRequest('Page', 'bar', $folderId, 1);
        $this->newRequest();
        $alias = $this->getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['site_id' => $siteId, 'alias_id' => $pageId])
            ->firstOrFail();
        // その後、サブサイトのルートに公開中のページ /s/foo がある状態にする
        // 管理画面から作ると、同じ場所の /s/foo/ フォルダと重ならないよう foo_2 に変わるため、名前と URL を直接書き換える
        // ほかの操作で衝突を作っても、エイリアスとメインサイトの結び付き（main_site_content_id）が保存のたびに
        // URL から計算し直されて切れ、新規作成側の分岐に入る。更新側の分岐は、データの不整合があるときにしか通らない
        $conflictId = $this->createContentInNewRequest('Page', 'foo', $siteRootId, $siteId);
        $this->newRequest();
        $this->getTableLocator()->get('BaserCore.Contents')->updateAll(['name' => 'foo', 'url' => '/s/foo'], ['id' => $conflictId]);

        // メインサイトの /foo/bar のタイトルと公開状態を変える
        $this->newRequest();
        $contentsService = new ContentsService();
        $contentsService->update($contentsService->get($pageId), ['title' => 'bar2', 'self_status' => false]);

        $this->newRequest();
        $contentsTable = $this->getTableLocator()->get('BaserCore.Contents');
        $this->assertTrue((new UtilitiesService())->verityTree($contentsTable));
        $updatedAlias = $contentsTable->get($alias->id);
        $this->assertEquals($alias->parent_id, $updatedAlias->parent_id);
        $this->assertEquals('bar2', $updatedAlias->title);
        $this->assertFalse($updatedAlias->self_status);
    }

    /**
     * ゴミ箱にコンテンツがある状態で、メインサイトと連携するサブサイト（エイリアス s）を用意する
     *
     * ツリー構造を検証するため、シナリオのデータは使わずに作り直す
     * TreeBehavior は論理削除を除いて lft / rght の最大値を求めるため、ゴミ箱があると、
     * 親の無いノードとゴミ箱の lft / rght が重なり、ツリー構造の破損を検知できる
     *
     * @return array [サブサイトの ID, サブサイトのルートコンテンツの ID]
     */
    private function setUpRelatedSubSiteWithTrash(): array
    {
        foreach (['sites', 'contents', 'content_folders', 'pages'] as $table) {
            self::truncateTable($table);
        }
        SiteFactory::make()->main()->persist();
        UserFactory::make()->admin()->persist();
        SiteConfigFactory::make(['name' => 'contents_sort_last_modified', 'value' => ''])->persist();
        ContentFactory::make(['plugin' => 'BaserCore', 'type' => 'ContentFolder', 'lft' => 1, 'rght' => 2, 'level' => 0])
            ->treeNode(1, 1, null, '', '/', 1, true)->persist();
        ContentFolderFactory::make(['id' => 1])->persist();

        $trashedId = $this->createContentInNewRequest('Page', 'trashed', 1, 1);
        $this->newRequest();
        (new ContentsService())->delete($trashedId);

        $this->newRequest();
        $site = (new SitesService())->create([
            'name' => 'sub',
            'display_name' => 'sub',
            'title' => 'sub',
            'alias' => 's',
            'main_site_id' => 1,
            'relate_main_site' => true,
            'status' => true,
            'use_subdomain' => 0,
        ]);
        $this->newRequest();
        return [$site->id, (new ContentsService())->getSiteRoot($site->id)->id];
    }

    /**
     * 管理画面では1操作ごとにリクエストが分かれるため、テーブルとイベントを作り直す
     */
    private function newRequest(): void
    {
        $this->getTableLocator()->clear();
        Router::setRequest($this->loginAdmin($this->getRequest('/baser/admin')));
    }

    /**
     * 新しいリクエストで、ページまたはフォルダを作成する
     *
     * @param bool $status 公開状態（既定は公開）
     * @return int 作成したコンテンツの ID
     */
    private function createContentInNewRequest(string $type, string $name, int $parentId, int $siteId, bool $status = true): int
    {
        $this->newRequest();
        $content = [
            'name' => $name,
            'title' => $name,
            'parent_id' => $parentId,
            'plugin' => 'BaserCore',
            'type' => $type,
            'site_id' => $siteId,
            'self_status' => $status,
            'created_date' => '2026-01-01 00:00:00',
        ];
        if ($type === 'Page') {
            return (new PagesService())->create(['contents' => '', 'content' => $content])->content->id;
        }
        return (new ContentFoldersService())->create(['folder_template' => '', 'content' => $content])->content->id;
    }

    /**
     * 新しいリクエストで、編集画面と同じく全項目を送ってコンテンツを更新する
     */
    private function updateContentInNewRequest(int $id, array $changes): void
    {
        $this->newRequest();
        $contentsService = new ContentsService();
        $content = $contentsService->get($id);
        $postData = array_merge($content->toArray(), $changes);
        unset($postData['site']);
        $contentsService->update($content, $postData);
    }

    /**
     * 現在のフォルダのURLを元に別サイトにフォルダを生成する
     * 最下層のIDを返却する
     */
    public function testCopyContentFolderPath()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        // PostgreSQL では id を指定したデータの登録でシーケンスが進まないため、合わせておく
        $this->getService(BcDatabaseServiceInterface::class)->updateSequence();
        // 他サイトにフォルダが存在する場合
        $parent_id = $this->Contents->copyContentFolderPath('/service/service1', 1);
        $this->assertEquals(6, $parent_id);
        // 他サイトのフォルダが不要な場合
        $parent_id = $this->Contents->copyContentFolderPath('/about', 1);
        $this->assertEquals(1, $parent_id);
        // 他サイトにフォルダが存在しない場合
        $contentFoldersTable = $this->getTableLocator()->get('BaserCore.ContentFolders');
        $contentFolder = $contentFoldersTable->patchEntity($contentFoldersTable->newEmptyEntity(), [
            'content' => [
                'name' => 'test',
                'title' => 'test',
                'parent_id' => 6,
                'plugin' => 'BaserCore',
                'type' => 'ContentFolder',
                'site_id' => 1,
                'self_status' => true,
                'created_date' => FrozenTime::now()
            ]
        ]);
        $result = $contentFoldersTable->save($contentFolder);
        $pagesTable = $this->getTableLocator()->get('BaserCore.Pages');
        $page = $pagesTable->patchEntity($pagesTable->newEmptyEntity(), [
            'content' => [
                'name' => 'test1',
                'title' => 'test1',
                'parent_id' => $result->content->id,
                'plugin' => 'BaserCore',
                'type' => 'Page',
                'site_id' => 1,
                'self_status' => true,
                'created_date' => FrozenTime::now()
            ]
        ]);
        $pagesTable->save($page);
        $parent_id = $this->Contents->copyContentFolderPath('/service/test/test1', 1);
        $this->assertEquals(28, $parent_id);
    }

    /**
     * サブサイトのプレフィックスがついていない純粋なURLを取得
     *
     * @dataProvider pureUrlDataProvider
     */
    public function testPureUrl($url, $siteId, $expected)
    {
        $result = $this->Contents->pureUrl($url, $siteId);
        $this->assertEquals($expected, $result);
    }

    public static function pureUrlDataProvider()
    {
        return [
            ['', '', '/'],
            ['', '1', '/'],
            ['/m/content', '', '/m/content'],
            // ['/m/content', '1', '/content'], NOTE: siteがエイリアスの場合
        ];
    }

    /**
     * Content data を作成して保存する
     */
    public function testCreateContent()
    {
        $content = ['title' => 'hoge', 'parent_id' => 1, 'site_id' => 1, 'url' => '/hoge'];
        $type = 'ContentFolder';
        $result = $this->Contents->createContent($content, 'BaserCore', $type);

        $this->assertEquals($content['title'], $result->title);
        $this->assertEquals($type, $result->type);
    }

    /**
     * testCreateUrl
     *
     * @param int $id コンテンツID
     * @param string $expects 期待するURL
     * @dataProvider createUrlDataProvider
     */
    public function testCreateUrl($id, $expects)
    {
        $this->assertEquals($this->Contents->createUrl($id), $expects);
    }

    public static function createUrlDataProvider()
    {
        return [
            ["hogehoge'/@<>1", ''],
            ["", false],
            [1, '/'],
            [4, '/index'],
            [6, '/service/'],
            [10, '/news/'],
            [11, '/service/service1'],
            [100, false],
            // NOTE:  4系とのfixtureにおいて違いがあるため注意
            // [2, '/m/'],
            // [3, '/s/'],
            // [4, '/index'],
            // [5, '/service/'],
            // [6, '/m/index'],
            // [7, '/service/contact/'],
            // [9, '/service/service1'],
            // [10, '/s/index'],
            // [11, '/s/news/'],
            // [12, '/s/service/'],
            // [13, '/en/'],
            // [14, '/sub/'],
            // [15, '/another.com/'],
            // [16, '/s/service/contact/'],
            // [17, '/m/news/'],
            // [18, '/en/news/'],
            // [19, '/sub/news/'],
            // [20, '/another.com/news/'],
            // [21, '/en/service/'],
            // [22, '/en/service/service1'],
            // [23, '/sub/service/'],
            // [24, '/sub/service/service1'],
            // [25, '/another.com/service/'],
            // [26, '/m/service/'],
            // [27, '/m/service/contact/'],
            // [28, '/en/service/contact/'],
            // [29, '/sub/service/contact/'],
            // [30, '/another.com/service/contact/'],
            // [31, '/m/service/service1'],
            // [32, '/s/service/service1'],
            // [33, '/another.com/service/service1'],
            // [34, '/en/index'],
            // [35, '/sub/index'],
            // [36, '/another.com/index'],
            // [37, '/another.com/s/'],
            // [38, '/another.com/s/index'],
            // [39, '/another.com/s/news/'],
            // [40, '/another.com/s/service/'],
            // [41, '/another.com/s/service/service1'],
            // [42, '/another.com/s/service/contact/'],
        ];
    }

    /**
     * システムデータを更新する
     *
     * URL / 公開状態 / メインサイトの関連コンテンツID
     */
    public function testUpdateSystemData()
    {
        $this->loadFixtureScenario(SitesScenario::class);
        // idが1以外でnameがない場合はエラー
        $content = new Content(['id' => 100, 'name' => '']);
        $result = $this->execPrivateMethod($this->Contents, 'updateSystemData', [$content]);
        $this->assertFalse($result);
        // self_*を元にstatusなど補完する
        ContentFactory::make(['id' => 100, 'name' => ''])->persist();
        $data = [
            'id' => 100,
            'site_id' => 1,
            'name' => 'test',
            'title' => 'test',
            'status' => null,
            'publish_begin' => null,
            'publish_end' => null,
            'self_status' => true,
            'self_publish_begin' => FrozenTime::yesterday(),
            'self_publish_end' => FrozenTime::now(),
            'parent_id' => 1,
        ];
        $content = $this->Contents->patchEntity($this->Contents->newEmptyEntity(), $data, ['validate' => false]);
        $content = $this->Contents->save($content);
        $this->execPrivateMethod($this->Contents, 'updateSystemData', [$content]);
        $content = $this->Contents->get(100);
        $this->assertTrue($content->status);
        $this->assertNotEmpty($content->publish_begin);
        $this->assertNotEmpty($content->publish_end);
        // 親のstatusがfalseになれば、子にも反映
        $parent = $this->Contents->get(1);
        $parent->self_status = false;
        $this->Contents->save($parent);
        $this->execPrivateMethod($this->Contents, 'updateSystemData', [$content]);
        $content = $this->Contents->get(100);
        $this->assertFalse($content->status);
        $this->assertNotNull($content->publish_begin);
        $this->assertNull($content->publish_end);

        // siteがある場合
        $parent = $this->Contents->get(23);
        $parent->name = '/s/';
        $this->Contents->save($parent);
        // メインコンテンツ更新
        $mainContent = $this->Contents->get(100);
        $mainContent->type = 'ContentFolder';
        $mainContent->name = 'test_edit';
        $this->Contents->save($mainContent);
        // サブコンテンツとして登録
        $new = $this->Contents->newEntity([
            'id' => 101,
            'name' => 'test_edit',
            'type' => 'ContentFolder',
            'title' => 'relatedMainContent',
            'url' => '/test_edit/',
            'site_id' => 2,
            'created_date' => FrozenTime::now(),
            'parent_id' => 23
        ]);
        $subContent = $this->Contents->save($new);
//        $this->execPrivateMethod($this->Contents, 'updateSystemData', [$subContent]);
        // main_site_content_idが設定されてるか確認
        $this->assertEquals($mainContent->id, $subContent->main_site_content_id);
    }

    /**
     * 子ノードのシステムデータを全て更新する
     */
    public function testUpdateChildren()
    {
        $this->Contents->updateChildren(18);
        // 孫のurlが更新されてるか確認
        $this->assertEquals("/ツリー階層削除用フォルダー(親)/ツリー階層削除用フォルダー(子)/ツリー階層削除用フォルダー(孫)/", rawurldecode($this->Contents->get(20)->url));

        // 公開状態・公開期間を更新した際に配下のコンテンツも更新される
        //- 親更新
        $tree1Content = $this->Contents->get(18);
        $tree1Content->self_status = false;
        $tree1Content->self_publish_begin = '2022-06-20 00:00:00';
        $tree1Content->self_publish_end = '2022-06-30 00:00:00';
        $this->Contents->save($tree1Content);
        //- 子確認
        $tree2Content = $this->Contents->get(19);
        $this->assertEquals(false, $tree2Content->status);
        $this->assertEquals('2022-06-20 00:00:00', $tree2Content->publish_begin->i18nFormat('yyyy-MM-dd HH:mm:ss'));
        $this->assertEquals('2022-06-30 00:00:00', $tree2Content->publish_end->i18nFormat('yyyy-MM-dd HH:mm:ss'));
        //- 孫確認
        $tree3Content = $this->Contents->get(20);
        $this->assertEquals(false, $tree3Content->status);
        $this->assertEquals('2022-06-20 00:00:00', $tree3Content->publish_begin->i18nFormat('yyyy-MM-dd HH:mm:ss'));
        $this->assertEquals('2022-06-30 00:00:00', $tree3Content->publish_end->i18nFormat('yyyy-MM-dd HH:mm:ss'));

        // 公開状態が異なる場合は非公開を優先
        // - 孫更新
        $tree3Content->self_status = false;
        $this->Contents->save($tree3Content);
        // - 親更新
        $tree1Content->self_status = true;
        $this->Contents->save($tree1Content);
        // - 孫確認
        $tree3Content = $this->Contents->get(20);
        $this->assertEquals(false, $tree3Content->status);

        // - 孫更新
        $tree3Content->self_status = true;
        $this->Contents->save($tree3Content);
        // - 親更新
        $tree1Content->self_status = false;
        $this->Contents->save($tree1Content);
        // - 孫確認
        $tree3Content = $this->Contents->get(20);
        $this->assertEquals(false, $tree3Content->status);
    }

    /**
     * タイプよりコンテンツを取得する
     *
     * @param string $type コンテントのタイプ
     * @param int $entityId
     * @param mixed $expects 期待するコンテントのid (存在しない場合は空配列)
     * @dataProvider findByTypeDataProvider
     */
    public function testFindByType($type, $entityId, $expects)
    {
        $result = $this->Contents->findByType($type, $entityId);
        if ($result) {
            $result = $result->id;
        }
        $this->assertEquals($expects, $result);
    }

    public static function findByTypeDataProvider()
    {
        return [
            ['BcMail.MailContent', null, 9],    // entityId指定なし
            ['BcBlog.BlogContent', 31, 10],    // entityId指定あり
            ['ContentFolder', 1, 1],                // プラグイン指定なし
            ['BcBlog.BlogComment', null, null],    // 存在しないタイプ
            [false, null, null]                // 異常系
        ];
    }

    /**
     * タイプよりコンテンツを削除する
     */
    public function testDeleteByType()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * 公開済の conditions を取得
     */
    public function testGetConditionAllowPublish()
    {
        $result = $this->Contents->getConditionAllowPublish();
        $this->assertEquals(true, $result['Contents.status']);
        $this->assertArrayHasKey('Contents.publish_begin <=', $result[0]['or'][0]);
        $this->assertEquals(null, $result[0]['or'][1]['Contents.publish_begin IS']);
        $this->assertArrayHasKey('Contents.publish_end >=', $result[1]['or'][0]);
        $this->assertEquals(null, $result[1]['or'][1]['Contents.publish_end IS']);
    }


    /**
     * ID を指定して公開状態かどうか判定する
     */
    public function testIsPublishById()
    {
        $this->assertTrue($this->Contents->isPublishById(4));
        $content = $this->Contents->get(4);
        $content->self_status = false;
        $this->Contents->save($content);
        $this->assertFalse($this->Contents->isPublishById(4));
    }

    /**
     * 公開されたURLが存在するか確認する
     */
    public function testExistsPublishUrl()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * testUpdatePublishDate
     *
     * @return void
     * @dataProvider updatePublishDateDataProvider
     */
    public function testUpdatePublishDate($date, $expected)
    {
        $content = $this->Contents->get(1);
        $content->self_publish_begin = $date['self_publish_begin'];
        $content->self_publish_end = $date['self_publish_end'];
        $content = $this->execPrivateMethod($this->Contents, 'updatePublishDate', [$content]);
        foreach($expected as $expectedKey => $expectedValue) {
            if ($expectedValue !== null) {
                $this->assertEquals($expectedValue, $content->{$expectedKey}->__toString());
            } else {
                $this->assertNull($content->{$expectedKey});
            }
        }
    }

    public static function updatePublishDateDataProvider()
    {
        return [
            // 日付更新の場合
            [
                [
                    'self_publish_begin' => new FrozenTime('2022/12/01 00:00:00'),
                    'self_publish_end' => new FrozenTime('2022/12/30 00:00:00'),
                ],
                [
                    'publish_begin' => '2022-12-01 00:00:00',
                    'publish_end' => '2022-12-30 00:00:00',
                ]
            ],
            // nullになる場合
            [
                [
                    'self_publish_begin' => null,
                    'self_publish_end' => null,
                ],
                [
                    'publish_begin' => null,
                    'publish_end' => null,
                ]
            ],
        ];
    }


    /**
     * データが公開済みかどうかチェックする
     *
     * @dataProvider isPublishDataProvider
     */
    public function testIsPublish($status, $publishBegin, $publishEnd, $expected)
    {
        $result = $this->Contents->isPublish($status, $publishBegin, $publishEnd);
        $this->assertEquals($expected, $result);
    }

    public static function isPublishDataProvider()
    {
        // 公開期間に現在日時からの相対日時を指定するケースは、データプロバイダで
        // 日時を確定させるとテスト実行までの経過時間により結果が変わってしまうため、
        // testIsPublishWithPublishPeriod() に分離している。
        return [
            [true, '', '', true],
            [false, '', '', false],
            [true, '0000-00-00 00:00:00', '', true],
            [true, '0000-00-00 00:00:01', '', true],
            [true, '', '0000-00-00 00:00:00', true],
            [true, '', '0000-00-00 00:00:01', false],
        ];
    }

    /**
     * データが公開済みかどうかチェックする（公開期間を指定した場合）
     *
     * 日時はテスト実行時点で生成し、データプロバイダには持たせない。
     */
    public function testIsPublishWithPublishPeriod()
    {
        // 公開開始日時が未来の場合は非公開
        $this->assertFalse($this->Contents->isPublish(true, $this->createDateTime('+1 hour'), ''));
        $this->assertFalse($this->Contents->isPublish(true, new FrozenTime($this->createDateTime('+1 hour')), ''));
        // 公開開始日時が過去の場合は公開
        $this->assertTrue($this->Contents->isPublish(true, $this->createDateTime('-1 hour'), ''));
        $this->assertTrue($this->Contents->isPublish(true, new FrozenTime($this->createDateTime('-1 hour')), ''));
        // 公開終了日時が未来の場合は公開
        $this->assertTrue($this->Contents->isPublish(true, '', $this->createDateTime('+1 hour')));
        $this->assertTrue($this->Contents->isPublish(true, '', new FrozenTime($this->createDateTime('+1 hour'))));
        // 公開終了日時が過去の場合は非公開
        $this->assertFalse($this->Contents->isPublish(true, '', $this->createDateTime('-1 hour')));
        $this->assertFalse($this->Contents->isPublish(true, '', new FrozenTime($this->createDateTime('-1 hour'))));
        // 公開期間内の場合は公開
        $this->assertTrue($this->Contents->isPublish(true, $this->createDateTime('-1 hour'), $this->createDateTime('+1 hour')));
        // 公開期間が終了している場合は非公開
        $this->assertFalse($this->Contents->isPublish(true, $this->createDateTime('-2 hours'), $this->createDateTime('-1 hour')));
    }

    /**
     * 現在からの相対指定を日時文字列に変換する
     *
     * tests/bootstrap.php の Chronos::setTestNow() により FrozenTime の現在日時は
     * テスト起動時点で固定される。一方、判定対象の ContentsTable::isPublish() は
     * date() による実時間で比較するため、FrozenTime::now() を基準にすると
     * テストスイートの実行が長引いた際に両者がズレて不安定になる。
     * そのため、実時間を基準に日時を生成する。
     *
     * @param string $modifier strtotime() が解釈できる相対指定
     * @return string
     */
    private function createDateTime(string $modifier): string
    {
        return date('Y-m-d H:i:s', strtotime($modifier));
    }

    /**
     * 移動元のコンテンツと移動先のディレクトリから移動が可能かチェックする
     * @throws Exception
     * @dataProvider isMovableDataProvider
     */
    public function testIsMovable($siteRelated, $currentId, $parentId, $expects)
    {
        $this->markTestIncomplete('こちらのテストはまだ未確認です');
        $this->loadFixtures('ContentIsMovable');
        if (!$siteRelated) {
            $site = $this->Content->Site->find('first', [
                'conditions' => ['id' => 2],
                'recursive' => -1
            ]);
            $site['Site']['relate_main_site'] = false;
            $this->Content->Site->save($site, ['callbacks' => false]);
        }
        $this->assertEquals($expects, $this->Content->isMovable($currentId, $parentId));
    }

    public static function isMovableDataProvider()
    {
        return [
            [false, 2, 3, false],    // ファイルを移動、同じファイル名が存在
            [false, 2, 5, false],    // ファイルを移動、同じフォルダ名が存在
            [false, 2, 7, true],    // ファイルを移動、同じ名称が存在しない
            [false, 6, 1, false],    // フォルダを移動、同じファイル名が存在
            [false, 8, 1, false],    // フォルダを移動、同じフォルダ名が存在
            [false, 6, 7, true],    // フォルダを移動、同じ名称が存在しない
            [true, 2, 7, false],    // ファイルを移動、別サイトに同じファイル名が存在
            [true, 6, 7, false],    // フォルダを移動、別サイトに同じファイル名が存在
        ];
    }

    /**
     * URL用に文字列を変換する
     *
     * できるだけ可読性を高める為、不要な記号は除外する
     * @param string $value
     * @param bool $isEncoded
     * @return void
     * @dataProvider urlencodeDataProvider
     */
    public function testUrlencode($value, $encodedExpected, $decodedExpected)
    {
        $encoded = $this->execPrivateMethod($this->Contents, 'urlEncode', [$value]);
        $this->assertEquals($encodedExpected, $encoded);
        $this->assertEquals($decodedExpected, rawurldecode($encoded));
    }

    public static function urlencodeDataProvider()
    {
        return [
            ['あああ', '%E3%81%82%E3%81%82%E3%81%82', 'あああ'],
            ['______%%%あああ', '%E3%81%82%E3%81%82%E3%81%82', 'あああ'],
            ['test', 'test', 'test'],
            // エンコード済みの値は完全にデコードしてから整形する（二重エンコードで記号除去を迂回させない）
            ['%E3%81%82%E3%81%82%E3%81%82', '%E3%81%82%E3%81%82%E3%81%82', 'あああ'],
            ['%2522%253E%253Csvg%2520onload%253Dalert(1)%253E', 'svg_onload_alert_1', 'svg_onload_alert_1'],
            ['%22%3E%3Csvg%3E', 'svg', 'svg'],
        ];
    }

    /**
     * オフセットを元にコンテンツを移動する
     * @param mixed $id
     * @param mixed $offset
     * @dataProvider moveOffsetDataProvider
     */
    public function testMoveOffset($id, $offset)
    {
        $target = $this->Contents->moveOffset($id, $offset);
        $origin = $this->Contents->get($id + $offset);
        if ($offset > 0) {
            $this->assertGreaterThan($origin->lft, $target->lft);
        } else {
            $this->assertLessThan($origin->lft, $target->lft);
        }
    }

    public static function moveOffsetDataProvider()
    {
        return [
            // サービス2でテスト
            [12, 1],
            [12, -1]
        ];
    }


    /**
     * 親のテンプレートを取得する
     */
    public function testGetParentTemplate()
    {

        $this->assertEquals('default', $this->Contents->getParentTemplate(1));
        // サービスフォルダ以下のサービス１からサービスフォルダのlayout_templateが取得できているかを確認
        $this->assertEquals('serviceTemplate', $this->Contents->getParentTemplate(11));
    }

    /**
     * コンテンツを移動する
     *
     * 基本的に targetId の上に移動する前提となる
     * targetId が空の場合は、同親中、一番下に移動する
     */
    public function testMove()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * 同じ階層における並び順を取得
     *
     * id が空の場合は、一番最後とみなす
     */
    public function testGetOrderSameParent()
    {
        // parent_id=6の全体数
        $this->assertEquals(3, $this->Contents->getOrderSameParent("", "6"));
        // parent_id=6のコンテンツ順序
        $this->assertEquals(1, $this->Contents->getOrderSameParent("11", "6"));
        $this->assertEquals(2, $this->Contents->getOrderSameParent("12", "6"));
        $this->assertEquals(3, $this->Contents->getOrderSameParent("13", "6"));
    }

    /**
     * 関連サイトの関連コンテンツを取得する
     */
    public function testGetRelatedSiteContents()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * 全てのURLをデータの状況に合わせ更新する
     */
    public function testUpdateAllUrl()
    {
        $this->markTestIncomplete('このテストは、まだ実装されていません。');
    }

    /**
     * 指定したコンテンツ配下のコンテンツのURLを一括更新する
     */
    public function testUpdateChildrenUrl()
    {
        $this->assertTrue($this->Contents->updateChildrenUrl(19));
        $child = $this->Contents->find('children', for: 19)->select(['url', 'id'])->orderBy('lft')->first();
        $this->assertEquals('/ツリー階層削除用フォルダー(親)/ツリー階層削除用フォルダー(子)/ツリー階層削除用フォルダー(孫)/', $child->url);
    }

    /**
     * コンテンツ管理のツリー構造をリセットする
     */
    public function testResetTree()
    {
        $dbService = new BcDatabaseService();
        $dbService->truncate('contents');
        $dbService->truncate('content_folders');
        $dbService->truncate('pages');
        $this->loadFixtureScenario(SmallSetContentsScenario::class);
        $this->assertTrue($this->Contents->resetTree());

        $expectedLeftRight = [
            ['lft' => 1, 'rght' => 10],
            ['lft' => 2, 'rght' => 3],
            ['lft' => 4, 'rght' => 5],
            ['lft' => 6, 'rght' => 7],
            ['lft' => 8, 'rght' => 9]
        ];
        $contents = $this->Contents->find()->toArray();
        foreach($contents as $index => $content) {
            $this->assertEquals($content->lft, $expectedLeftRight[$index]['lft']);
            $this->assertEquals($content->rght, $expectedLeftRight[$index]['rght']);
        }
    }

    /**
     * URLからコンテンツを取得する
     *
     * Siteのデータを用意する必要がある
     *
     * @param string $url
     * @param string $publish
     * @param bool $extend
     * @param bool $sameUrl
     * @param bool $useSubDomain
     * @param bool $expected
     * @dataProvider findByUrlDataProvider
     * @TODO sameUrl / useSubDomain のテストが書けていない
     */
    public function testFindByUrl($expected, $url, $publish = true, $extend = false, $sameUrl = false, $useSubDomain = false)
    {
        $this->markTestIncomplete('loadFixtures を利用すると全体のテストが失敗してしまうためスキップ。対応方法検討要');
        $this->loadFixtures('Model\Table\Content\ContentStatusCheck', 'Sites');
        $result = (bool)$this->Contents->findByUrl($url, $publish, $extend, $sameUrl, $useSubDomain);
        $this->assertEquals($expected, $result);
    }

    public static function findByUrlDataProvider()
    {
        return [
            [true, '/about', true],
            [false, '/service', true],
            [true, '/service', false],
            [false, '/hoge', false],
            [true, '/news/archives/1', true, true],
            [false, '/news/archives/1', true, false],
        ];
    }

    /**
     * testDisableUpdatingSystemData
     *
     * @return void
     */
    public function testDisableAndEnableUpdatingSystemData()
    {
        $reflection = new ReflectionClass($this->Contents);
        $property = $reflection->getProperty('updatingSystemData');
        // 無効化
        $this->Contents->disableUpdatingSystemData();
        $this->assertFalse($property->getValue($this->Contents));
        // 有効化
        $this->Contents->enableUpdatingSystemData();
        $this->assertTrue($property->getValue($this->Contents));
    }

    /**
     * test copyEyecatchFile
     *
     * @return void
     */
    public function testCopyEyecatchFile()
    {
        // eyecatchが未設定の場合は何もせずそのまま返す
        $content = $this->Contents->get(1);
        $result = $this->Contents->copyEyecatchFile($content);
        $this->assertSame($content, $result);

        // eyecatchが設定されている場合は新IDでファイルをリネームコピーする
        $savePath = $this->Contents->getSaveDir();
        touch($savePath . 'test.txt');
        $this->Contents->updateAll(['eyecatch' => 'test.txt'], ['id' => 1]);
        $content = $this->Contents->get(1);

        $result = $this->Contents->copyEyecatchFile($content);

        $this->assertEquals('00000001_eyecatch.txt', $result->eyecatch);
        $this->assertFileExists($savePath . 'test.txt');
        $this->assertFileExists($savePath . '00000001_eyecatch.txt');
        $saved = $this->Contents->get(1);
        $this->assertEquals('00000001_eyecatch.txt', $saved->eyecatch);

        @unlink($savePath . 'test.txt');
        @unlink($savePath . '00000001_eyecatch.txt');
    }
}
