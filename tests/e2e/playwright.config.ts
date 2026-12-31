import { defineConfig, devices } from '@playwright/test';

/**
 * baserCMS の E2E テスト設定
 *
 * ローカルの Docker 環境（docker/README 参照）に対して実行する。
 * 接続先と管理者の認証情報は環境変数で渡す（リポジトリには含めない）。
 *
 *   E2E_BASE_URL  既定: https://localhost
 *   E2E_USER      管理者のメールアドレス
 *   E2E_PASSWORD  管理者のパスワード
 */
export default defineConfig({
	testDir: './specs',
	// 保存・アップロードなどで同じ DB を触るため、直列で実行する
	workers: 1,
	fullyParallel: false,
	retries: 0,
	reporter: [['list']],
	use: {
		baseURL: process.env.E2E_BASE_URL ?? 'https://localhost',
		// ローカル Docker は自己署名証明書
		ignoreHTTPSErrors: true,
		trace: 'retain-on-failure',
	},
	projects: [
		{ name: 'setup', testMatch: /support\/auth\.setup\.ts/, testDir: '.' },
		{
			name: 'chromium',
			use: { ...devices['Desktop Chrome'], storageState: '.auth/admin.json' },
			dependencies: ['setup'],
		},
	],
});
