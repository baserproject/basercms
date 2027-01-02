<?php

declare(strict_types=1);

use Symplify\MonorepoBuilder\ComposerJsonManipulator\ValueObject\ComposerJsonSection;
use Symplify\MonorepoBuilder\Config\MBConfig;
use Symplify\MonorepoBuilder\Release\ReleaseWorker\SetCurrentMutualDependenciesReleaseWorker;
use Symplify\MonorepoBuilder\Release\ReleaseWorker\UpdateReplaceReleaseWorker;

return static function (MBConfig $mbConfig): void {
    $mbConfig->packageDirectories([__DIR__ . '/plugins']);
    $version = (!empty($_SERVER['argv'][2]))? $_SERVER['argv'][2] : '';
    if(!$version) return;

    // for "merge" command
    $mbConfig->dataToAppend([
        ComposerJsonSection::REQUIRE_DEV => [
            'phpunit/phpunit' => '^10.1.0',
            'symplify/monorepo-builder' => '^11.2',
        ],
    ]);

    if(preg_match('/^([0-9]+\.[0-9]+\.[0-9]+|patch)$/', $version)) {
		/**
         * 正式リリース
         * タグの送信とマスタの送信
         */
        // アップデートは、タグの composer.lock のバージョンをそのまま使う。
        // 古いままタグを付けると、脆弱性のあるバージョンを配ることになるため確認する
        $work = sys_get_temp_dir() . '/basercms_audit_' . getmypid();
        mkdir($work);
        copy(__DIR__ . '/composer.json', $work . '/composer.json');
        copy(__DIR__ . '/composer-8.2.lock', $work . '/composer.lock');
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/vendor/bin/composer') . ' audit --locked --no-dev --abandoned=ignore --format=summary --no-interaction -d ' . escapeshellarg($work) . ' 2>&1', $out, $code);
        array_map('unlink', glob($work . '/*'));
        rmdir($work);
        if ($code !== 0) {
            throw new RuntimeException("composer-8.2.lock の確認に失敗しました。bin/cake update_lock を実行し、変更をコミットしてからリリースしてください。\n" . implode("\n", $out));
        }
		$mbConfig->defaultBranch('master');
		$mbConfig->workers([
			UpdateReplaceReleaseWorker::class
		]);
    } elseif(preg_match('/^[0-9]+\.[0-9]+\.[0-9]+-(alpha|beta|rc)/', $version)) {
    	/**
         * alpha / beta / rc
         * タグの送信のみ
         */
    	$mbConfig->defaultBranch('dev-5');
    }
};
