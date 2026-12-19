/**
 * Cocoon Blocks
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import metadata from './block.json';
import save from './save';
import { withSavedContent } from '../../localized-content';
import { THEME_NAME } from '../../helpers';
import classnames from 'classnames';

import { __ } from '@wordpress/i18n';
// wp.editor 経由だと WP7.0 で RichText の提供が外れ、
// deprecated 版 save 評価時にクラッシュするため block-editor から明示 import する。
import { RichText } from '@wordpress/block-editor';
import { Fragment } from '@wordpress/element';
const DEFAULT_MSG = __( 'キーワード', THEME_NAME );

//classの取得
function getClasses() {
  const classes = classnames( {
    'search-form': true,
    'block-box': true,
  } );
  return classes;
}

const versions = [
  {
    attributes: {
      searchLabel: metadata.attributes.searchLabel,
      content: {
        type: 'string',
        default: DEFAULT_MSG,
      },
    },

    edit( { attributes, setAttributes, className } ) {
      const { content } = attributes;

      return (
        <Fragment>
          <div className={ classnames( getClasses(), className ) }>
            <div className="sform">
              <RichText
                value={ content }
                onChange={ ( value ) => setAttributes( { content: value } ) }
                placeholder={ DEFAULT_MSG }
              />
            </div>
            <div className="sbtn">
              { attributes.searchLabel || __( '検索', THEME_NAME ) }
            </div>
          </div>
        </Fragment>
      );
    },

    save( { attributes } ) {
      const { content } = attributes;
      return (
        <div className={ getClasses() }>
          <div className="sform">
            <RichText.Content value={ content } />
          </div>
          <div className="sbtn">
            { attributes.searchLabel || __( '検索', THEME_NAME ) }
          </div>
        </div>
      );
    },
  },
];

export default withSavedContent( metadata, save, '.sform', versions );
