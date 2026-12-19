const {test, expect} = require('@playwright/test');

const baseUrl = process.env.COCOON_BLOCKS_BASE_URL;
const user = process.env.COCOON_BLOCKS_ADMIN_USER;
const password = process.env.COCOON_BLOCKS_ADMIN_PASSWORD;

// 下書きの作成先をローカルのDocker環境に限定
if (baseUrl && !/^http:\/\/localhost:(8085|8090|8092|1809[2-4])\/$/.test(baseUrl)) {
  throw new Error('DockerのローカルURLを指定してください。');
}
test.skip(!baseUrl || !user || !password, 'DockerのURLとローカル管理者の指定時だけ実行');
test.use({trace: 'off', viewport: {width: 1280, height: 900}});
test.setTimeout(1200000);

const slugs = [
  'button-1', 'search-box', 'toggle-box-1', 'caption-box-1',
  'label-box-1', 'tab-caption-box-1', 'micro-balloon-2', 'micro-text'
];
const names = slugs.map(slug => 'cocoon-blocks/' + slug);

// 日本語の編集画面では英語の記事、英語の編集画面では日本語の記事
async function createArticle(page, id) {
  return page.evaluate(async ({id, names}) => {
    const {getBlockType, createBlock, serialize} = wp.blocks;
    const japanese = getBlockType(names[0]).attributes.content.default === 'ボタン';
    const heading = japanese ? 'Heading' : '見出し';
    const values = japanese ?
      ['Button', 'Keywords', 'Accordion heading', heading, heading, heading, 'Microcopy balloon', 'Microcopy text'] :
      ['ボタン', 'キーワード', 'アコーディオン見出し', heading, heading, heading, 'マイクロコピーバルーン', 'マイクロコピーテキスト'];
    const label = japanese ? 'Search' : '検索';
    const body = names.map((name, i) => {
      const current = getBlockType(name).attributes.content.default;
      const settings = {};
      if (i === 0) {
        Object.assign(settings, {url: '/sample/', target: '_blank', isShine: true});
      } else if (i === 2) {
        settings.dateID = '3479';
      } else if (i >= 3) {
        settings.icon = 'fa fa-star';
      }
      const children = i >= 2 && i <= 5 ? [
        createBlock('core/paragraph', {content: '本文' + i}),
        createBlock('core/image', {url: location.origin + '/wp-includes/images/blank.gif', alt: '画像' + i})
      ] : [];
      // 翻訳済みの既定値がJSONから省略され、HTMLにだけ残る状態の再現
      const raw = serialize([createBlock(name, settings, children)]);
      if (raw.split('-->')[0].includes('"content"') || current === values[i] || !raw.includes('>' + current + '<')) {
        throw new Error('既定値の確認に失敗しました。' + name);
      }
      let html = raw.replace('>' + current + '<', '>' + values[i] + '<');
      if (i === 1) {
        html = html.replace(/(<div class="sbtn">).*?(<\/div>)/, '$1' + label + '$2');
      }
      return html;
    }).join('\n\n');
    const title = 'Cocoon 多言語テスト ' + id;
    const post = await wp.apiFetch({path: '/wp/v2/posts/' + id, method: 'POST',
      data: {title, content: body, status: 'draft'}});
    // 同じ投稿の保存前の表示を基準にした内部リンク設定の確認
    const view = document.createElement('template');
    view.innerHTML = post.content.rendered;
    const button = view.content.querySelector('a.btn');
    const link = ['href', 'target', 'rel'].map(attr => button.getAttribute(attr));
    return {values, label, title, body, link, content: post.content.raw};
  }, {id, names});
}

async function readDraft(page, id) {
  return page.evaluate(async id => {
    const post = await wp.apiFetch({path: '/wp/v2/posts/' + id + '?context=edit'});
    return {title: post.title.raw, body: post.content.raw};
  }, id);
}

async function openDraft(page, id, expected, label) {
  await page.goto(baseUrl + 'wp-admin/post.php?post=' + id + '&action=edit&classic-editor__forget',
    {waitUntil: 'domcontentloaded'});
  await page.waitForFunction(id => window.wp?.data?.select('core/editor')?.getCurrentPostId() === id &&
    wp.data.select('core/block-editor').getBlockCount() > 0, id, {timeout: 240000});
  const blocks = await page.evaluate(() => {
    const items = wp.data.select('core/block-editor').getBlocks();
    return items.map(block => ({
      name: block.name, valid: block.isValid, attributes: block.attributes,
      children: block.innerBlocks.map(child => ({
        name: child.name, valid: child.isValid,
        attributes: {...child.attributes, content: String(child.attributes.content)}
      }))
    }));
  });
  expect(blocks.map(block => block.name)).toEqual(names);
  expect(blocks.every(block => block.valid)).toBe(true);
  expect(blocks.map(block => block.attributes.content)).toEqual(expected);
  expect(blocks[0].attributes).toMatchObject({url: '/sample/', target: '_blank', isShine: true});
  expect(blocks[1].attributes.searchLabel).toBe(label);
  for (let i = 2; i <= 5; i++) {
    expect(blocks[i].attributes.notNestedStyle).toBe(true);
    expect(blocks[i].children).toMatchObject([
      {name: 'core/paragraph', valid: true, attributes: {content: '本文' + i}},
      {name: 'core/image', valid: true, attributes: {alt: '画像' + i}}
    ]);
  }
  for (const block of blocks.slice(3)) {
    expect(block.attributes.icon).toBe('fa fa-star');
  }
  for (const frame of page.frames()) {
    await expect(frame.locator('.block-editor-warning')).toHaveCount(0);
  }
}

