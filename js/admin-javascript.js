/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

// 管理タブの何番目がクリックされたか
document.querySelectorAll( '#tabs > ul > li' ).forEach( ( tab, index ) => {
  tab.addEventListener( 'click', () => {
    document.getElementById( 'select_index' ).value = index;
  } );
} );

// トグルスイッチ
document.querySelectorAll( '.toggle-link' ).forEach( ( toggleLink ) => {
  toggleLink.addEventListener( 'click', () => {
    const toggleContent = toggleLink.nextElementSibling;
    if (
      toggleContent &&
      toggleContent.classList.contains( 'toggle-content' )
    ) {
      toggleContent.style.display =
        toggleContent.style.display === 'none' ? 'block' : 'none';
    }
  } );
} );

const skinOptions = document.querySelector( '.cocoon-skin-options[data-show-variants]' );
if ( skinOptions ) {
  const thumbnailSelector = '.cocoon-skin-option-thumbnail img';
  const noImageUri = skinOptions.dataset.noImageUri || '';
  // 画像読み込み失敗時のNo Image画像またはプレースホルダーへのフォールバック
  const fallbackThumbnail = ( image ) => {
    const thumbnail = image.parentElement;
    if ( ! thumbnail ) {
      return;
    }
    // 既存のNo Imageやなしアイコン自体の失敗時は再試行せずプレースホルダーへ退避
    if (
      noImageUri &&
      ! image.dataset.noImageFallback &&
      ! thumbnail.classList.contains( 'is-no-image' )
    ) {
      image.dataset.noImageFallback = '1';
      thumbnail.classList.add( 'is-no-image' );
      image.src = noImageUri;
      return;
    }
    thumbnail.classList.remove( 'is-no-image' );
    thumbnail.classList.add( 'is-placeholder' );
    image.remove();
  };
  // 一覧のサムネイルだけを対象にした読み込みエラーの処理
  skinOptions.addEventListener(
    'error',
    ( event ) => {
      if ( event.target.matches( thumbnailSelector ) ) {
        fallbackThumbnail( event.target );
      }
    },
    { capture: true }
  );
  skinOptions.querySelectorAll( thumbnailSelector ).forEach( ( image ) => {
    if ( image.complete && image.naturalWidth === 0 ) {
      fallbackThumbnail( image );
    }
  } );
}

skinOptions?.querySelectorAll( '.cocoon-radiobox-group' ).forEach( ( details, index ) => {
  const series = details.parentElement;
  const seriesLabel = details.querySelector( 'summary' ).textContent.trim();
  const author = details.querySelector( '.cocoon-radiobox-group-caption' );
  const variants = details.querySelector( 'ul' );
  const rows = Array.from( variants.children );
  const primaryList = document.createElement( 'ul' );
  const variantBar = document.createElement( 'div' );
  let primary = variants.querySelector( 'input:checked' )?.closest( 'li' ) ?? rows[ 0 ];

  series.classList.add( 'cocoon-skin-series' );
  author?.classList.replace( 'cocoon-radiobox-group-caption', 'cocoon-skin-option-author' );
  primaryList.className = 'cocoon-skin-series-primary';
  variantBar.className = 'cocoon-skin-series-variants';
  variantBar.setAttribute( 'role', 'group' );
  const variantLabelText = skinOptions.dataset.variantLabel;
  variantBar.setAttribute(
    'aria-label',
    variantLabelText ? seriesLabel + ' ' + variantLabelText : seriesLabel
  );
  if ( variantLabelText ) {
    // シリーズ内の候補ボタンと一緒に表示する見出し
    const variantLabel = document.createElement( 'span' );
    variantLabel.className = 'cocoon-skin-series-variants-label';
    variantLabel.textContent = variantLabelText;
    variantLabel.setAttribute( 'aria-hidden', 'true' );
    variantBar.append( variantLabel );
  }
  variants.classList.add( 'cocoon-skin-series-options' );
  variants.id = 'cocoon-skin-series-options-' + index;
  variants.setAttribute( 'aria-label', seriesLabel );
  variants.hidden = true;

  // 各バリエーション行からの表示名とカラーコードの取得
  const getVariantMeta = ( row ) => {
    const labelNode = row.querySelector( '.cocoon-skin-option-label' );
    const swatchNode = row.querySelector( '.cocoon-skin-swatch' );
    const fullName =
      labelNode?.dataset.skinName?.trim() ||
      row.querySelector( 'label' )?.textContent.trim() ||
      '';
    const shortLabel = labelNode?.dataset.skinLabel?.trim() || fullName;
    const color =
      labelNode?.dataset.skinColor?.trim() ||
      swatchNode?.style.backgroundColor ||
      '';
    return { fullName, shortLabel, color };
  };

  const buttons = new Map();

  // 代表行の差し替えと共通作者・ボタン状態の同期
  function showPrimary( row ) {
    if ( primary && primary !== row && primary.parentElement === primaryList ) {
      // 以前の代表行を元の候補順へ戻すための挿入位置
      const next = rows
        .slice( rows.indexOf( primary ) + 1 )
        .find( ( candidate ) => candidate.parentElement === variants );
      variants.insertBefore( primary, next ?? null );
    }
    if ( author ) {
      const nextControl = row.querySelector( ':scope > .cocoon-skin-option-details' ) ??
        row.querySelector( '.cocoon-skin-option-action' );
      row.insertBefore( author, nextControl );
    }
    primaryList.append( row );
    primary = row;
    buttons.forEach( ( button, targetRow ) => {
      const isCurrent = targetRow === primary;
      button.classList.toggle( 'is-active', isCurrent );
      button.setAttribute( 'aria-pressed', String( isCurrent ) );
    } );
  }

  // カード内のスウォッチまたはテキストチップによる切替ボタン生成
  rows.forEach( ( row ) => {
    const { fullName, shortLabel, color } = getVariantMeta( row );
    const button = document.createElement( 'button' );
    button.type = 'button';
    button.className = 'cocoon-skin-variant-button';
    button.title = shortLabel;
    button.setAttribute( 'aria-label', fullName );
    if ( color ) {
      button.classList.add( 'is-swatch' );
      const swatch = document.createElement( 'span' );
      swatch.className = 'cocoon-skin-variant-swatch';
      swatch.style.backgroundColor = color;
      swatch.setAttribute( 'aria-hidden', 'true' );
      button.append( swatch );
    } else {
      button.classList.add( 'is-chip' );
      button.textContent = shortLabel;
    }

    button.addEventListener( 'click', () => {
      const input = row.querySelector( 'input[type="radio"]' );
      showPrimary( row );
      if ( input && ! input.checked ) {
        input.checked = true;
        input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
      }
    } );

    const input = row.querySelector( 'input[type="radio"]' );
    input?.addEventListener( 'change', () => {
      if ( input.checked ) {
        showPrimary( row );
      }
    } );

    buttons.set( row, button );
    variantBar.append( button );
  } );

  showPrimary( primary );
  details.replaceWith( primaryList, variantBar, variants );
} );

