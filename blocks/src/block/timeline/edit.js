import { THEME_NAME } from '../../helpers';
import { __ } from '@wordpress/i18n';
import {
  InspectorControls,
  InnerBlocks,
  RichText,
  withColors,
  PanelColorSettings,
  withFontSizes,
  useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody, RangeControl } from '@wordpress/components';
import { Fragment, useEffect } from '@wordpress/element';
import { compose } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { createBlock } from '@wordpress/blocks';
import classnames from 'classnames';

const ITEM_NAME = 'cocoon-blocks/timeline-item';
const ALLOWED_BLOCKS = [ ITEM_NAME ];
const DEFAULT_BLOCK = { name: ITEM_NAME };
const INITIAL_TEMPLATE = [ [ ITEM_NAME ] ];
const MAX_ITEMS = 50;

export function TimelineEdit( props ) {
  const {
    attributes,
    setAttributes,
    className,
    backgroundColor,
    setBackgroundColor,
    textColor,
    setTextColor,
    borderColor,
    setBorderColor,
    pointColor,
    setPointColor,
    fontSize,
    clientId,
  } = props;

  const {
    title,
    items,
    customBackgroundColor,
    customTextColor,
    customBorderColor,
    customPointColor,
    notNestedStyle,
    backgroundColorValue,
    textColorValue,
    borderColorValue,
    pointColorValue,
  } = attributes;

  // 本文の入力ごとに再描画しないための直下のアイテム数の購読
  const itemCount = useSelect(
    ( select ) => select( 'core/block-editor' ).getBlockCount( clientId ),
    [ clientId ]
  );
  const { getBlockOrder, canRemoveBlocks, getBlockCount, getBlockName } =
    useSelect( 'core/block-editor' );
  const {
    insertBlocks,
    removeBlocks,
    replaceInnerBlocks,
    __unstableMarkNextChangeAsNotPersistent: ignoreNextHistory,
  } = useDispatch( 'core/block-editor' );

  // 追加・複製・削除と同じ履歴での旧バージョン用の件数属性の同期
  useEffect( () => {
    // 初期テンプレートの挿入直後や親ブロックの削除後の二重更新の防止
    if ( ! getBlockName( clientId ) || getBlockCount( clientId ) !== itemCount ) {
      return;
    }
    if ( itemCount === 0 ) {
      // 全件削除後も編集を続けられるように空のアイテムを1件補充
      ignoreNextHistory?.( { history: 'ignore' } );
      replaceInnerBlocks( clientId, [ createBlock( ITEM_NAME ) ], false );
    } else if ( items !== itemCount ) {
      ignoreNextHistory?.( { history: 'ignore' } );
      setAttributes( { items: itemCount } );
    }
  }, [
    clientId, itemCount, items, getBlockCount, getBlockName,
    ignoreNextHistory, replaceInnerBlocks, setAttributes,
  ] );

  // 入力済みのアイテムとその本文を保つための末尾だけの増減
  function changeItemCount( value ) {
    if ( ! Number.isInteger( value ) || value < 1 || value > MAX_ITEMS ) {
      return;
    }
    const ids = getBlockOrder( clientId );
    if ( value > ids.length ) {
      const added = Array.from( { length: value - ids.length }, () =>
        createBlock( ITEM_NAME )
      );
      insertBlocks( added, ids.length, clientId, false );
    } else if ( value < ids.length ) {
      const removed = ids.slice( value );
      // 利用者が削除をロックしたアイテムの保護
      if ( canRemoveBlocks( removed ) ) {
        removeBlocks( removed, false );
      }
    }
  }

  // 親ブロックのnotNestedStyleがfalseかどうかを判定
  const isParentNestedStyle = useSelect( ( select ) => {
    const parentBlocks =
      select( 'core/block-editor' ).getBlockParents( clientId );
    for ( const parentClientId of parentBlocks ) {
      const parentBlock =
        select( 'core/block-editor' ).getBlock( parentClientId );
      if (
        parentBlock.name === props.name &&
        parentBlock.attributes.notNestedStyle === false
      ) {
        return true;
      }
    }
    return false;
  } );

  // 親ブロックのnotNestedStyleがfalseの場合はnotNestedStyleをfalseにする
  if ( isParentNestedStyle && notNestedStyle ) {
    setAttributes( { notNestedStyle: false } );
  }

  useEffect( () => {
    setAttributes( { backgroundColorValue: backgroundColor.color } );
    setAttributes( { textColorValue: textColor.color } );
    setAttributes( { borderColorValue: borderColor.color } );
    setAttributes( { pointColorValue: pointColor.color } );
  }, [ backgroundColor, textColor, borderColor, pointColor ] );

  const classes = classnames( className, {
    'timeline-box': true,
    'cf': true,// eslint-disable-line prettier/prettier
    'block-box': true,
    'has-text-color': textColor.color,
    'has-background': backgroundColor.color,
    'has-border-color': borderColor.color,
    'has-point-color': pointColor.color,
    [ backgroundColor.class ]: backgroundColor.class,
    [ textColor.class ]: textColor.class,
    [ borderColor.class ]: borderColor.class,
    [ pointColor.class ]: pointColor.class,
    [ fontSize.class ]: fontSize.class,
    'not-nested-style': notNestedStyle,
    'cocoon-block-timeline': true,
  } );

  const styles = {
    '--cocoon-custom-border-color': customBorderColor || undefined,
    '--cocoon-custom-background-color': customBackgroundColor || undefined,
    '--cocoon-custom-text-color': customTextColor || undefined,
    '--cocoon-custom-point-color': customPointColor || undefined,
  };

  if ( notNestedStyle ) {
    styles[ '--cocoon-custom-border-color' ] = borderColorValue;
    styles[ '--cocoon-custom-background-color' ] = backgroundColorValue;
    styles[ '--cocoon-custom-text-color' ] = textColorValue;
    styles[ '--cocoon-custom-point-color' ] = pointColorValue;
  }

  const blockProps = useBlockProps( {
    className: classes,
    style: styles,
  } );

  return (
    <Fragment>
      <InspectorControls>
        <PanelBody title={ __( 'スタイル設定', THEME_NAME ) }>
          <RangeControl
            label={ __( 'アイテム数', THEME_NAME ) }
            value={ itemCount || 1 }
            onChange={ changeItemCount }
            min={ 1 }
            max={ MAX_ITEMS }
            __nextHasNoMarginBottom={ true }
            __next40pxDefaultSize={ true }
          />
        </PanelBody>

        <PanelColorSettings
          title={ __( '色設定', THEME_NAME ) }
          enableAlpha={ true }
          colorSettings={ [
            {
              label: __( 'ポイント色', THEME_NAME ),
              onChange: setPointColor,
              value: pointColor.color,
            },
            {
              label: __( '背景色', THEME_NAME ),
              onChange: setBackgroundColor,
              value: backgroundColor.color,
            },
            {
              label: __( '文字色', THEME_NAME ),
              onChange: setTextColor,
              value: textColor.color,
            },
            {
              label: __( 'ボーダー色', THEME_NAME ),
              onChange: setBorderColor,
              value: borderColor.color,
            },
          ] }
          __experimentalIsRenderedInSidebar={ true }
        />
      </InspectorControls>

      <div { ...blockProps }>
        <div className="timeline-title">
          <RichText
            value={ title }
            onChange={ ( value ) => setAttributes( { title: value } ) }
            placeholder={ __( 'タイトル', THEME_NAME ) }
          />
        </div>
        <ul className="timeline">
          <InnerBlocks
            template={ INITIAL_TEMPLATE }
            templateLock={ itemCount >= MAX_ITEMS ? 'insert' : undefined }
            allowedBlocks={ ALLOWED_BLOCKS }
            defaultBlock={ DEFAULT_BLOCK }
            directInsert={ itemCount < MAX_ITEMS }
          />
        </ul>
      </div>
    </Fragment>
  );
}

export default compose( [
  withColors( 'backgroundColor', {
    textColor: 'color',
    borderColor: 'border-color',
    pointColor: 'point-color',
  } ),
  withFontSizes( 'fontSize' ),
] )( TimelineEdit );
