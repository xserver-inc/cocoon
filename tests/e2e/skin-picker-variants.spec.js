const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test, expect} = require('@playwright/test');

const root = join(__dirname, '../..');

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
