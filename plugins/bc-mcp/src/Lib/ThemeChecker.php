<?php
declare(strict_types=1);
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcMcp\Lib;

use BaserCore\Utility\BcSiteConfig;
use BaserCore\Utility\BcUtil;
use Cake\Core\App;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;

/**
 * テーマに必要なもののうち、サイトに足りないものを探す
 *
 * テーマのコードに書かれたヘルパーの呼び出しとエレメント、サイトに登録されたテンプレート名を突き合わせる。
 * 足りないものごとに、AI が MCP のツールで直せるのか、人に依頼するのかを返す。
 */
class ThemeChecker
{

    /**
     * AI が、テーマのファイルや MCP のツールで直せる
     */
    private const BY_AI = 'ai';

    /**
     * MCP ではできないため、人に依頼する
     */
    private const BY_HUMAN = 'human';

    /**
     * コンテンツの種類ごとの、追加するツール
     */
    private const ADD_TOOLS = [
        'Page' => 'addPage',
        'ContentFolder' => 'addContentFolder',
        'BlogContent' => 'addBlogContent',
        'MailContent' => 'addMailContent',
        'CustomContent' => 'addCustomContent',
        'ContentLink' => 'addContentLink',
    ];

    /**
     * 同じ問題について返す、場所の最大の件数
     */
    private const MAX_PLACES = 10;

    /**
     * 見つけた問題
     *
     * @var array<string, array>
     */
    private array $problems = [];

    /**
     * ヘルパーの調査
     *
     * @var \BcMcp\Lib\ThemeHelperInspector
     */
    private ThemeHelperInspector $inspector;

    /**
     * テーマのパス
     *
     * @var string
     */
    private string $path;

    /**
     * コンストラクタ
     *
     * @param string $theme テーマ名
     * @param \Cake\Datasource\EntityInterface $site テーマを使うサイト
     */
    public function __construct(private string $theme, private EntityInterface $site)
    {
        $this->inspector = new ThemeHelperInspector($theme);
        $this->path = BcUtil::getPluginPath($theme);
    }

    /**
     * 見つけた問題を取得する
     *
     * @return array<array>
     */
    public function getProblems(): array
    {
        $problems = array_values($this->problems);
        usort($problems, fn($a, $b) => $a['level'] <=> $b['level']);
        return $problems;
    }

