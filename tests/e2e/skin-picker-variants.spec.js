const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test, expect} = require('@playwright/test');

const root = join(__dirname, '../..');

async function openSettingsPreviewFixture(page, holdSave) {
  const styles = readFileSync(join(root, 'css/cocoon-settings.css'), 'utf8');
  const script = readFileSync(join(root, 'js/admin-javascript.js'), 'utf8');
  const origin = 'https://cocoon.test';
  const settingsUrl = origin + '/settings';
  const settingsScriptUrl = origin + '/admin-javascript.js';
  const ajaxUrl = origin + '/admin-ajax.php';
  const states = new Map();
  const requests = new Map();
  const changes = [];
  const previewUrl = (type) => origin + '/?cocoon_preview=' + type;

  await page.route(/cocoon_preview=(?:skin|header)$/u, (route) => {
    const type = new URL(route.request().url()).searchParams.get('cocoon_preview');
    requests.set(type, (requests.get(type) ?? 0) + 1);
    return route.fulfill({
      contentType: 'text/html; charset=utf-8',
      body: '<div id="wpadminbar">管理バー</div><main>プレビュー本文</main>',
    });
  });
  await page.route(ajaxUrl, async (route) => {
    const data = new URLSearchParams(route.request().postData());
    expect(data.get('action')).toBe('cocoon_settings_save_preview_state');
    expect(data.get('nonce')).toBe('preview-test-nonce');
    const type = data.get('preview');
    const state = data.get('state');
    changes.push([type, state]);
    if (holdSave) {
      await holdSave(type, state);
    }
    states.set(type, state);
    await route.fulfill({json: {success: true}});
  });
  await page.route(settingsScriptUrl, (route) => route.fulfill({contentType: 'application/javascript', body: script}));

  const renderPanel = (type) => {
    const state = states.get(type) ?? 'open';
    const open = state === 'open';
    const inline = type === 'notice';
    const url = previewUrl(type);
    const iframe = `<div class="demo"><iframe id="${type}-demo" class="iframe-demo" src="${url}" loading="lazy"></iframe></div>`;
    return `<div class="cocoon-settings-preview" data-preview-type="${type}" data-preview-state="${state}">
      <details${open ? ' open' : ''}>
        <summary>
          <span class="cocoon-settings-preview-expand">動作プレビュー</span>
          <span class="cocoon-settings-preview-collapse">閉じる</span>
        </summary>
        <p class="preview-label">プレビュー</p>
        ${inline ? '<div class="demo">通知の見本</div>' : open ? iframe : `<template class="cocoon-settings-preview-template">${iframe}</template>`}
        ${inline ? '' : `<a class="cocoon-settings-preview-link" href="${url}" target="_blank" rel="noopener">新しいタブで開く</a>`}
      </details>
      ${type === 'skin' ? '<img class="cocoon-settings-preview-thumbnail" alt="スキンの見本" width="36" height="22" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">' : ''}
      <p class="cocoon-settings-preview-status" role="status" hidden>プレビューの開閉状態を保存できませんでした。</p>
    </div>`;
  };
  const config = JSON.stringify({ajaxUrl, nonce: 'preview-test-nonce'});
  await page.route(settingsUrl, (route) => route.fulfill({contentType: 'text/html; charset=utf-8', body: `
    <!doctype html><html lang="ja"><head><style>${styles}</style></head>
    <body class="toplevel_page_theme-settings"><div class="wrap admin-settings">
      <div id="tabs" data-navigation-initial-mode="responsive">
        ${['skin', 'header', 'notice'].map(renderPanel).join('')}
      </div>
    </div>
    <script>window.cocoonSettingsPreviewData = ${config};</script>
    <script src="${settingsScriptUrl}"></script>
    </body></html>`}));
  await page.goto(settingsUrl);
  return {states, requests, changes};
}

