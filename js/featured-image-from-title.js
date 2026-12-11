/* global cocoonFeaturedImageFromTitle */
( function () {
  'use strict';

  const { createElement, Fragment, useState } = wp.element;

  // WordPress標準のアイキャッチ欄の直下へのチェック欄の追加
  wp.hooks.addFilter(
    'editor.PostFeaturedImage',
    'cocoon/featured-image-from-title',
    ( PostFeaturedImage ) => {
      return function FeaturedImageWithTitleCheckbox( props ) {
        const selectionInput = document.getElementById( 'generate_featured_image_from_title_hide' );
        const [ checked, setChecked ] = useState( () => selectionInput?.value === '1' );

        if ( ! selectionInput ) {
          return createElement( PostFeaturedImage, props );
        }

        const showCheckbox = ! props.featuredImageId;
        const disableMediaPicker = showCheckbox && checked;

        // 投稿の保存時に送信されるフィールドとチェック状態の同期
        function updateSelection( event ) {
          const nextChecked = event.target.checked;
          selectionInput.value = nextChecked ? '1' : '0';
          setChecked( nextChecked );
        }

        return createElement(
          Fragment,
          null,
          createElement(
            'div',
            {
              // タイトルから生成する場合のマウス・キーボードでの手動選択の無効化
              ref( picker ) {
                if ( picker ) {
                  picker.inert = disableMediaPicker;
                }
              },
              style: disableMediaPicker ? { opacity: 0.3 } : undefined,
            },
            createElement( PostFeaturedImage, props )
          ),
          showCheckbox &&
            createElement(
              'div',
              { id: 'featured-image-from-title', className: 'featured-image-from-title' },
              createElement(
                'label',
                null,
                createElement( 'input', {
                  id: 'generate_featured_image_from_title',
                  type: 'checkbox',
                  checked,
                  onChange: updateSelection,
                } ),
                ' ',
                cocoonFeaturedImageFromTitle.label
              )
            )
        );
      };
    }
  );
} )();
