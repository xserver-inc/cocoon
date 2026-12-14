const {test, expect} = require('@playwright/test');

const baseUrl = process.env.COCOON_TIMELINE_BASE_URL;
const user = process.env.COCOON_TIMELINE_ADMIN_USER;
const password = process.env.COCOON_TIMELINE_ADMIN_PASSWORD;

// テスト用の下書きを作成する対象のDocker環境への限定
if (baseUrl && !/^http:\/\/localhost:(8085|8090|8092)\/$/.test(baseUrl)) {
  throw new Error('タイムラインのテストにはDockerのローカルURLを指定してください。');
}
test.skip(!baseUrl || !user || !password, 'DockerのURLとローカル管理者の指定時だけ実行');
test.use({trace: 'off', viewport: {width: 1440, height: 960}});
test.setTimeout(420000);

// 本文の段落と混同しないためのタイムライン直下のアイテムの取得
async function timeline(page) {
  return page.evaluate(() => {
    const editor = wp.data.select('core/block-editor');
    const block = editor.getBlocks().find(item => item.name === 'cocoon-blocks/timeline');
    if (!block) return null;
    return {
      count: block.attributes.items,
      titles: block.innerBlocks.map(item => item.attributes.title),
      labels: block.innerBlocks.map(item => item.attributes.label),
      valid: block.isValid && block.innerBlocks.every(item =>
        item.name === 'cocoon-blocks/timeline-item' && item.isValid
      )
    };
  });
}

async function expectTitles(page, titles) {
  await expect.poll(() => timeline(page), {timeout: 15000}).toMatchObject({
    count: titles.length, titles, valid: true
  });
}

// 選択したアイテムの標準メニューからの前後追加
async function insertFromMenu(page, index, label) {
  await page.evaluate(position => {
    const parent = wp.data.select('core/block-editor').getBlocks()[0];
    wp.data.dispatch('core/block-editor').selectBlock(parent.innerBlocks[position].clientId);
  }, index);
  const options = page.locator('.block-editor-block-settings-menu:visible')
    .getByRole('button', {name: /オプション|Options/}).last();
  await options.click({timeout: 15000});
  await page.getByRole('menuitem', {name: label}).click({timeout: 10000});
}