if ( skinOptions && typeof IntersectionObserver === 'function' ) {
  // 折りたたみ後に画面へ入ったサムネイルの先行読み込み
  const thumbnailObserver = new IntersectionObserver( ( entries, observer ) => {
    for ( const { intersectionRatio, target } of entries ) {
      if ( intersectionRatio <= 0 ) {
        continue;
      }
      target.setAttribute( 'fetchpriority', 'auto' );
      target.loading = 'eager';
      observer.unobserve( target );
    }
  }, { threshold: 0.01 } );

  skinOptions
    .querySelectorAll( '.cocoon-skin-option-thumbnail:not(.is-no-image) > img' )
    .forEach( ( image ) => thumbnailObserver.observe( image ) );
}

const skinSettings = document.querySelector( '.cocoon-skin-settings' );
if ( skinOptions && skinSettings ) {
  const radioSelector = 'input[name="skin_url"]';
  const panelSelector = '[data-skin-settings-url]';
  const panels = skinSettings.querySelectorAll( panelSelector );
  const baseSkin = skinSettings.querySelector( '[data-skin-settings-base]' );
  const fadeinPanel = baseSkin?.closest( panelSelector );
  const matchesSkin = ( panel, url ) =>
    url !== '' &&
    ( panel.dataset.skinSettingsUrl === url || panel.dataset.skinSourceUrl === url );

  function syncSkinSettings() {
    const selectedUrl =
      skinOptions.querySelector( radioSelector + ':checked' )?.value ??
      skinSettings.dataset.selectedSkin;
    // 「ふわっと追加」で選んだベーススキンの設定欄も表示対象
    const baseUrl = fadeinPanel && matchesSkin( fadeinPanel, selectedUrl ) ? baseSkin.value : '';
    panels.forEach( ( panel ) => {
      const visible = matchesSkin( panel, selectedUrl ) || matchesSkin( panel, baseUrl );
      panel.hidden = ! visible;
      // 非表示の設定欄をフォームの検証と送信から除外
      panel.querySelector( 'fieldset' ).disabled = ! visible;
    } );
  }

  skinOptions.addEventListener( 'change', syncSkinSettings );
  baseSkin?.addEventListener( 'change', syncSkinSettings );
  skinOptions.querySelectorAll( '.cocoon-skin-settings-trigger' ).forEach( ( button ) => {
    const radio = button.closest( 'li' )?.querySelector( radioSelector );
    const panel = document.getElementById( button.getAttribute( 'aria-controls' ) );
    if ( ! radio || ! panel ) {
      return;
    }
    button.addEventListener( 'click', () => {
      if ( ! radio.checked ) {
        radio.checked = true;
        radio.dispatchEvent( new Event( 'change', { bubbles: true } ) );
      }
      panel.focus( { preventScroll: true } );
      panel.scrollIntoView( { block: 'start' } );
    } );
    button.disabled = false;
  } );
  syncSkinSettings();
}

