const {test, expect} = require('@playwright/test');

const baseUrl = process.env.COCOON_CLEAR_FORMAT_BASE_URL;
const user = process.env.COCOON_CLEAR_FORMAT_ADMIN_USER;
const password = process.env.COCOON_CLEAR_FORMAT_ADMIN_PASSWORD;

// 新規投稿画面を開くテストの対象をローカルのDocker環境に限定
if (baseUrl && !/^http:\/\/localhost:(8085|8090)\/$/.test(baseUrl)) {
  throw new Error('書式のクリアのテストにはDockerのローカルURLを指定してください。');
}
test.skip(!baseUrl || !user || !password, 'DockerのURLとローカル管理者の指定時だけ実行');
test.use({trace: 'off', viewport: {width: 1440, height: 960}});
test.setTimeout(600000);

for (const enabled of [true, false]) {
  test(`書式のクリアのメニューとショートカット（${enabled ? '表示' : '非表示'}）`, async ({page, context}) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    context.setDefaultNavigationTimeout(180000);
    await context.route('**/*', async route => {
      const url = route.request().url();
      if (!url.startsWith(baseUrl)) return route.abort();
      // サイトの設定を保存せず、今回の編集画面だけに適用する表示設定
      if (url.startsWith(baseUrl + 'wp-admin/post-new.php') && route.request().isNavigationRequest()) {
        const response = await route.fetch({timeout: 180000});
        const html = await response.text();
        const body = html.replace(/"isClearFormatVisible"\s*:\s*"?[01]"?/, '"isClearFormatVisible":"' + Number(enabled) + '"');
        return route.fulfill({response, body});
      }
      return route.continue();
    });

    const url = baseUrl + 'wp-admin/post-new.php?cocoon-block-editor=1&block-editor=1&classic-editor__forget';
    await page.goto(baseUrl + 'wp-login.php?redirect_to=' + encodeURIComponent(baseUrl), {waitUntil: 'domcontentloaded'});
    await page.locator('#user_login').fill(user);
    await page.locator('#user_pass').fill(password);
    await page.locator('#wp-submit').click({noWaitAfter: true});
    await page.waitForURL(baseUrl, {waitUntil: 'domcontentloaded'});
    await page.goto(url, {waitUntil: 'domcontentloaded'});
    await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId(), null, {timeout: 120000});
    const id = await page.evaluate(() => {
      const post = wp.data.select('core/editor').getCurrentPost();
      if (post.type !== 'post' || post.status !== 'auto-draft') throw new Error('新規投稿画面が必要です。');
      wp.data.dispatch('core/editor').lockPostAutosaving('cocoon-clear-format-test');
      return post.id;
    });

    try {
      expect(await page.evaluate(() => Number(gbSettings.isClearFormatVisible))).toBe(Number(enabled));
      if (await page.locator('.components-guide:visible').count()) await page.keyboard.press('Escape');
      // 選択範囲の内側だけに太字とマーカー、両端に残す斜体を付けた段落
      const original = '<em>前</em><strong><span class="marker">対象</span></strong><em>後</em>';
      const cleared = '<em>前</em>対象<em>後</em>';
      const clientId = await page.evaluate(content => {
        const block = wp.blocks.createBlock('core/paragraph', {content});
        const editor = wp.data.dispatch('core/block-editor');
        editor.resetBlocks([block]);
        editor.selectBlock(block.clientId);
        return block.clientId;
      }, original);
      const canvas = 'iframe[name="editor-canvas"]';
      const editor = await page.locator(canvas).count() ? page.frameLocator(canvas) : page;
      const paragraph = editor.locator('#block-' + clientId);
      const content = () => page.evaluate(() => wp.blocks.getBlockContent(wp.data.select('core/block-editor').getBlocks()[0]));
      await paragraph.click({timeout: 30000});
      // 書式の境界でのカーソル移動に依存しない対象文字の選択
      await paragraph.locator('.marker').selectText();
      await expect.poll(() => paragraph.evaluate(p => p.ownerDocument.getSelection().toString())).toBe('対象');
      await expect.poll(content).toBe('<p>' + original + '</p>');
      await page.keyboard.press('Shift+Alt+u');
      await expect.poll(content, {timeout: 15000}).toBe('<p>' + (enabled ? cleared : original) + '</p>');

      // 元に戻した同じ箇所でのボタン操作との比較
      if (enabled) {
        await page.keyboard.press('ControlOrMeta+z');
        await expect.poll(content, {timeout: 15000}).toBe('<p>' + original + '</p>');
        await paragraph.locator('.marker').selectText();
      }

      // 書式メニューが開く前の非表示判定を防ぐための待機
      const [more, strike, label] = await page.evaluate(() => [
        wp.i18n.__('More'), wp.i18n.__('Strikethrough'), wp.i18n.__('書式のクリア', 'cocoon')
      ]);
      await page.locator('.block-editor-block-toolbar').getByRole('button', {name: more, exact: true}).click({timeout: 15000});
      const items = page.locator('[role^="menuitem"]');
      await expect(items.filter({hasText: strike})).toBeVisible();
      const item = items.filter({hasText: label});
      if (enabled) {
        await expect(item).toContainText(/Shift\+Alt\+U|⇧⌥U/);
        await item.click();
        await expect.poll(content, {timeout: 15000}).toBe('<p>' + cleared + '</p>');
      } else {
        await expect(item).toHaveCount(0);
        await expect.poll(content).toBe('<p>' + original + '</p>');
      }
      expect(errors).toEqual([]);
    } finally {
      // この試験で開いた新規投稿のみの後片付け
      await page.evaluate(postId => wp.apiFetch({path: '/wp/v2/posts/' + postId + '?force=true', method: 'DELETE'}), id);
    }
  });
}