test('開閉状態はプレビューごとに保存され、再読み込みと表示モード切り替えで維持される', async ({page}) => {
  const {states, requests, changes} = await openSettingsPreviewFixture(page);
  const skin = page.locator('[data-preview-type="skin"]');
  const header = page.locator('[data-preview-type="header"]');
  const notice = page.locator('[data-preview-type="notice"]');
  const still = skin.getByRole('img', {name: 'スキンの見本'});
  const frame = skin.frameLocator('iframe');

  for (const panel of [skin, header, notice]) {
    await expect(panel.locator('details')).toHaveAttribute('open', '');
    await expect(panel.getByText('閉じる', {exact: true})).toBeVisible();
    await expect(panel.getByText('動作プレビュー', {exact: true})).toBeHidden();
  }
  await expect(skin.locator('.preview-label')).toBeHidden();
  await expect(frame.getByText('プレビュー本文')).toBeVisible();
  await expect(frame.locator('#wpadminbar')).toBeHidden();
  expect(changes).toEqual([]);

  await skin.getByText('閉じる', {exact: true}).click();
  await notice.getByText('閉じる', {exact: true}).click();
  await expect.poll(() => states.get('skin')).toBe('closed');
  await expect.poll(() => states.get('notice')).toBe('closed');
  expect(states.has('header')).toBe(false);

  const loadedSkin = requests.get('skin');
  await page.reload();
  await expect(skin.getByText('動作プレビュー', {exact: true})).toBeVisible();
  await expect(still).toBeVisible();
  await expect(skin.locator('iframe')).toHaveCount(0);
  await expect(notice.getByText('通知の見本')).toBeHidden();
  await expect(header.locator('details')).toHaveAttribute('open', '');
  expect(requests.get('skin')).toBe(loadedSkin);

  await page.locator('#tabs').evaluate((element) => element.classList.add('is-navigation-mode-tabs'));
  await expect(header.locator('.preview-label')).toBeVisible();
  await expect(skin.locator('iframe')).toHaveCount(0);
  await skin.getByText('動作プレビュー', {exact: true}).click();
  await expect(frame.getByText('プレビュー本文')).toBeVisible();
  await expect(still).toBeHidden();
  await expect.poll(() => states.get('skin')).toBe('open');
  expect(requests.get('skin')).toBe(loadedSkin + 1);

  await page.locator('#tabs').evaluate((element) => {
    element.classList.remove('is-navigation-mode-tabs');
    element.classList.add('is-navigation-mode-responsive');
  });
  await expect(skin.locator('.preview-label')).toBeHidden();
  await expect(frame.getByText('プレビュー本文')).toBeVisible();
  expect(requests.get('skin')).toBe(loadedSkin + 1);
  await page.reload();
  await expect(skin.locator('details')).toHaveAttribute('open', '');
  await expect(notice.getByText('通知の見本')).toBeHidden();
});

test('保存中に再び開いた場合は最後の開閉状態を保存する', async ({page}) => {
  let finishClose;
  const pendingClose = new Promise((resolve) => { finishClose = resolve; });
  const {states, changes} = await openSettingsPreviewFixture(page, (type, state) => {
    if (type === 'skin' && state === 'closed') return pendingClose;
  });
  const summary = page.locator('[data-preview-type="skin"] summary');
  try {
    await summary.press('Enter');
    await expect.poll(() => changes).toEqual([['skin', 'closed']]);
    await summary.press('Enter');
    await expect(summary.locator('.cocoon-settings-preview-collapse')).toBeVisible();
    expect(changes).toEqual([['skin', 'closed']]);
  } finally {
    finishClose();
  }
  await expect.poll(() => states.get('skin')).toBe('open');
  expect(changes).toEqual([['skin', 'closed'], ['skin', 'open']]);
});

test('表示範囲に入ったスキン画像だけ通常の優先度へ切り替える', async ({page}) => {
  await page.setViewportSize({width: 420, height: 720});
  const renderThumbnail = (id) => `<span class="cocoon-skin-option-thumbnail">
    <img id="${id}" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"
      alt="" width="120" height="75" loading="lazy" fetchpriority="low">
  </span>`;
  await page.setContent(`<!doctype html><html lang="ja"><body>
    <div class="cocoon-skin-options" data-show-variants>
      <ul>
        <li><details class="cocoon-radiobox-group">
          <summary>サンプル</summary>
          <ul>
            <li><input type="radio" name="skin_url" value="red" checked><label>赤</label>${renderThumbnail('skin-red')}</li>
            <li><input type="radio" name="skin_url" value="blue"><label>青</label>${renderThumbnail('skin-blue')}</li>
          </ul>
        </details></li>
        <li style="margin-top: 1100px">${renderThumbnail('skin-below')}</li>
      </ul>
    </div>
  </body></html>`);
  await page.addScriptTag({path: join(root, 'js/admin-javascript.js')});

  const red = page.locator('#skin-red');
  const blue = page.locator('#skin-blue');
  const below = page.locator('#skin-below');
  await expect(red).toHaveAttribute('fetchpriority', 'auto');
  await expect(red).toHaveAttribute('loading', 'eager');
  await expect(blue).toBeHidden();
  await expect(blue).toHaveAttribute('fetchpriority', 'low');
  await expect(blue).toHaveAttribute('loading', 'lazy');
  await expect(below).toHaveAttribute('fetchpriority', 'low');
  await expect(below).toHaveAttribute('loading', 'lazy');

  await page.getByRole('button', {name: '青', exact: true}).click();
  await expect(blue).toHaveAttribute('fetchpriority', 'auto');
  await expect(blue).toHaveAttribute('loading', 'eager');
  await below.scrollIntoViewIfNeeded();
  await expect(below).toHaveAttribute('fetchpriority', 'auto');
  await expect(below).toHaveAttribute('loading', 'eager');
});

