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

namespace BcMail\Service\Front;

use BaserCore\Error\BcException;
use BaserCore\Service\Front\PreviewPermissionTrait;
use BaserCore\Service\SitesServiceInterface;
use BaserCore\Utility\BcContainerTrait;
use BaserCore\Utility\BcSiteConfig;
use BaserCore\Utility\BcUtil;
use BcMail\Model\Entity\MailContent;
use BcMail\Model\Entity\MailMessage;
use BcMail\Service\MailConfigsServiceInterface;
use BcMail\Service\MailContentsService;
use BcMail\Service\MailContentsServiceInterface;
use BcMail\Service\MailFieldsService;
use BcMail\Service\MailFieldsServiceInterface;
use BcMail\Service\MailMessagesService;
use BcMail\Service\MailMessagesServiceInterface;
use Cake\Controller\Controller;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\Mailer\Mailer;
use Cake\Mailer\MailerAwareTrait;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\Query;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use Cake\Validation\Validation;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;
use Laminas\Diactoros\UploadedFile;

/**
 * MailFrontService
 * @property MailContentsService $MailContentsService
 */
class MailFrontService implements MailFrontServiceInterface
{

    /**
     * Trait
     */
    use BcContainerTrait;
    use PreviewPermissionTrait;
    use MailerAwareTrait;

    /**
     * MailContentsService
     * @var MailContentsServiceInterface|MailContentsService
     */
    public MailContentsServiceInterface|MailContentsService $MailContentsService;

    /**
     * Constructor
     *
     * サービスクラスを初期化する
     *
     * @checked
     * @noTodo
     * @unitTest
     */
    public function __construct()
    {
        $this->MailContentsService = $this->getService(MailContentsServiceInterface::class);
    }

    /**
     * メールフォーム用の View 変数を取得する
     * @param EntityInterface|MailContent $mailContent
     * @param EntityInterface|MailMessage $mailMessages
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getViewVarsForIndex(EntityInterface $mailContent, EntityInterface $mailMessage): array
    {
        $error = false;
        if ($mailMessage->getErrors()) {
            $error = true;
        }

        return [
            'error' => $error,
            'freezed' => false,
            'mailContent' => $mailContent,
            'mailFields' => $this->getMailFields($mailContent->id),
            'mailMessage' => $mailMessage,
            'editLink' => BcUtil::loginUser()? $this->getEditLink($mailContent->id) : null,
            'currentWidgetAreaId' => $mailContent->widget_area?? BcSiteConfig::get('widget_area')
        ];
    }

    /**
     * プレビュー用のセットアップをする
     *
     * @param Controller $controller
     * @checked
     * @noTodo
     * @unitTest
     */
    public function setupPreviewForIndex(Controller $controller): void
    {
        // メールコンテンツ取得
        $mailContent = $this->MailContentsService->get(
            (int)$controller->getRequest()->getAttribute('currentContent')->entity_id
        );
        // リンクから開いた場合は POSTデータがないため、保存されている内容を表示する
        if ($controller->getRequest()->getData()) {
            // メールコンテンツをPOSTデータにより書き換え
            $mailContent = $this->MailContentsService->MailContents->patchEntity(
                $mailContent,
                $controller->getRequest()->getData()
            );
            // メールコンテンツのアップロードファイルをPOSTデータにより書き換え
            $mailContent->content = $this->MailContentsService->MailContents->Contents->saveTmpFiles(
                $controller->getRequest()->getData('content'),
                mt_rand(0, 99999999)
            );
            // Request のカレンドコンテンツを書き換え
            $controller->setRequest($controller->getRequest()->withAttribute('currentContent', $mailContent->content));
        } else {
            $this->requireEditScreenIfUnpublished($mailContent->content, '/bc-mail/mail_contents/edit/' . $mailContent->id);
        }
        /** @var MailMessagesService $mailMessagesService */
        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        /* @var MailContent $mailContent */
        $controller->set($this->getViewVarsForIndex(
            $mailContent,
            $mailMessagesService->getNew($mailContent->id, [])
        ));
        $controller->set('title', $mailContent->content->title);
        $controller->viewBuilder()->setTemplate($this->getIndexTemplate($mailContent));
        $controller->viewBuilder()->setClassName('BcMail.MailFrontApp');
    }

