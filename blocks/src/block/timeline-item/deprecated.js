/**
 * Cocoon Blocks
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { THEME_NAME } from '../../helpers';

import { __ } from '@wordpress/i18n';
// WordPress 7.0の旧形式検証にも必要なブロックエディターからの直接読み込み
import { InnerBlocks, RichText } from '@wordpress/block-editor';

import metadata from './block.json';
import save from './save';
import { withSavedText } from '../timeline/saved-text';

const versions = [
  { attributes: metadata.attributes, supports: metadata.supports, save },
  {
    attributes: {
      label: {
        type: 'string',
        default: __( 'ラベル', THEME_NAME ),
      },
      title: {
        type: 'string',
        default: __( 'タイトル', THEME_NAME ),
      },
    },
    supports: {
      inserter: false,
    },

    edit( { attributes, setAttributes } ) {
      const { title, label } = attributes;
      return (
        <>
          <li className="timeline-item cf">
            <div className="timeline-item-label">
              <RichText
                value={ label }
                onChange={ ( value ) => setAttributes( { label: value } ) }
                placeholder={ __( 'ラベル', THEME_NAME ) }
              />
            </div>
            <div className="timeline-item-content cf">
              <div className="timeline-item-title">
                <RichText
                  value={ title }
                  onChange={ ( value ) => setAttributes( { title: value } ) }
                  placeholder={ __( 'タイトル', THEME_NAME ) }
                />
              </div>
              <div className="timeline-item-snippet">
                <InnerBlocks templateLock={ false } />
              </div>
            </div>
          </li>
        </>
      );
    },

    save( { attributes } ) {
      const { title, label } = attributes;
      return (
        <li className="timeline-item cf">
          <div className="timeline-item-label">
            <RichText.Content value={ label } />
          </div>
          <div className="timeline-item-content cf">
            <div className="timeline-item-title">
              <RichText.Content value={ title } />
            </div>
            <div className="timeline-item-snippet">
              <InnerBlocks.Content />
            </div>
          </div>
        </li>
      );
    },
  },
];

// ラベルと見出しはそれぞれ独立して省略可能な保存属性
export default versions.map( ( version ) =>
  withSavedText( version, {
    label: '.timeline-item-label',
    title: '.timeline-item-title',
  } )
);
