import { withSavedText } from './block/timeline/saved-text';

// 現行の保存形式を先に検証し、言語変更だけで旧スタイルへ戻ることの防止
export function withSavedContent(
  metadata,
  save,
  selector,
  versions,
  readHtml
) {
  const { attributes, supports } = metadata;
  return [ { save }, ...versions ].map( ( version ) =>
    withSavedText(
      { attributes, supports, ...version },
      { content: selector },
      readHtml
    )
  );
}

// 保存時に別途出力される先頭アイコンだけを除いた本文の取得
function readMicroText( html, { icon } ) {
  if ( ! icon || ! html ) {
    return html;
  }
  return html.replace(
    /^<span class="micro-(?:balloon|text)-icon micro-icon [^"]+"><\/span>/,
    ''
  );
}

export function withSavedMicroContent( metadata, save, v2, v1 ) {
  return [
    ...withSavedContent(
      metadata,
      save,
      '.micro-content',
      [ v2 ],
      readMicroText
    ),
    // アイコン用の要素がなく、外側の枠が直接本文を持つ初期形式
    withSavedText( v1, { content: '.micro-copy' } ),
  ];
}