    /**
     * 確認画面用の View 変数を取得する
     * @param EntityInterface $mailContent
     * @param EntityInterface $mailMessage
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getViewVarsForConfirm(EntityInterface $mailContent, EntityInterface $mailMessage): array
    {
        return [
            'error' => false,
            'freezed' => true,
            'mailContent' => $mailContent,
            'mailFields' => $this->getMailFields($mailContent->id),
            'mailMessage' => $mailMessage,
            'editLink' => BcUtil::loginUser()? $this->getEditLink($mailContent->id) : null,
            'currentWidgetAreaId' => $mailContent->widget_area?? BcSiteConfig::get('widget_area')
        ];
    }

    /**
     * 送信データの確認を行う
     * @param EntityInterface $mailContent
     * @param array $postData
     * @return EntityInterface
     * @unitTest
     * @checked
     * @noTodo
     */
    public function confirm(EntityInterface $mailContent, array $postData): EntityInterface
    {
        if (BcUtil::isOverPostSize()) {
            throw new BcException(__d('baser_core',
                '送信できるデータ量を超えています。合計で {0} 以内のデータを送信してください。',
                ini_get('post_max_size')
            ));
        }
        // fileタイプへの送信データ検証
        if (!$this->_checkDirectoryRraversal($mailContent->id, $postData)) {
            throw new BcException(__d('baser_core', '不正なファイル送信です。'), 500);
        }

        /** @var MailMessagesService $mailMessagesService */
        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $messageArray = $mailMessagesService->autoConvert($mailContent->id, $postData);
        $message = $mailMessagesService->MailMessages->newEntity($messageArray);
        if (!$message->getErrors()) {
            $message = $mailMessagesService->MailMessages->saveTmpFiles($messageArray, mt_rand(0, 99999999));
            // 2022/12/18 by ryuring
            // saveTmpFiles() 作成される Entity は無名の Entity のため、MailMessage に変換するため、再度、インスタンス化する
            // テーブルの newEntity() を利用すると、存在しないフィールド（_tmp 付きのフィールド）が消えてしまうため、
            // エンティティをそのまま new するが、テーブルの newEntity() を利用しないと、テーブルとの関連付けができず、
            // フォームの初期化でエラーとなってしまう。そのため、source オプションで明示的にテーブルを指定する
            return new MailMessage($message->toArray(), ['source' => 'BcMail.MailMessages']);
        } else {
            // 2023/10/16 by HungDV
            // newEntity() だと配列が消えてしまうため、エンティティクラスで直接変換
            $mailMessage = new MailMessage($postData, ['source' => 'BcMail.MailMessages']);
            $mailMessage->setErrors($message->getErrors());

            // afterMarshal() が新規に設定した _tmp 値も含めて引き継ぐ
            foreach ($message->toArray() as $key => $value) {
                if (str_ends_with((string) $key, '_tmp') && $value) {
                    $mailMessage->set($key, $value);
                }
            }

            throw new PersistenceFailedException($mailMessage, __d('baser_core', 'エラー : 入力内容を確認して再度送信してください。'));
        }
    }

    /**
     * メールを送信する
     * @param EntityInterface $mailContent
     * @param EntityInterface $mailMessage
     * @param array $sendEmailOptions
     * @throws \Throwable
     * @checked
     * @noTodo
     * @unitTest
     */
    public function sendMail(EntityInterface $mailContent, EntityInterface $mailMessage, array $sendEmailOptions)
    {
        $mailFields = $this->getMailFields($mailContent->id);
        // メール送信用にハッシュ化前のパスワードをマスクして保持
        $sendEmailPasswords = [];
        foreach($mailFields as $field) {
            if ($field->type !== 'password') continue;
            $sendEmailPasswords[$field->field_name] = preg_replace('/./', '*', $mailMessage->{$field->field_name});
        }
        if (!empty($sendEmailPasswords)) $sendEmailOptions['maskedPasswords'] = $sendEmailPasswords;

        // メール送信
        try {
            $mailConfigsService = $this->getService(MailConfigsServiceInterface::class);
            $mailConfig = $mailConfigsService->get();
            $adminMail = $this->getAdminMail($mailContent);
            $userMail = $this->getUserMail($mailFields, $mailMessage);
            $attachments = $this->getAttachments($mailFields, $mailMessage);
            $data = $this->createMailData($mailConfig, $mailContent, $mailFields, $mailMessage, $sendEmailOptions);
            $this->getMailMessageMailer($mailContent)->send('sendFormToAdmin', [
                $mailContent,
                $adminMail,
                $userMail,
                $data,
                $attachments,
                $sendEmailOptions
            ]);
            if ($userMail) {
                $this->getMailMessageMailer($mailContent)->send('sendFormToUser', [
                    $mailContent,
                    $adminMail,
                    $userMail,
                    $data,
                    $sendEmailOptions
                ]);
            }
        } catch (\Throwable $e) {
            if (!$mailContent->save_info) {
                /** @var MailMessagesService $mailMessagesService */
                $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
                $mailMessagesService->delete($mailMessage->id);
            }
            throw $e;
        }
        if (!$mailContent->save_info) {
            /** @var MailMessagesService $mailMessagesService */
            $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
            $mailMessagesService->delete($mailMessage->id);
        }
    }

