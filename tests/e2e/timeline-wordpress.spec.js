const {test, expect} = require('@playwright/test');

const baseUrl = process.env.COCOON_TIMELINE_BASE_URL;
const user = process.env.COCOON_TIMELINE_ADMIN_USER;
const password = process.env.COCOON_TIMELINE_ADMIN_PASSWORD;

// テスト用の下書きを作成する対象のDocker環境への限定
if (baseUrl && !/^http:\/\/localhost:(8085|8090|8092|1809[2-4])\/$/.test(baseUrl)) {
  throw new Error('タイムラインのテストにはDockerのローカルURLを指定してください。');
}
test.skip(!baseUrl || !user || !password, 'DockerのURLとローカル管理者の指定時だけ実行');
test.use({trace: 'off', viewport: {width: 1440, height: 960}});
test.setTimeout(1200000);

// 本文の段落と混同しないためのタイムライン直下のアイテムの取得
async function timeline(page) {
  return page.evaluate(() => {
    const editor = wp.data.select('core/block-editor');
    const block = editor.getBlocks().find(item => item.name === 'cocoon-blocks/timeline');
    if (!block) {
      return null;
    }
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

async function withDraft(page, context, run) {
  const errors = [];
  // Docker上で時間を要する初回のエディター読み込みとプレビューへの待機
  context.setDefaultNavigationTimeout(420000);
  // ローカルの管理画面以外への認証情報の送信防止
  await context.route('**/*', route => {
    if (route.request().url().startsWith(baseUrl)) {
      return route.continue();
    }
    return route.abort();
  });
  page.on('pageerror', error => errors.push(error.message));
  page.on('console', message => {
    if (message.type() === 'error' && /block validation|timeline|react error/i.test(message.text())) {
      errors.push(message.text());
    }
  });
  // ダッシュボードの外部ニュース取得を避けるための新規投稿画面への直接移動
  const editorUrl = baseUrl + 'wp-admin/post-new.php?classic-editor__forget';
  await page.goto(baseUrl + 'wp-login.php?redirect_to=' + encodeURIComponent(editorUrl), {waitUntil: 'domcontentloaded'});
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click({noWaitAfter: true});
  await page.waitForURL('**/wp-admin/post-new.php**', {waitUntil: 'domcontentloaded'});
  await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId() &&
    wp.blocks.getBlockType('cocoon-blocks/timeline-item'), null, {timeout: 180000});
  const id = await page.evaluate(() => {
    const post = wp.data.select('core/editor').getCurrentPost();
    if (post.status !== 'auto-draft' || post.type !== 'post') {
      throw new Error('新規投稿画面が必要です。');
    }
    return post.id;
  });

  try {
    const guide = page.locator('.components-guide:visible');
    if (await guide.count()) {
      await page.keyboard.press('Escape');
    }
    await run(id, errors);
    expect(errors).toEqual([]);
  } finally {
    // 今回の新規投稿IDに限定したテスト用下書きの後片付け
    await page.evaluate(postId => wp.apiFetch({path: '/wp/v2/posts/' + postId + '?force=true', method: 'DELETE'}), id);
  }
}

test('タイムラインの標準操作・件数変更・保存と再編集', async ({page, context}) => {
  await withDraft(page, context, async (id, errors) => {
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
    await insertFromMenu(page, 2, /後ろに追加|後に追加|Add after/);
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
      // 画面幅からのはみ出しと、各項目の表示領域の確認
      expect(await items.evaluateAll(nodes => document.documentElement.scrollWidth <= innerWidth + 1 &&
        nodes.every(node => {
          const rect = node.getBoundingClientRect();
          return rect.width > 0 && rect.height > 0 && rect.left >= -1 && rect.right <= innerWidth + 1;
        }))).toBe(true);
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
  });
});

// 保存前のラベル・タイトル・入れ子を含む本文を比較用に記録
async function setTimelines(page, counts) {
  await page.evaluate(sizes => {
    const {createBlock} = wp.blocks;
    const blocks = sizes.map((count, index) => {
      const children = Array.from({length: count}, (_, i) => {
        const key = index + '-' + (i + 1);
        const body = [createBlock('core/paragraph', {content: '本文' + key})];
        if (i === 9) {
          body.push(createBlock('core/group', {}, [
            createBlock('core/image', {url: location.origin + '/wp-includes/images/w-logo-blue.png', alt: '画像' + key})
          ]));
        }
        return createBlock('cocoon-blocks/timeline-item', {label: '日付' + key, title: '項目' + key}, body);
      });
      return createBlock('cocoon-blocks/timeline', {items: count}, children);
    });
    const actions = wp.data.dispatch('core/block-editor');
    actions.resetBlocks(blocks);
    actions.selectBlock(blocks[0].clientId);
    wp.data.dispatch('core/editor').editPost({title: 'Cocoon 件数変更テスト'});
  }, counts);
  const slider = page.getByRole('slider', {name: /アイテム数|Number of items/i});
  if (!await slider.isVisible()) {
    await page.evaluate(() => wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/block'));
  }
  await expect(slider).toBeVisible({timeout: 20000});
  return readItems(page);
}

async function readItems(page) {
  return page.evaluate(() => wp.data.select('core/block-editor').getBlocks().map(parent => ({
    count: parent.attributes.items,
    children: parent.innerBlocks.map(item => wp.blocks.serialize([item]))
  })));
}

// エディター・REST API上の保存本文・再編集画面の三者の照合
async function saveAndCheck(page, id) {
  const before = await readItems(page);
  const saved = await page.evaluate(async postId => {
    const content = wp.data.select('core/editor').getEditedPostContent();
    await wp.data.dispatch('core/editor').savePost();
    const post = await wp.apiFetch({path: '/wp/v2/posts/' + postId + '?context=edit'});
    return {
      matches: content === post.content.raw,
      counts: wp.blocks.parse(post.content.raw).map(block => [block.attributes.items, block.innerBlocks.length])
    };
  }, id);
  expect(saved.matches).toBe(true);
  expect.soft(saved.counts).toEqual(before.map(block => [block.children.length, block.children.length]));
  return before;
}

async function openDraft(page, id) {
  await page.goto(baseUrl + 'wp-admin/post.php?post=' + id + '&action=edit&classic-editor__forget', {waitUntil: 'domcontentloaded'});
  await page.waitForFunction(postId => Number(window.wp?.data?.select('core/editor')?.getCurrentPostId()) === Number(postId), id);
}

async function saveAndReload(page, id) {
  const before = await saveAndCheck(page, id);
  await openDraft(page, id);
  await expect.poll(() => readItems(page), {timeout: 20000}).toEqual(before);
  expect((await timeline(page)).valid).toBe(true);
  await expect(page.locator('.block-editor-warning')).toHaveCount(0);
}

function countInput(page) {
  return page.locator('.components-range-control:has(input[type="range"][max="50"]) input:not([type="range"]), input.timeline-item-count');
}

for (const delay of [120, 5, 650]) {
  test('件数の一桁ずつの入力と再保存 ' + delay + 'ms', async ({page, context}) => {
    await withDraft(page, context, async id => {
      const [original] = await setTimelines(page, [10]);
      await saveAndCheck(page, id);
      await page.evaluate(() => wp.data.dispatch('core/block-editor').selectBlock(
        wp.data.select('core/block-editor').getBlocks()[0].clientId
      ));
      const input = countInput(page);
      await input.focus({timeout: 15000});
      await input.press('Control+a');
      await input.pressSequentially('12', {delay});
      await input.press('Enter');
      await expect.poll(() => timeline(page)).toMatchObject({count: 12, valid: true});
      await saveAndReload(page, id);
      expect((await readItems(page))[0].children.slice(0, 10)).toEqual(original.children);
    });
  });
}

// WordPress標準の複数選択メニューからの複製
async function duplicateFromMenu(page, count) {
  await page.evaluate(size => {
    const children = wp.data.select('core/block-editor').getBlocks()[0].innerBlocks;
    wp.data.dispatch('core/block-editor').multiSelect(children[1].clientId, children[size].clientId);
  }, count);
  await page.locator('.block-editor-block-settings-menu:visible')
    .getByRole('button', {name: /オプション|Options/}).last().click({timeout: 15000});
  await page.getByRole('menuitem', {name: /複製|Duplicate/}).click({timeout: 10000});
}

for (const count of [49, 48]) {
  test(count + '件から標準メニューで上限を超える複製', async ({page, context}) => {
    await withDraft(page, context, async id => {
      const original = await setTimelines(page, [count, 2]);
      await duplicateFromMenu(page, 51 - count);
      // 拒否した複製先を指したままの無効な選択の検出
      await expect.poll(() => page.evaluate(() => {
        const store = wp.data.select('core/block-editor');
        return [store.getBlockSelectionStart(), store.getBlockSelectionEnd()].every(
          key => key && !!store.getBlock(key)
        );
      })).toBe(true);
      await saveAndReload(page, id);
      expect(await readItems(page)).toEqual(original);
    });
  });
}

test('空欄・不正値・確定・キャンセル・削除ロック・履歴', async ({page, context}) => {
  await withDraft(page, context, async id => {
    const original = await setTimelines(page, [10, 2]);
    const input = countInput(page);
    for (const text of ['', '0', '-2', '2.5', '1e1', '1a', '51']) {
      await input.fill(text);
      await input.press('Tab');
      await expect(input).toHaveValue('10');
      expect(await readItems(page)).toEqual(original);
    }
    await input.fill('1');
    await input.press('Escape');
    await expect(input).toHaveValue('10');
    await input.selectText();
    await page.keyboard.insertText('12');
    await input.press('Tab');
    await expect.poll(() => timeline(page)).toMatchObject({count: 12});
    const expanded = await readItems(page);
    expect(expanded[0].children.slice(0, 10)).toEqual(original[0].children);
    expect(expanded[1]).toEqual(original[1]);
    await page.evaluate(() => wp.data.dispatch('core/editor').undo());
    await expect.poll(() => readItems(page)).toEqual(original);
    await page.evaluate(() => wp.data.dispatch('core/editor').redo());
    await expect.poll(() => readItems(page)).toEqual(expanded);

    await input.fill('9');
    const cancelled = page.waitForEvent('dialog', {timeout: 15000}).then(dialog => dialog.dismiss());
    await input.press('Enter');
    await cancelled;
    await expect(input).toHaveValue('12');
    expect(await readItems(page)).toEqual(expanded);
    await page.evaluate(() => {
      const item = wp.data.select('core/block-editor').getBlocks()[0].innerBlocks[9];
      wp.data.dispatch('core/block-editor').updateBlockAttributes(item.clientId, {lock: {remove: true}});
    });
    const locked = await readItems(page);
    await input.fill('8');
    await input.press('Enter');
    await expect(input).toHaveValue('12');
    expect(await readItems(page)).toEqual(locked);
    await page.evaluate(() => {
      const item = wp.data.select('core/block-editor').getBlocks()[0].innerBlocks[9];
      wp.data.dispatch('core/block-editor').updateBlockAttributes(item.clientId, {lock: {remove: false}});
    });
    await input.fill('9');
    const confirmed = page.waitForEvent('dialog', {timeout: 15000}).then(dialog => dialog.accept());
    await input.press('Enter');
    await confirmed;
    await expect.poll(() => timeline(page)).toMatchObject({count: 9});
    expect((await readItems(page))[0].children).toEqual(original[0].children.slice(0, 9));
    await saveAndReload(page, id);
  });
});

test('一括挿入と上限到達後の移動・削除・再追加', async ({page, context}) => {
  await withDraft(page, context, async id => {
    const original = await setTimelines(page, [49, 3]);
    await page.evaluate(() => {
      const [parent, other] = wp.data.select('core/block-editor').getBlocks();
      const actions = wp.data.dispatch('core/block-editor');
      // クリップボードから復元したブロックの一括挿入と、ドラッグ時の別の親への移動
      const pair = other.innerBlocks.slice(0, 2);
      actions.insertBlocks(wp.blocks.parse(wp.blocks.serialize(pair)), 3, parent.clientId);
      actions.moveBlocksToPosition(pair.map(item => item.clientId), other.clientId, parent.clientId, 4);
    });
    await expect.poll(() => readItems(page)).toEqual(original);
    await insertFromMenu(page, 1, /前に追加|Add before/);
    await expect.poll(() => timeline(page)).toMatchObject({count: 50});
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').moveBlocksUp([parent.innerBlocks[1].clientId], parent.clientId);
    });
    await expect.poll(async () => (await readItems(page))[0].children.slice(1)).toEqual(original[0].children);
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').removeBlock(parent.innerBlocks[0].clientId);
    });
    await expect.poll(() => readItems(page)).toEqual(original);
    await insertFromMenu(page, 0, /後ろに追加|後に追加|Add after/);
    await expect.poll(() => timeline(page)).toMatchObject({count: 50});
    await saveAndReload(page, id);
  });
});

