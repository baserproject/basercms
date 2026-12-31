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

namespace BaserCore\View\Helper;

use BaserCore\Event\BcEventDispatcherTrait;
use BaserCore\Utility\BcUtil;
use Cake\View\Helper;
use BaserCore\Annotation\UnitTest;
use BaserCore\Annotation\NoTodo;
use BaserCore\Annotation\Checked;

/**
 * CSVヘルパー
 *
 */
class BcCsvHelper extends Helper
{
    /**
     * Trait
     */
    use BcEventDispatcherTrait;

    /**
     * CSVヘッド
     *
     * @var string
     */
    public $csvHead = '';

    /**
     * CSVヘッドの出力
     *
     * @var boolean
     */
    public $exportCsvHead = true;

    /**
     * 文字コード
     *
     * @var string
     */
    public $encoding = 'UTF-8';

    /**
     * BOMファイルヘッダの出力
     *
     * @var boolean
     */
    public $exportBom = true;

    /**
     * 数式インジェクション対策の有無
     *
     * 有効な場合、=, +, -, @ で始まる値の先頭にシングルクォーテーションを付与する
     *
     * @var boolean
     */
    public $escapeFormula = true;

    /**
     * 出力データテンポラリファイルポインタ
     * @private resource|null
     */
    private $_csvTmpDataFp;

    /**
     * テンポラリファイルを生成する
     * @checked
     * @noTodo
     * @unitTest
     */
    private function _createTmpFp()
    {
        if (!$this->_csvTmpDataFp) {
            $this->_csvTmpDataFp = tmpfile();
        }
    }

    /**
     * 一時ファイルのポインタを取得
     * @checked
     * @noTodo
     * @unitTest
     */
    public function getCsvTmpDataFp()
    {
        $this->_createTmpFp();
        return $this->_csvTmpDataFp;
    }

    /**
     * データを追加する（単数）
     *
     * @param string $modelName
     * @param array $data
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function addModelData($modelName, $data)
    {
        if (!$modelName) {
            return false;
        }
        if (!isset($data[$modelName])) {
            return false;
        }
        $this->_createTmpFp();

        if (!$this->csvHead) {
            $this->csvHead = $this->_perseKey($data[$modelName]);
        }
        fputs($this->_csvTmpDataFp, $this->_perseValue($data[$modelName]));
        return true;
    }

    /**
     * データをセットする（複数）
     *
     * @param string $modelName
     * @param array $datas
     * @return $csv
     * @checked
     * @noTodo
     * @unitTest
     */
    public function addModelDatas($modelName, $datas)
    {
        if (!$modelName) {
            return false;
        }
        if (!isset($datas[0][$modelName])) {
            return false;
        }
        foreach($datas as $data) {
            $this->addModelData($modelName, $data);
        }
        return true;
    }

    /**
     * モデルデータよりCSV用のheadデータを取得する
     *
     * @param array $data
     * @return string|false $head
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function _perseKey($data)
    {
        if (!is_array($data))
            return false;

        $head = '';
        foreach($data as $key => $value) {
            $head .= '"' . $key . '"' . ',';
        }
        $enc = mb_detect_encoding($head);
        $head = substr($head, 0, strlen($head) - 1) . "\n";
        if ($enc != $this->encoding) {
            $head = mb_convert_encoding($head, $this->encoding, $enc);
        }

        return $head;
    }

    /**
     * モデルデータよりCSV用の本体データを取得する
     *
     * @param array $data
     * @return string $body
     * @checked
     * @noTodo
     * @unitTest
     */
    protected function _perseValue($data)
    {
        if (!is_array($data))
            return false;

        $body = '';
        foreach($data as $key => $value) {
            if (is_array($value)) {
                $value = implode('|', $value);
            }
            $value = (string)$value;
            if ($this->escapeFormula && $this->_isFormulaInjectionTarget($value)) {
                $value = "'" . $value;
            }
            $value = str_replace(",", "、", $value);
            $value = str_replace('"', '""', $value);
            $body .= '"' . $value . '"' . ',';
        }

        $enc = mb_detect_encoding($body);
        $body = substr($body, 0, strlen($body) - 1) . "\n";
        if ($enc != $this->encoding) {
            $body = mb_convert_encoding($body, $this->encoding, $enc);
        }
        return $body;
    }

    /**
     * 数式インジェクション対策の対象かどうかを判定する
     *
     * 先頭の空白を除いた値が =, +, -, @ で始まる場合に対象とする
     *
     * @param string $value
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    private function _isFormulaInjectionTarget(string $value): bool
    {
        $trimmedValue = ltrim($value);
        if ($trimmedValue === '') {
            return false;
        }
        return in_array($trimmedValue[0], ['=', '+', '-', '@'], true);
    }

    /**
     * BOM を出力するかどうか
     *
     * BOM は UTF-8 のときだけ出力する（UTF-8 以外の文字コードで出すと、Excel が UTF-8 として読んで文字化けするため）
     *
     * @return bool
     * @checked
     * @noTodo
     * @unitTest
     */
    public function isExportBom(): bool
    {
        if (!$this->exportBom) return false;
        return in_array(strtoupper((string)$this->encoding), ['UTF-8', 'UTF8'], true);
    }

    /**
     * CSVファイルをダウンロードする
     *
     * @param string $fileName
     * @param boolean $debug
     * @return void|string
     * @checked
     * @noTodo
     * @unitTest
     */
    public function download($fileName, $debug = false)
    {
        if (!$debug && !BcUtil::isTest()) {
            for($i = 0; $i < ob_get_level(); $i++) {
                ob_end_flush();
            }
            Header("Content-disposition: attachment; filename=" . $fileName . ".csv");
            Header("Content-type: application/octet-stream; name=" . $fileName . ".csv");
            if ($this->isExportBom()) {
                echo pack('C*', 0xEF, 0xBB, 0xBF);
            }
            if ($this->exportCsvHead) {
                echo $this->csvHead;
            }
            if ($this->_csvTmpDataFp !== null) {
                rewind($this->_csvTmpDataFp);
                while($line = fgets($this->_csvTmpDataFp)) {
                    echo $line;
                }
            }
            exit();
        } else {
            $output = '';
            if ($this->exportCsvHead) {
                $output .= $this->csvHead;
            }
            if ($this->_csvTmpDataFp !== null) {
                rewind($this->_csvTmpDataFp);
                while($line = fgets($this->_csvTmpDataFp)) {
                    $output .= $line;
                }
            }
            return $output;
        }
    }

    /**
     * ファイルを保存する
     *
     * @param $fileName
     * @return void
     * @checked
     * @noTodo
     * @unitTest
     */
    public function save($fileName)
    {
        $fp = fopen($fileName, "w");
        if ($this->exportCsvHead) {
            fputs($fp, $this->csvHead, 1024 * 1000 * 10);
        }
        if ($this->_csvTmpDataFp !== null) {
            rewind($this->_csvTmpDataFp);
            while($line = fgets($this->_csvTmpDataFp)) {
                fputs($fp, $line, 1024 * 1000 * 10);
            }
        }
        fclose($fp);
    }

}
