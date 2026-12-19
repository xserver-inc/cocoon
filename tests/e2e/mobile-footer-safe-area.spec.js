const fs = require('fs');
const path = require('path');
const {test, expect} = require('@playwright/test');

const read = file => fs.readFileSync(path.resolve(__dirname, '../..', file), 'utf8');
const css = read('style.css');
// テーマと同じ計測とスクロール処理を単独で実行するための抽出
const menuScript = read('javascript.js').match(/\( function cocoonMobileMenuOffsets\(\) \{[\s\S]*?^\} \)\(\);/m)?.[0];
if (!menuScript) throw new Error('モバイルメニューの処理が見つかりません。');

const layouts = ['footer-mobile-buttons', 'header-and-footer-mobile-buttons'];
const footerSelector = '.mobile-footer-menu-buttons';

async function preparePage(page, browserName, {layout = layouts[0], scrollable = false, emulateFirefox = false} = {}) {
  // Firefox本体の機能判定を維持し、Edgeでの従来の模擬テストも併用
  const emulate = emulateFirefox && browserName === 'chromium';
  let stylesheet = emulate ? css.replaceAll('(-moz-appearance: none)', '(display: block)') : css;
  const cdp = browserName === 'chromium' ? await page.context().newCDPSession(page) : null;
  // CDP非対応のFirefoxとWebKitでは安全領域の入力だけをテスト用の変数に置換
  const inset = cdp ? 'env(safe-area-inset-bottom)' : 'var(--test-bottom-inset, 0px)';
  if (!cdp) stylesheet = stylesheet.replace(/env\(safe-area-inset-bottom(?:,\s*0px)?\)/g, inset);
  const bodyClass = 'mblt-' + layout + (scrollable ? ' scrollable-mobile-buttons' : '');
  const buttons = ['ホーム', '検索', 'シェア', 'トップ', 'サイドバー'].map(label =>
    `<li class="menu-button"><a href="#"><span class="menu-icon">●</span><span class="menu-caption">${label}</span></a></li>`
  ).join('');
  const menu = type => layout.includes(type) ? `<ul class="mobile-${type}-menu-buttons mobile-menu-buttons">${buttons}</ul>` : '';

  await page.setViewportSize({width: 390, height: 844});
  await page.setContent(`<!doctype html><html lang="ja"><head>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <style>${stylesheet}</style></head><body class="body ${bodyClass}">
    <main style="height:1600px"></main>
    <footer class="footer"><div class="footer-in wrap cf" style="width:100%">
      <div class="footer-bottom fdt-up-and-down cf"><div class="footer-bottom-content">
        <div class="copyright"><a id="last-footer-link" href="#footer-link-target">ページ末尾のリンク</a></div>
      </div></div>
    </div></footer>
    ${menu('header')}${menu('footer')}
    <div id="inset-probe" style="position:fixed;top:0;width:0;height:${inset}"></div>
    <script>${menuScript}</script></body></html>`);

  return async bottom => {
    if (cdp) {
      await cdp.send('Emulation.setSafeAreaInsetsOverride', {insets: {top: 0, right: 0, bottom, left: 0}});
    } else {
      await page.evaluate(value => document.documentElement.style.setProperty('--test-bottom-inset', value + 'px'), bottom);
    }
    // 入力が実際には0pxのままでも成功してしまう誤判定の防止
    await expect(page.locator('#inset-probe')).toHaveCSS('height', bottom + 'px');
  };
}

async function expectFooterAtEnd(page, padding) {
  await expect.poll(() => page.evaluate(() => {
    const menu = document.querySelector('.mobile-footer-menu-buttons');
    const rect = menu.getBoundingClientRect();
    const link = document.querySelector('#last-footer-link');
    const r = link.getBoundingClientRect();
    // ページの再スクロールに頼らない、リンク全体の露出と中央のクリック先の検証
    const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return {
      // 小数の高さで生じるFirefoxの座標の丸め誤差の許容
      atBottom: Math.abs(innerHeight - rect.bottom) < 0.05,
      padding: parseFloat(getComputedStyle(menu).paddingBottom),
      marginMatches: parseFloat(getComputedStyle(document.body).marginBottom) === Math.ceil(rect.height),
      clickable: r.bottom <= rect.top && link.contains(hit),
      atEnd: document.documentElement.scrollHeight - innerHeight - scrollY <= 1
    };
  })).toEqual({atBottom: true, padding, marginMatches: true, clickable: true, atEnd: true});
}

