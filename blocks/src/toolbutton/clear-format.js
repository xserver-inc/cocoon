/**
 * Cocoon Blocks
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @reference: https://ja.wordpress.org/plugins/rich-text-extension/
 */

import { THEME_NAME } from '../helpers.js';
import { select } from '@wordpress/data';
import { RichTextShortcut, RichTextToolbarButton } from '@wordpress/block-editor';
import { displayShortcut } from '@wordpress/keycodes';
import { registerFormatType, removeFormat } from '@wordpress/rich-text';
import { __ } from '@wordpress/i18n';
import { map } from 'lodash';

const TITLE = __( '書式のクリア', THEME_NAME );

// キー操作とメニュー表示で共通のショートカット設定
const SHORTCUT_TYPE = 'shiftAlt';
const SHORTCUT_CHARACTER = 'u';

const isClearFormatVisible = Number(
  gbSettings[ 'isClearFormatVisible' ]
    ? gbSettings[ 'isClearFormatVisible' ]
    : 0
);

if ( isClearFormatVisible ) {
  // 書式メニューで省略されるショートカットのOS別表記を含めた項目名
  const shortcut = displayShortcut[ SHORTCUT_TYPE ]( SHORTCUT_CHARACTER );
  const menuTitle = `${ TITLE } (${ shortcut })`;

  registerFormatType( 'cocoon-blocks/clear-format', {
    title: TITLE,
    tagName: 'span',
    className: 'clear-format',

    edit( { isActive, value, onChange } ) {
      // ボタンとショートカットで共通の書式解除処理
      const onToggle = () => {
        const formatTypes = select( 'core/rich-text' ).getFormatTypes();
        if ( 0 < formatTypes.length ) {
          let newValue = value;
          map( formatTypes, ( activeFormat ) => {
            newValue = removeFormat( newValue, activeFormat.name );
          } );
          onChange( { ...newValue } );
        }
      };

      return (
        <>
          <RichTextShortcut
            type={ SHORTCUT_TYPE }
            character={ SHORTCUT_CHARACTER }
            onUse={ onToggle }
          />
          <RichTextToolbarButton
            icon="editor-removeformatting"
            title={ menuTitle }
            onClick={ onToggle }
            isActive={ isActive }
          />
        </>
      );
    },
  } );
}