test('シリーズの色とテキスト候補の上に選択見出しを表示', async ({page}) => {
  const styles = readFileSync(join(root, 'css/cocoon-settings.css'), 'utf8');
  await page.setViewportSize({width: 420, height: 720});
  await page.setContent(`<!doctype html><html lang="ja"><head><style>${styles}</style></head>
    <body class="toplevel_page_theme-settings"><div class="wrap admin-settings">
      <div class="cocoon-skin-options" data-show-variants data-variant-label="種類を選ぶ">
        <ul>
          <li><details class="cocoon-radiobox-group">
            <summary>サンプル <span>(2)</span></summary>
            <div class="cocoon-radiobox-group-caption">作者 サンプル作者</div>
            <ul>
              <li>
                <input type="radio" id="skin_0" name="skin_url" value="red" checked>
                <label for="skin_0"><span class="cocoon-skin-option-label" data-skin-name="サンプル 赤" data-skin-label="赤" data-skin-color="#dd3333">赤</span></label>
              </li>
              <li>
                <input type="radio" id="skin_1" name="skin_url" value="mono">
                <label for="skin_1"><span class="cocoon-skin-option-label" data-skin-name="サンプル 無地" data-skin-label="無地">無地</span></label>
                <div class="cocoon-skin-option-details"><button type="button" class="button" disabled>詳細設定</button></div>
              </li>
            </ul>
          </details></li>
          <li><input type="radio" id="skin_2" name="skin_url" value="single"><label for="skin_2">単独スキン</label></li>
        </ul>
      </div>
    </div></body></html>`);
  await page.addScriptTag({path: join(root, 'js/admin-javascript.js')});

  const label = page.getByText('種類を選ぶ', {exact: true});
  const group = page.getByRole('group', {name: 'サンプル (2) 種類を選ぶ', exact: true});
  const swatch = group.getByRole('button', {name: 'サンプル 赤'});
  const chip = group.getByRole('button', {name: 'サンプル 無地'});

  await expect(label).toHaveCount(1);
  await expect(label).toBeVisible();
  await expect(label).toHaveCSS('font-weight', '400');
  await expect(swatch).toBeVisible();
  await expect(chip).toBeVisible();
  const labelBox = await label.boundingBox();
  expect((await swatch.boundingBox()).y).toBeGreaterThanOrEqual(labelBox.y + labelBox.height);
  expect((await chip.boundingBox()).y).toBeGreaterThanOrEqual(labelBox.y + labelBox.height);
  await expect(swatch).toHaveAttribute('aria-pressed', 'true');

  await chip.click();
  await expect(page.locator('#skin_1')).toBeChecked();
  await expect(chip).toHaveAttribute('aria-pressed', 'true');
  await expect(label).toBeVisible();
  const monoCard = page.locator('#skin_1').locator('xpath=..');
  await expect(monoCard.locator('.cocoon-skin-option-author + .cocoon-skin-option-details')).toBeVisible();
});

