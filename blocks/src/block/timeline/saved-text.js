// 言語の変更で既定値が変わった場合にだけ使う旧形式の検証と移行
export function withSavedText( version, selectors, readHtml ) {
  const attributes = { ...version.attributes };

  for ( const [ key, selector ] of Object.entries( selectors ) ) {
    // 保存コメントで省略された値と、明示された空文字の区別
    attributes[ key ] = { type: 'string' };
    attributes[ key + 'Html' ] = { type: 'string', source: 'html', selector };
  }

  function restore( values ) {
    const restored = { ...values };
    for ( const key of Object.keys( selectors ) ) {
      // 明示された属性を優先し、HTMLとの不一致をWordPressの検証対象として維持
      const html = values[ key + 'Html' ];
      restored[ key ] =
        values[ key ] ?? ( readHtml ? readHtml( html, values ) : html );
      delete restored[ key + 'Html' ];
    }
    return restored;
  }

  return {
    ...version,
    attributes,
    save( props ) {
      return version.save( {
        ...props,
        attributes: restore( props.attributes ),
      } );
    },
    migrate( values, innerBlocks ) {
      const restored = restore( values );
      return version.migrate
        ? version.migrate( restored, innerBlocks )
        : restored;
    },
  };
}
