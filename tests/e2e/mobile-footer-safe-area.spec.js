const fs = require('fs');
const path = require('path');
const {test, expect} = require('@playwright/test');

const css = fs.readFileSync(path.resolve(__dirname, '../../style.css'), 'utf8');

async function preparePage(page, browserName, {bodyClass, width = 390, height = 844, firefoxRules = true}) {
  // Chromium上でのFirefox向け規則の有効化（Android実機の再現とは別の配置検証）
  const stylesheet = firefoxRules && browserName !== 'firefox'
    ? css.replaceAll('@supports (-moz-appearance: none)', '@supports (display: block)')
    : css;
  const menuType = bodyClass.includes('footer') ? 'footer' : 'header';
  await page.setViewportSize({width, height});
  await page.setContent(`<!doctype html><html lang="ja"><head>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <style>${stylesheet}</style></head><body class="body ${bodyClass}">
    <main style="height:1600px"></main>
    <footer class="footer"><div class="footer-in wrap cf" style="width:100%">
      <div class="footer-bottom fdt-up-and-down cf"><div class="footer-bottom-content">
        <div class="copyright"><a id="last-footer-link" href="#footer-link-target">ページ末尾のリンク</a></div>
      </div></div>
    </div></footer>
    <ul class="mobile-${menuType}-menu-buttons mobile-menu-buttons">
      <li class="menu-button"><a href="#"><span class="menu-icon">●</span><span class="menu-caption">ホーム</span></a></li>
    </ul></body></html>`);
  return browserName === 'chromium' ? page.context().newCDPSession(page) : null;
}

async function setBottomInset(cdp, bottom) {
  // Chromiumの環境変数による安全領域の再現（Firefoxでは値が不安定なため無視する）
  await cdp?.send('Emulation.setSafeAreaInsetsOverride', {
    insets: {top: 0, right: 0, bottom, left: 0}
  });
}

for (const layout of ['footer-mobile-buttons', 'header-and-footer-mobile-buttons']) {
  for (const scenario of [
    {name: '390px', width: 390},
    {name: '599px', width: 599},
    {name: '600px', width: 600},
    {name: '1023px', width: 1023},
    {name: '横向きスマートフォン', width: 800, height: 400}
  ]) {
    test(`固定フッターは安全領域に関わらず下端に固定され末尾リンクが隠れない (${layout} / ${scenario.name})`, async ({page, browserName}) => {
      const cdp = await preparePage(page, browserName, {...scenario, bodyClass: `mblt-${layout}`});
      try {
        for (const inset of [0, 24, 34, 0]) {
          await setBottomInset(cdp, inset);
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
          expect(result.bottomGap).toBeCloseTo(0, 1);
          expect(result.marginBottom).toBeCloseTo(50, 1);
          expect(result.menuHeight).toBeCloseTo(50, 1);
          expect(result.linkBottom).toBeLessThanOrEqual(result.menuTop);
          expect(result.linkReceivesClick).toBe(true);
        }
      } finally {
        await cdp?.detach();
      }
    });
  }

  test(`スクロール表示の再表示位置は下端に戻る (${layout})`, async ({page, browserName}) => {
    const cdp = await preparePage(page, browserName, {
      width: 800,
      height: 400,
      bodyClass: `mblt-${layout} scrollable-mobile-buttons`
    });
    try {
      await setBottomInset(cdp, 34);
      const footer = page.locator('.mobile-footer-menu-buttons');
      const bottomGap = () => footer.evaluate(menu => innerHeight - menu.getBoundingClientRect().bottom);
      await expect.poll(bottomGap).toBeCloseTo(0, 1);
      // スクロールによる非表示と再表示時のインライン指定の再現
      await footer.evaluate(menu => { menu.style.bottom = '-100px'; });
      await expect.poll(bottomGap).toBeCloseTo(-100, 1);
      await footer.evaluate(menu => { menu.style.removeProperty('bottom'); });
      await expect.poll(bottomGap).toBeCloseTo(0, 1);
      expect(await page.locator('body').evaluate(body => getComputedStyle(body).marginBottom)).toBe('0px');
    } finally {
      await cdp?.detach();
    }
  });
}

for (const scenario of [
  {name: 'ヘッダーのみ', bodyClass: 'mblt-header-mobile-buttons', margin: 0},
  {name: 'PC幅', bodyClass: 'mblt-footer-mobile-buttons', width: 1024, margin: 0},
  {name: 'Firefox以外', bodyClass: 'mblt-footer-mobile-buttons', firefoxRules: false, margin: 50}
]) {
  test(`${scenario.name}には安全領域ぶんの下余白を追加しない`, async ({page, browserName}) => {
    test.skip(scenario.firefoxRules === false && browserName === 'firefox', 'Firefox以外のブラウザー向けの確認');
    const cdp = await preparePage(page, browserName, scenario);
    try {
      await setBottomInset(cdp, 34);
      const margin = await page.locator('body').evaluate(element => parseFloat(getComputedStyle(element).marginBottom));
      expect(margin).toBe(scenario.margin);
      if (scenario.firefoxRules === false && browserName === 'chromium') {
        await expect(page.locator('.mobile-footer-menu-buttons')).toHaveCSS('padding-bottom', '34px');
      }
    } finally {
      await cdp?.detach();
    }
  });
}
