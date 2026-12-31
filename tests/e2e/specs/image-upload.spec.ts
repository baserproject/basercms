import { readFileSync } from 'node:fs';
import { basename } from 'node:path';
import { expect, test, type APIRequestContext, type Page, type Response } from '@playwright/test';
import { addFirstBlock, bgeFrame, waitForBge } from '../support/bge';

/**
 * 画像のアップロードと削除（CSRF トークンの扱い）
 *
 * アップロード・削除の要求は、ブロックの編集ダイアログから BurgerEditor が送る。
 * トークンは要求のたびに値が変わるため、値は比べず、サーバーが受け付けたか・拒否したかで確かめる。
 *  - 正しいトークンなら、アップロード・削除が成功し、ファイルが増減する
 *  - トークンが不正なら、サーバーが拒否し、ファイルは増えない
 *  - トークンを取得できなければ、アップロードの要求は送られない
 */

const UPLOAD = /burger_editor\/img_upload/;
const DELETE = /burger_editor\/img_delete/;
const TOKEN = /bc_form\/get_token/;

const uploaded: string[] = [];

/** アップロードの応答から、追加されたファイルを後片付けの対象に登録する（以降の検証が失敗しても削除できるようにする） */
async function trackUploads(response: Response, before: string[]): Promise<void> {
	// 応答の一覧には、元からあった画像も含まれるため、テスト前から無かったものだけを対象にする
	const result = await response.json().catch(() => null);
	for (const item of result?.data ?? []) {
		if (typeof item.url === 'string' && item.url.includes('/img/') && !before.includes(item.url) && !uploaded.includes(item.url)) {
			uploaded.push(item.url);
		}
	}
}

/** 画像ブロックを追加し、編集ダイアログを開く */
async function openImageDialog(page: Page): Promise<void> {
	await page.goto('/baser/admin/baser-core/pages/add/1');
	await waitForBge(page);
	await addFirstBlock(page, 'image1');
	// ダイアログを開くと、アップロード済みの画像の一覧を取得する。取得が終わるまで待つ
	await Promise.all([
		page.waitForResponse((r) => /burger_editor\/img_list/.test(r.url())),
		bgeFrame(page).locator('[data-bgt]').first().click(),
	]);
	await expect(page.locator('#ContentsEditArea input[name="bge-image-file"]')).toBeVisible();
}

/** 一覧に出ている、アップロード済みの画像のパス */
async function listedImages(page: Page): Promise<string[]> {
	return page.locator('#ContentsEditArea .bg-upload-file').evaluateAll((nodes) =>
		nodes.map((n) => n.getAttribute('data-org-src') ?? '').filter((src) => src.includes('/img/')),
	);
}

/** アップロード欄へ、複数のファイルをドロップする */
async function dropFiles(page: Page, paths: string[]): Promise<void> {
	const files = paths.map((path) => ({ name: basename(path), data: readFileSync(path).toString('base64') }));
	await page.locator('#ContentsEditArea .bge-file-uploader-drop-area').evaluate((el, files) => {
		const dataTransfer = new DataTransfer();
		for (const { name, data } of files) {
			const bytes = Uint8Array.from(atob(data), (c) => c.charCodeAt(0));
			dataTransfer.items.add(new File([bytes], name, { type: 'image/png' }));
		}
		el.dispatchEvent(new DragEvent('drop', { dataTransfer, bubbles: true, cancelable: true }));
	}, files);
}

/** テストで残ったファイルを、管理画面の API から削除する */
async function removeFile(request: APIRequestContext, path: string): Promise<void> {
	const token = await (await request.get('/baser-core/bc_form/get_token?requestview=false')).text();
	const response = await request.post('/baser/admin/bc-burger-editor/burger_editor/img_delete', {
		form: { file: path, _csrfToken: token },
	});
	expect(response.ok(), `後片付けの削除に失敗: ${path}`).toBe(true);
}

test.afterEach(async ({ request }) => {
	for (const path of uploaded.splice(0)) {
		await removeFile(request, path);
	}
});

