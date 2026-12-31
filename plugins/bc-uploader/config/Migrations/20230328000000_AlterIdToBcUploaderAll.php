<?php
declare(strict_types=1);

use BaserCore\Database\Migration\BcMigration;
use Phinx\Db\Adapter\PostgresAdapter;

class AlterIdToBcUploaderAll extends BcMigration
{
    /**
     * up
     * @return void
     */
    public function up()
    {
        // PostgreSQLでは、builtinのバックエンドがid列をserialで作るため、identityへの変更は要らない
        // （changeColumnはALTER COLUMN ... TYPE SERIALを出して失敗する）
        if ($this->getAdapter()->getAdapterType() === 'pgsql') return;
        $this->table('uploader_files')
            ->changeColumn('id', 'integer', [
                'identity' => true,
                'generated' => PostgresAdapter::GENERATED_BY_DEFAULT
            ])
            ->update();
        $this->table('uploader_categories')
            ->changeColumn('id', 'integer', [
                'identity' => true,
                'generated' => PostgresAdapter::GENERATED_BY_DEFAULT
            ])
            ->update();
        $this->table('uploader_configs')
            ->changeColumn('id', 'integer', [
                'identity' => true,
                'generated' => PostgresAdapter::GENERATED_BY_DEFAULT
            ])
            ->update();
    }

    /**
     * down
     * @return void
     */
    public function down()
    {
        // 何もしない
    }

}
