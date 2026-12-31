import { expect, test } from '@playwright/test';
import { addFirstBlock, addHeading, bgeFrame, waitForBge } from '../support/bge';

/**
 * 固定ページ: BurgerEditor で編集した内容が保存できる
 *
 * 保存ボタンの処理（BgE.save() → トークン確認 → フォーム送信）が、
 * 編集内容をフォームの hidden に書き戻したうえで送信できていることを確認する。
 */
test('固定ページに見出しブロックを追加して保存すると、再読み込み後も内容が残る', async ({ page }) => {
	const name = `e2e-page-${Date.now()}`;
	const heading = `E2E見出し${Date.now()}`;

	await page.goto('/baser/admin/baser-core/pages/add/1');
	await waitForBge(page);

	await page.locator('input[name="content[name]"]').fill(name);
	await page.locator('input[name="content[title]"]').fill(name);

	await addHeading(page, heading);

	await page.locator('#BtnSave').click();
	await page.waitForURL(/pages\/edit\/\d+/);

	try {
		// 保存した内容が、編集画面を開き直しても BurgerEditor に読み込まれる
		await page.reload();
		await waitForBge(page);
		await expect(bgeFrame(page).getByText(heading)).toBeVisible();
		await expect(page.locator('input[name="contents"]')).toHaveValue(new RegExp(heading));
	} finally {
		// 検証が失敗しても、作った固定ページは削除する
		page.once('dialog', (dialog) => dialog.accept());
		await page.locator('#BtnDelete').click();
		await page.waitForURL(/contents\/index/);
	}
});

/**
 * 保存ボタンは、$.bcToken でトークンを取得してからフォームを送信する。
 * トークンを取得できないときは、フォームを送信しない。
 */
test('トークンを取得できないときは、保存のフォームを送信しない', async ({ page }) => {
	await page.goto('/baser/admin/baser-core/pages/add/1');
	await waitForBge(page);
	await page.locator('input[name="content[name]"]').fill(`e2e-page-${Date.now()}`);
	await page.locator('input[name="content[title]"]').fill('e2e-token-failure');
	await addFirstBlock(page, 'title');

	// $.bcToken は、保存の前に必ずトークンを取り直す。取得を失敗させる
	await page.evaluate(() => {
		(window as any).$.bcToken.key = null;
	});
	await page.route(/bc_form\/get_token/, (route) => route.fulfill({ status: 500, body: 'error' }));
	let submitted = false;
	page.on('request', (r) => {
		if (r.method() === 'POST' && /pages\/add/.test(r.url())) submitted = true;
	});

	await page.locator('#BtnSave').click();
	await page.waitForTimeout(1500);
	expect(submitted).toBe(false);
	await expect(page).toHaveURL(/pages\/add/);
});
