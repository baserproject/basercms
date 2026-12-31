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

namespace BcBlog\View\Helper;

use BaserCore\Error\BcException;
use BaserCore\Event\BcEventDispatcherTrait;
use BaserCore\Model\Entity\Content;
use BaserCore\Service\ContentsService;
use BaserCore\Service\ContentsServiceInterface;
use BaserCore\Service\SitesService;
use BaserCore\Service\SitesServiceInterface;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcUtil;
use BaserCore\View\Helper\BcBaserHelper;
use BaserCore\View\Helper\BcContentsHelper;
use BaserCore\View\Helper\BcTimeHelper;
use BaserCore\View\Helper\BcUploadHelper;
use BcBlog\Model\Entity\BlogPost;
use BcBlog\Model\Entity\BlogTag;
use BcBlog\Model\Table\BlogCategoriesTable;
use BcBlog\Model\Table\BlogPostsTable;
use BcBlog\Service\BlogContentsService;
use BcBlog\Service\BlogContentsServiceInterface;
use BcBlog\Service\BlogPostsService;
use BcBlog\Service\BlogPostsServiceInterface;
use BcBlog\Service\BlogTagsService;
use BcBlog\Service\BlogTagsServiceInterface;
use BcBlog\Service\Front\BlogFrontService;
use BcBlog\Service\Front\BlogFrontServiceInterface;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Datasource\ResultSetInterface;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use Cake\View\Helper;
use Cake\View\View;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use BaserCore\Annotation\UnitTest;
use BcMail\View\Helper\MailHelper;

/**
 * ブログヘルパー
 * @property BcTimeHelper $BcTime BcTimeヘルパ
 * @property BcBaserHelper $BcBaser BcBaserヘルパ
 * @property BcUploadHelper $BcUpload BcUploadヘルパ
 * @property BcContentsHelper $BcContents BcContentsヘルパ
 * @property Helper\HtmlHelper $Html
 * @property Helper\UrlHelper $Url
 */
#[\AllowDynamicProperties]
class BlogHelper extends Helper
{

    /**
     * Trait
     */
    use BcContainerTrait;
    use BcEventDispatcherTrait;

    /**
     * ヘルパー
     *
     * @var array
     */
    public array $helpers = [
        'Html',
        'Url',
        'BaserCore.BcTime',
        'BaserCore.BcBaser',
        'BaserCore.BcUpload',
        'BaserCore.BcContents'
    ];

    /**
     * ブログコンテンツサービス
     * @var BlogContentsServiceInterface
     */
    public $BlogContentsService = null;

    /**
     * コンテンツ
     *
     * @var array
     */
    public $content = null;

    /**
     * isSameSiteBlogContent の判定結果のリクエスト内キャッシュ
     *
     * @var array<string, bool>
     */
    private array $isSameSiteBlogContentCache = [];

