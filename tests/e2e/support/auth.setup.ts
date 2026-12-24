import { test as setup, expect } from '@playwright/test';

const user = process.env.E2E_USER;
const password = process.env.E2E_PASSWORD;

setup('管理画面にログインする', async ({ page }) => {
	if (!user || !password) {
		throw new Error('環境変数 E2E_USER と E2E_PASSWORD を設定してください');
	}
	await page.goto('/baser/admin/baser-core/users/login');
	await page.locator('input[name="email"]').fill(user);
	await page.locator('input[name="password"]').fill(password);
	await page.locator('input[name="password"]').press('Enter');
	await expect(page).not.toHaveURL(/users\/login/);
	await page.context().storageState({ path: '.auth/admin.json' });
});
