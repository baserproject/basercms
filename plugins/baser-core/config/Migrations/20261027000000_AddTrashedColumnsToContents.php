<?php
declare(strict_types=1);

use BaserCore\Database\Migration\BcMigration;

class AddTrashedColumnsToContents extends BcMigration
{
    /**
     * Change Method.
     *
     * ゴミ箱から元の場所に戻せるよう、ゴミ箱に入れる前の値を保持するカラムを追加する
     * - trashed_parent_id: 元の親フォルダ
     * - trashed_self_status: 元の公開状態（フォルダの中身を戻す際に使う）
     * - trashed_lft: 元の並び順（フォルダの中身を戻す際に使う）
     * - trashed_root_id: 一緒にゴミ箱へ入れたコンテンツのうち、一番上のもの（単独の場合は自身）
     *
     * More information on this method is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     * @return void
     */
    public function change(): void
    {
        $table = $this->table('contents');
        $table->addColumn('trashed_parent_id', 'integer', [
            'after' => 'deleted_date',
            'null' => true,
            'default' => null,
        ]);
        $table->addColumn('trashed_self_status', 'boolean', [
            'after' => 'trashed_parent_id',
            'null' => true,
            'default' => null,
        ]);
        $table->addColumn('trashed_lft', 'integer', [
            'after' => 'trashed_self_status',
            'null' => true,
            'default' => null,
        ]);
        $table->addColumn('trashed_root_id', 'integer', [
            'after' => 'trashed_lft',
            'null' => true,
            'default' => null,
        ]);
        $table->update();
    }
}
