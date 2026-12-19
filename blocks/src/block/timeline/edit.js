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
import {
  Fragment,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
} from '@wordpress/element';
import { compose } from '@wordpress/compose';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { createBlock } from '@wordpress/blocks';
import classnames from 'classnames';

import {
  ITEM_NAME,
  MAX_ITEMS,
  parseItemCount,
  watchTimeline,
} from './item-count';

const ALLOWED_BLOCKS = [ ITEM_NAME ];
const DEFAULT_BLOCK = { name: ITEM_NAME };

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
  const { getBlockOrder, canRemoveBlocks, getBlocksByClientId } =
    useSelect( 'core/block-editor' );
  const {
    insertBlocks,
    removeBlocks,
    __unstableMarkNextChangeAsNotPersistent: markNextChange,
  } = useDispatch( 'core/block-editor' );
  const registry = useRegistry();
  useLayoutEffect(
    () => watchTimeline( registry, clientId ),
    [ registry, clientId ]
  );

  // 確定前の入力と、実際に保存するアイテム数の分離
  const [ draft, setDraft ] = useState( null );
  const dragging = useRef( false );
  useEffect( () => setDraft( null ), [ itemCount ] );

  // 入力済みのアイテムとその本文を保つための末尾だけの増減
  function changeItemCount( value ) {
    setDraft( null );
    if ( ! Number.isInteger( value ) || value < 1 || value > MAX_ITEMS ) {
      return;
    }
    const ids = getBlockOrder( clientId );
    if ( ids.length !== itemCount ) {
      return;
    }
    if ( value > ids.length ) {
      const added = Array.from( { length: value - ids.length }, () =>
        createBlock( ITEM_NAME )
      );
      insertBlocks( added, ids.length, clientId, false );
    } else if ( value < ids.length ) {
      const removed = ids.slice( value );
      // 利用者が削除をロックしたアイテムの保護
      if ( ! canRemoveBlocks( removed ) ) {
        return;
      }
      // 入力済みのラベル・タイトルや画像を含む本文を削除する前の確認
      const defaults = createBlock( ITEM_NAME ).attributes;
      const hasContent = getBlocksByClientId( removed ).some(
        ( block ) =>
          block.innerBlocks.length ||
          block.attributes.title !== defaults.title ||
          block.attributes.label !== defaults.label
      );
      if ( hasContent ) {
        const message =
          __( '以下の内容を削除しますか？', THEME_NAME ) +
          '\n' +
          __( 'アイテム数', THEME_NAME ) +
          ` ${ ids.length } → ${ value }`;
        // フォーカス移動でサイドバーが閉じる前の同期的な削除確認
        // eslint-disable-next-line no-alert
        if ( ! window.confirm( message ) ) {
          return;
        }
      }
      removeBlocks( removed, false );
    }
  }

  function handleCountKey( event ) {
    if ( event.nativeEvent.isComposing ) {
      return;
    }
    const count = parseItemCount( event.currentTarget.value );
    switch ( event.key ) {
      case 'Escape':
        setDraft( null );
        break;
      case 'Enter':
        changeItemCount( count );
        break;
      case 'ArrowUp':
      case 'ArrowDown':
        if ( count !== null ) {
          const next = count + ( event.key === 'ArrowUp' ? 1 : -1 );
          setDraft( String( Math.min( MAX_ITEMS, Math.max( 1, next ) ) ) );
        }
        break;
      default:
        return;
    }
    event.preventDefault();
    event.stopPropagation();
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

  const background = backgroundColor.color;
  const text = textColor.color;
  const border = borderColor.color;
  const point = pointColor.color;

  useEffect( () => {
    // 親の設定と選択色から変化した属性だけをまとめた更新内容
    const changes = {};
    if ( isParentNestedStyle && notNestedStyle ) {
      changes.notNestedStyle = false;
    }
    if ( backgroundColorValue !== background ) {
      changes.backgroundColorValue = background;
    }
    if ( textColorValue !== text ) {
      changes.textColorValue = text;
    }
    if ( borderColorValue !== border ) {
      changes.borderColorValue = border;
    }
    if ( pointColorValue !== point ) {
      changes.pointColorValue = point;
    }
    if ( Object.keys( changes ).length ) {
      // 色を選んだ操作と別の取り消し履歴を作らないための自動更新の指定
      markNextChange?.( { history: 'ignore' } );
      setAttributes( changes );
    }
  }, [
    isParentNestedStyle,
    notNestedStyle,
    background,
    backgroundColorValue,
    text,
    textColorValue,
    border,
    borderColorValue,
    point,
    pointColorValue,
    markNextChange,
    setAttributes,
  ] );

  const classes = classnames( className, {
    'timeline-box': true,
    cf: true,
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
          <div style={ { display: 'flex', alignItems: 'end', gap: '8px' } }>
            <div
              style={ { flex: 1 } }
              onPointerDown={ () => {
                dragging.current = true;
              } }
              onPointerUp={ () => {
                dragging.current = false;
                changeItemCount( parseItemCount( draft ) );
              } }
              onPointerCancel={ () => {
                dragging.current = false;
                setDraft( null );
              } }
            >
              <RangeControl
                label={ __( 'アイテム数', THEME_NAME ) }
                value={
                  parseItemCount( draft ) ??
                  Math.min( itemCount || 1, MAX_ITEMS )
                }
                onChange={ ( value ) => {
                  if ( dragging.current ) {
                    setDraft( String( value ) );
                  } else {
                    changeItemCount( value );
                  }
                } }
                withInputField={ false }
                min={ 1 }
                max={ MAX_ITEMS }
                __nextHasNoMarginBottom={ true }
                __next40pxDefaultSize={ true }
              />
            </div>
            <input
              className="timeline-item-count"
              aria-label={ __( 'アイテム数', THEME_NAME ) }
              style={ { width: '64px' } }
              type="text"
              inputMode="numeric"
              value={ draft ?? String( itemCount || 1 ) }
              onChange={ ( event ) => setDraft( event.target.value ) }
              onKeyDown={ handleCountKey }
              onBlur={ () => changeItemCount( parseItemCount( draft ) ) }
            />
          </div>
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
