const {test, expect} = require('@playwright/test');

const baseUrl = process.env.COCOON_COUNTER_BASE_URL;
const user = process.env.COCOON_COUNTER_ADMIN_USER;
const password = process.env.COCOON_COUNTER_ADMIN_PASSWORD;
const enabled = process.env.COCOON_COUNTER_ENABLED !== '0';

// 投稿一覧のmb_strlenと同じ文字数になる入力例
const countCases = [['あいうえお', 5], ['𠮷田😀', 3], ['　全角　', 4], ['検証中', 3], ['', 0]];

// 新規投稿を開く試験の対象をローカルのWordPressに限定
if (baseUrl && !/^http:\/\/localhost:(8085|8090|8096)\/$/.test(baseUrl)) {
  throw new Error('文字数カウンターのテストにはDockerのローカルURLを指定してください。');
}
test.skip(!baseUrl || !user || !password, 'DockerのURLとローカル管理者を指定した場合のみ実行');
test.use({trace: 'off', viewport: {width: 1440, height: 960}});
test.setTimeout(600000);

// iframeの再作成を考慮したタイトル欄と実際の表示内容の照合
async function expectBlockCounter(page, count) {
  await expect.poll(() => page.evaluate(() => {
    const canvas = document.querySelector('iframe[name="editor-canvas"]');
    const doc = canvas ? canvas.contentDocument : document;
    const title = doc?.querySelector('.editor-post-title');
    if (!title) return 'loading';
    const style = doc.defaultView.getComputedStyle(title, '::after');
    if (style.display === 'none' || style.content === 'none') return null;
    const prefix = title.dataset.titlePrefix;
    const value = title.dataset.titleCount;
    return prefix && style.content.includes(prefix + value) ? Number(value) : 'invalid';
  }), {timeout: 30000}).toBe(count);
}

// 貼り付け相当の入力と全削除の直後の表示確認
async function expectInputCounter(page, input, counter) {
  const output = page.locator(counter);
  if (!enabled) {
    await expect(output).toHaveCount(0);
    return;
  }
  await expect(output).toHaveText('0');
  for (const [value, count] of countCases) {
    await page.locator(input).evaluate((element, text) => {
      element.value = text;
      element.dispatchEvent(new Event('input', {bubbles: true}));
    }, value);
    await expect(output).toHaveText(String(count));
  }
}

test('タイトルとSEO欄の文字数、端末プレビュー、クラシックの表示位置', async ({page, context}) => {
  const errors = [];
  context.on('weberror', error => errors.push(error.error().message));
  context.setDefaultNavigationTimeout(180000);
  // ローカル環境以外への通信の遮断
  await context.route('**/*', route => route.request().url().startsWith(baseUrl) ? route.continue() : route.abort());
  const url = baseUrl + 'wp-admin/post-new.php?cocoon-block-editor=1&block-editor=1&classic-editor__forget';
  await page.goto(baseUrl + 'wp-login.php?redirect_to=' + encodeURIComponent(url), {waitUntil: 'domcontentloaded'});
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/post-new.php**', {waitUntil: 'domcontentloaded'});
  await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId(), null, {timeout: 90000});
  const id = await page.evaluate(() => {
    const post = wp.data.select('core/editor').getCurrentPost();
    if (post.type !== 'post' || post.status !== 'auto-draft') throw new Error('新規投稿画面が必要です。');
    wp.data.dispatch('core/editor').lockPostAutosaving('cocoon-counter-test');
    return post.id;
  });

  try {
    await expectBlockCounter(page, enabled ? 0 : null);
    for (const [title, count] of [...countCases, ['同じ文字数', 5]]) {
      await page.evaluate(value => wp.data.dispatch('core/editor').editPost({title: value}), title);
      await expectBlockCounter(page, enabled ? count : null);
    }
    // 文字数の変わらない端末切り替え後の再表示
    for (const device of ['Tablet', 'Mobile', 'Desktop']) {
      await page.evaluate(value => wp.data.dispatch('core/editor').setDeviceType(value), device);
      await expectBlockCounter(page, enabled && device === 'Desktop' ? 5 : null);
    }
    // コードエディターのタイトル入力欄とビジュアルエディターへ戻った後の表示
    try {
      await page.evaluate(() => wp.data.dispatch('core/editor').switchEditorMode('text'));
      const rawTitle = page.locator('.editor-post-title textarea');
      await expect(rawTitle).toBeVisible({timeout: 30000});
      await rawTitle.fill('𠮷田😀');
      await expectBlockCounter(page, enabled ? 3 : null);
      await rawTitle.fill('');
      await expectBlockCounter(page, enabled ? 0 : null);
    } finally {
      await page.evaluate(() => wp.data.dispatch('core/editor').switchEditorMode('visual'));
    }
    await expectBlockCounter(page, enabled ? 0 : null);
    await expectInputCounter(page, '#the_page_seo_title', '.seo-title-count');
    await expectInputCounter(page, '#the_page_meta_description', '.meta-description-count');

    // Classic Editorプラグインが有効な環境での同一投稿の確認
    if (process.env.COCOON_COUNTER_CLASSIC === '1') {
      const classic = await context.newPage();
      await classic.goto(baseUrl + 'wp-admin/post.php?post=' + id + '&action=edit&classic-editor&classic-editor__forget', {waitUntil: 'domcontentloaded'});
      await expect(classic.locator('#title')).toBeVisible();
      await expectInputCounter(classic, '#title', '.wp-title-count');
      await expectInputCounter(classic, '#the_page_seo_title', '.seo-title-count');
      await expectInputCounter(classic, '#the_page_meta_description', '.meta-description-count');
      if (enabled) {
        const title = await classic.locator('#title').boundingBox();
        const count = await classic.locator('.str-wp-title-count').boundingBox();
        expect(count.y + count.height).toBeLessThanOrEqual(title.y + 1);
        expect(Math.abs(count.x + count.width - title.x - title.width)).toBeLessThan(2);
      }
      await classic.close();
    }
    expect(errors).toEqual([]);
  } finally {
    // 今回の新規投稿だけを対象とした後片付け
    await page.evaluate(postId => wp.apiFetch({path: '/wp/v2/posts/' + postId + '?force=true', method: 'DELETE'}), id);
  }
});
