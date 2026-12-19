<?php
declare(strict_types=1);

use BaserCore\Database\Migration\BcMigration;

class AddPinnedToBlogPostsAndBlogContents extends BcMigration
{
    /**
     * Up Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-up-method
     * @return void
     */
    public function up()
    {
        $this->table('blog_posts')
            ->addColumn('pinned', 'boolean', [
                'after' => 'exclude_search',
                'default' => false,
                'null' => true,
            ])
            ->update();

        $this->table('blog_contents')
            ->addColumn('pinned_post_enabled', 'boolean', [
                'after' => 'use_content',
                'default' => false,
                'null' => true,
            ])
            ->update();
    }

    /**
     * Down Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-down-method
     * @return void
     */
    public function down()
    {
        $this->table('blog_posts')
            ->removeColumn('pinned')
            ->update();

        $this->table('blog_contents')
            ->removeColumn('pinned_post_enabled')
            ->update();
    }
}