test('保存済みの51件と古い件数属性を再編集しても全件保持', async ({page, context}) => {
  await withDraft(page, context, async id => {
    const original = await setTimelines(page, [51]);
    // 旧バージョンで複製後に保存した記事と同じ件数のずれ
    await page.evaluate(async postId => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      const content = wp.blocks.serialize([{...parent, attributes: {...parent.attributes, items: 49}}]);
      await wp.apiFetch({path: '/wp/v2/posts/' + postId, method: 'POST', data: {content, status: 'draft'}});
    }, id);
    await openDraft(page, id);
    await expect.poll(() => readItems(page), {timeout: 20000}).toEqual(original);
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').removeBlock(parent.innerBlocks[0].clientId);
    });
    await expect.poll(() => timeline(page)).toMatchObject({count: 50});
    await page.evaluate(() => wp.data.dispatch('core/editor').undo());
    await expect.poll(() => readItems(page)).toEqual(original);
    await saveAndReload(page, id);
  });
});

test('既存の51件を減らして編集モードを往復した後の取り消しと再保存', async ({page, context}) => {
  await withDraft(page, context, async id => {
    const original = await setTimelines(page, [51]);
    await saveAndCheck(page, id);
    await openDraft(page, id);
    await expect.poll(() => readItems(page), {timeout: 20000}).toEqual(original);
    await page.evaluate(() => {
      const parent = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').selectBlock(parent.clientId);
    });
    const input = countInput(page);
    if (!await input.isVisible()) {
      await page.evaluate(() => wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/block'));
    }
    await input.fill('49');
    const accepted = page.waitForEvent('dialog', {timeout: 15000}).then(dialog => dialog.accept());
    await input.press('Enter');
    await accepted;
    await expect.poll(() => timeline(page)).toMatchObject({count: 49});

    // 同じ投稿内で監視が解除されるコードエディターへの切り替えと復帰
    await page.evaluate(() => wp.data.dispatch('core/editor').switchEditorMode('text'));
    await page.waitForFunction(() => wp.data.select('core/editor').getEditorMode() === 'text' &&
      Array.from(document.querySelectorAll('textarea')).some(node => node.value.includes('wp:cocoon-blocks/timeline')));
    await page.evaluate(() => wp.data.dispatch('core/editor').switchEditorMode('visual'));
    await page.waitForFunction(() => {
      const doc = document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
      return doc.querySelectorAll('[data-type="cocoon-blocks/timeline-item"]').length === 49;
    });
    await page.getByRole('button', {name: /^(Undo|元に戻す|取り消し)/i}).first().click();
    await expect.poll(() => readItems(page), {timeout: 20000}).toEqual(original);
    await saveAndReload(page, id);
    expect(await readItems(page)).toEqual(original);
  });
});

test('上限超過と同時に行った編集と移動元の内容の保持', async ({page, context}) => {
  await withDraft(page, context, async id => {
    const [original, source] = await setTimelines(page, [49, 3]);
    const result = await page.evaluate(() => {
      // WordPressが画面の更新をまとめる処理と同じレジストリの取得
      let registry;
      wp.data.use(current => {
        registry = current;
        return {};
      });
      const store = registry.select('core/block-editor');
      const edit = registry.dispatch('core/block-editor');
      const [targetId, sourceId] = store.getBlocks().map(block => block.clientId);
      const ids = store.getBlockOrder(targetId);
      const moved = store.getBlockOrder(sourceId).slice(0, 2);
      registry.batch(() => {
        edit.updateBlockAttributes(ids[8], {title: '変更後', lock: {remove: true}});
        edit.duplicateBlocks(ids.slice(0, 2));
      });
      // 移動元の合計件数が変わらない一括操作の再現
      registry.batch(() => {
        edit.moveBlocksToPosition(moved, sourceId, targetId, 1);
        edit.insertBlocks([wp.blocks.createBlock('cocoon-blocks/timeline-item'),
          wp.blocks.createBlock('cocoon-blocks/timeline-item')], 1, sourceId);
      });
      edit.updateBlockAttributes(targetId, {items: 1});
      return [store.getBlockAttributes(ids[8]).title, store.canRemoveBlock(ids[8])];
    });
    expect(result).toEqual(['変更後', false]);
    const [after, restored] = await readItems(page);
    expect(after.count).toBe(49);
    expect(after.children).toHaveLength(49);
    expect(after.children.filter((_, i) => i !== 8)).toEqual(original.children.filter((_, i) => i !== 8));
    expect(restored.count).toBe(5);
    expect(restored.children.slice(0, 3)).toEqual(source.children);
    await saveAndReload(page, id);
  });
});

test('旧形式の多言語タイトルと親子の省略属性の復元・再編集', async ({page, context}) => {
  await withDraft(page, context, async id => {
    const titles = ['タイムラインのタイトル', 'Timeline title', 'Zeitleistentitel', '自分の見出し', '', '<strong>予定</strong>'];
    const before = await page.evaluate(async ({id, titles}) => {
      const {createBlock, serialize} = wp.blocks;
      const child = createBlock('cocoon-blocks/timeline-item', {}, [
        createBlock('core/paragraph', {content: '保存本文'}),
        createBlock('core/group', {}, [
          createBlock('core/image', {url: location.origin + '/wp-includes/images/w-logo-blue.png', alt: '保存画像'})
        ])
      ]);
      // 作成時の言語によりコメントに既定値が残らない旧記事の再現
      const content = titles.map((title, index) => {
        const attrs = index < 3 ? {} : {title};
        return serialize([createBlock('cocoon-blocks/timeline', attrs, [child])])
          .replace(' not-nested-style cocoon-block-timeline', '')
          .replace(/(class="timeline-title">).*?(<\/div>)/, '$1' + title + '$2')
          .replace(/(class="timeline-item-label">).*?(<\/div>)/, '$1' + (index ? 'Label' : 'ラベル') + '$2')
          .replace(/(class="timeline-item-title">).*?(<\/div>)/, '$1' + (index ? 'Title' : 'タイトル') + '$2');
      }).join('\n\n');
      const post = await wp.apiFetch({path: '/wp/v2/posts/' + id, method: 'POST',
        data: {status: 'draft', title: '旧形式の多言語確認', content}});
      return post.content.raw;
    }, {id, titles});
    await openDraft(page, id);
    const check = () => page.evaluate(() => {
      const valid = block => block.isValid && block.innerBlocks.every(valid);
      return wp.data.select('core/block-editor').getBlocks().map(block => {
        const item = block.innerBlocks[0];
        return [valid(block), block.attributes.title, block.attributes.notNestedStyle,
          item.attributes.label, item.attributes.title, wp.blocks.serialize(item.innerBlocks)];
      });
    });
    const expected = titles.map((title, index) => [true, title, false,
      index ? 'Label' : 'ラベル', index ? 'Title' : 'タイトル', expect.stringMatching(/保存本文[\s\S]*保存画像/)]);
    await expect.poll(check).toEqual(expected);
    await expect(page.locator('.block-editor-warning')).toHaveCount(0);
    // 開くだけではサーバー上の本文と投稿タイトルを変更しないことの確認
    const saved = await page.evaluate(postId => wp.apiFetch({path: '/wp/v2/posts/' + postId + '?context=edit'}), id);
    expect(saved.content.raw).toBe(before);
    expect(saved.title.raw).toBe('旧形式の多言語確認');
    await page.evaluate(() => {
      const block = wp.data.select('core/block-editor').getBlocks()[3];
      wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, {title: '再編集'});
    });
    expected[3][1] = '再編集';
    await saveAndReload(page, id);
    await expect.poll(check).toEqual(expected);
  });
});

