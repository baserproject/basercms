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
        // 古いままタグを付けると、脆弱性のあるバージョンや、前の配布パッケージより古いバージョンを配ることになるため確認する
        $composer = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/vendor/bin/composer');
        $errors = [];
        foreach(['composer.lock' => '8.1', 'composer-8.2.lock' => '8.2'] as $file => $php) {
            $work = sys_get_temp_dir() . '/basercms_lock_' . getmypid();
            mkdir($work);
            $json = json_decode(file_get_contents(__DIR__ . '/composer.json'), true);
            $json['config']['platform']['php'] = $php;
            // 開発に使うパッケージは配布しないため、確認の対象にしない
            unset($json['require-dev']);
            file_put_contents($work . '/composer.json', json_encode($json, JSON_UNESCAPED_SLASHES));
            copy(__DIR__ . '/' . $file, $work . '/composer.lock');
            $options = ' --no-interaction --no-ansi -d ' . escapeshellarg($work) . ' 2>&1';

            $out = [];
            exec('COMPOSER_NO_SECURITY_BLOCKING=1 ' . $composer . ' update --dry-run --no-install --no-scripts --no-plugins --with-all-dependencies --ignore-platform-req=ext-*' . $options, $out, $code);
            $old = preg_grep('/^\s+- Upgrading /', $out);
            if ($code !== 0) {
                $errors[] = $file . " が最新かどうかを確認できませんでした。\n" . implode("\n", $out);
            } elseif ($old) {
                $errors[] = $file . " に古いバージョンがあります。\n" . implode("\n", array_unique($old));
            }

            // PHP 8.1 で動くものには、脆弱性のないバージョンがないパッケージがあるため、8.2 以上向けだけを確認する
            if ($file === 'composer-8.2.lock') {
                $out = [];
                exec($composer . ' audit --locked --no-dev --abandoned=ignore --format=summary' . $options, $out, $code);
                if ($code !== 0) $errors[] = $file . " に脆弱性のあるバージョンがあります。\n" . implode("\n", $out);
            }
            array_map('unlink', glob($work . '/*'));
            rmdir($work);
        }
        if ($errors) {
            throw new RuntimeException("bin/cake update_lock を実行し、変更をコミットしてからリリースしてください。\n" . implode("\n", $errors));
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