test('タイムラインの標準操作・件数変更・保存と再編集', async ({page, context}) => {
  const errors = [];
  page.setDefaultNavigationTimeout(120000);
  // ローカルの管理画面以外への認証情報の送信防止
  await context.route('**/*', route => {
    if (route.request().url().startsWith(baseUrl)) return route.continue();
    return route.abort();
  });
  page.on('pageerror', error => errors.push(error.message));
  page.on('console', message => {
    if (message.type() === 'error' && /block validation|timeline|react error/i.test(message.text())) {
      errors.push(message.text());
    }
  });
  await page.goto(baseUrl + 'wp-login.php', {waitUntil: 'domcontentloaded'});
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**', {waitUntil: 'domcontentloaded'});
  await page.goto(baseUrl + 'wp-admin/post-new.php?classic-editor__forget', {waitUntil: 'domcontentloaded'});
  await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId() &&
    wp.blocks.getBlockType('cocoon-blocks/timeline-item'), null, {timeout: 90000});
  const id = await page.evaluate(() => {
    const post = wp.data.select('core/editor').getCurrentPost();
    if (post.status !== 'auto-draft' || post.type !== 'post') throw new Error('新規投稿画面が必要です。');
    return post.id;
  });

  try {
    const guide = page.locator('.components-guide:visible');
    if (await guide.count()) await page.keyboard.press('Escape');
    const {title, label} = await page.evaluate(() => {
      const fields = wp.blocks.getBlockType('cocoon-blocks/timeline-item').attributes;
      return {title: fields.title.default, label: fields.label.default};
    });
    // 新規配置時の初期アイテムと選択した親のサイドバーの照合
    await page.evaluate(() => {
      const block = wp.blocks.createBlock('cocoon-blocks/timeline');
      wp.data.dispatch('core/block-editor').resetBlocks([block]);
      wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
    });
    await expectTitles(page, [title]);
    const slider = page.getByRole('slider', {name: /アイテム数|Number of items/i});
    if (!await slider.isVisible()) {
      await page.evaluate(() => wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/block'));
    }
    await slider.press('ArrowRight', {timeout: 15000});
    await expectTitles(page, [title, title]);
    await slider.press('ArrowLeft');
    await expectTitles(page, [title]);

    // 保存件数が実際より少ない既存記事と、アイテム内の段落の再現
    await page.evaluate(() => {
      const {createBlock} = wp.blocks;
      const children = ['A', 'B', 'C'].map(title =>
        createBlock('cocoon-blocks/timeline-item', {title, label: '日付' + title},
          [createBlock('core/paragraph', {content: '本文' + title})])
      );
      const block = createBlock('cocoon-blocks/timeline', {items: 1}, children);
      wp.data.dispatch('core/block-editor').resetBlocks([block]);
    });
    await expectTitles(page, ['A', 'B', 'C']);
    await insertFromMenu(page, 1, /前に追加|Add before/);
    await expectTitles(page, ['A', title, 'B', 'C']);
    expect((await timeline(page)).labels).toEqual(['日付A', label, '日付B', '日付C']);
    await page.evaluate(() => wp.data.dispatch('core/editor').undo());
    await expectTitles(page, ['A', 'B', 'C']);
    await page.evaluate(() => wp.data.dispatch('core/editor').redo());
    await expectTitles(page, ['A', title, 'B', 'C']);
    await insertFromMenu(page, 2, /後ろに追加|Add after/);
    await expectTitles(page, ['A', title, 'B', title, 'C']);

    // 標準の複製・移動・削除と、誤ったブロックの直接挿入の防止
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      const actions = wp.data.dispatch('core/block-editor');
      actions.insertBlock(wp.blocks.createBlock('core/paragraph'), 1, parent.clientId);
      actions.duplicateBlocks([parent.innerBlocks[2].clientId]);
    });
    await expectTitles(page, ['A', title, 'B', 'B', title, 'C']);
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').moveBlocksUp([parent.innerBlocks[5].clientId], parent.clientId);
    });
    await expectTitles(page, ['A', title, 'B', 'B', 'C', title]);
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').removeBlocks([parent.innerBlocks[3].clientId]);
    });
    const expected = ['A', title, 'B', 'C', title];
    await expectTitles(page, expected);
    await page.evaluate(async () => {
      const editor = wp.data.dispatch('core/editor');
      editor.editPost({title: 'Cocoon タイムライン動作確認'});
      await editor.savePost();
    });
    await page.goto(baseUrl + 'wp-admin/post.php?post=' + id + '&action=edit&classic-editor__forget', {waitUntil: 'domcontentloaded'});
    await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await expectTitles(page, expected);

    // 保存した下書きのPC幅とモバイル幅での本文・ラベル・順序の確認
    const preview = await context.newPage();
    preview.on('pageerror', error => errors.push(error.message));
    await preview.goto(baseUrl + '?p=' + id + '&preview=true', {waitUntil: 'domcontentloaded'});
    for (const width of [1280, 390]) {
      await preview.setViewportSize({width, height: 900});
      const items = preview.locator('main ul.timeline > li.timeline-item');
      await expect(items.locator('.timeline-item-title')).toHaveText(expected);
      await expect(items.locator('.timeline-item-snippet p')).toHaveText(['本文A', '本文B', '本文C']);
      await expect(items.nth(2).locator('.timeline-item-label')).toBeVisible();
    }
    await preview.close();

    // 上限での追加抑止と削除の両立、全件削除後の入力欄の復元
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      const added = Array.from({length: 45}, () => wp.blocks.createBlock('cocoon-blocks/timeline-item'));
      wp.data.dispatch('core/block-editor').insertBlocks(added, 5, parent.clientId, false);
    });
    await expect.poll(() => timeline(page), {timeout: 20000}).toMatchObject({count: 50});
    await expect.poll(() => page.evaluate(() => {
      const editor = wp.data.select('core/block-editor');
      const parent = editor.getBlocks()[0];
      const item = parent.innerBlocks[0];
      return [editor.canInsertBlockType(item.name, parent.clientId),
        editor.canMoveBlock(item.clientId), editor.canRemoveBlock(item.clientId)];
    })).toEqual([false, true, true]);
    // 50件での追加拒否と、1件減らした後の再追加の確認
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').insertBeforeBlock(parent.innerBlocks[0].clientId);
    });
    await expectTitles(page, [...expected, ...Array(45).fill(title)]);
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').removeBlock(parent.innerBlocks.at(-1).clientId);
    });
    await expectTitles(page, [...expected, ...Array(44).fill(title)]);
    await insertFromMenu(page, 0, /前に追加|Add before/);
    const full = [title, ...expected, ...Array(44).fill(title)];
    await expectTitles(page, full);
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').removeBlocks(parent.innerBlocks.map(item => item.clientId));
    });
    await expectTitles(page, [title]);
    await page.evaluate(() => wp.data.dispatch('core/editor').undo());
    await expectTitles(page, full);
    expect(errors).toEqual([]);
  } finally {
    // 今回の新規投稿IDに限定したテスト用下書きの後片付け
    await page.evaluate(postId => wp.apiFetch({path: '/wp/v2/posts/' + postId + '?force=true', method: 'DELETE'}), id);
  }
});