test('タイムラインの4色の保存と履歴・入れ子のスタイル継承', async ({page, context}) => {
  await withDraft(page, context, async id => {
    const colors = ['#123456', '#234567', '#345678', '#456789'];
    await page.evaluate(() => {
      const {createBlock} = wp.blocks;
      const item = 'cocoon-blocks/timeline-item';
      const parent = 'cocoon-blocks/timeline';
      const inside = createBlock(parent, {}, [createBlock(item)]);
      const blocks = [createBlock(parent, {notNestedStyle: false}, [createBlock(item, {}, [inside])])];
      wp.data.dispatch('core/block-editor').resetBlocks(blocks);
      wp.data.dispatch('core/editor').editPost({title: '色の確認'});
    });
    const read = () => page.evaluate(() => {
      const outer = wp.data.select('core/block-editor').getBlocks()[0];
      const inner = outer.innerBlocks[0].innerBlocks[0];
      return [inner.attributes.notNestedStyle, ...['background', 'text', 'border', 'point']
        .map(key => outer.attributes[key + 'ColorValue'] || null)];
    });
    const initial = [false, null, null, null, null];
    await expect.poll(read).toEqual(initial);
    await saveAndCheck(page, id);
    await page.evaluate(values => {
      const outer = wp.data.select('core/block-editor').getBlocks()[0];
      wp.data.dispatch('core/block-editor').updateBlockAttributes(outer.clientId, {
        customBackgroundColor: values[0], customTextColor: values[1],
        customBorderColor: values[2], customPointColor: values[3]
      });
    }, colors);
    await expect.poll(read).toEqual([false, ...colors]);
    await page.evaluate(() => wp.data.dispatch('core/editor').undo());
    await expect.poll(read).toEqual(initial);
    await page.evaluate(() => wp.data.dispatch('core/editor').redo());
    await expect.poll(read).toEqual([false, ...colors]);
    await saveAndReload(page, id);
    await expect.poll(read).toEqual([false, ...colors]);
  });
});