test('独自設定のあるカードは選択中かつ保存済みの場合だけ詳細設定を開ける', async ({page}) => {
  const styles = readFileSync(join(root, 'css/cocoon-settings.css'), 'utf8');
  const heavenCustomizer = '/wp-admin/customize.php?autofocus[panel]=hvn_cocoon';
  const oneCustomizer = '/wp-admin/customize.php?autofocus[section]=theme_setting';
  const renderDetails = (name, saved, url) => `<div class="cocoon-skin-option-details">
    ${saved ? `<a class="button" href="${url}" aria-label="詳細設定 – ${name}">詳細設定</a>` : ''}
    <button type="button" class="button" aria-label="詳細設定 – ${name}" disabled>詳細設定</button>
    ${saved ? '' : '<span class="cocoon-skin-option-details-hint">保存後に詳細設定を開けます。</span>'}
  </div>`;
  const render = (saved) => `<!doctype html><html lang="ja"><head>
    <style>.wp-core-ui .button { display: inline-block; }${styles}</style></head>
    <body class="wp-core-ui toplevel_page_theme-settings"><div class="wrap admin-settings">
      <div class="cocoon-skin-options"><ul>
        <li>
          <input type="radio" id="skin-none" name="skin_url" value=""${saved === 'none' ? ' checked' : ''}>
          <label for="skin-none">なし</label>
        </li>
        <li>
          <input type="radio" id="skin-heaven" name="skin_url" value="heaven"${saved === 'heaven' ? ' checked' : ''}>
          <label for="skin-heaven">
            <span class="cocoon-skin-option-label">メイド・イン・ヘブン</span>
            ${saved === 'heaven' ? `<a class="hvn-custom-link" href="${heavenCustomizer}">スキンの詳細設定はこちら</a>` : ''}
          </label>
          ${renderDetails('メイド・イン・ヘブン', saved === 'heaven', heavenCustomizer)}
        </li>
        <li>
          <input type="radio" id="skin-one" name="skin_url" value="one"${saved === 'one' ? ' checked' : ''}>
          <label for="skin-one"><span class="cocoon-skin-option-label">one</span></label>
          ${renderDetails('one', saved === 'one', oneCustomizer)}
        </li>
      </ul></div>
    </div></body></html>`;

  const heavenCard = page.locator('li').filter({has: page.locator('#skin-heaven')});
  const oneCard = page.locator('li').filter({has: page.locator('#skin-one')});
  const heavenButton = heavenCard.getByRole('button', {name: '詳細設定 – メイド・イン・ヘブン'});
  const oneButton = oneCard.getByRole('button', {name: '詳細設定 – one'});
  const heavenHint = heavenCard.getByText('保存後に詳細設定を開けます。');
  const oneHint = oneCard.getByText('保存後に詳細設定を開けます。');

  await page.setViewportSize({width: 420, height: 720});
  await page.setContent(render('none'));
  await expect(page.locator('li').filter({has: page.locator('#skin-none')}).locator('.cocoon-skin-option-details')).toHaveCount(0);
  await expect(heavenButton).toBeVisible();
  await expect(heavenButton).toBeDisabled();
  await expect(oneButton).toBeVisible();
  await expect(oneButton).toBeDisabled();
  await expect(heavenHint).toBeHidden();
  await expect(oneHint).toBeHidden();
  await heavenCard.locator('label').click();
  await expect(page.locator('#skin-heaven')).toBeChecked();
  await expect(heavenButton).toBeDisabled();
  await expect(heavenHint).toBeVisible();
  await expect(page.locator('.cocoon-skin-option-details a')).toHaveCount(0);

  await page.setContent(render('heaven'));
  const heavenLink = heavenCard.getByRole('link', {name: '詳細設定 – メイド・イン・ヘブン'});
  await expect(heavenLink).toBeVisible();
  await expect(heavenLink).toHaveAttribute('href', heavenCustomizer);
  await expect(heavenButton).toBeHidden();
  await expect(page.locator('.hvn-custom-link')).toBeHidden();
  await heavenLink.click({trial: true});

  await oneCard.locator('label').click();
  await expect(oneHint).toBeVisible();
  await expect(oneButton).toBeDisabled();
  await expect(heavenLink).toBeHidden();
  await expect(heavenButton).toBeVisible();
  await expect(heavenButton).toBeDisabled();
  await heavenCard.locator('label').click();
  await expect(heavenLink).toBeVisible();
  await expect(oneHint).toBeHidden();

  await page.setContent(render('one'));
  const oneLink = oneCard.getByRole('link', {name: '詳細設定 – one'});
  await expect(oneLink).toHaveAttribute('href', oneCustomizer);
  await expect(oneLink).toBeVisible();
  await expect(oneButton).toBeHidden();
});
