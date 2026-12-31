<?php
declare(strict_types=1);

namespace BcMcp\Mcp\BcThemeConfig;

use BaserCore\Model\Validation\BcValidation;
use BaserCore\Utility\BcUtil;
use BcMcp\Mcp\BaseMcpTool;
use BcMcp\Mcp\McpContext;
use BcMcp\Mcp\UploadedImageTrait;
use BcThemeConfig\Service\ThemeConfigsServiceInterface;
use Cake\Routing\Router;
use Psr\Http\Message\UploadedFileInterface;

/**
 * テーマ設定ツールクラス
 *
 * 管理画面の「テーマ設定」にある色、ロゴ、メインイメージを扱う。
 * サイト全体の見た目が変わるため、システム管理グループだけが使える。
 */
class ThemeConfigsTool extends BaseMcpTool
{

    use UploadedImageTrait;

    /**
     * 色の項目
     *
     * 引数名 => [設定名, 操作ログに記録する名称]
     */
    private const COLORS = [
        'colorMain' => ['color_main', 'メインの色'],
        'colorSub' => ['color_sub', 'サブの色'],
        'colorLink' => ['color_link', 'テキストリンクの色'],
        'colorHover' => ['color_hover', 'テキストホバーの色'],
    ];

    /**
     * メインイメージの数
     */
    private const MAIN_IMAGE_COUNT = 5;

    /**
     * 操作ログの最大文字数
     *
     * 上限（1000文字）を超えると記録されないため、その手前で切る
     */
    private const MAX_LOG_LENGTH = 1000;

