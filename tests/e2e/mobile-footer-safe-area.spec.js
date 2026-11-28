const fs = require('fs');
const path = require('path');
const {test, expect} = require('@playwright/test');
const postcss = require('postcss');

const css = fs.readFileSync(path.resolve(__dirname, '../../style.css'), 'utf8');
const headTemplate = fs.readFileSync(path.resolve(__dirname, '../../tmp/head-javascript.php'), 'utf8');
const screenScript = headTemplate.match(/<script id="cocoon-mobile-footer-screen">([\s\S]*?)<\/script>/)[1];

function configureTestBrowser({touchScreen, emulateFirefox}) {
  // Chromiumで本番のFirefox向け端末判定を実行するための機能検出の再現
  if (emulateFirefox) {
    const supports = CSS.supports.bind(CSS);
    CSS.supports = (...args) => (args[0] === '-moz-appearance' && args[1] === 'none') || supports(...args);
  }
  if (touchScreen) {
    Object.defineProperty(navigator, 'maxTouchPoints', {value: 1, configurable: true});
    Object.defineProperties(screen, {
      width: {value: touchScreen[0], configurable: true},
      height: {value: touchScreen[1], configurable: true}
    });
  }
}

async function preparePage(page, browserName, {bodyClass, width = 390, height = 844, touchScreen, firefoxRules = true}) {
  const emulateFirefox = firefoxRules && browserName !== 'firefox';
  let stylesheet = emulateFirefox
    ? css.replaceAll('@supports (-moz-appearance: none)', '@supports (display: block)')
    : css;
  // デスクトップ版FirefoxでのAndroid端末相当の下端インセットの代入
  if (browserName === 'firefox') {
    stylesheet = stylesheet.replace(/env\(safe-area-inset-bottom(?:, 0px)?\)/g, 'var(--test-bottom-inset, 0px)');
  }
  const menuType = bodyClass.includes('footer') ? 'footer' : 'header';
  const browserOptions = JSON.stringify({touchScreen, emulateFirefox});
  const html = `<!doctype html><html lang="ja"><head>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <script>(${configureTestBrowser.toString()})(${browserOptions});</script>
    <script>${screenScript}</script>
    <style>${stylesheet}</style></head><body class="body ${bodyClass}">
    <main style="height:1600px"></main>
    <footer class="footer"><div class="footer-in wrap cf" style="width:100%">
      <div class="footer-bottom fdt-up-and-down cf"><div class="footer-bottom-content">
        <div class="copyright"><a id="last-footer-link" href="#footer-link-target">ページ末尾のリンク</a></div>
      </div></div>
    </div></footer>
    <ul class="mobile-${menuType}-menu-buttons mobile-menu-buttons">
      <li class="menu-button"><a href="#"><span class="menu-icon">●</span><span class="menu-caption">ホーム</span></a></li>
    </ul></body></html>`;

  await page.setViewportSize({width, height});
  await page.setContent(html);
  return browserName === 'chromium' ? page.context().newCDPSession(page) : null;
}

async function setBottomInset(page, cdp, bottom) {
  if (cdp) {
    // Chromiumの環境変数による安全領域の再現
    await cdp.send('Emulation.setSafeAreaInsetsOverride', {
      insets: {top: 0, right: 0, bottom, left: 0}
    });
  } else {
    await page.evaluate(inset => {
      document.documentElement.style.setProperty('--test-bottom-inset', inset + 'px');
    }, bottom);
  }
}

const layouts = ['footer-mobile-buttons', 'header-and-footer-mobile-buttons'];
const phone = [800, 400];
const tablet = [1024, 768];

test('画面寸法が取れない場合のFirefox向け補正条件は小数幅を含む600px未満', () => {
  const widthQueries = [];
  // 補正用CSS変数を囲むメディアクエリの確認
  postcss.parse(css).walkDecls('--cocoon--mobile-footer-bottom-inset', declaration => {
    const enclosingRule = declaration.parent.parent;
    if (enclosingRule.type === 'atrule' && enclosingRule.name === 'media') {
      widthQueries.push(enclosingRule.params);
    }
  });
  expect(widthQueries).toEqual(['screen and (max-width: 1023px) and (width < 600px)']);
});

