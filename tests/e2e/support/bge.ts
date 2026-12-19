import { expect, type FrameLocator, type Page } from '@playwright/test';

/**
 * BurgerEditor の操作ヘルパー
 *
 * 編集領域（#ValueArea・#DraftArea）は iframe の中にあり、ブロックの編集ダイアログは
 * 親ページ側（#ContentsEditArea）に出る。3.5.0 と 3.6.0 の両方で動くよう、
 * ダイアログの外枠（.ui-dialog / dialog）には依存せず、ダイアログ内の要素だけを使う。
 */

export type BgeArea = 'publish' | 'draft';

/** 編集領域の iframe。本稿は #ValueArea、下書きは #DraftArea */
export function bgeFrame(page: Page, area: BgeArea = 'publish'): FrameLocator {
	return page.frameLocator(area === 'publish' ? '#ValueArea iframe' : '#DraftArea iframe');
}

/** BgE が初期化され、編集領域が使える状態になるまで待つ */
export async function waitForBge(page: Page): Promise<void> {
	await page.waitForFunction(() => typeof (window as any).BgE !== 'undefined');
	await expect(page.locator('#ValueArea iframe')).toBeAttached();
	// 編集領域の iframe の中身が描画されるまで待つ（networkidle は画面によって終わらないことがあるため使わない）
	await expect(bgeFrame(page).locator('[data-bge="bgb-menu"]')).toBeAttached();
}

/** 空の編集領域の「下に要素を追加」から、指定したブロックを追加する */
export async function addFirstBlock(page: Page, blockName: string, area: BgeArea = 'publish'): Promise<void> {
	await bgeFrame(page, area).getByText('下に要素を追加').first().click();
	await page.locator(`#PanelArea li[data-bge-block="${blockName}"]`).click();
}

/** 編集ダイアログの入力欄 */
export function editField(page: Page, name: string) {
	return page.locator(`#ContentsEditArea [name="${name}"]`);
}

/** 編集ダイアログを「完了」で閉じる */
export async function completeEdit(page: Page): Promise<void> {
	await page.getByRole('button', { name: '完了' }).filter({ visible: true }).click();
	await expect(page.locator('#ContentsEditArea')).toBeHidden();
}


/** 空の編集領域に見出しブロックを追加し、見出しの文字列を入力する */
export async function addHeading(page: Page, text: string, area: BgeArea = 'publish'): Promise<void> {
	await addFirstBlock(page, 'title', area);
	await bgeFrame(page, area).getByText('見出しを入力してください').first().click();
	await editField(page, 'bge-title-h2').fill(text);
	await completeEdit(page);
	await expect(bgeFrame(page, area).getByText(text)).toBeVisible();
}