async function checkPreview(context, id, expected, label, link, watch) {
  const preview = await context.newPage();
  watch(preview);
  await preview.goto(baseUrl + '?p=' + id + '&preview=true', {waitUntil: 'domcontentloaded'});
  const main = preview.locator('main .entry-content');
  const elements = ['a.btn', '.sform', '.toggle-button', '.caption-box-label-text',
    '.label-box-label-text', '.tab-caption-box-label-text', '.micro-balloon-content', '.micro-text-content'];
  for (const width of [1280, 390]) {
    await preview.setViewportSize({width, height: 900});
    for (const [i, selector] of elements.entries()) {
      const field = main.locator(selector).first();
      await expect(field).toBeVisible({timeout: 30000});
      await expect(field).toHaveText(expected[i]);
    }
    await expect(main.locator('.sbtn')).toHaveText(label);
    await expect(main.locator('.micro-icon.fa-star')).toHaveCount(2);
    // フロントではCocoonの内部リンク設定に従うため、再編集前の表示との比較
    const actual = await main.locator('a.btn').evaluate(button =>
      ['href', 'target', 'rel'].map(attr => button.getAttribute(attr)));
    expect(actual).toEqual(link);
    const checkbox = await main.locator('.toggle-checkbox').getAttribute('id');
    await expect(main.locator('.toggle-button')).toHaveAttribute('for', checkbox);
  }
  await preview.close();
}

test('8ブロックの別言語の既定値と入れ子を再編集後も保持', async ({page, context}) => {
  context.setDefaultNavigationTimeout(420000);
  await context.route('**/*', route =>
    route.request().url().startsWith(baseUrl) ? route.continue() : route.abort());
  const errors = [];
  function watch(tab) {
    tab.on('pageerror', error => errors.push(error.message));
    tab.on('console', message => {
      // 遮断した外部リソースを除く検証エラーと実行時エラーの記録
      const blocked = message.text().includes('net::ERR_FAILED') && !message.location().url.startsWith(baseUrl);
      if (message.type() === 'error' && !blocked) {
        errors.push(message.text());
      }
    });
  }
  watch(page);
  const editor = baseUrl + 'wp-admin/post-new.php?classic-editor__forget';
  await page.goto(baseUrl + 'wp-login.php?redirect_to=' + encodeURIComponent(editor), {waitUntil: 'domcontentloaded'});
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click({noWaitAfter: true});
  await page.waitForURL('**/wp-admin/post-new.php**', {waitUntil: 'domcontentloaded'});
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('cocoon-blocks/button-1') &&
    wp.data.select('core/editor')?.getCurrentPostId(), null, {timeout: 240000});
  const id = await page.evaluate(() => {
    const post = wp.data.select('core/editor').getCurrentPost();
    if (post.type !== 'post' || post.status !== 'auto-draft') {
      throw new Error('テスト専用の新規投稿が必要です。');
    }
    return post.id;
  });
  try {
    const {values, label, body, title, link, content} = await createArticle(page, id);
    expect(content).toBe(body);
    expect(link[0]).toBe('/sample/');
    expect(content).toMatch(/<a [^>]*target="_blank" rel="noopener"/);
    await openDraft(page, id, values, label);
    expect(await readDraft(page, id)).toEqual({title, body});

    // 作成時の文言を残した再編集とWordPress標準の保存処理
    const edited = values.map(value => value + ' 追記');
    await page.evaluate(async edited => {
      const store = wp.data.dispatch('core/block-editor');
      wp.data.select('core/block-editor').getBlocks().forEach((block, i) =>
        store.updateBlockAttributes(block.clientId, {content: edited[i]}));
      await wp.data.dispatch('core/editor').savePost();
    }, edited);
    const after = await readDraft(page, id);
    expect(after.title).toBe(title);
    expect(after.body).toMatch(/<a [^>]*target="_blank" rel="noopener"/);
    for (const value of edited) {
      expect(after.body).toContain('>' + value + '<');
    }
    expect(after.body).toContain('class="sbtn">' + label + '<');
    expect(after.body).not.toMatch(/"(contentHtml|searchLabel)"/);
    await openDraft(page, id, edited, label);
    expect(await readDraft(page, id)).toEqual(after);
    await checkPreview(context, id, edited, label, link, watch);
    expect(errors).toEqual([]);
  } finally {
    // このテストで作成した下書きだけの削除
    await page.evaluate(id => wp.apiFetch({path: '/wp/v2/posts/' + id + '?force=true', method: 'DELETE'}), id);
  }
});