for (const layout of layouts) {
  test(`固定フッターの下端と末尾リンクを画面幅と安全領域の変更後も維持 (${layout})`, async ({page, browserName}) => {
    const setInset = await preparePage(page, browserName, {layout, emulateFirefox: true});
    for (const [width, height] of [[390, 844], [599, 844], [600, 844], [1023, 844], [800, 400]]) {
      await page.setViewportSize({width, height});
      await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
      for (const inset of [0, 24, 34, 0]) {
        await setInset(inset);
        await expectFooterAtEnd(page, browserName === 'webkit' ? inset : 0);
      }
      await expect(page.locator(footerSelector)).toHaveCSS('height', '50px');
    }
  });

  test(`通常のボタン名と2行のボタン名で末尾リンクを保護 (${layout})`, async ({page, browserName}) => {
    const setInset = await preparePage(page, browserName, {layout});
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
    for (const inset of [34, 48, 0]) {
      await setInset(inset);
      const padding = browserName === 'firefox' ? 0 : inset;
      await expectFooterAtEnd(page, padding);
      const caption = page.locator(footerSelector + ' .menu-caption').first();
      await caption.evaluate(el => { el.textContent = 'とても長いボタン名の折り返しテスト'; });
      await expect.poll(() => caption.evaluate(el => el.offsetHeight)).toBeGreaterThan(20);
      await expectFooterAtEnd(page, padding);
      await caption.evaluate(el => { el.textContent = 'ホーム'; });
      await expectFooterAtEnd(page, padding);
    }
  });

  test(`小刻みな上スクロールを合算し、方向転換で起点を更新 (${layout})`, async ({page, browserName}) => {
    const setInset = await preparePage(page, browserName, {layout, scrollable: true});
    await setInset(34);
    const footer = page.locator(footerSelector);
    const scroll = y => page.evaluate(top => new Promise(resolve => {
      window.addEventListener('scroll', () => resolve(), {once: true});
      window.scrollTo(0, top);
    }), y);
    const gap = () => footer.evaluate(el => innerHeight - el.getBoundingClientRect().bottom);
    await expect(page.locator('body')).toHaveCSS('margin-bottom', '0px');
    await scroll(99);
    await expect.poll(gap).toBe(0);
    await scroll(500);
    await expect.poll(() => footer.evaluate(el => el.getBoundingClientRect().top - innerHeight)).toBeGreaterThanOrEqual(5);
    // 上へ5px、下へ2px、上へ8pxの移動で再表示条件を満たさないことの確認
    for (const y of [495, 497, 492, 489]) await scroll(y);
    await expect(footer).toHaveClass(/is-scroll-hidden/);
    await scroll(488);
    await expect.poll(gap).toBe(0);
    await scroll(600);
    await expect(footer).toHaveClass(/is-scroll-hidden/);
    await setInset(48);
    await scroll(0);
    await expect.poll(gap).toBe(0);
    await expect(page.locator('body')).toHaveCSS('margin-bottom', '0px');
  });
}

test('PC幅からモバイル幅に戻った直後の上余白とページ末尾の維持', async ({page, browserName}) => {
  await preparePage(page, browserName, {layout: layouts[1]});
  for (const [width, scrollUp] of [[320, false], [390, false], [320, true]]) {
    await page.setViewportSize({width: 1024, height: 700});
    await expect(page.locator(footerSelector)).toBeHidden();
    await expect(page.locator('body')).toHaveCSS('margin-bottom', '0px');
    // 非表示後に計測値を解除してから次のモバイル表示に切り替えるための確認
    await expect.poll(() => page.evaluate(() => document.body.style
      .getPropertyValue('--cocoon--mobile-footer-menu-buttons--height'))).toBe('');
    await expect.poll(() => page.evaluate(() => getComputedStyle(document.documentElement)
      .getPropertyValue('--cocoon--mobile-header-menu-buttons--height').trim())).toBe('50px');
    await page.evaluate(moveUp => {
      // 幅変更直後に最下部へ移動し、本文が55pxと50pxの2段階で伸びる状態の再現
      window.addEventListener('resize', () => window.scrollTo(0, document.documentElement.scrollHeight), {once: true});
      window.footerLayoutReady = new Promise(resolve => {
        const observer = new ResizeObserver(([entry]) => {
          if (!entry.target.offsetHeight) return;
          observer.disconnect();
          const main = document.querySelector('main');
          main.style.height = main.offsetHeight + 55 + 'px';
          requestAnimationFrame(() => {
            if (moveUp) window.scrollTo(0, 250);
            main.style.height = main.offsetHeight + 50 + 'px';
            requestAnimationFrame(() => requestAnimationFrame(() => resolve()));
          });
        });
        observer.observe(document.querySelector('.mobile-footer-menu-buttons'));
      });
    }, scrollUp);
    await page.setViewportSize({width, height: 540});
    await page.evaluate(() => window.footerLayoutReady);
    await expect(page.locator('body')).toHaveCSS('margin-top', '50px');
    if (scrollUp) {
      expect(await page.evaluate(() => window.scrollY)).toBe(250);
    } else {
      await expectFooterAtEnd(page, 0);
    }
  }
});

test('本文の途中では安全領域の変化によるスクロール位置の移動なし', async ({page, browserName}) => {
  const setInset = await preparePage(page, browserName);
  await page.evaluate(() => window.scrollTo(0, 250));
  await setInset(48);
  await expect(page.locator(footerSelector)).toHaveCSS('padding-bottom', browserName === 'firefox' ? '0px' : '48px');
  expect(await page.evaluate(() => window.scrollY)).toBe(250);
});

test('ヘッダーのみの場合は下余白なし', async ({page, browserName}) => {
  const setInset = await preparePage(page, browserName, {layout: 'header-mobile-buttons'});
  await setInset(34);
  await expect(page.locator(footerSelector)).toHaveCount(0);
  await expect(page.locator('body')).toHaveCSS('margin-bottom', '0px');
});