    /**
     * メールフォームのサイトのテーマでメールを組み立てる Mailer を取得する
     *
     * BcMailer はリクエストのサイト（currentSite）のテーマを使うため、公開API
     * （/baser/api/bc-mail/mail_messages/add/{id}.json）から送ると、メインサイトのテーマで
     * メールのテンプレートを探してしまう。メールフォームのサイトのテーマを使うようにする。
     *
     * @param EntityInterface $mailContent
     * @return Mailer
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function getMailMessageMailer(EntityInterface $mailContent): Mailer
    {
        $mailer = $this->getMailer('BcMail.MailMessage');
        $site = $mailContent->content->site ?? null;
        if ($site && !empty($site->theme)) {
            $mailer->viewBuilder()
                ->setTheme($site->theme)
                ->setClassName('BaserCore.BcFrontEmail');
        }
        return $mailer;
    }

    /**
     * 管理者メールを取得する
     * @param EntityInterface $mailContent
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getAdminMail(EntityInterface $mailContent): string
    {
        if ($mailContent->sender_1) {
            $adminMail = $mailContent->sender_1;
        } else {
            $adminMail = BcSiteConfig::get('email');
        }
        return $adminMail;
    }

    /**
     * ユーザーメールを取得する
     * @param EntityInterface $mailFields
     * @param EntityInterface $mailMessage
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getUserMail(iterable $mailFields, EntityInterface $mailMessage): string
    {
        // 自動返信の宛先は、タイプ「Eメール」の項目の値のみとする（GHSA-w47c-4g8m-gjv9 関連）。
        // 以前は互換のため email / email_1 の値にもフォールバックしていたが、タイプ「Eメール」以外の項目は
        // 形式チェックがかからず、またフォームに定義の無い POST 値も採用されるため、
        // 投稿者が任意の宛先へ自動返信メールを送らせることができた。
        $userMail = '';
        foreach($mailFields as $mailField) {
            if ($mailField->type !== 'email') continue;
            if (empty($mailMessage->{$mailField->field_name})) continue;
            $userMail = $mailMessage->{$mailField->field_name};
        }
        // 自動返信の宛先は単一の正しいメールアドレスに限定する。
        // カンマ区切りの複数アドレスや改行を含む値は、第三者へのメール中継に悪用されるため採用しない。
        $userMail = trim((string)$userMail);
        if (!Validation::email($userMail)) {
            return '';
        }
        return $userMail;
    }

    /**
     * 添付ファイルのパスを取得する
     * @param Query $mailFields
     * @param EntityInterface $mailMessage
     * @return array
     * @unitTest
     * @checked
     * @noTodo
     */
    public function getAttachments(iterable $mailFields, EntityInterface $mailMessage): array
    {
        $attachments = [];
        /** @var MailMessagesService $mailMessagesService */
        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $settings = $mailMessagesService->MailMessages->getFileUploader()->settings;
        foreach($mailFields as $mailField) {
            if (empty($mailMessage->{$mailField->field_name})) continue;
            $value = $mailMessage->{$mailField->field_name};
            if ($mailField->type === 'file' && $value) {
                $attachments[] = WWW_ROOT . 'files' . DS . $settings['saveDir'] . DS . $value;
            }
        }
        return $attachments;
    }