    /**
     * コンストラクタ
     *
     * @param View $View Viewオブジェクト
     * @param array $settings 設定
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function __construct(View $view, array $config = [])
    {
        parent::__construct($view, $config);
        // インストールが完了している場合のみ実行
        // インストール時に呼び出された際にサービスが利用できないため
        if(BcUtil::isInstalled() && $view->getName() !== 'Error') {
            $this->BlogContentsService = $this->getService(BlogContentsServiceInterface::class);
            $this->setContent();
        }
    }

    /**
     * ブログコンテンツデータをセットする
     *
     * アイキャッチを利用する場合に必ず設定が必要
     *
     * @param int|null $blogContentId ブログコンテンツID（初期値 : null）※ 省略した場合は、ビューにセットされているブログコンテンツ
     * @param int|null $contentId コンテンツID。エイリアスなど、特定のコンテンツを利用する場合に指定（初期値 : null）
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setContent($blogContentId = null, $contentId = null)
    {
        if($this->currentBlogContent) {
            if(is_null($blogContentId)) return;
            if($blogContentId === $this->currentBlogContent->id) return;
        }

        if($blogContentId) {
            if(!$this->BlogContentsService) return;
            try {
                $this->currentBlogContent = $this->BlogContentsService->get($blogContentId);
            } catch(RecordNotFoundException) {
                $this->currentBlogContent = null;
                $this->currentContent = null;
                return;
            } catch(\Throwable $e) {
                throw $e;
            }
            $contentTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');

            if($contentId) {
                $content = $contentTable->find()->where([
                    'Contents.id' => $contentId,
                ])->first();
            } else {
                $content = $contentTable->find()->where([
                    'Contents.entity_id' => $this->currentBlogContent->id,
                    'Contents.type' => 'BlogContent',
                    'Contents.alias_id IS' => null,
                ])->first();
            }
            $this->currentContent = $content;
        } else {
            if ($this->getView()->get('blogContent')) {
                $this->currentBlogContent = $this->getView()->get('blogContent');
                $this->currentContent = $this->currentBlogContent->content;
            }
        }

        if($this->currentBlogContent?->id) {
            /* @var BlogPostsTable $blogPostTable */
            $blogPostTable = TableRegistry::getTableLocator()->get('BcBlog.BlogPosts');
            $blogPostTable->setupUpload($this->currentBlogContent->id);
        }
    }

    /**
     * ブログIDを出力する
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function currentBlogId()
    {
        echo $this->getCurrentBlogId();
    }

    /**
     * ブログIDを取得する
     *
     * @return integer
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCurrentBlogId()
    {
        return $this->currentBlogContent->id;
    }

    /**
     * ブログのコンテンツ名を出力する
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function blogName()
    {
        echo $this->getBlogName();
    }

    /**
     * ブログのコンテンツ名を取得する
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getBlogName()
    {
        return $this->currentContent->name;
    }

    /**
     * ブログタイトルを出力する
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function title()
    {
        echo $this->getTitle();
    }

    /**
     * タイトルを取得する
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getTitle()
    {
        if(!$this->currentContent) {
            $this->setContent();
        }
        return $this->currentContent->title;
    }

    /**
     * ブログの説明文を取得する
     *
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getDescription()
    {
        return $this->currentBlogContent->description;
    }

    /**
     * ブログの説明文を出力する
     *
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function description()
    {
        echo $this->getDescription();
    }

    /**
     * ブログの説明文が指定されているかどうかを判定する
     *
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    public function descriptionExists()
    {
        if (!empty($this->currentBlogContent->description)) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * 記事のタイトルを出力する
     *
     * テンプレートでは、$this->BcBaser->blogPostTitle() で呼び出す。
     *
     * @param BlogPost $post ブログ記事データ
     * @param boolean $link 詳細ページへのリンクをつける場合には、true を指定する（初期値 : true）
     * @param array $options オプション（初期値 : []）
     *  - `escape` : エスケープ処理を行うかどうか（初期値 : true）
     *  ※ その他のオプションについては、BlogHelper::getPostLink() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function postTitle(BlogPost $post, bool $link = true, array $options = []): void
    {
        echo $this->getPostTitle($post, $link, $options);
    }

    /**
     * 記事タイトルを取得する
     *
     * @param BlogPost $post ブログ記事データ
     * @param boolean $link 詳細ページへのリンクをつける場合には、true を指定する（初期値 : true）
     * @param array $options オプション（初期値：arary()）
     *    - `escape` : エスケープ処理を行うかどうか
     *    ※ その他のオプションについては、HtmlHelper::link() を参照
     * @return string 記事タイトル
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostTitle($post, $link = true, $options = [])
    {
        $options = array_merge([
            'escape' => true
        ], $options);
        $title = $post->title;
        if ($link) {
            $title = $this->getPostLink($post, $title, $options);
        } else {
            if (!empty($options['escape'])) {
                $title = h($title);
            }
        }
        return $title;
    }

    /**
     * 記事へのリンクを取得する
     *
     * @param BlogPost $post ブログ記事データ
     * @param string $title タイトル
     * @param array $options オプション（初期値 : []）
     *  - `escape` : タイトルとHTML属性をエスケープするかどうか（初期値 : true）
     *  - `full` : URLをフルパスで出力するかどうか（初期値 : 現在のサイトと別のサイトの記事の場合は true）
     *  ※ その他のオプションについては、BcBaserHelper::getLink() を参照
     * @return string 記事へのリンク
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostLink($post, $title, $options = [])
    {
        $options = array_merge([
            'escape' => true,
            'full' => !$this->isSameSiteBlogContent($post->blog_content_id)
        ], $options);

        $url = $this->getPostLinkUrl($post, false, $options['full']);

        // EVENT BcBlog.Blog.beforeGetPostLink
        $event = $this->dispatchLayerEvent('beforeGetPostLink', [
            'post' => $post,
            'title' => $title,
            'options' => $options,
            'url' => $url,
        ], ['class' => 'Blog', 'plugin' => 'BcBlog']);
        if ($event !== false) {
            $options = ($event->getResult() === null || $event->getResult() === true)? $event->getData('options') : $event->getResult();
            $post = $event->getData('post');
            $title = $event->getData('title');
            $url = $event->getData('url');
        }

        $out = $this->BcBaser->getLink($title, $url, $options);

        // EVENT BcBlog.Blog.afterGetPostLink
        $event = $this->dispatchLayerEvent('afterGetPostLink', [
            'post' => $post,
            'title' => $title,
            'out' => $out,
            'url' => $url,
        ], ['class' => 'Blog', 'plugin' => 'BcBlog']);
        if ($event !== false) {
            $out = ($event->getResult() === null || $event->getResult() === true)? $event->getData('out') : $event->getResult();
        }
        return $out;
    }

    /**
     * ブログ記事のURLを取得する
     *
     * テンプレートでは、$this->BcBaser->getBlogPostLinkUrl() で呼び出す。
     *
     * @param BlogPost $post ブログ記事データ
     * @param bool $base ベースとなるURLを付与するかどうか（初期値 : true）※ $full が false の場合のみ有効
     * @param bool $full http からのフルのURLかどうか（初期値 : true）
     * @return string ブログ記事のURL。コンテンツを特定できない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostLinkUrl(BlogPost $post, bool $base = true, bool $full = true)
    {
        $this->setContent($post->blog_content_id);
        if (!$this->currentContent) return '';
        $blogPostsService = $this->getService(BlogPostsServiceInterface::class);
        $url = $blogPostsService->getUrl($this->currentContent, $post, $full);
        if ($base && !$full) {
            return $this->Url->build($url);
        } else {
            return $url;
        }
    }

    /**
     * 記事へのリンクを出力する
     *
     * @param BlogPost $post ブログ記事データ
     * @param string $title タイトル
     * @param array $options オプション（初期値 : []）
     *  ※ BlogHelper::getPostLink() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function postLink($post, $title, $options = [])
    {
        echo $this->getPostLink($post, $title, $options);
    }

    /**
     * 記事の本文を表示する
     *
     * @param BlogPost $post ブログ記事データ
     * @param boolean $moreText 詳細データを表示するかどうか（初期値 : true）
     * @param mixed $moreLink 詳細ページへのリンクを表示するかどうか。true に指定した場合、
     *    「≫ 続きを読む」という文字列がリンクとして表示される。（初期値 : false）
     * また、文字列を指定するとその文字列がリンクとなる
     * @param mixed $cut 文字をカットするかどうかを真偽値で指定。カットする場合、文字数を数値で入力（初期値 : false）
     * @param mixed $lastText 本文後に文字列を挿入するかを真偽値で指定。挿入する場合、テキストを入力（初期値 : false）
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function postContent(
        BlogPost $post,
        bool $moreText = true,
        mixed $moreLink = false,
        mixed $cut = false,
        mixed $lastText = false
    )
    {
        echo $this->getPostContent($post, $moreText, $moreLink, $cut, $lastText);
    }

    /**
     * 記事の本文を取得する
     *
     * @param BlogPost $post ブログ記事データ
     * @param boolean $moreText 詳細データを表示するかどうか（初期値 : true）
     * @param mixed $moreLink 詳細ページへのリンクを表示するかどうか。true に指定した場合、
     *    「≫ 続きを読む」という文字列がリンクとして表示される。（初期値 : false）
     * また、文字列を指定するとその文字列がリンクとなる
     * @param mixed $cut 文字をカットするかどうかを真偽値で指定。カットする場合、文字数を数値で入力（初期値 : false）
     * @param mixed $lastText 本文後に文字列を挿入するかを真偽値で指定。挿入する場合、テキストを入力（初期値 : false）
     * @return string 記事本文
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostContent(
        BlogPost $post,
        bool $moreText = true,
        mixed $moreLink = false,
        mixed $cut = false,
        mixed $lastText = false
    )
    {
        if ($cut) {
            // $cut を指定した場合も $moreText と use_content を尊重する。
            // ここで content と detail を無条件に連結すると、
            // 「詳細を表示しない」指定の一覧で本文まで抜粋に出てしまう。
            $source = '';
            if ($this->currentBlogContent->use_content ?? true) {
                $source .= $post->content;
            }
            if ($moreText) {
                $source .= $post->detail;
            }
            $out = str_replace(["\r\n", "\r", "\n"], '', $source);
            $out = html_entity_decode($out, ENT_QUOTES, 'UTF-8');
            if ($lastText && mb_strlen(strip_tags($out)) > $cut) {
                $out = mb_substr(strip_tags($out), 0, $cut, 'UTF-8') . strip_tags($lastText);
            } else {
                $out = mb_substr(strip_tags($out), 0, $cut, 'UTF-8');
            }
        } else {
            $out = $this->BcBaser->getElement('BcBlog.blog_post_content', [
                'moreText' => $moreText,
                'useContent' => $this->currentBlogContent->use_content,
                'post' => $post
            ]);
        }
        if ($moreLink && trim($post->detail) != "<br>") {
            if ($moreLink === true) $moreLink = __d('baser_core', '≫ 続きを読む');
            $out .= $this->BcBaser->getElement('BcBlog.blog_post_content_more', [
                'moreLink' => $moreLink,
                'post' => $post
            ]);
        }
        return $out;
    }

    /**
     * 記事の詳細を表示する
     *
     * @param BlogPost $post ブログ記事データ
     * @param array $options オプション（初期値 : []）
     *  - `cut` : 表示する文字数。指定した場合はHTMLタグを取り除く（初期値 : false）
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function postDetail(BlogPost $post, array $options = [])
    {
        echo $this->getPostDetail($post, $options);
    }

    /**
     * 記事の詳細を取得する
     *
     * @param BlogPost $post ブログ記事データ
     * @param array $options オプション（初期値 : array()）
     *    - `cut` : 文字をカットするかどうかを真偽値で指定。カットする場合、文字数を数値で入力（初期値 : false）
     * @return string 記事本文
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostDetail(BlogPost $post, array $options = [])
    {
        $options = array_merge([
            'cut' => false
        ], $options);
        $cut = $options['cut'];
        unset($options['cut']);
        $out = $post->detail;
        if ($cut) {
            $out = mb_substr(strip_tags($out), 0, $cut, 'UTF-8');
        }
        return $out;
    }

    /**
     * 記事が属するカテゴリ名を出力する
     *
     * @param BlogPost $post 記事データ
     * @param array $options オプション（初期値 : array()）
     *    - `link` : リンクをつけるかどうか（初期値 : true）
     *    ※ その他のオプションは、`link`オプションが`true`の場合に
     *    生成されるa要素の属性設定となる。（HtmlHelper::link() を参照）
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function category(BlogPost $post, array $options = [])
    {
        echo $this->getCategory($post, $options);
    }

    /**
     * 記事が属するカテゴリ名を取得する
     *
     * @param BlogPost $post 記事データ
     * @param array $options オプション（初期値 : array()）
     *    - `link` : リンクをつけるかどうか（初期値 : true）
     *    ※ その他のオプションは、`link`オプションが`true`の場合に
     *    生成されるa要素の属性設定となる。（HtmlHelper::link() を参照）
     * @return string カテゴリ名
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCategory(BlogPost $post, array $options = [])
    {
        if (!empty($post->blog_category->name)) {

            $options = array_merge(['link' => true], $options);
            $link = false;

            if ($options['link']) {
                $link = true;
            }

            unset($options['link']);

            if ($link) {
                $options['base'] = false;
                return $this->Html->link($post->blog_category->title, $this->getCategoryUrl($post->blog_category->id, $options), $options, null);
            } else {
                return $post->blog_category->title;
            }
        } else {
            return '';
        }
    }

    /**
     * タグを出力する
     *
     * 複数所属する場合は複数出力する
     *
     * @param array $post 記事データ
     * @param string $separator 区切り文字（初期値 :  , ）
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function tag($post, $separator = ' , ')
    {
        echo $this->getTag($post, $separator);
    }

    /**
     * タグを取得する
     *
     * 複数所属する場合は複数取得する
     *
     * @param array $post 記事データ
     * @param string $options
     *    - `separator` : 区切り文字（初期値 :  , ）
     *    - `tag` : リンク付きのタグで出力するかどうか（初期値 : true）
     *        ※ link に統合予定
     *    - `link` : リンク付きのタグで出力するかどうか（初期値 : true）
     *    ※ 文字列で指定した場合は、separator として扱う
     * @return mixed ''|string|array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getTag($post, $options = [])
    {
        if ($options && is_string($options)) {
            $separator = $options;
            $options = [];
            $options['separator'] = $separator;
        }
        $options = array_merge([
            'separator' => ' , ',
            'tag' => true,
            'crossing' => false,
            'link' => true
        ], $options);
        $tags = [];
        if ($options['crossing']) {
            $crossingId = null;
        } else {
            $crossingId = $this->currentBlogContent->id;
        }
        if ($options['tag'] === false) {
            $options['link'] = false;
        }
        if (!empty($post->blog_tags)) {
            foreach($post->blog_tags as $tag) {
                if ($options['link']) {
                    $tags[] = $this->BcBaser->getLink($tag['name'], $this->getTagLinkUrl($crossingId, $tag, false), ['escape' => true]);
                } else {
                    $tags[] = [
                        'name' => $tag['name'],
                        'url' => $this->getTagLinkUrl($crossingId, $tag)
                    ];
                }
            }
        }
        if ($tags) {
            if ($options['link']) {
                return implode($options['separator'], $tags);
            } else {
                return $tags;
            }
        } else {
            return '';
        }
    }

    /**
     * カテゴリ一覧へのURLを取得する
     *
     * [注意] BcBaserHelper::link() などのリンク関数に渡す場合は、`base` に false を指定する
     *
     * @param int $blogCategoryId ブログカテゴリID
     * @param array $options オプション（初期値 : []）
     *  - `query` : URLに付けるクエリパラメータの連想配列（初期値 : []）
     *  - `base` : ベースとなるURLを付与するかどうか（初期値 : true）
     * @return string カテゴリ一覧へのURL。コンテンツを特定できない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCategoryUrl($blogCategoryId, $options = [])
    {
        $options = array_merge([
            'query' => [],
            'base' => true
        ], $options);
        $blogCategoriesTable = TableRegistry::getTableLocator()->get('BcBlog.BlogCategories');
        $blogCategory = $blogCategoriesTable->get($blogCategoryId);
        $categoryPath = $blogCategoriesTable->find('path', for: $blogCategoryId);
        $blogContentId = $blogCategory->blog_content_id;
        $this->setContent($blogContentId);
        // 記事が見つからないページなど、コンテンツを特定できない場合は
        // currentContent が null のままになる。URL を組み立てられないので何も返さない。
        if (!$this->currentContent) {
            return '';
        }
        $sitesTable = TableRegistry::getTableLocator()->get('BaserCore.Sites');
        $site = $sitesTable->findByUrl($this->currentContent->url);
        $contentUrl = $this->BcBaser->getContentsUrl($this->currentContent->url, !$this->isSameSiteBlogContent($blogContentId), !empty($site->use_subdomain), false);
        $path = ['category'];
        if ($categoryPath) {
            foreach($categoryPath as $category) {
                $path[] = rawurldecode($category->name);
            }
        }
        $url = $contentUrl . 'archives/' . implode('/', $path);
        if ($options['query']) {
            $queryArray = [];
            foreach($options['query'] as $key => $value) {
                $queryArray[] = $key . '=' . $value;
            }
            $url .= '?' . implode('&', $queryArray);
        }
        if ($options['base']) {
            return $this->Url->build($url);
        } else {
            return $url;
        }
    }

    /**
     * 記事の登録日を出力する
     *
     * @param BlogPost $post ブログ記事
     * @param string $format 日付フォーマット（初期値 : Y/m/d）
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function postDate(BlogPost $post, string $format = 'Y/m/d')
    {
        echo $this->getPostDate($post, $format);
    }

    /**
     * 登録日
     *
     * @param array $post ブログ記事
     * @param string $format 日付フォーマット（初期値 : Y/m/d）
     * @return string 登録日
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostDate(BlogPost $post, $format = 'Y/m/d')
    {
        if (!isset($this->BcTime)) {
            $this->BcTime = new BcTimeHelper($this->_View);
        }
        return $this->BcTime->format($post->posted, $format);
    }

    /**
     * 記事の投稿者を出力する
     *
     * @param BlogPost $post ブログ記事
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function author(BlogPost $post)
    {
        echo h($this->BcBaser->getUserName($post->user));
    }

    /**
     * カテゴリーの一覧をリストタグで取得する
     *
     * @param array $categories カテゴリ一覧データ
     * @param int $depth 階層（初期値 : 3）
     * @param boolean $count 件数を表示するかどうか（初期値 : false）
     * @param array $options オプション（初期値 : array()）
     *    - `link` : リンクをつけるかどうか（初期値 : true）
     *    ※ その他のオプションは、`link`オプションが`true`の場合に
     *    生成されるa要素の属性設定となる。（HtmlHelper::link() を参照）
     * @return string HTMLのカテゴリ一覧
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCategoryList($categories, $depth = 3, $count = false, $options = [])
    {
        $options = array_merge([
            'current' => 1
        ], $options);
        if ($depth < $options['current']) return '';
        if ($categories) {
            return $this->BcBaser->getElement('BcBlog.blog_category_list', [
                'categories' => $categories,
                'depth' => $depth,
                'count' => $count,
                'options' => $options
            ]);
        } else {
            return '';
        }
    }

    /**
     * 前の記事へのリンクを出力する
     *
     * @param BlogPost $post ブログ記事
     * @param string $title タイトル
     * @param array $htmlAttributes HTML属性
     *    ※ HTML属性は、HtmlHelper::link() 参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function prevLink(BlogPost $post, string $title = '', array $htmlAttributes = [])
    {
        $prevPost = $this->getPrevPost($post);
        $htmlAttributes = array_merge(['class' => 'prev-link', 'arrow' => '≪ '], $htmlAttributes);
        $arrow = $htmlAttributes['arrow'];
        unset($htmlAttributes['arrow']);
        if ($prevPost) {
            if (!$title) {
                $title = $arrow . $prevPost->title;
            }
            echo $this->getPostLink($prevPost, $title, $htmlAttributes);
        }
    }

    /**
     * 前の記事へのリンクがあるかチェックする
     *
     * @param BlogPost $post ブログ記事
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function hasPrevLink(BlogPost $post)
    {
        $prevPost = $this->getPrevPost($post);
        if ($prevPost) {
            return true;
        }
        return false;
    }

    /**
     * 次の記事へのリンクを出力する
     *
     * @param BlogPost $post ブログ記事
     * @param string $title タイトル
     * @param array $htmlAttributes HTML属性
     *    ※ HTML属性は、HtmlHelper::link() 参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function nextLink(BlogPost $post, string $title = '', array $htmlAttributes = [])
    {
        $nextPost = $this->getNextPost($post);
        $htmlAttributes = array_merge(['class' => 'next-link', 'arrow' => ' ≫'], $htmlAttributes);
        $arrow = $htmlAttributes['arrow'];
        unset($htmlAttributes['arrow']);
        if ($nextPost) {
            if (!$title) {
                $title = $nextPost->title . $arrow;
            }
            echo $this->getPostLink($nextPost, $title, $htmlAttributes);
        }
    }

    /**
     * 次の記事へのリンクが存在するかチェックする
     *
     * @param BlogPost $post ブログ記事
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function hasNextLink($post)
    {
        $nextPost = $this->getNextPost($post);
        if ($nextPost) {
            return true;
        }
        return false;
    }

    /**
     * ブログテンプレートを取得
     *
     * コンボボックスのソースとして利用
     *
     * @param int $siteId サイトID（初期値 : 1）
     * @return array ブログテンプレート一覧
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getBlogTemplates($siteId = 1)
    {
        $templatesPaths = BcUtil::getFrontTemplatePaths($siteId, 'BcBlog');
        $_templates = [];
        foreach($templatesPaths as $templatePath) {
            $templatePath .= 'Blog' . DS;
            $folder = new BcFolder($templatePath);
            $files = $folder->getFolders();
            if ($files) {
                if ($_templates) {
                    $_templates = array_merge($_templates, $files);
                } else {
                    $_templates = $files;
                }
            }
        }

        $excludes = Configure::read('BcAgent');
        $excludes = array_keys($excludes);

        $excludes[] = 'rss';
        $templates = [];
        foreach($_templates as $template) {
            if (!in_array($template, $excludes)) {
                $templates[$template] = $template;
            }
        }

        return $templates;
    }

    /**
     * 記事が公開状態かどうか判定する
     *
     * @param EntityInterface $post ブログ記事
     * @return boolean 公開状態の場合は true を返す
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためテスト不要
     */
    public function allowPublish(EntityInterface $post)
    {
        /* @var BlogPostsService $blogPostsService */
        $blogPostsService = $this->getService(BlogPostsServiceInterface::class);
        return $blogPostsService->allowPublish($post);
    }

    /**
     * 記事中の画像を出力する
     *
     * @param BlogPost $post ブログ記事
     * @param array $options オプション（初期値 : array()）
     *    - `num` : 何枚目の画像か順番を指定（初期値 : 1）
     *    - `link` : 詳細ページへのリンクをつけるかどうか（初期値 : true）
     *    - `alt` : ALT属性（初期値 : ブログ記事のタイトル）
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function postImg($post, $options = [])
    {
        echo $this->getPostImg($post, $options);
    }

    /**
     * 記事中の画像を取得する
     *
     * @param BlogPost $post ブログ記事
     * @param array $options オプション（初期値 : array()）
     *    - `num` : 何枚目の画像か順番を指定（初期値 : 1）
     *    - `link` : 詳細ページへのリンクをつけるかどうか（初期値 : true）
     *    - `alt` : ALT属性（初期値 : ブログ記事のタイトル）
     *    - `output` : 出力形式 tag, url のを指定できる（初期値 : ''）
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostImg($post, $options = [])
    {
        $this->setContent($post->blog_content_id);
        $options = array_merge($_options = [
            'num' => 1,
            'link' => true,
            'alt' => $post->name,
            'output' => '', // 出力形式 tag or url
        ], $options);
        $num = $options['num'];
        $link = $options['link'];
        $output = $options['output'];
        unset($options['num']);
        unset($options['link']);
        unset($options['output']);

        $contents = $post->content . $post->detail;
        $pattern = '/<img.*?src="([^"]+)"[^>]*>/is';
        if (!preg_match_all($pattern, $contents, $matches)) {
            return '';
        }

        if (isset($matches[1][$num - 1])) {
            $url = $matches[1][$num - 1];
            if (!is_null($this->base)){
                $url = preg_replace('/^' . preg_quote($this->base, '/') . '/', '', $url);
            }

            if ($output == 'url') {
                return $url; // 出力形式 が urlなら、URLを返す
            }
            $img = $this->BcBaser->getImg($url, $options);
            if ($link) {
                return $this->BcBaser->getLink($img, $this->currentContent->url . 'archives/' . $post->no, ['escape' => false]);
            } else {
                return $img;
            }
        } else {
            return '';
        }
    }

    /**
     * 記事中のタグで指定したIDの内容を取得する
     *
     * @param BlogPost $post ブログ記事
     * @param string $id 取得したいデータが属しているタグのID属性
     * @return string 指定したIDの内容
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getHtmlById($post, $id)
    {
        $content = $post->content . $post->detail;
        $pattern = '/<([^\s]+)\s[^>]*?id="' . $id . '"[^>]*>(.*?)<\/\1>/is';
        if (preg_match($pattern, $content, $matches)) {
            return $matches[2];
        } else {
            return '';
        }
    }

    /**
     * 親カテゴリを取得する
     *
     * @param array $post ブログ記事
     * @return EntityInterface $parentCategory 親カテゴリ
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getParentCategory($post)
    {
        if (empty($post->blog_category->id)) {
            return null;
        }
        $blogCategory = TableRegistry::getTableLocator()->get('BcBlog.BlogCategories');
        return $blogCategory->getParent($post->blog_category->parent_id);
    }

    /**
     * 同じタグの関連投稿を取得する
     *
     * 同じブログの公開中の記事が対象。
     *
     * @param EntityInterface $post ブログ記事
     * @param array $options オプション（初期値 : []）
     *  - `limit` : 件数（初期値 : 5）
     *  - `order` : 並び順指定（初期値 : BlogPosts.posted DESC）
     * @return \Cake\ORM\Query|array 関連投稿。記事にタグがない場合などは空の配列
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストは不要
     */
    public function getRelatedPosts(EntityInterface $post, array $options = [])
    {
        $blogPostsService = $this->getService(BlogPostsServiceInterface::class);
        return $blogPostsService->getRelatedPosts($post, $options);
    }

    /**
     * ブログのアーカイブタイプを取得する
     *
     * @return string ブログのアーカイブタイプ
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getBlogArchiveType()
    {
        if ($this->getView()->get('blogArchiveType')) {
            return $this->getView()->get('blogArchiveType');
        } else {
            return '';
        }
    }

    /**
     * アーカイブページ判定
     *
     * @return boolean 現在のページがアーカイブページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isArchive()
    {
        return ($this->getBlogArchiveType());
    }

    /**
     * カテゴリー別記事一覧ページ判定
     *
     * @return boolean 現在のページがカテゴリー別記事一覧ページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isCategory()
    {
        return ($this->getBlogArchiveType() == 'category');
    }

    /**
     * タグ別記事一覧ページ判定
     *
     * @return boolean 現在のページがタグ別記事一覧ページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isTag()
    {
        return ($this->getBlogArchiveType() == 'tag');
    }

    /**
     * 日別記事一覧ページ判定
     *
     * @return boolean 現在のページが日別記事一覧ページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isDate()
    {
        return ($this->getBlogArchiveType() == 'daily');
    }

    /**
     * 月別記事一覧ページ判定
     *
     * @return boolean 現在のページが月別記事一覧ページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isMonth()
    {
        return ($this->getBlogArchiveType() == 'monthly');
    }

    /**
     * 年別記事一覧ページ判定
     *
     * @return boolean 現在のページが年別記事一覧ページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isYear()
    {
        return ($this->getBlogArchiveType() == 'yearly');
    }

    /**
     * 個別ページ判定
     *
     * @return boolean 現在のページが個別ページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isSingle()
    {
        if (empty($this->_View->getRequest()->getParam('plugin'))) {
            return false;
        }
        return ($this->_View->getRequest()->getParam('plugin') == 'BcBlog' &&
            $this->_View->getRequest()->getParam('controller') == 'Blog' &&
            $this->_View->getRequest()->getParam('action') == 'archives' && !$this->getBlogArchiveType());
    }

    /**
     * インデックスページ判定
     *
     * @return boolean 現在のページがインデックスページの場合は true を返す
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isHome()
    {
        if (empty($this->_View->getRequest()->getParam('plugin'))) {
            return false;
        }
        return ($this->_View->getRequest()->getParam('plugin') == 'BcBlog' && $this->_View->getRequest()->getParam('controller') == 'Blog' && $this->_View->getRequest()->getParam('action') == 'index');
    }

    /**
     * アイキャッチ画像を出力する
     *
     * テンプレートでは、$this->BcBaser->blogPostEyeCatch() で呼び出す。
     *
     * @param BlogPost $post ブログ記事
     * @param array $options オプション（初期値 : []）
     *  - `imgsize` : 画像サイズ[default|thumb|mobile_thumb]（初期値 : thumb）
     *  - `link` : 大きいサイズの画像へのリンク有無（初期値 : true）
     *  - `mobile` : モバイルの画像を表示する場合に true を指定（初期値 : false）
     *  - `alt` : alt属性（初期値 : ''）
     *  - `width` : 横幅（初期値 : ''）
     *  - `height` : 高さ（初期値 : ''）
     *  - `noimage` : 画像が存在しない場合に表示する画像（初期値 : ''）
     *  - `tmp` : 一時保存データの場合に true を指定（初期値 : false）
     *  - `class` : タグの class を指定（初期値 : img-eye-catch）
     *  - `force` : 画像が存在しない場合でも強制的に出力する場合に true を指定する（初期値 : false）
     *  - `output` : 出力形式。url でURL、tag で画像タグだけを出力する（初期値 : ''）
     *  ※ その他のオプションについては、リンクをつける場合、HtmlHelper::link() を参照、つけない場合、HtmlHelper::image() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function eyeCatch(BlogPost $post, array $options = [])
    {
        echo $this->getEyeCatch($post, $options);
    }

    /**
     * アイキャッチ画像を取得する
     *
     * @param BlogPost|EntityInterface $post ブログ記事
     * @param array $options オプション（初期値 : []）
     *  - `imgsize` : 画像サイズ[default|thumb|mobile_thumb]（初期値 : thumb）
     *  - `link` : 大きいサイズの画像へのリンク有無（初期値 : true）
     *  - `mobile` : モバイルの画像を表示する場合に true を指定（初期値 : false）
     *  - `alt` : alt属性（初期値 : ''）
     *  - `width` : 横幅（初期値 : ''）
     *  - `height` : 高さ（初期値 : ''）
     *  - `noimage` : 画像が存在しない場合に表示する画像（初期値 : ''）
     *  - `tmp` : 一時保存データの場合に true を指定（初期値 : false）
     *  - `class` : タグの class を指定（初期値 : img-eye-catch）
     *  - `force` : 画像が存在しない場合でも強制的に出力する場合に true を指定する（初期値 : false）
     *  - `output` : 出力形式。url でURL、tag で画像タグだけを返す（初期値 : ''）
     *  ※ その他のオプションについては、リンクをつける場合、HtmlHelper::link() を参照、つけない場合、HtmlHelper::image() を参照
     * @return string アイキャッチ画像のHTML、またはURL。画像が設定されていない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getEyeCatch($post, $options = [])
    {
        $options = array_merge([
            'imgsize' => 'thumb',
            'link' => true, // 大きいサイズの画像へのリンク有無
            'escape' => true, // エスケープ
            'mobile' => false, // モバイル
            'alt' => '', // alt属性
            'width' => '', // 横幅
            'height' => '', // 高さ
            'noimage' => '', // 画像がなかった場合に表示する画像
            'tmp' => false,
            'class' => 'img-eye-catch',
            'output' => '', // 出力形式 tag or url
        ], $options);

        $this->setContent($post->blog_content_id);
        $this->BcUpload->setTable('BcBlog.BlogPosts');
        return $this->BcUpload->uploadImage('eye_catch', $post, $options);
    }

    /**
     * メールフォームプラグインのフォームへのリンクを出力する
     *
     * @param string $title リンクのタイトル
     * @param string $contentsName メールフォームのコンテンツ名
     * @param array $datas メールフォームに引き継ぐデータ（初期値 : []）
     * @param array $options オプション（初期値 : []）
     *  ※ BcBaserHelper::link() を参照
     * @return void
     */
    public function mailFormLink($title, $contentsName, $datas = [], $options = [])
    {
        $MailHelper = new MailHelper($this->_View);
        $MailHelper->link($title, $contentsName, $datas, $options);
    }

    /**
     * 文字列から制御文字を取り除く
     *
     * 改行（LF・CR）は残し、タブは取り除く。
     *
     * @param string $string 対象の文字列
     * @return string 制御文字を取り除いた文字列
     * @checked
     * @noTodo
     * @unitTest
     */
    public function removeCtrlChars($string)
    {
        return preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', '', $string);
    }

    /**
     * 次の記事を取得する
     *
     * @param BlogPost $post ブログ記事
     * @return BlogPost
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップ
     */
    public function getNextPost($post)
    {
        $blogPostsService = $this->getService(BlogPostsServiceInterface::class);
        return $blogPostsService->getNextPost($post);
    }

    /**
     * 前の記事を取得する
     *
     * @param BlogPost $post ブログ記事
     * @return BlogPost
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップ
     */
    public function getPrevPost($post)
    {
        $blogPostsService = $this->getService(BlogPostsServiceInterface::class);
        return $blogPostsService->getPrevPost($post);
    }

    /**
     * 記事が属するカテゴリ名（スラッグ）を取得
     *
     * 表示用のタイトルは BlogHelper::getCategoryTitle() で取得する。
     *
     * @param BlogPost $post ブログ記事
     * @return string カテゴリ名。カテゴリがない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCategoryName(BlogPost $post)
    {
        if (empty($post->blog_category->name)) {
            return '';
        } else {
            return $post->blog_category->name;
        }
    }

    /**
     * 記事が属するカテゴリタイトルを取得
     *
     * @param BlogPost $post ブログ記事
     * @return string カテゴリタイトル。カテゴリがない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCategoryTitle(BlogPost $post)
    {
        if (empty($post->blog_category->title)) {
            return '';
        } else {
            return $post->blog_category->title;
        }
    }

    /**
     * 記事のIDを取得
     *
     * @param BlogPost $post ブログ記事
     * @return int|string 記事ID。IDがない場合は空文字
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPostId(BlogPost $post)
    {
        if (empty($post->id)) {
            return '';
        } else {
            return $post->id;
        }
    }

    /**
     * カテゴリの一覧を取得する
     *
     * テンプレートでは、$this->BcBaser->getBlogCategories() で呼び出す。
     *
     * @param array $options オプション（初期値 : []）
     *  - `blogContentId` : ブログコンテンツIDで絞り込む（初期値 : null）
     *  - `siteId` : サイトIDで絞り込む（初期値 : null）
     *  - `parentId` : 親カテゴリIDで絞り込む（初期値 : null）
     *  - `depth` : 取得する階層数（初期値 : 1）
     *  - `viewCount` : 記事数を取得するかどうか（初期値 : false）
     *  - `type` : year を指定した場合、記事の投稿年ごとにカテゴリをまとめて取得する（初期値 : null）
     *  - `limit` : `type` が year の場合の件数（初期値 : false）
     *  - `fields` : 取得するフィールドの配列（初期値 : id, name, title, lft, rght）
     * @return mixed カテゴリの一覧
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCategories($options = [])
    {
        $options = array_merge([
            'blogContentId' => null
        ], $options);
        $blogContentId = $options['blogContentId'];
        unset($options['blogContentId']);
        /* @var BlogCategoriesTable $blogCategoriesTable */
        $blogCategoriesTable = TableRegistry::getTableLocator()->get('BcBlog.BlogCategories');
        return $blogCategoriesTable->getCategoryList($blogContentId, $options);
    }

    /**
     * 子カテゴリを持っているかどうか
     *
     * テンプレートでは、$this->BcBaser->hasChildBlogCategory() で呼び出す。
     *
     * @param int $id ブログカテゴリID
     * @return mixed 子カテゴリを持っている場合は true と評価できる値を返す
     */
    public function hasChildCategory($id)
    {
        $BlogCategory = TableRegistry::getTableLocator()->get('BcBlog.BlogCategories');
        return $BlogCategory->hasChild($id);
    }

    /**
     * ブログタグリストを取得する
     *
     * テンプレートでは、$this->BcBaser->getBlogTagList() で呼び出す。
     *
     * @param mixed $name ブログのコンテンツ名（２階層目以降はURL）、またはコンテンツID。配列で複数指定できる。空の場合は全てのブログ
     * @param array $options オプション（初期値 : []）
     *  - `conditions` : CakePHP形式の検索条件（初期値 : []）
     *  - `direction` : 並び順の方向（初期値 : ASC）
     *  - `sort` : 並び順の対象フィールド（初期値 : name）
     *  - `siteId` : サイトIDでフィルタリングする場合に指定する（初期値 : null）
     *  - `postCount` : 公開記事数を取得するかどうか。取得した値は `post_count` で参照する（初期値 : false）
     *  - `limit` : 件数（初期値 : null）
     * @return \Cake\Datasource\ResultSetInterface|array ブログタグの一覧
     * @checked
     * @noTodo
     * @checked
     * @unitTest
     */
    public function getTagList($name, $options = [])
    {
        $options = array_merge([
            'conditions' => [],
            'direction' => 'ASC',
            'sort' => 'name',
            'siteId' => null,
            'postCount' => false
        ], $options);
        if ($name && !is_array($name)) {
            $name = [$name];
        }
        $options['contentId'] = $options['contentUrl'] = [];
        if ($name) {
            foreach($name as $value) {
                if (is_int($value)) {
                    $options['contentId'][] = $value;
                } else {
                    $options['contentUrl'][] = '/' . preg_replace("/^\/?(.*?)\/?$/", "$1", $value) . '/';
                }
            }
        }
        /** @var BlogTagsService $blogTagsService */
        $blogTagsService = $this->getService(BlogTagsServiceInterface::class);
        $tags = $blogTagsService->getIndex($options)->all();
        // 公開記事数のカウントを追加
        if ($options['postCount']) {
            $tags = $this->_mergePostCountToTagsData($tags, $options);
        }
        return $tags;
    }

    /**
     * タグリストを出力する
     *
     * BcBlog.blog_tag_list エレメントを読み込む。
     * テンプレートでは、$this->BcBaser->blogTagList() で呼び出す。
     *
     * @param mixed $name ブログのコンテンツ名（２階層目以降はURL）、またはコンテンツID。配列で複数指定できる。空の場合は全てのブログ
     * @param array $options オプション（初期値 : []）
     *  - `postCount` : 公開記事数を表示するかどうか（初期値 : false）
     *  ※ その他のオプションについては、BlogHelper::getTagList() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function tagList($name, $options = [])
    {
        $options = array_merge([
            'postCount' => false
        ], $options);
        $tags = $this->getTagList($name, $options);
        if ($name && !is_array($name)) {
            $name = [$name];
        }
        $blogContentId = null;
        if (!empty($name[0])) {
            if (is_int($name[0])) {
                $blogContentId = $name[0];
            } else {
                /** @var ContentsService $contentsService */
                $contentsService = $this->getService(ContentsServiceInterface::class);
                $url = '/' . preg_replace("/^\/?(.*?)\/?$/", "$1", $name[0]) . '/';
                /** @var Content $content */
                $content = $contentsService->Contents->find()
                    ->select(['entity_id'])
                    ->where(['Contents.url' => $url])
                    ->first();
                $blogContentId = $content->entity_id;
            }
        }
        $this->BcBaser->element('BcBlog.blog_tag_list', [
            'tags' => $tags,
            'blogContentId' => $blogContentId,
            'postCount' => $options['postCount']
        ]);
    }

    /**
     * タグ一覧へのURLを取得する
     *
     * @param int|null $blogContentId ブログコンテンツID。null の場合は、サイト全体のタグ一覧（/tags/タグ名）のURLとなる
     * @param BlogTag $tag ブログタグ
     * @param bool $base ベースとなるURLを付与するかどうか（初期値 : true）
     * @return string タグ一覧へのURL
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getTagLinkUrl($blogContentId, $tag, $base = true)
    {
        $url = null;
        if ($blogContentId) {
            $this->setContent($blogContentId);
            if (!empty($this->currentContent->url)) {
                /** @var SitesService $sitesService */
                $sitesService = $this->getService(SitesServiceInterface::class);
                $site = $sitesService->findByUrl($this->currentContent->url);
                $url = $this->BcBaser->getContentsUrl($this->currentContent->url, !$this->isSameSiteBlogContent($blogContentId), !empty($site->useSubDomain), false);
                $url = $url . 'archives/tag/' . rawurlencode($tag->name);
            }
        }
        if (!$url) {
            $url = '/tags/' . rawurlencode($tag->name);
            $sites = TableRegistry::getTableLocator()->get('BaserCore.Sites');
            $site = $sites->findByUrl($this->_View->getRequest()->getPath());
            if ($site && $site->alias && !$site->useSubDomain) {
                $url = '/' . $site->alias . $url;
            }
        }
        if ($base) {
            return $this->Url->build($url);
        } else {
            return $url;
        }
    }

    /**
     * タグ一覧へのリンクタグを取得する
     *
     * @param int|null $blogContentId ブログコンテンツID。null の場合は、サイト全体のタグ一覧（/tags/タグ名）へのリンクとなる
     * @param BlogTag $tag ブログタグ
     * @param array $options オプション（初期値 : []）
     *  ※ BcBaserHelper::getLink() を参照
     * @return string タグ一覧へのリンクタグ
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getTagLink($blogContentId, $tag, $options = [])
    {
        $url = $this->getTagLinkUrl($blogContentId, $tag, false);
        return $this->BcBaser->getLink($tag->name, $url, $options);
    }

    /**
     * タグ一覧へのリンクタグを出力する
     *
     * @param int|null $blogContentId ブログコンテンツID。null の場合は、サイト全体のタグ一覧（/tags/タグ名）へのリンクとなる
     * @param BlogTag $tag ブログタグ
     * @param array $options オプション（初期値 : []）
     *  ※ BcBaserHelper::getLink() を参照
     * @return void
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストはスキップする
     */
    public function tagLink($blogContentId, $tag, $options = [])
    {
        echo $this->getTagLink($blogContentId, $tag, $options);
    }

    /**
     * ブログタグリストに公開記事数を追加する
     *
     * @param array $tags BlogTagの基本情報の配列
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    private function _mergePostCountToTagsData(ResultSetInterface $tags, $options)
    {
        if (!$tags->count()) return $tags;
        $blogTagIds = Hash::extract($tags->toArray(), "{n}.id");

        /** @var BlogPostsService $blogPostsService */
        $blogPostsService = $this->getService(BlogPostsServiceInterface::class);
        $conditions = array_merge(
            ['BlogTags.id IN' => $blogTagIds],
            $blogPostsService->BlogPosts->getConditionAllowPublish()
        );
        if (!empty($options['contentId'])) $blogContentIds = $options['contentId'];
        if (!empty($options['contentUrl'])) {
            /** @var BlogContentsService $blogContentsService */
            $blogContentsService = $this->getService(BlogContentsServiceInterface::class);
            $blogContents = $blogContentsService->BlogContents->find()
                ->select(['BlogContents.id'])
                ->contain(['Contents'])
                ->where(array_merge(
                    $blogContentsService->BlogContents->Contents->getConditionAllowPublish(),
                    ['Contents.url IN' => $options['contentUrl']]
                ))->all();
            $blogContentIds = Hash::extract($blogContents->toArray(), "{n}.id");
        }
        if (!empty($blogContentIds)) $conditions[] = ['BlogPosts.blog_content_id IN' => $blogContentIds];

        $tagIds = [];
        if (!empty($conditions['BlogTags.id IN'])) {
            $tagIds = $conditions['BlogTags.id IN'];
            unset($conditions['BlogTags.id IN']);
        }

        $query = $blogPostsService->BlogPosts->find()
            ->where($conditions)
            ->leftJoinWith('BlogTags')
            ->groupBy(['BlogTags.id'])
            ->select(['BlogTags.id']);
        $query = $query->select([
            'post_count' => $query->func()->count('BlogPosts.id')
        ]);
        if ($tagIds) {
            $query = $query->matching('BlogTags', function($q) use ($tagIds) {
                return $q->where(['BlogTags.id IN' => $tagIds]);
            });
        }

        if (!$query->count()) {
            foreach($tags as $tag) {
                $tag->post_count = 0;
            }
            return $tags;
        }

        foreach($tags as $tag) {
            foreach($query->all() as $postCount) {
                if ($tag->id === $postCount->get('_matchingData')['BlogTags']->id) {
                    $tag->post_count = $postCount->post_count;
                }
            }
        }
        return $tags;
    }

    /**
     * ブログ記事一覧出力
     *
     * ページ編集画面等で利用する事ができる。
     * テンプレートでは、$this->BcBaser->blogPosts() で呼び出す。
     *
     * ビュー: {テーマ}/templates/plugin/BcBlog/Blog/{コンテンツテンプレート名}/posts.php
     *
     * 《利用例》
     * $this->BcBaser->blogPosts('news', 3)
     *
     * 複数のコンテンツを指定する場合：配列にて複数のコンテンツ名を指定
     *                                    コンテンツテンプレート名は配列の先頭を利用する
     * $this->BcBaser->blogPosts(['news', 'work'], 3)
     *
     * 全てのコンテンツを指定する場合：nullを指定
     *                                    contentsTemplateオプションにて
     *                                    コンテンツテンプレート名を指定する（必須）
     * $this->BcBaser->blogPosts(null, 3, ['contentsTemplate' => 'news'])
     *
     * @param string|int|array|null $contentsName 管理システムで指定したコンテンツ名、またはブログコンテンツID（初期値 : []）２階層目以降はURLで指定。配列の場合、コンテンツ名とIDの混在は不可
     * @param int $num 記事件数（初期値 : 5）
     * @param array $options オプション（初期値 : []）
     *  - `category` : カテゴリ名（スラッグ）で絞り込む（初期値 : null）
     *  - `tag` : タグ名で絞り込む。配列で複数指定した場合は、いずれかに該当するもの（初期値 : null）
     *  - `year` : 年で絞り込む（初期値 : null）
     *  - `month` : 月で絞り込む（初期値 : null）
     *  - `day` : 日で絞り込む（初期値 : null）
     *  - `id` : 記事ID で絞り込む。配列で複数指定できる（初期値 : null）
     *  - `no` : 記事NO で絞り込む（初期値 : null）
     *  - `keyword` : キーワードで絞り込む場合にキーワードを指定。スペース区切りで複数指定した場合は、すべてに該当するもの（初期値 : null）
     *  - `postId` : 記事ID で絞り込む。`id` より優先する（初期値 : null）
     *  - `siteId` : サイトID で絞り込む（初期値 : null）
     *  - `preview` : 非公開の記事も見る場合に指定（初期値 : false）
     *  - `contentsTemplate` : コンテンツテンプレート名を指定（初期値 : null）
     *  - `template` : 読み込むテンプレート名を指定する場合にテンプレート名を指定（初期値 : posts）
     *  - `direction` : 並び順の方向を指定 [昇順:ASC or 降順:DESC or ランダム:RANDOM]（初期値 : DESC）
     *  - `page` : ページ数を指定（初期値 : 1）
     *  - `sort` : 並び替えの基準となるフィールドを指定（初期値 : posted）
     *  - `autoSetCurrentBlog` : $contentsName を指定していない場合、現在のコンテンツより自動でブログを指定する（初期値：true）
     *  - `data` : エレメントに渡したい変数（初期値 : []）
     *  - `return` : 出力結果を echo せずに返す場合に true を指定（初期値 : false）
     * @return void|string
     * @throws BcException $contentsName と `contentsTemplate` の両方を省略した場合
     * @checked
     * @noTodo
     * @unitTest
     */
    public function posts($contentsName = [], $num = 5, $options = [])
    {
        $options = array_merge([
            'preview' => false,
            'page' => 1,
            'data' => [],
            'return' => false,
        ], $options);

        if (!$contentsName && empty($options['contentsTemplate'])) {
            throw new BcException(__d('baser_core', '$contentsName を省略時は、contentsTemplate オプションで、コンテンツテンプレート名を指定してください。'));
        }

        $blogPosts = $this->getPosts($contentsName, $num, $options);
        $options = $this->parseContentName($contentsName, $options);

        /** @var BlogContentsService $BlogContent */
        $blogContentsService = $this->getService(BlogContentsServiceInterface::class);
        $blogContent = null;
        if (!empty($options['contentUrl'])) {
            $blogContent = $blogContentsService->findByUrl($options['contentUrl'][0]);
        } elseif (!empty($options['contentId'])) {
            // contentId は、ブログコンテンツID（BlogContents.id）
            $blogContent = $blogContentsService->BlogContents->find()
                ->where(['BlogContents.id' => $options['contentId'][0]])
                ->contain('Contents')
                ->first();
            $options['contentUrl'] = [$blogContent->content->url ?? ''];
        }
        $template = $blogContentsService->getContentsTemplateRelativePath($options);

        if (is_array($options['data'])) {
            $data = array_merge(['posts' => $blogPosts], $options['data']);
        } else {
            $data = ['posts' => $blogPosts];
        }

        $currentBlogContentId = null;
        if($this->currentBlogContent) {
            $currentBlogContentId = $this->currentBlogContent->id;
        }

        if (isset($blogContent->id)) {
            $this->setContent($blogContent->id, $blogContent->content->id);
        }

        $output = $this->BcBaser->getElement($template, $data);

        if($currentBlogContentId) {
            $this->setContent($currentBlogContentId);
        }

        if($options['return']) {
            return $output;
        } else {
            echo $output;
        }
    }

    /**
     * ブログ記事を取得する
     *
     * テンプレートでは、$this->BcBaser->getBlogPosts() で呼び出す。
     *
     * @param string|int|array $contentsName ブログのコンテンツ名、またはブログコンテンツID（初期値 : []）２階層目以降はURLで指定。配列で複数指定できる（コンテンツ名とIDの混在は不可）
     * @param int $num 記事件数（初期値 : 5）
     * @param array $options オプション（初期値 : []）
     *  ※ contentsTemplate / template / data / return 以外は、BlogHelper::posts() に準ずる
     * @return \Cake\ORM\Query ブログ記事を取得するクエリ。foreach で繰り返し処理ができる
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getPosts($contentsName = [], $num = 5, $options = [])
    {
        $options = array_merge([
            'preview' => false,
            'page' => 1,
            'limit' => $num
        ], $options);

        if ($options['preview'] === false) {
            $options['status'] = 'publish';
        }

        $options = $this->parseContentName($contentsName, $options);
        if ($options['contentId'] && !$options['contentUrl']) {
            $options['blog_content_id'] = $options['contentId'];
        }
        return $this->getService(BlogPostsServiceInterface::class)->getIndex($options);
    }

    /**
     * コンテンツ名を解析して検索条件を設定する
     *
     * @param mixed $contentsName ブログのコンテンツ名（２階層目以降はURL）、またはブログコンテンツID。配列で複数指定できる
     * @param array $options 検索条件のベースとなるオプション
     *  - `contentUrl` : コンテンツのURLの配列（初期値 : []）
     *  - `contentId` : ブログコンテンツIDの配列（初期値 : []）
     *  - `autoSetCurrentBlog` : ブログを指定していない場合、現在のブログを対象にするかどうか（初期値 : true）
     * @return array `contentUrl` と `contentId` を設定したオプション
     * @checked
     * @noTodo
     * @unitTest
     */
    public function parseContentName($contentsName, $options)
    {
        $options = array_merge([
            'contentUrl' => [],
            'contentId' => [],
            'autoSetCurrentBlog' => true
        ], $options);

        if ($contentsName && !is_array($contentsName)) {
            $contentsName = [$contentsName];
        }
        // 対象ブログを指定する条件を設定
        if ($contentsName) {
            foreach($contentsName as $value) {
                if (is_int($value)) {
                    $options['contentId'][] = $value;
                } else {
                    $options['contentUrl'][] = '/' . preg_replace("/^\/?(.*?)\/?$/", "$1", $value) . '/';
                }
            }
        }
        if ($options['autoSetCurrentBlog'] && empty($options['contentUrl']) && empty($options['contentId'])) {
            $currentContent = $this->currentContent;
            if ($this->isBlog() && !empty($currentContent->entity_id)) {
                $options['contentId'] = $currentContent->entity_id;
            }
            if ($this->isBlog() && !empty($currentContent->url)) {
                $options['contentUrl'] = $currentContent->url;
            }
        }
        unset($options['autoSetCurrentBlog']);
        return $options;
    }

    /**
     * 公開中のブログの基本情報を取得する
     *
     * テンプレートでは、$this->BcBaser->getBlogs() で呼び出す。
     *
     * @param string|int $name ブログのコンテンツ名、またはブログコンテンツIDを指定するとそのブログのみの基本情報を返す。空指定(default)で、全てのブログの基本情報。 ex) 'news' （初期値 : ''）
     * @param array $options オプション（初期値 : []）
     *  - `sort` : データのソート順 取得出来るフィールドのどれかでソートができる ex) 'BlogContents.created DESC'（初期値 : 'BlogContents.id'）
     *  - `siteId` : サイトIDで絞り込む場合に指定する（初期値 : null）※ null の場合は全サイト
     *  - `postCount` : 公開記事数を取得するかどうか (初期値 : false)
     * @return mixed Blogの基本情報の配列。$name を指定した場合は1件のみ。存在しない場合は false
     */
    public function getContents($name = '', $options = [])
    {
        $options = array_merge([
            'sort' => 'BlogContents.id',
            'siteId' => null,
            'postCount' => false,
        ], $options);
        $conditions['Contents.status'] = true;
        if (!empty($name)) {
            if (is_int($name)) {
                $conditions['BlogContents.id'] = $name;
            } else {
                $conditions['Contents.name'] = $name;
            }
        }
        if ($options['siteId'] !== '' && !is_null($options['siteId']) && $options['siteId'] !== false) {
            $conditions['Contents.site_id'] = $options['siteId'];
        }
        /** @var BlogContent $BlogContent */
        $BlogContent = TableRegistry::getTableLocator()->get('BcBlog.BlogContents');

        $datas = $BlogContent->find(
            'all',
            [
                'conditions' => $conditions,
                'order' => $options['sort'],
                'recursive' => 0
            ]
        )
        ->contain(['Contents'])
        ->toArray();

        if (!$datas) {
            return false;
        }

        // 公開記事数のカウントを追加
        if ($options['postCount']) {
            $datas = $this->_mergePostCountToBlogsData($datas);
        }

        $contents = [];
        if (count($datas) === 1) {
            $datas = $BlogContent->constructEyeCatchSize($datas[0]);
            unset($datas['eye_catch_size']);
            $contents[] = $datas;
        } else {
            foreach($datas as $val) {
                $val = $BlogContent->constructEyeCatchSize($val);
                unset($val['eye_catch_size']);
                $contents[] = $val;
            }
        }
        if ($name && !is_array($name)) {
            $contents = $contents[0];
        }
        return $contents;
    }

    /**
     * Blogの基本情報に公開記事数を追加する
     *
     * @param array $blogsData Blogの基本情報の配列
     * @return array
     */
    private function _mergePostCountToBlogsData(array $blogsData)
    {
        /** @var BlogPostTable $BlogPost */
        $BlogPost = TableRegistry::getTableLocator()->get('BcBlog.BlogPosts');

        $blogContentIds = Hash::extract($blogsData, "{n}.id");

        if(empty($blogContentIds)){
            return $blogsData;
        }

        $conditions = array_merge(
            ['BlogPosts.blog_content_id IN' => $blogContentIds],
            $BlogPost->getConditionAllowPublish()
        );

        $postCountsData = $BlogPost->find('all', ...[
            'fields' => [
                'BlogPosts.blog_content_id',
                'post_count' => 'COUNT(BlogPosts.id)'
            ],
            'conditions' => $conditions,
            'group' => ['BlogPosts.blog_content_id'],
            'recursive' => -1,
        ])
        ->toArray();

        if (empty($postCountsData)) {
            foreach($blogsData as $blogData) {
                $blogData['post_count'] = 0;
            }
            return $blogsData;
        }

        foreach($blogsData as $index => $blogData) {

            $blogContentId = $blogData['id'];
            $countData = array_values(array_filter($postCountsData, function(BlogPost $data) use ($blogContentId) {
                return $data->blog_content_id == $blogContentId;
            }));

            if (empty($countData)) {
                $blogsData[$index]['post_count'] = 0;
                continue;
            }

            $blogsData[$index]['post_count'] = intval($countData[0]['post_count']);
        }

        return $blogsData;
    }

    /**
     * 現在のページがブログプラグインかどうかを判定する
     *
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isBlog()
    {
        return (!empty($this->currentContent->plugin) && $this->currentContent->plugin == 'BcBlog');
    }

    /**
     * ブログコンテンツのURLを取得する
     *
     * 別ドメインの場合はフルパスで取得する
     * テンプレートでは、$this->BcBaser->getBlogContentsUrl() で呼び出す。
     *
     * @param int $blogContentId ブログコンテンツID
     * @param bool $base ベースとなるURLを付与するかどうか（初期値 : true）
     * @return string ブログコンテンツのURL
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getContentsUrl(int $blogContentId, $base = true)
    {
        $this->setContent($blogContentId);
        $sitesService = $this->getService(SitesServiceInterface::class);
        $site = $sitesService->findByUrl($this->currentContent->url);
        return $this->BcBaser->getContentsUrl($this->currentContent->url, !$this->isSameSiteBlogContent($blogContentId), !empty($site->useSubDomain), $base);
    }

    /**
     * 指定したブログコンテンツIDが、現在のサイトと同じかどうか判定する
     *
     * @param int $blogContentId ブログコンテンツID
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isSameSiteBlogContent($blogContentId)
    {
        // 記事リンク・カテゴリリンクの生成のたびに呼ばれるため、判定結果をリクエスト内で保持する
        // 判定は currentContent（エイリアス）にも依存するのでキーに含める
        $cacheKey = $blogContentId . '|' . ($this->currentContent->alias_id ?? '');
        if (!array_key_exists($cacheKey, $this->isSameSiteBlogContentCache)) {
            $this->isSameSiteBlogContentCache[$cacheKey] = $this->checkSameSiteBlogContent($blogContentId);
        }
        return $this->isSameSiteBlogContentCache[$cacheKey];
    }

    /**
     * 指定したブログコンテンツIDが、現在のサイトと同じかどうか判定する（キャッシュを使わない実体）
     *
     * @param int $blogContentId ブログコンテンツID
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function checkSameSiteBlogContent($blogContentId): bool
    {
        $contentsTable = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        $content = $contentsTable->find()->where([
            'Contents.entity_id' => $blogContentId,
            'Contents.type' => 'BlogContent'
        ])->first();
        $siteId = $content->site_id;
        $currentSiteId = 0;

        $currentSite = $this->_View->getRequest()->getAttribute('currentSite');
        if (!empty($this->currentContent->alias_id)) {
            $content = $contentsTable->get($this->currentContent->alias_id);
            $currentSiteId = $content->site_id;
        } elseif ($currentSite && $currentSite->id) {
            $currentSiteId = $currentSite->id;
        }
        return ($currentSiteId == $siteId);
    }

    /**
     * カテゴリ名からブログのカテゴリを取得する
     *
     * - 例: $this->Blog->getCategoryByName($this->Blog->getCurrentBlogId());
     * 現在のページがカテゴリ一覧の場合、$categoryName は省略可
     *
     * @param int $blogContentId ブログコンテンツID
     * @param string $categoryName カテゴリ名（スラッグ）（初期値 : ''）
     * @param array $options テーブルの find() に引き渡すオプション（初期値 : []）
     * @return EntityInterface|null カテゴリ
     * @checked
     * @noTodo
     * @unitTest
     */

    public function getCategoryByName($blogContentId, $categoryName = '', $options = [])
    {
        if (!$categoryName && $this->getBlogArchiveType() === 'category') {
            $pass = $this->_View->getRequest()->getParam('pass');
            $categoryName = $pass[count($pass) - 1];
        }
        $blogCategoriesTable =  TableRegistry::getTableLocator()->get('BcBlog.BlogCategories');
        return $blogCategoriesTable->getByName($blogContentId, $categoryName, $options);
    }

    /**
     * 記事件数を取得する
     * 一覧でのみ利用可能
     *
     * @return false|mixed
     */
    public function getPostCount()
    {
        $params = $this->_View->Paginator->params('BlogPost');
        if (isset($params['count'])) {
            return $params['count'];
        }
        return false;
    }

    /**
     * 現在のブログタグアーカイブのブログタグ情報を取得する
     *
     * @return array
     * @unitTest
     */
    public function getCurrentBlogTag()
    {
        $blogTag = [];
        if ($this->isTag()) {
            $pass = $this->_View->getRequest()->getParam('pass');
            $name = isset($pass[1]) ? $pass[1] : '';
            $BlogTagModel = TableRegistry::getTableLocator()->get('BcBlog.BlogTags');
            $blogTag = $BlogTagModel->getByName(rawurldecode($name));
        }
        return $blogTag;
    }

    /**
     * ブログ投稿者一覧ウィジェット用の View 変数を取得する
     *
     * @param int $blogContentId ブログコンテンツID
     * @param bool $viewCount 記事数を取得するかどうか
     * @return array|false `blogContent`（ブログコンテンツ）、`authors`（投稿者の一覧）。取得できない場合は false
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストは実装しない
     */
    public function getViewVarsForBlogAuthorArchivesWidget(int $blogContentId, bool $viewCount)
    {
        /** @var BlogFrontService $blogFrontService */
        $blogFrontService = $this->getService(BlogFrontServiceInterface::class);
        return $blogFrontService->getViewVarsForBlogAuthorArchivesWidget($blogContentId, $viewCount);
    }

    /**
     * ブログカレンダーウィジェット用の View 変数を取得する
     *
     * @param int $blogContentId ブログコンテンツID
     * @param string $year 年（初期値 : ''）※ 省略した場合は今年
     * @param string $month 月（初期値 : ''）※ 省略した場合は今月
     * @return array `blogContent`（ブログコンテンツ）、`entryDates`（記事のある日付の一覧）、`next`（翌月の記事の有無）、`prev`（前月の記事の有無）
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストは実装しない
     */
    public function getViewVarsForBlogCalendarWidget(int $blogContentId, string $year = '', string $month = '')
    {
        /** @var BlogFrontService $blogFrontService */
        $blogFrontService = $this->getService(BlogFrontServiceInterface::class);
        return $blogFrontService->getViewVarsForBlogCalendarWidget($blogContentId, $year, $month);
    }

    /**
     * ブログカテゴリウィジェット用の View 変数を取得する
     *
     * @param int $blogContentId ブログコンテンツID
     * @param bool $limit 件数を制限するかどうか（初期値 : false）※ $contentType が year の場合のみ有効
     * @param bool $viewCount 記事数を取得するかどうか（初期値 : false）
     * @param int $depth 取得する階層数（初期値 : 1）
     * @param string|null $contentType year を指定した場合、記事の投稿年ごとにカテゴリをまとめる（初期値 : null）
     * @return array `blogContent`（ブログコンテンツ）、`categories`（カテゴリの一覧）
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストは実装しない
     */
    public function getViewVarsForBlogCategoryArchivesWdget(
        int $blogContentId,
        bool $limit = false,
        bool $viewCount = false,
        int $depth = 1,
        ?string $contentType = null
    )
    {
        /** @var BlogFrontService $blogFrontService */
        $blogFrontService = $this->getService(BlogFrontServiceInterface::class);
        return $blogFrontService->getViewVarsForBlogCategoryArchivesWidget($blogContentId, $limit, $viewCount, $depth, $contentType);
    }

    /**
     * ブログ年別アーカイブウィジェット用の View 変数を取得する
     *
     * @param int $blogContentId ブログコンテンツID
     * @param bool $limit 件数を制限するかどうか（初期値 : false）
     * @param bool $viewCount 記事数を取得するかどうか（初期値 : false）
     * @return array `blogContent`（ブログコンテンツ）、`postedDates`（年の一覧）
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストは実装しない
     */
    public function getViewVarsForBlogYearlyArchivesWidget(int $blogContentId, bool $limit = false, bool $viewCount = false)
    {
        /** @var BlogFrontService $blogFrontService */
        $blogFrontService = $this->getService(BlogFrontServiceInterface::class);
        return $blogFrontService->getViewVarsForBlogYearlyArchivesWidget($blogContentId, $limit, $viewCount);
    }


    /**
     * ブログ月別アーカイブウィジェット用の View 変数を取得する
     *
     * @param int $blogContentId ブログコンテンツID
     * @param int $limit 件数（初期値 : 12）※ 0 の場合は制限なし
     * @param bool $viewCount 記事数を取得するかどうか（初期値 : false）
     * @return array `blogContent`（ブログコンテンツ）、`postedDates`（年月の一覧）
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストは実装しない
     */
    public function getViewVarsBlogMonthlyArchivesWidget(
        int $blogContentId,
        int $limit = 12,
        bool $viewCount = false
    )
    {
        /** @var BlogFrontService $blogFrontService */
        $blogFrontService = $this->getService(BlogFrontServiceInterface::class);
        return $blogFrontService->getViewVarsBlogMonthlyArchivesWidget($blogContentId, $limit, $viewCount);
    }

    /**
     * 最近の投稿ウィジェット用 View 変数を取得する
     *
     * @param int $blogContentId ブログコンテンツID
     * @param int $limit 件数（初期値 : 5）※ 0 の場合は制限なし
     * @return array `blogContent`（ブログコンテンツ）、`recentEntries`（公開中の記事の一覧）
     * @checked
     * @noTodo
     * @unitTest ラッパーメソッドのためユニットテストは実装しない
     */
    public function getViewVarsRecentEntriesWidget(int $blogContentId, int $limit = 5)
    {
        /** @var BlogFrontService $blogFrontService */
        $blogFrontService = $this->getService(BlogFrontServiceInterface::class);
        return $blogFrontService->getViewVarsRecentEntriesWidget($blogContentId, $limit);
    }

}