test('画像を 1 枚アップロードして、削除できる', async ({ page }) => {
	await openImageDialog(page);
	const before = await listedImages(page);

	const [upload] = await Promise.all([
		page.waitForResponse((r) => UPLOAD.test(r.url())),
		page.locator('#ContentsEditArea input[name="bge-image-file"]').setInputFiles('fixtures/e2e-image-a.png'),
	]);
	await trackUploads(upload, before);
	expect(upload.status()).toBe(200);
	const result = await upload.json();
	expect(result.error).toBe(false);

	// アップロードした画像が選択された状態で一覧に出る
	const selected = page.locator('#ContentsEditArea .bg-upload-file.selected');
	await expect(selected).toHaveCount(1);
	const path = (await selected.getAttribute('data-org-src')) ?? '';
	expect(path).toContain('/img/');
	await expect(page.locator('#ContentsEditArea input[name="bge-path"]')).toHaveValue(path);
	expect(await listedImages(page)).toHaveLength(before.length + 1);

	// 画像をクリックして選び、削除する
	await selected.click();
	page.once('dialog', (dialog) => dialog.accept());
	const [deleted] = await Promise.all([
		page.waitForResponse((r) => DELETE.test(r.url())),
		page.locator('#ContentsEditArea input[data-bge-class="UploadImageDeleter"]').click(),
	]);
	expect(deleted.status()).toBe(200);
	expect(await deleted.text()).toBe('1');
	// 削除の要求には、CSRF トークンが付く
	expect(deleted.request().postData()).toMatch(/_csrfToken=[^&]+/);
	await expect.poll(() => listedImages(page)).toHaveLength(before.length);
});

test('複数のファイルをドロップすると、ファイルごとにアップロードされる', async ({ page }) => {
	await openImageDialog(page);
	const before = await listedImages(page);

	const statuses: number[] = [];
	page.on('response', async (r) => {
		if (!UPLOAD.test(r.url())) return;
		await trackUploads(r, before);
		statuses.push(r.status());
	});
	// ファイル選択のダイアログは 1 ファイルずつなので、複数のファイルは、ドラッグアンドドロップで渡す
	await dropFiles(page, ['fixtures/e2e-image-a.png', 'fixtures/e2e-image-b.png']);

	await expect.poll(() => statuses.length).toBe(2);
	expect(statuses).toEqual([200, 200]);
	await expect.poll(async () => (await listedImages(page)).length).toBe(before.length + 2);
});

test('不正なトークンでは、サーバーが拒否し、画像は増えない', async ({ page }) => {
	await openImageDialog(page);
	const before = await listedImages(page);

	// 取得済みのトークンを使い回さず、必ず取得先へ取りに行かせる
	await page.evaluate(() => {
		(window as any).$.bcToken.key = null;
	});
	// トークンの取得先が、検証に通らない値を返す
	await page.route(TOKEN, (route) => route.fulfill({ status: 200, contentType: 'text/plain', body: 'invalid-token' }));

	const [upload] = await Promise.all([
		page.waitForResponse((r) => UPLOAD.test(r.url())),
		page.locator('#ContentsEditArea input[name="bge-image-file"]').setInputFiles('fixtures/e2e-image-a.png'),
	]);
	await trackUploads(upload, before);
	expect(upload.status()).toBe(403);
	expect(await listedImages(page)).toEqual(before);
});

test('トークンを取得できないときは、アップロードの要求を送らない', async ({ page }) => {
	await openImageDialog(page);
	const before = await listedImages(page);

	await page.route(TOKEN, (route) => route.fulfill({ status: 500, body: 'error' }));
	let sent = false;
	page.on('request', (r) => {
		if (UPLOAD.test(r.url())) sent = true;
	});

	await page.evaluate(() => {
		(window as any).$.bcToken.key = null;
	});
	// 取得の失敗を待ってから、要求が送られないことを確かめるために少し置く
	await Promise.all([
		page.waitForResponse((r) => TOKEN.test(r.url())),
		page.locator('#ContentsEditArea input[name="bge-image-file"]').setInputFiles('fixtures/e2e-image-a.png'),
	]);
	await page.waitForTimeout(1000);
	expect(sent).toBe(false);
	expect(await listedImages(page)).toEqual(before);
	// 取得に失敗したあとも、保存ボタンなどの $.bcToken.check() が待ち続けないよう、取得中の状態が戻っている
	expect(await page.evaluate(() => (window as any).$.bcToken.requesting)).toBe(false);
});