    /**
     * テーマ設定のツールをサーバーに登録する
     *
     * @param \Mcp\Server\McpServer $server SDK のサーバー
     * @return \Mcp\Server\McpServer
     */
    public function registerTools(\Mcp\Server\McpServer $server): \Mcp\Server\McpServer
    {
        $color = '。16進数のカラーコード（例: 1a2b3c。空文字でテーマの標準の色に戻す）';
        $image = '公開されている画像のURL、または addImageUploadLink が返した image の値（upload:…）。JPEG・PNG・GIF。空文字で画像を外す';
        $link = '画像を押したときの移動先。サイト内のURLを / から指定する（空文字でリンクなし）';
        return $server
            ->tool(
                name: 'getThemeConfigs',
                description: 'テーマの色、ロゴ、メインイメージの設定を取得します。画像が空の場合は、テーマが持つ標準の画像が表示されます。'
                    . 'colorSupported が false のテーマでは、色を変更できません。colorApplied が false の場合、色の設定は公開ページに反映されておらず、テーマの標準の色で表示されています（1色でも変更すると、ここにあるほかの色も反映されます）。'
                    . '使えるのは、システム管理グループのユーザーが許可した連携だけです',
                callback: [$this, 'getThemeConfigs'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_READ,
                inputSchema: ['type' => 'object']
            )
            ->tool(
                name: 'editThemeConfigs',
                description: 'テーマの色、ロゴ、メインイメージの設定を変更します。指定した項目だけを変更し、変更前（before）と変更後（after）の値を返します。'
                    . '設定はすべてのサイトで共通で、すぐに公開ページへ反映されます。画像を差し替えたり外したりすると、前の画像は消えて元に戻せないため、実行する前に利用者に確認してください。'
                    . 'テーマによっては、ロゴやメインイメージを表示しないことがあります。変更したあとは、公開ページで見た目を確かめるよう利用者に伝えてください。'
                    . '使えるのは、システム管理グループのユーザーが許可した連携だけです',
                callback: [$this, 'editThemeConfigs'],
                outputSchema: self::OUTPUT_SCHEMA,
                annotations: self::ANNOTATION_UPDATE,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'colorMain' => ['type' => 'string', 'description' => 'メインの色' . $color],
                        'colorSub' => ['type' => 'string', 'description' => 'サブの色' . $color],
                        'colorLink' => ['type' => 'string', 'description' => 'テキストリンクの色' . $color],
                        'colorHover' => ['type' => 'string', 'description' => 'テキストリンクにマウスを重ねたときの色' . $color],
                        'logo' => ['type' => 'string', 'description' => 'ロゴの画像。' . $image],
                        'logoAlt' => ['type' => 'string', 'description' => 'ロゴの説明文（代替テキスト）'],
                        'logoLink' => ['type' => 'string', 'description' => 'ロゴの' . $link],
                        'mainImages' => [
                            'type' => 'array',
                            'description' => '変更するメインイメージ。指定した番号の、指定した項目だけを変更する',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'number' => ['type' => 'number', 'enum' => range(1, self::MAIN_IMAGE_COUNT), 'description' => 'メインイメージの番号（必須）'],
                                    'image' => ['type' => 'string', 'description' => '画像。' . $image],
                                    'alt' => ['type' => 'string', 'description' => '説明文（代替テキスト）'],
                                    'link' => ['type' => 'string', 'description' => $link],
                                ],
                                'required' => ['number']
                            ]
                        ],
                    ]
                ]
            );
    }

    /**
     * 権限チェック用のURLを取得する
     *
     * アクセスルールで許可していても、システム管理グループ以外は executeForAdmin() で断る。
     *
     * @param string $action アクション名
     * @param array $args 引数
     * @return array|false
     */
    public static function getPermissionUrl($action, $args = [])
    {
        return match ($action) {
            'getThemeConfigs' => ['GET' => '/bc-theme-config/theme_configs/view.json'],
            'editThemeConfigs' => ['POST' => '/bc-theme-config/theme_configs/edit.json'],
            default => false
        };
    }

    /**
     * テーマ設定を取得する
     *
     * @return array
     */
    public function getThemeConfigs(): array
    {
        return $this->executeForAdmin(fn() => $this->createSuccessResponse($this->getResult()));
    }

    /**
     * テーマ設定を変更する
     *
     * @param string|null $colorMain メインの色
     * @param string|null $colorSub サブの色
     * @param string|null $colorLink テキストリンクの色
     * @param string|null $colorHover テキストホバーの色
     * @param string|null $logo ロゴの画像
     * @param string|null $logoAlt ロゴの説明文
     * @param string|null $logoLink ロゴのリンク先
     * @param array|null $mainImages メインイメージ
     * @return array
     */
    public function editThemeConfigs(
        ?string $colorMain = null,
        ?string $colorSub = null,
        ?string $colorLink = null,
        ?string $colorHover = null,
        ?string $logo = null,
        ?string $logoAlt = null,
        ?string $logoLink = null,
        ?array $mainImages = null
    ): array
    {
        $values = compact([...array_keys(self::COLORS), 'logo', 'logoAlt', 'logoLink']);
        return $this->executeForAdmin(function() use ($values, $mainImages) {
            $values = $this->normalizeValues($values, $mainImages ?? []);
            if (!$values) throw new \Exception('変更する項目を1つ以上指定してください。');
            $errors = $this->validate($values);
            if ($errors) throw new \Exception('入力エラーのため、何も変更していません。' . implode(' ', $errors));

            $fields = $this->getFields();
            $before = $this->getCurrentValues();
            $data = $images = [];
            foreach($values as $name => $value) {
                [$key, , $type] = $fields[$name];
                if ($type !== 'image') {
                    $data[$key] = $value;
                } elseif ($value !== '') {
                    $images[$key] = $value;
                } elseif ($before[$name] !== '') {
                    $data[$key . '_delete'] = 1;
                }
            }
            if ($data || $images) $this->save($data, $images);

            $after = $this->getCurrentValues();
            $changed = $logs = [];
            foreach(array_keys($values) as $name) {
                [$key, $label] = $fields[$name];
                if (isset($images[$key])) {
                    $logs[] = $label . 'の画像を変更';
                } elseif ($before[$name] === $after[$name]) {
                    continue;
                } elseif (isset($data[$key . '_delete'])) {
                    $logs[] = $label . 'の画像を削除';
                } else {
                    $logs[] = sprintf('%s「%s」→「%s」', $label, $before[$name], $after[$name]);
                }
                $changed[$name] = ['before' => $before[$name], 'after' => $after[$name]];
            }
            return $this->createSuccessResponse(
                ['changed' => $changed ?: new \stdClass(), 'current' => $this->getResult()],
                [],
                $logs? mb_substr('テーマ設定を変更しました。' . implode('、', $logs), 0, self::MAX_LOG_LENGTH) : null
            );
        });
    }

    /**
     * 操作者がシステム管理グループに所属することを確かめてから処理を実行する
     *
     * @param callable $callback 実行する処理
     * @return array
     */
    private function executeForAdmin(callable $callback): array
    {
        return $this->executeWithErrorHandling(function() use ($callback) {
            if (!$this->isAdminLoginUser(McpContext::getLoginUserId())) {
                throw new \Exception('テーマ設定を扱えるのは、システム管理グループのユーザーだけです。');
            }
            return $callback();
        });
    }

    /**
     * 扱う項目を取得する
     *
     * @return array<string, array{string, string, string}> 引数名をキーとした、設定名、操作ログに記録する名称、値の種類
     */
    private function getFields(): array
    {
        $fields = array_map(fn($color) => [...$color, 'color'], self::COLORS) + [
            'logo' => ['logo', 'ロゴ', 'image'],
            'logoAlt' => ['logo_alt', 'ロゴの説明文', 'text'],
            'logoLink' => ['logo_link', 'ロゴのリンク先', 'link'],
        ];
        for($i = 1; $i <= self::MAIN_IMAGE_COUNT; $i++) {
            $fields += [
                'mainImage' . $i => ['main_image_' . $i, 'メインイメージ' . $i, 'image'],
                'mainImageAlt' . $i => ['main_image_alt_' . $i, 'メインイメージ' . $i . 'の説明文', 'text'],
                'mainImageLink' . $i => ['main_image_link_' . $i, 'メインイメージ' . $i . 'のリンク先', 'link'],
            ];
        }
        return $fields;
    }

    /**
     * 渡された引数を、項目ごとの値にそろえる
     *
     * @param array $values 引数名をキーとした値
     * @param array $mainImages メインイメージ
     * @return array<string, string>
     * @throws \Exception
     */
    private function normalizeValues(array $values, array $mainImages): array
    {
        foreach($mainImages as $mainImage) {
            $number = is_array($mainImage)? ($mainImage['number'] ?? null) : null;
            if (!is_numeric($number) || !in_array((float)$number, range(1.0, self::MAIN_IMAGE_COUNT), false)) {
                throw new \Exception(sprintf('mainImages の number には、1から%dまでの番号を指定してください。', self::MAIN_IMAGE_COUNT));
            }
            foreach(['image' => 'mainImage', 'alt' => 'mainImageAlt', 'link' => 'mainImageLink'] as $key => $name) {
                $value = $mainImage[$key] ?? null;
                if ($value === null) continue;
                if (!is_string($value)) throw new \Exception(sprintf('mainImages の %s には、文字列を指定してください。', $key));
                if (isset($values[$name . (int)$number])) throw new \Exception('mainImages に、同じ番号が複数あります。');
                $values[$name . (int)$number] = $value;
            }
        }
        $values = array_map('trim', array_filter($values, fn($value) => $value !== null));
        foreach(array_keys(self::COLORS) as $name) {
            if (isset($values[$name])) $values[$name] = preg_replace('/\A#/', '', $values[$name]);
        }
        return $values;
    }

    /**
     * 値を確かめる
     *
     * 画像は、保存するときに確かめる
     *
     * @param array $values 引数名をキーとした値
     * @return string[] エラーメッセージ
     */
    private function validate(array $values): array
    {
        $errors = [];
        $fields = $this->getFields();
        foreach($values as $name => $value) {
            if ($value === '') continue;
            $error = match ($fields[$name][2]) {
                'color' => BcValidation::hexColorPlus($value)? null : '16進数のカラーコード（例: 1a2b3c）で指定してください。',
                'text' => mb_strlen($value) <= 255 && preg_match('/\p{Cc}/u', $value) === 0
                    ? null : '改行を含まない、255文字以内の文字列で指定してください。',
                // 本体の検証は外部のURLも通すため、サイト内のURLであることもここで確かめる
                'link' => preg_match('#\A/(?!/)[^\s\\\\"\'<>]*\z#', $value) && BcValidation::rootPath($value)
                    ? null : 'サイト内のURLを、/ から半角英数字で指定してください。',
                default => null
            };
            if ($error) $errors[] = $name . ': ' . $error;
        }
        if (array_intersect_key($values, self::COLORS) && !$this->isColorSupported()) {
            $errors[] = sprintf('いまのテーマ（%s）は、色の変更に対応していません。', BcUtil::getCurrentTheme());
        }
        return $errors;
    }

    /**
     * 設定を保存する
     *
     * 画像をすべて用意できてから保存するため、1枚でも受け取れなければ、何も変更しない。
     *
     * @param array $data 設定名をキーとした値
     * @param array $images 設定名をキーとした、画像を指す値
     * @return bool
     * @throws \Exception
     */
    private function save(array $data, array $images): bool
    {
        if ($images) {
            $key = array_key_first($images);
            $value = $images[$key];
            unset($images[$key]);
            $label = array_column($this->getFields(), 1, 0)[$key];
            return $this->saveUploadedImage(
                $value,
                $this->resolveLoginUserId(),
                function(UploadedFileInterface $file) use ($key, $data, $images, $label) {
                    $this->validateImage($file, $label);
                    return $this->save($data + [$key => $file], $images);
                },
                $label . 'の画像'
            );
        }
        $service = $this->getService(ThemeConfigsServiceInterface::class);
        try {
            if (!$service->update($data)) throw new \Exception('テーマ設定を保存できませんでした。');
        } finally {
            $service->clearCache();
        }
        BcUtil::clearAllCache();
        return true;
    }

    /**
     * 画像の中身を確かめる
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file
     * @param string $label
     * @return void
     * @throws \Exception
     */
    private function validateImage(UploadedFileInterface $file, string $label): void
    {
        $info = @getimagesizefromstring((string)$file->getStream());
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF], true) || $info['mime'] !== $file->getClientMediaType()) {
            throw new \Exception($label . 'の画像には、JPEG・PNG・GIF を指定してください。');
        }
    }

    /**
     * 扱う項目の現在の値を取得する
     *
     * @return array<string, string>
     */
    private function getCurrentValues(): array
    {
        $service = $this->getService(ThemeConfigsServiceInterface::class);
        $service->clearCache();
        $themeConfig = $service->get();
        $values = [];
        foreach($this->getFields() as $name => [$key, , $type]) {
            $value = (string)$themeConfig->get($key);
            if ($type === 'image' && $value !== '') $value = Router::url('/files/theme_configs/' . $value, true);
            $values[$name] = $value;
        }
        return $values;
    }

    /**
     * 現在の設定を、ツールの戻り値の形にする
     *
     * @return array
     */
    private function getResult(): array
    {
        $values = $this->getCurrentValues();
        $result = array_intersect_key($values, self::COLORS);
        $result['colorSupported'] = $this->isColorSupported();
        $result['colorApplied'] = file_exists(WWW_ROOT . 'files' . DS . 'theme_configs' . DS . 'config.css');
        $result += ['logo' => $values['logo'], 'logoAlt' => $values['logoAlt'], 'logoLink' => $values['logoLink'], 'mainImages' => []];
        for($i = 1; $i <= self::MAIN_IMAGE_COUNT; $i++) {
            $result['mainImages'][] = [
                'number' => $i,
                'image' => $values['mainImage' . $i],
                'alt' => $values['mainImageAlt' . $i],
                'link' => $values['mainImageLink' . $i],
            ];
        }
        return $result;
    }

    /**
     * いまのテーマが、色の変更に対応しているかどうか
     *
     * @return bool
     */
    private function isColorSupported(): bool
    {
        $path = BcUtil::getPluginPath(BcUtil::getCurrentTheme());
        return $path && file_exists($path . 'webroot' . DS . 'css' . DS . 'config.css');
    }

}