const skinPreview = document.getElementById( 'cocoon-skin-preview' );
if ( skinPreview && typeof skinPreview.showModal === 'function' ) {
  const title = skinPreview.querySelector( 'h3' );
  const media = skinPreview.querySelector( '.cocoon-skin-preview-media' );
  const errorMessage = skinPreview.querySelector( '.cocoon-skin-preview-error' );
  const description = skinPreview.querySelector(
    '.cocoon-skin-preview-description'
  );
  const intro = skinPreview.querySelector( '.cocoon-skin-preview-intro' );
  let activeTrigger;

  document.querySelectorAll( '.cocoon-skin-preview-trigger' ).forEach( ( trigger ) => {
    trigger.setAttribute( 'aria-haspopup', 'dialog' );
    trigger.setAttribute( 'aria-controls', skinPreview.id );
    trigger.addEventListener( 'click', ( event ) => {
      if ( event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
        return;
      }
      event.preventDefault();

      // 選択中のラジオボタンと独立したプレビュー内容の切り替え
      const { skinName } = trigger
        .closest( 'li' )
        .querySelector( '[data-skin-name]' ).dataset;
      const image = document.createElement( 'img' );
      image.alt = skinName;
      errorMessage.hidden = true;
      // 切り替え前の画像から遅れて届いたエラー通知の除外
      image.addEventListener( 'error', () => {
        if ( image.parentElement === media ) {
          image.remove();
          errorMessage.hidden = false;
        }
      } );
      title.textContent = skinName;
      media.replaceChildren( image );
      image.src = trigger.href;
      description.textContent = trigger.dataset.skinDescription;
      description.hidden = ! description.textContent;
      intro.hidden = ! trigger.dataset.skinIntro;
      if ( ! intro.hidden ) {
        intro.href = trigger.dataset.skinIntro;
      }
      activeTrigger = trigger;
      skinPreview.showModal();
      skinPreview.scrollTop = 0;
    } );
  } );

  skinPreview
    .querySelector( '.cocoon-skin-preview-close' )
    .addEventListener( 'click', () => skinPreview.close() );
  skinPreview.addEventListener( 'close', () => {
    media.replaceChildren();
    activeTrigger?.focus( { preventScroll: true } );
    activeTrigger = null;
  } );
}

// WordPressの管理バー削除処理
function deleteWpAdminBar( selector ) {
  document.querySelectorAll( selector ).forEach( ( iframe ) => {
    const hideAdminBar = () => {
      const iframeContent = iframe.contentDocument;
      if ( iframeContent?.documentElement ) {
        const wpAdminBar = iframeContent.getElementById( 'wpadminbar' );
        if ( wpAdminBar ) wpAdminBar.style.display = 'none';
        const adminPanel = iframeContent.querySelector( '.admin-panel' );
        if ( adminPanel ) adminPanel.style.display = 'none';
        // 既存のインラインスタイルを保ったままの上余白の解除
        iframeContent.documentElement.style.setProperty(
          'margin-top',
          '0px',
          'important'
        );
        // モバイルメニューの位置ずれを防ぐための管理バーの高さの解除
        iframeContent.documentElement.style.setProperty(
          '--wp-admin--admin-bar--height',
          '0px'
        );
      }
    };
    iframe.addEventListener( 'load', hideAdminBar );
    hideAdminBar();
  } );
}

deleteWpAdminBar( '.iframe-demo' );

const settingsPreviewData = window.cocoonSettingsPreviewData;
document.querySelectorAll( '.cocoon-settings-preview[data-preview-type]' ).forEach( ( preview ) => {
  const details = preview.querySelector( 'details' );
  const template = preview.querySelector( '.cocoon-settings-preview-template' );
  const status = preview.querySelector( '.cocoon-settings-preview-status' );
  const getState = () => details.open ? 'open' : 'closed';
  let savedState = preview.dataset.previewState;
  let saving = false;

  // 同じプレビューへの保存を順番に行い、最後の操作を反映する処理
  const saveState = async () => {
    const state = getState();
    if ( ! settingsPreviewData || saving || state === savedState ) {
      return;
    }

    saving = true;
    status.hidden = true;
    try {
      const response = await fetch( settingsPreviewData.ajaxUrl, {
        method: 'POST',
        keepalive: true,
        body: new URLSearchParams( {
          action: 'cocoon_settings_save_preview_state',
          nonce: settingsPreviewData.nonce,
          preview: preview.dataset.previewType,
          state,
        } ),
      } );
      savedState = response.ok && ( await response.json() ).success ? state : null;
    } catch {
      savedState = null;
    } finally {
      saving = false;
    }

    status.hidden = savedState !== null;
    if ( getState() !== state ) {
      void saveState();
    }
  };

  const handleToggle = () => {
    // 閉じた状態で表示したプレビューを初めて開いたときだけのフレーム挿入
    if ( details.open && template?.isConnected ) {
      const iframe = template.content.querySelector( 'iframe' );
      iframe.loading = 'eager';
      template.replaceWith( template.content );
      deleteWpAdminBar( '#' + iframe.id );
    }
    void saveState();
  };
  details.addEventListener( 'toggle', handleToggle );
  handleToggle();
} );
