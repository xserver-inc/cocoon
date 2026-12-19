import { __ } from '@wordpress/i18n';
import { RichText, useBlockProps } from '@wordpress/block-editor';
import { Fragment } from '@wordpress/element';
import classnames from 'classnames';

const DEFAULT_MSG = __( 'キーワード', 'cocoon' );

export default function Edit( { attributes, setAttributes, className } ) {
  const { content } = attributes;
  const classes = classnames( 'search-form', 'block-box', className );
  const blockProps = useBlockProps( {
    className: classes,
  } );

  return (
    <Fragment>
      <div { ...blockProps }>
        <div className="sform">
          <RichText
            value={ content }
            onChange={ ( value ) => setAttributes( { content: value } ) }
            placeholder={ DEFAULT_MSG }
          />
        </div>
        <div className="sbtn">
          { attributes.searchLabel || __( '検索', 'cocoon' ) }
        </div>
      </div>
    </Fragment>
  );
}