for (const layout of layouts) {
  for (const scenario of [
    {name: '390px', width: 390, useInset: true},
    {name: '599px', width: 599, useInset: true},
    {name: '600px', width: 600, useInset: false},
    {name: '1023px', width: 1023, useInset: false},
    {name: '横向きスマートフォン', width: 800, height: 400, touchScreen: phone, useInset: true},
    {name: '横向きタブレット', width: 1023, height: 700, touchScreen: tablet, useInset: false},
    {name: '横向きスマートフォンと同じ表示領域のタブレット', width: 800, height: 400, touchScreen: tablet, useInset: false},
    {name: '600px未満の表示領域のタブレット', width: 500, height: 700, touchScreen: [1024, 600], useInset: false}
  ]) {
    test('固定フッターの位置と末尾リンク (' + layout + ' / ' + scenario.name + ')', async ({page, browserName}) => {
      const cdp = await preparePage(page, browserName, {...scenario, bodyClass: 'mblt-' + layout});
      try {
        for (const inset of [0, 24, 34, 0]) {
          await setBottomInset(page, cdp, inset);
          await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
          const result = await page.evaluate(() => {
            const link = document.querySelector('#last-footer-link');
            const linkRect = link.getBoundingClientRect();
            const menuRect = document.querySelector('.mobile-footer-menu-buttons').getBoundingClientRect();
            // リンク中央を押したときの実際のクリック対象の確認
            const hit = document.elementFromPoint(
              (linkRect.left + linkRect.right) / 2,
              (linkRect.top + linkRect.bottom) / 2
            );
            return {
              linkBottom: linkRect.bottom,
              menuTop: menuRect.top,
              menuHeight: menuRect.height,
              bottomGap: window.innerHeight - menuRect.bottom,
              marginBottom: parseFloat(getComputedStyle(document.body).marginBottom),
              linkReceivesClick: Boolean(hit && link.contains(hit))
            };
          });
          const expectedGap = scenario.useInset ? inset : 0;
          expect(result.bottomGap).toBeCloseTo(expectedGap, 1);
          expect(result.marginBottom).toBeCloseTo(50 + expectedGap, 1);
          expect(result.menuHeight).toBeCloseTo(50, 1);
          expect(result.linkBottom).toBeLessThanOrEqual(result.menuTop);
          expect(result.linkReceivesClick).toBe(true);
        }
      } finally {
        await cdp?.detach();
      }
    });
  }

  for (const scenario of [
    {name: '画面寸法なし', useInset: true},
    {name: '横向きスマートフォン', touchScreen: phone, useInset: true},
    {name: '横向きタブレット', touchScreen: tablet, useInset: false}
  ]) {
    test('スクロール表示の再表示位置 (' + layout + ' / ' + scenario.name + ')', async ({page, browserName}) => {
      const cdp = await preparePage(page, browserName, {
        ...scenario,
        width: 800,
        height: 400,
        bodyClass: 'mblt-' + layout + ' scrollable-mobile-buttons'
      });
      try {
        await setBottomInset(page, cdp, 34);
        const footer = page.locator('.mobile-footer-menu-buttons');
        const bottomGap = () => footer.evaluate(menu => innerHeight - menu.getBoundingClientRect().bottom);
        const expectedGap = scenario.useInset ? 34 : 0;
        await expect.poll(bottomGap).toBeCloseTo(expectedGap, 1);
        // スクロールによる非表示と再表示時のインライン指定の再現
        await footer.evaluate(menu => { menu.style.bottom = '-100px'; });
        await expect.poll(bottomGap).toBeCloseTo(-100, 1);
        await footer.evaluate(menu => { menu.style.removeProperty('bottom'); });
        await expect.poll(bottomGap).toBeCloseTo(expectedGap, 1);
        expect(await page.locator('body').evaluate(body => getComputedStyle(body).marginBottom)).toBe('0px');
      } finally {
        await cdp?.detach();
      }
    });
  }
}

test('同じページで画面寸法が変わったときのフッターの位置', async ({page, browserName}) => {
  const cdp = await preparePage(page, browserName, {
    width: 800,
    height: 400,
    touchScreen: phone,
    bodyClass: 'mblt-footer-mobile-buttons'
  });
  try {
    await setBottomInset(page, cdp, 34);
    const footer = page.locator('.mobile-footer-menu-buttons');
    const bottom = () => footer.evaluate(menu => getComputedStyle(menu).bottom);
    expect(await bottom()).toBe('34px');
    await page.evaluate(configureTestBrowser, {touchScreen: tablet, emulateFirefox: false});
    await page.setViewportSize({width: 800, height: 500});
    await expect.poll(bottom).toBe('0px');
  } finally {
    await cdp?.detach();
  }
});

for (const scenario of [
  {name: 'ヘッダーのみ', bodyClass: 'mblt-header-mobile-buttons', margin: 0},
  {name: 'PC幅', bodyClass: 'mblt-footer-mobile-buttons', width: 1024, margin: 0},
  {name: 'Firefox以外', bodyClass: 'mblt-footer-mobile-buttons', touchScreen: phone, firefoxRules: false, margin: 50}
]) {
  test(scenario.name + 'には安全領域ぶんの下余白を追加しない', async ({page, browserName}) => {
    test.skip(scenario.firefoxRules === false && browserName === 'firefox', 'Firefox以外のブラウザー向けの確認');
    const cdp = await preparePage(page, browserName, scenario);
    try {
      await setBottomInset(page, cdp, 34);
      const margin = await page.locator('body').evaluate(element => parseFloat(getComputedStyle(element).marginBottom));
      expect(margin).toBe(scenario.margin);
    } finally {
      await cdp?.detach();
    }
  });
}