    /**
     * テーマのコードを調べる
     *
     * @return int 調べたファイルの数
     */
    public function checkCode(): int
    {
        $files = $calls = $loads = [];
        foreach(['templates', 'src' . DS . 'View' . DS . 'Helper'] as $directory) {
            if (!is_dir($this->path . $directory)) continue;
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->path . $directory, \FilesystemIterator::SKIP_DOTS));
            foreach($iterator as $file) {
                if ($file->getExtension() === 'php' && $this->isTarget($file->getPathname())) $files[] = $file->getPathname();
            }
        }
        sort($files);
        foreach($files as $file) {
            foreach($this->parseCalls((string)file_get_contents($file)) as $call) {
                // 「$this->loadHelper('BcBlog.Blog')」で読み込んだヘルパーは、テーマの中で使えるものとみなす
                if (in_array($call['method'], ['loadHelper', 'addHelper'], true) && $call['argument'] !== null) {
                    $loads[] = basename(str_replace('.', '/', $call['argument']));
                }
                $calls[] = $call + ['file' => str_replace(DS, '/', substr($file, strlen($this->path)))];
            }
        }
        foreach($calls as $call) {
            if ($call['method'] === 'element' && in_array($call['helper'], [null, 'BcBaser'], true)) $this->checkElement($call);
            if ($call['helper'] !== null) $this->checkHelper($call, $loads);
        }
        return count($files);
    }

    /**
     * サイトに登録されたテンプレート名が、テーマで使えるかどうかを調べる
     *
     * テーマにも標準のテーマにもないテンプレートを使うページは、エラーになる。
     *
     * @return void
     */
    public function checkTemplates(): void
    {
        $contents = TableRegistry::getTableLocator()->get('BaserCore.Contents')->find()
            ->where(['Contents.site_id' => $this->site->id, 'Contents.deleted_date IS' => null])
            ->all()->indexBy('id')->toArray();
        foreach($contents as $content) {
            $this->checkTemplate($content, 'layout', $content->layout_template, 'レイアウト');
        }

        $columns = [
            ['BaserCore.Pages', 'Page', 'page_template', 'Pages', false],
            ['BaserCore.ContentFolders', 'ContentFolder', 'folder_template', 'ContentFolders', false],
            ['BaserCore.ContentFolders', 'ContentFolder', 'page_template', 'Pages', false],
            ['BcBlog.BlogContents', 'BlogContent', 'template', 'Blog', true],
            ['BcMail.MailContents', 'MailContent', 'form_template', 'Mail', true],
        ];
        foreach($columns as [$table, $type, $column, $directory, $isDirectory]) {
            [$plugin] = pluginSplit($table);
            if (!Plugin::isLoaded($plugin)) continue;
            $entityIds = [];
            foreach($contents as $content) {
                if ($content->type === $type && !$content->alias_id) $entityIds[$content->entity_id] = $content;
            }
            if (!$entityIds) continue;
            $table = TableRegistry::getTableLocator()->get($table);
            $entities = $table->find()->where([$table->aliasField('id') . ' IN' => array_keys($entityIds)])->all();
            foreach($entities as $entity) {
                $this->checkTemplate($entityIds[$entity->id], $directory, $entity->{$column}, 'テンプレート', $isDirectory);
            }
        }
    }

    /**
     * テーマに必要なプラグインが、有効かどうかを調べる
     *
     * @param array<string> $plugins プラグイン名
     * @return void
     */
    public function checkPlugins(array $plugins): void
    {
        foreach($plugins as $plugin) {
            $plugin = Inflector::camelize((string)$plugin, '-');
            if (!Plugin::isLoaded($plugin)) $this->addPluginProblem($plugin, 'error');
        }
    }

    /**
     * テーマに必要なコンテンツが、公開されているかどうかを調べる
     *
     * @param array<array{url: string, type?: string}> $requirements 必要なコンテンツ
     * @return void
     */
    public function checkContents(array $requirements): void
    {
        $table = TableRegistry::getTableLocator()->get('BaserCore.Contents');
        foreach($requirements as $requirement) {
            $url = '/' . trim((string)($requirement['url'] ?? ''), '/');
            $type = (string)($requirement['type'] ?? '');
            // フォルダやブログの URL は、最後に / が付く
            $content = $table->find()->where([
                'Contents.site_id' => $this->site->id,
                'Contents.deleted_date IS' => null,
                'Contents.url IN' => array_unique([$url, rtrim($url, '/') . '/', rtrim($url, '/') . '/index']),
            ])->orderBy(['Contents.id'])->first();
            if (!$content) {
                $tool = self::ADD_TOOLS[$type] ?? null;
                $this->addProblem('content', $url, 'error', sprintf('%s がありません。', $url), self::BY_AI,
                    $tool? sprintf('%s で追加する。', $tool) : '種類に合うツール（' . implode('、', self::ADD_TOOLS) . '）で追加する。');
            } elseif ($type !== '' && $content->type !== $type) {
                $this->addProblem('content', $url, 'error', sprintf('%s の種類は %s で、必要な %s ではありません。', $url, $content->type, $type), self::BY_AI,
                    '今あるコンテンツを変えてよいか利用者に確かめてから、名前を変えるか、テーマで使う URL を変える。');
            } elseif (!$table->isPublish($content->status, $content->publish_begin, $content->publish_end)) {
                $this->addProblem('content', $url, 'warning', sprintf('%s は公開されていません。', $url), self::BY_AI,
                    '公開してよいか利用者に確かめてから、種類に合う編集のツールで公開する。');
            }
        }
    }

    /**
     * テーマで使う項目が、データベースにあるかどうかを調べる
     *
     * 存在しない項目を参照してもエラーにならず、空になる。
     *
     * @param array<string> $fields 「BlogPosts.title」の形の項目名
     * @return void
     */
    public function checkFields(array $fields): void
    {
        foreach($fields as $field) {
            $parts = explode('.', (string)$field);
            $column = array_pop($parts);
            $tableName = $this->findTable(implode('.', $parts));
            if (!$tableName) {
                $this->addProblem('field', (string)$field, 'error', sprintf('%s のテーブルが見つかりません。', $field), self::BY_AI, '「BlogPosts.title」のように、テーブル名と項目名を指定して確かめ直す。');
                continue;
            }
            $table = TableRegistry::getTableLocator()->get($tableName);
            if ($table->hasField($column) || method_exists($table->getEntityClass(), '_get' . Inflector::camelize($column))) continue;
            $properties = [];
            foreach($table->associations() as $association) $properties[] = $association->getProperty();
            if (in_array($column, $properties, true)) continue;
            $this->addProblem('field', (string)$field, 'error', sprintf('%s はありません。参照してもエラーにならず、空になります。', $field), self::BY_AI,
                'ある項目を使う：' . implode(', ', [...$table->getSchema()->columns(), ...$properties]));
        }
    }

    /**
     * ヘルパーの呼び出しを調べる
     *
     * @param array $call 呼び出し
     * @param array<string> $loads テーマが読み込んでいるヘルパー
     * @return void
     */
    private function checkHelper(array $call, array $loads): void
    {
        $isTemplate = str_starts_with($call['file'], 'templates/');
        $viewClass = $this->getViewClass($call['file']);
        $info = $this->inspector->inspect($call['helper'], $call['method'], $viewClass);
        $place = $call['file'] . ':' . $call['line'];
        $key = $info['name'];

        if ($info['status'] === ThemeHelperInspector::NEEDS_PLUGIN) {
            // BcBaser のメソッドは、プラグインがなければ何も出力しないだけで、画面は表示される
            $this->addPluginProblem($info['plugin'], $call['helper'] === 'BcBaser'? 'warning' : 'error', $key, $place);
        } elseif ($info['status'] === ThemeHelperInspector::MISSING) {
            // ヘルパーの中では、ヘルパー以外のプロパティのこともある
            if (!$isTemplate && !isset($info['suggestions'])) return;
            if (!$isTemplate && $this->inspector->inspect($call['helper'])['status'] === ThemeHelperInspector::MISSING) return;
            $this->addProblem('helper', $key, 'error', $key . '：' . $info['message'], self::BY_AI,
                $info['suggestions']? '似た名前：' . implode(', ', $info['suggestions']) : 'getThemeHelpers の keyword で、代わりのメソッドを探す。', $place);
        } elseif ($info['status'] === ThemeHelperInspector::NEEDS_LOAD && $isTemplate && !in_array($call['helper'], $loads, true)) {
            // コントローラーが読み込んでいることもあるため、エラーになるとは限らない
            if ($this->inspector->isDependency($call['helper'], $viewClass)) return;
            $this->addProblem('helper', $call['helper'], 'warning', $call['helper'] . '：' . $info['message'], self::BY_AI,
                sprintf('画面を表示して確かめ、エラーになる場合は、使う前に %s を書く。', $info['load']), $place);
        }
        if ($call['helper'] === 'BcBaser' && $call['method'] === 'widgetArea' && !$call['hasArgument']) $this->checkWidgetArea($place);
    }

    /**
     * エレメントの呼び出しを調べる
     *
     * @param array $call 呼び出し
     * @return void
     */
    private function checkElement(array $call): void
    {
        if ($call['argument'] === null) return;
        if ($this->inspector->elementExists($call['argument'], $this->getViewClass($call['file']))) return;
        $this->addProblem('element', $call['argument'], 'error', sprintf('エレメント %s が見つかりません。', $call['argument']), self::BY_AI,
            sprintf('templates/element/%s.php を作るか、名前を直す。', $call['argument']), $call['file'] . ':' . $call['line']);
    }

    /**
     * 番号を指定しないウィジェットエリアが、表示されるかどうかを調べる
     *
     * @param string $place 場所
     * @return void
     */
    private function checkWidgetArea(string $place): void
    {
        if (!Plugin::isLoaded('BcWidgetArea') || BcSiteConfig::get('widget_area')) return;
        $exists = TableRegistry::getTableLocator()->get('BcWidgetArea.WidgetAreas')->find()->count() > 0;
        $this->addProblem('widgetArea', 'widgetArea', 'warning', '標準のウィジェットエリアが設定されていないため、個別に指定したブログなど以外では、何も表示されません。',
            $exists? self::BY_AI : self::BY_HUMAN,
            $exists? 'editSiteConfigs で、標準のウィジェットエリアを設定する。' : '管理画面の「ウィジェットエリア」で、ウィジェットエリアを作って配置してもらう。', $place);
    }

    /**
     * コンテンツのテンプレートを調べる
     *
     * @param \Cake\Datasource\EntityInterface $content コンテンツ
     * @param string $directory テンプレートのフォルダ
     * @param string|null $template テンプレート名
     * @param string $label 名称
     * @param bool $isDirectory テンプレートがフォルダかどうか
     * @return void
     */
    private function checkTemplate(EntityInterface $content, string $directory, ?string $template, string $label, bool $isDirectory = false): void
    {
        // 空の場合は、親フォルダの設定に従う
        if ((string)$template === '') return;
        $path = $directory . '/' . $template;
        foreach($this->getTemplatePaths((string)$content->plugin) as $templatePath) {
            if ($isDirectory? is_dir($templatePath . $path) : is_file($templatePath . $path . '.php')) return;
        }
        $this->addProblem('template', $path, 'error', sprintf('%s「%s」が、テーマにも標準のテーマにもありません。これを使うページは、エラーになります。', $label, $path), self::BY_AI,
            sprintf('templates/%s を作るか、編集のツールで、ページの%sを変える。', $path . ($isDirectory? '/' : '.php'), $label), (string)$content->url);
    }

    /**
     * テンプレートを探す場所を取得する
     *
     * @param string $plugin コンテンツを提供するプラグイン
     * @return array<string>
     */
    private function getTemplatePaths(string $plugin): array
    {
        $paths = [];
        foreach([$this->path . 'templates' . DS, ...App::path('templates', Inflector::camelize(Configure::read('BcApp.coreFrontTheme'), '-'))] as $path) {
            $paths[] = $path;
            $paths[] = $path . 'plugin' . DS . $plugin . DS;
        }
        if (Plugin::isLoaded($plugin)) $paths[] = Plugin::templatePath($plugin);
        return $paths;
    }

    /**
     * テンプレートの場所から、画面の種類ごとのビューを取得する
     *
     * @param string $file テーマのフォルダからのパス
     * @return string|null
     */
    private function getViewClass(string $file): ?string
    {
        if (!preg_match('#^templates/(?:plugin/(\w+)/)?(?:([A-Z]\w*)/)?#', $file, $matches)) return null;
        $plugin = ($matches[1] ?? '') ?: null;
        $directory = $matches[2] ?? null;
        if ($plugin === null && $directory === null) return null;
        return ThemeHelperInspector::getViewClass($plugin, $directory);
    }

    /**
     * 調べるファイルかどうかを判定する
     *
     * 有効になっていないプラグインの画面は表示されない。メールの文面は、使えるヘルパーが画面と異なる。
     *
     * @param string $file ファイルのパス
     * @return bool
     */
    private function isTarget(string $file): bool
    {
        $file = str_replace(DS, '/', substr($file, strlen($this->path)));
        if (preg_match('#^templates/(plugin/\w+/)?email/#', $file)) return false;
        return !preg_match('#^templates/plugin/(\w+)/#', $file, $matches) || Plugin::isLoaded($matches[1]);
    }

    /**
     * テーブル名を、プラグイン名を付けた名前にする
     *
     * @param string $name テーブル名
     * @return string|null
     */
    private function findTable(string $name): ?string
    {
        if (!preg_match('/\A[A-Za-z]\w*(\.[A-Za-z]\w*)?\z/', $name)) return null;
        foreach(str_contains($name, '.')? [$name] : array_map(fn($plugin) => $plugin . '.' . $name, Plugin::loaded()) as $candidate) {
            [$plugin] = pluginSplit($candidate);
            if (Plugin::isLoaded($plugin) && App::className($candidate, 'Model/Table', 'Table')) return $candidate;
        }
        return null;
    }

    /**
     * プラグインが足りない問題を追加する
     *
     * @param string $plugin プラグイン名
     * @param string $level error か warning
     * @param string|null $usage 使っているもの
     * @param string|null $place 場所
     * @return void
     */
    private function addPluginProblem(string $plugin, string $level, ?string $usage = null, ?string $place = null): void
    {
        $exists = isset(ThemeHelperInspector::getDisabledPlugins()[$plugin]);
        $this->addProblem('plugin', $plugin, $level, sprintf($exists? 'プラグイン %s が有効になっていません。' : 'プラグイン %s がありません。', $plugin), self::BY_HUMAN,
            $exists
                ? sprintf('管理画面の「プラグイン管理」で、%s を有効にしてもらう。', $plugin)
                : sprintf('%s をサーバーに置き、管理画面の「プラグイン管理」で有効にしてもらう。', $plugin),
            $place === null? null : $usage . '（' . $place . '）');
    }

    /**
     * 問題を追加する。同じ問題は、場所だけを足す
     *
     * @param string $type 種類
     * @param string $name 対象
     * @param string $level error か warning
     * @param string $message 説明
     * @param string $fixBy 直す人
     * @param string $fix 直し方
     * @param string|null $place 場所
     * @return void
     */
    private function addProblem(string $type, string $name, string $level, string $message, string $fixBy, string $fix, ?string $place = null): void
    {
        $key = $type . ':' . $name;
        $this->problems[$key] ??= compact('level', 'type', 'name', 'message', 'fixBy', 'fix') + ['places' => [], 'placeCount' => 0];
        if ($level === 'error') $this->problems[$key]['level'] = $level;
        if ($place === null || in_array($place, $this->problems[$key]['places'], true)) return;
        $this->problems[$key]['placeCount']++;
        if (count($this->problems[$key]['places']) < self::MAX_PLACES) $this->problems[$key]['places'][] = $place;
    }

    /**
     * コードから、「$this->BcBaser->element('header')」や「$this->element('header')」の形の呼び出しを取り出す
     *
     * コメントと HTML に書かれたものは含めない。
     *
     * @param string $code PHP のコード
     * @return array<array{helper: string|null, method: string, argument: string|null, hasArgument: bool, line: int}>
     */
    private function parseCalls(string $code): array
    {
        $tokens = array_values(array_filter(\PhpToken::tokenize($code), fn($token) => !$token->isIgnorable()));
        $calls = [];
        foreach($tokens as $i => $token) {
            if (!$token->is(T_VARIABLE) || $token->text !== '$this') continue;
            $names = [];
            $j = $i + 1;
            while(count($names) < 2 && isset($tokens[$j + 1]) && $tokens[$j]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]) && $tokens[$j + 1]->is(T_STRING)) {
                $names[] = $tokens[$j + 1]->text;
                $j += 2;
            }
            if (!$names || !isset($tokens[$j + 2]) || $tokens[$j]->text !== '(') continue;
            // ヘルパーの名前は、大文字で始まる
            if (count($names) === 2 && !ctype_upper($names[0][0])) continue;
            $isLiteral = $tokens[$j + 1]->is(T_CONSTANT_ENCAPSED_STRING) && in_array($tokens[$j + 2]->text, [',', ')'], true);
            $calls[] = [
                'helper' => count($names) === 2? $names[0] : null,
                'method' => end($names),
                'argument' => $isLiteral? stripslashes(substr($tokens[$j + 1]->text, 1, -1)) : null,
                'hasArgument' => $tokens[$j + 1]->text !== ')',
                'line' => $token->line,
            ];
        }
        return $calls;
    }

}