    /**
     * メール送信用のデータを生成する
     *
     * @param EntityInterface $mailConfig
     * @param EntityInterface $mailContent
     * @param Query $mailFields
     * @param EntityInterface $mailMessage
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function createMailData(
        EntityInterface $mailConfig,
        EntityInterface $mailContent,
        iterable $mailFields,
        EntityInterface $mailMessage,
        array $options)
    {
        // データを整形
        /** @var MailMessagesService $mailMessagesService */
        $mailMessagesService = $this->getService(MailMessagesServiceInterface::class);
        $mailMessage = $mailMessagesService->MailMessages->convertToDb($mailFields, $mailMessage);
        $siteService = $this->getService(SitesServiceInterface::class);
        $site = $siteService->get($mailContent->content->site_id);
        return $mailMessagesService->MailMessages->convertDatasToMail([
            'site' => $site,
            'message' => $mailMessage,
            'content' => $mailContent->content,
            'mailFields' => $mailFields,
            'mailContent' => $mailContent,
            'mailConfig' => $mailConfig,
            'other' => [
                'date' => date('Y/m/d H:i'),
                'ip' => $options['clientIp'] ?? ''
            ]
        ], $options);
    }

    /**
     * 編集リンクを取得する
     * @param int $mailContentId
     * @return array
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getEditLink(int $mailContentId)
    {
        return [
            'prefix' => 'Admin',
            'plugin' => 'BcMail',
            'controller' => 'MailContents',
            'action' => 'edit',
            $mailContentId
        ];
    }

    /**
     * メールコンテンツに関連するメールフィールドを取得する
     * @param int $mailContentId
     * @return array
     * @checked
     * @noTodo
     */
    public function getMailFields(int $mailContentId)
    {
        /** @var MailFieldsService $mailFieldsService */
        $mailFieldsService = $this->getService(MailFieldsServiceInterface::class);
        // CakePHP 5.2 で ResultSet はクローン不可・共有イテレータのため、
        // テンプレートのループ内でフィールドを再走査しても影響が出ないよう配列で返す
        return $mailFieldsService->getIndex($mailContentId, ['use_field' => true])->all()->toArray();
    }

    /**
     * ファイルフィールドのデータがアップロードされたファイルパスであることを検証する
     *
     * @param int $mailContentId
     * @param ServerRequest $request
     * @return boolean
     * @checked
     * @noTodo
     * @unitTest
     */
    private function _checkDirectoryRraversal(int $mailContentId, array $postData)
    {
        $mailFields = $this->getMailFields($mailContentId);
        // ファイル項目が無い場合（使う項目が 0 件のフォームを含む）は、検証するファイルが無いため通す
        $hasFileField = false;
        foreach($mailFields as $mailField) {
            if ($mailField->type === 'file') {
                $hasFileField = true;
                break;
            }
        }
        if (!$hasFileField) return true;
        $mailMessagesTable = TableRegistry::getTableLocator()->get('BcMail.MailMessages');
        if (empty($mailMessagesTable->getBehavior('BcUpload')->getSettings())) {
            return false;
        }
        foreach($mailFields as $mailField) {
            if ($mailField->type !== 'file') continue;
            $tmp_name = Hash::get($_FILES, $mailField->field_name . '.tmp_name');
            if ($tmp_name && !is_uploaded_file($tmp_name)) {
                return false;
            }
        }
        return true;
    }

    /**
     * フォームが公開中かどうかチェックする
     *
     * @param EntityInterface|MailContent $mailContent
     * @return    bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isAccepting(EntityInterface $mailContent): bool
    {
        $publishBegin = $mailContent->publish_begin;
        $publishEnd = $mailContent->publish_end;
        if ($publishBegin) {
            if ($publishBegin > date('Y-m-d H:i:s')) {
                return false;
            }
        }
        if ($publishEnd) {
            if ($publishEnd < date('Y-m-d H:i:s')) {
                return false;
            }
        }
        return true;
    }

    /**
     * メールフォームのテンプレート名を取得する
     * @param MailContent|EntityInterface|array $blogContent
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getIndexTemplate(EntityInterface $mailContent): string
    {
        return 'Mail/' . $mailContent->form_template . DS . 'index';
    }

    /**
     * メールフォーム確認画面のテンプレート名を取得する
     * @param MailContent|EntityInterface|array $blogContent
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getConfirmTemplate(EntityInterface $mailContent): string
    {
        return 'Mail/' . $mailContent->form_template . DS . 'confirm';
    }

    /**
     * メールフォームの非公開状態用のテンプレート名を取得する
     * @param MailContent|EntityInterface|array $blogContent
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getUnpublishTemplate(EntityInterface $mailContent): string
    {
        return 'Mail/' . $mailContent->form_template . DS . 'unpublish';
    }

    /**
     * メールフォームの完了画面用のテンプレート名を取得する
     * @param MailContent|EntityInterface|array $blogContent
     * @return string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getThanksTemplate(EntityInterface $mailContent): string
    {
        return 'Mail/' . $mailContent->form_template . DS . 'submit';
    }

}
