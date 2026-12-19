import { afterAll, afterEach, beforeAll, expect, test } from '@jest/globals';
import {
  createBlock,
  registerBlockType,
  unregisterBlockType,
  parse,
  serialize,
} from '@wordpress/blocks';
import { createRegistry, dispatch, select } from '@wordpress/data';
import { parseItemCount, watchTimeline } from './block/timeline/item-count';
import { store as editorStore } from '@wordpress/block-editor';
import timeline from './block/timeline/block.json';
import item from './block/timeline-item/block.json';
import deprecated from './block/timeline/deprecated';
import deprecatedItem from './block/timeline-item/deprecated';
import saveTimeline from './block/timeline/save';
import saveItem from './block/timeline-item/save';

const editor = select( editorStore );
const actions = dispatch( editorStore );

beforeAll( () => {
  for ( const [ metadata, save ] of [
    [ timeline, saveTimeline ],
    [ item, saveItem ],
  ] ) {
    registerBlockType( metadata.name, {
      ...metadata,
      // テーマの専用カテゴリーが未登録のテスト環境用の標準カテゴリー
      category: 'text',
      title: metadata.name,
      edit: () => null,
      deprecated: metadata === timeline ? deprecated : deprecatedItem,
      save,
    } );
  }
} );

afterEach( () => {
  actions.resetBlocks( [] );
} );

afterAll( () => {
  unregisterBlockType( item.name );
  unregisterBlockType( timeline.name );
} );

// ラベルとタイトルを持つ既存のアイテムを使った標準操作の準備
function setUpTimeline( count ) {
  const children = Array.from( { length: count }, ( _, index ) =>
    createBlock( item.name, { label: '日付' + index, title: '内容' + index } )
  );
  const parent = createBlock( timeline.name, { items: count }, children );
  actions.resetBlocks( [ parent ] );
  actions.updateBlockListSettings( parent.clientId, {
    allowedBlocks: [ item.name ],
    defaultBlock: { name: item.name },
    directInsert: count < 50,
    templateLock: count >= 50 ? 'insert' : undefined,
  } );
  return parent;
}

test( '前後への追加ではラベルとタイトルの初期値を使用し、複製では内容を維持', () => {
  const { clientId, innerBlocks } = setUpTimeline( 3 );
  const middle = innerBlocks[ 1 ].clientId;
  actions.insertBeforeBlock( middle );
  actions.insertAfterBlock( middle );
  actions.duplicateBlocks( [ middle ] );
  const blocks = editor.getBlocks( clientId );
  expect( blocks.map( ( block ) => block.attributes.title ) ).toEqual( [
    '内容0',
    'タイトル',
    '内容1',
    '内容1',
    'タイトル',
    '内容2',
  ] );
  expect( blocks.map( ( block ) => block.attributes.label ) ).toEqual( [
    '日付0',
    'ラベル',
    '日付1',
    '日付1',
    'ラベル',
    '日付2',
  ] );
  // WordPress 7.2で隣のアイテムからの引き継ぎを防ぐ本文属性の指定
  expect( item.attributes.title.role ).toBe( 'content' );
  expect( item.attributes.label.role ).toBe( 'content' );
} );

test( '上限での追加禁止と並べ替え・削除の両立', () => {
  const { clientId, innerBlocks } = setUpTimeline( 50 );
  const first = innerBlocks[ 0 ].clientId;
  expect( editor.canInsertBlockType( item.name, clientId ) ).toBe( false );
  expect( editor.canMoveBlock( first, clientId ) ).toBe( true );
  expect( editor.canRemoveBlock( first, clientId ) ).toBe( true );
  actions.updateBlockAttributes( first, { lock: { remove: true } } );
  expect( editor.canRemoveBlock( first, clientId ) ).toBe( false );
} );

test( '既存のタイムラインを再保存しても初期ロック属性の追加や内容の変化なし', () => {
  const parent = setUpTimeline( 2 );
  const saved = serialize( [ parent ] );
  expect( saved ).not.toContain( '"lock"' );
  const [ restored ] = parse( saved );
  expect( restored.isValid ).toBe( true );
  expect( restored.innerBlocks.every( ( block ) => block.isValid ) ).toBe(
    true
  );
  expect( serialize( [ restored ] ) ).toBe( saved );
} );

test( '旧形式のタイムラインの読み込みと再保存での全アイテムの保持', () => {
  const parent = setUpTimeline( 3 );
  // 入れ子のスタイル設定と専用クラスが追加される前の保存形式
  const oldMarkup = serialize( [ parent ] ).replace(
    ' not-nested-style cocoon-block-timeline',
    ''
  );
  expect( oldMarkup ).not.toContain( 'cocoon-block-timeline' );
  const [ restored ] = parse( oldMarkup );
  // 既存の移行処理を経由したときのWordPressの変換成功通知
  expect( console ).toHaveInformed();
  expect( restored.isValid ).toBe( true );
  expect( restored.attributes.notNestedStyle ).toBe( false );
  const [ reopened ] = parse( serialize( [ restored ] ) );
  expect( reopened.isValid ).toBe( true );
  expect( serialize( reopened.innerBlocks ) ).toBe(
    serialize( parent.innerBlocks )
  );
} );

test.each( [ '', ' ', '0', '1.2', '1e1', '-1', '1x', '51', '100' ] )(
  '不正な入力「%s」は確定対象外',
  ( value ) => expect( parseItemCount( value ) ).toBeNull()
);

test( '数値入力の最小値・二桁・上限値の確認', () => {
  expect( [ '1', '12', '50' ].map( parseItemCount ) ).toEqual( [ 1, 12, 50 ] );
} );

// 標準のストアに対する編集画面と同じ件数監視
function observeTimelines( counts ) {
  const registry = createRegistry();
  registry.register( editorStore );
  const store = registry.select( editorStore );
  const edit = registry.dispatch( editorStore );
  const parents = counts.map( ( count ) => setUpTimeline( count ) );
  edit.resetBlocks( parents );
  const stop = parents.map( ( { clientId } ) => {
    edit.updateBlockListSettings( clientId, { allowedBlocks: [ item.name ] } );
    return watchTimeline( registry, clientId );
  } );
  return {
    registry,
    store,
    edit,
    parents,
    stop: () => stop.forEach( ( end ) => end() ),
  };
}

test.each( [ 48, 49 ] )( '%i件での複数複製と一括挿入の拒否', ( count ) => {
  const { store, edit, parents, stop } = observeTimelines( [ count ] );
  const id = parents[ 0 ].clientId;
  const ids = store.getBlockOrder( id );
  edit.updateBlockAttributes( ids[ 1 ], { lock: { remove: true } } );
  edit.duplicateBlocks( ids.slice( 1, 52 - count ) );
  expect( store.getBlockOrder( id ) ).toEqual( ids );
  expect( store.canRemoveBlock( ids[ 1 ] ) ).toBe( false );
  edit.insertBlocks(
    Array.from( { length: 3 }, () => createBlock( item.name ) ),
    1,
    id
  );
  expect( store.getBlockOrder( id ) ).toEqual( ids );
  expect( store.getBlockAttributes( id ).items ).toBe( count );
  edit.insertBlocks(
    Array.from( { length: 50 - count }, () => createBlock( item.name ) ),
    1,
    id
  );
  expect( store.getBlockCount( id ) ).toBe( 50 );
  expect( store.getBlockAttributes( id ).items ).toBe( 50 );
  stop();
} );

test( '上限を超える移動時に両方のタイムラインを維持し、全件削除時だけ1件補充', () => {
  const { store, edit, parents, stop } = observeTimelines( [ 49, 3 ] );
  const [ target, source ] = parents.map( ( block ) => block.clientId );
  const ids = store.getBlockOrder( source );
  const before = serialize( store.getBlocks() );
  edit.moveBlocksToPosition( ids.slice( 0, 2 ), source, target, 1 );
  expect( serialize( store.getBlocks() ) ).toBe( before );
  expect( store.getBlockOrder( source ) ).toEqual( ids );
  edit.moveBlocksToPosition( ids.slice( 0, 1 ), source, target, 1 );
  expect( store.getBlockAttributes( target ).items ).toBe( 50 );
  expect( store.getBlockAttributes( source ).items ).toBe( 2 );
  edit.removeBlocks( store.getBlockOrder( source ) );
  expect( store.getBlockCount( source ) ).toBe( 1 );
  expect( store.getBlockAttributes( source ).items ).toBe( 1 );
  expect( store.getBlocks( source )[ 0 ].attributes.title ).toBe(
    item.attributes.title.default
  );
  stop();
} );

test( '件数属性が古い上限超過記事の初回表示と削除後の復元', () => {
  const registry = createRegistry();
  registry.register( editorStore );
  const edit = registry.dispatch( editorStore );
  const store = registry.select( editorStore );
  const parent = setUpTimeline( 51 );
  const id = parent.clientId;
  edit.resetBlocks( [ parent ] );
  edit.updateBlockAttributes( id, { items: 49 } );
  const stop = watchTimeline( registry, id );
  expect( store.getBlockCount( id ) ).toBe( 51 );
  expect( store.getBlockAttributes( id ).items ).toBe( 51 );
  edit.removeBlocks( [ parent.innerBlocks[ 0 ].clientId ] );
  expect( store.getBlockAttributes( id ).items ).toBe( 50 );
  // 古い件数属性のまま残る取り消し履歴からの復元
  edit.resetBlocks( [
    { ...parent, attributes: { ...parent.attributes, items: 49 } },
  ] );
  expect( serialize( store.getBlocks() ) ).toBe( serialize( [ parent ] ) );
  stop();
} );

test( '同時に複数のタイムラインを更新した場合も上限を個別に判定', () => {
  const { registry, store, edit, parents, stop } = observeTimelines( [
    49, 49, 48,
  ] );
  registry.batch( () => {
    for ( const parent of parents ) {
      edit.duplicateBlocks(
        store.getBlockOrder( parent.clientId ).slice( 0, 2 )
      );
    }
  } );
  expect(
    store
      .getBlocks()
      .map( ( block ) => [ block.attributes.items, block.innerBlocks.length ] )
  ).toEqual( [
    [ 49, 49 ],
    [ 49, 49 ],
    [ 50, 50 ],
  ] );
  stop();
} );

test( '件数を変えない履歴更新でも親の件数属性を実際の子に補正', () => {
  const { store, edit, parents, stop } = observeTimelines( [ 3 ] );
  const [ parent ] = parents;
  edit.updateBlockAttributes( parent.clientId, { items: 1 } );
  expect( store.getBlockAttributes( parent.clientId ).items ).toBe( 3 );
  edit.resetBlocks( [
    { ...parent, attributes: { ...parent.attributes, items: 2 } },
  ] );
  expect( serialize( store.getBlocks() ) ).toBe( serialize( parents ) );
  stop();
} );

test( '編集モードの往復後に既存の51件を復元し、新規の超過だけを拒否', () => {
  const { registry, store, edit, parents, stop } = observeTimelines( [ 51 ] );
  const id = parents[ 0 ].clientId;
  edit.removeBlocks( store.getBlockOrder( id ).slice( -2 ) );
  expect( store.getBlockCount( id ) ).toBe( 49 );
  // コードエディターへの切り替えと再表示時の監視の再登録
  stop();
  const unwatch = watchTimeline( registry, id );
  edit.duplicateBlocks( store.getBlockOrder( id ).slice( 0, 2 ) );
  expect( store.getBlockCount( id ) ).toBe( 49 );
  edit.resetBlocks( parents );
  expect( store.getBlockCount( id ) ).toBe( 51 );
  expect( serialize( store.getBlocks() ) ).toBe( serialize( parents ) );
  unwatch();
} );

test( '上限超過の複製だけを拒否して同時に更新したタイトルと削除ロックを保持', () => {
  const { registry, store, edit, parents, stop } = observeTimelines( [ 49 ] );
  const id = parents[ 0 ].clientId;
  const ids = store.getBlockOrder( id );
  registry.batch( () => {
    edit.updateBlockAttributes( ids[ 8 ], {
      title: '一括変更したタイトル',
      lock: { remove: true },
    } );
    edit.duplicateBlocks( ids.slice( 0, 2 ) );
  } );
  expect( store.getBlockOrder( id ) ).toEqual( ids );
  expect( store.getBlockAttributes( ids[ 8 ] ).title ).toBe(
    '一括変更したタイトル'
  );
  expect( store.canRemoveBlock( ids[ 8 ] ) ).toBe( false );
  stop();
} );

test.each( [
  [ 3, false ],
  [ 49, false ],
  [ 49, true ],
] )(
  '移動元%i件の同時補充と上限判定（移動元が先頭 %s）',
  ( count, sourceFirst ) => {
    const counts = sourceFirst ? [ count, 49 ] : [ 49, count ];
    const { registry, store, edit, parents, stop } = observeTimelines( counts );
    // 両方の親が上限を超える場合の登録順に依存しない復元の確認
    const targetBlock = parents[ sourceFirst ? 1 : 0 ];
    const target = targetBlock.clientId;
    const source = parents[ sourceFirst ? 0 : 1 ].clientId;
    const original = store.getBlockOrder( source );
    const extra = [ createBlock( item.name ), createBlock( item.name ) ];
    registry.batch( () => {
      edit.updateBlockAttributes( original[ 0 ], {
        title: '移動直前の最新内容',
      } );
      edit.moveBlocksToPosition( original.slice( 0, 2 ), source, target, 1 );
      edit.insertBlocks( extra, 1, source );
    } );
    // 移動先の取り消しで移動元も上限を超える場合だけ補充分を拒否
    const expected = [ ...original ];
    if ( count === 3 ) {
      expected.push( ...extra.map( ( block ) => block.clientId ) );
    }
    expect( store.getBlockOrder( source ) ).toEqual( expected );
    expect( store.getBlockAttributes( source ).items ).toBe( expected.length );
    expect( store.getBlockAttributes( original[ 0 ] ).title ).toBe(
      '移動直前の最新内容'
    );
    expect( serialize( store.getBlocks( target ) ) ).toBe(
      serialize( targetBlock.innerBlocks )
    );
    stop();
  }
);

test( '選択範囲の置き換えで上限を超えたら元の項目を復元', () => {
  const { store, edit, parents, stop } = observeTimelines( [ 49 ] );
  const id = parents[ 0 ].clientId;
  const ids = store.getBlockOrder( id );
  edit.replaceBlocks(
    [ ids[ 1 ] ],
    Array.from( { length: 3 }, () => createBlock( item.name ) )
  );
  expect( store.getBlockOrder( id ) ).toEqual( ids );
  expect( serialize( store.getBlocks() ) ).toBe( serialize( parents ) );
  stop();
} );

test( '複製拒否後に無効な選択だけを親へ戻し、その後の選択を維持', async () => {
  const { store, edit, parents, stop } = observeTimelines( [ 49 ] );
  const id = parents[ 0 ].clientId;
  const ids = store.getBlockOrder( id );
  edit.multiSelect( ids[ 0 ], ids[ 1 ] );
  edit.duplicateBlocks( ids.slice( 0, 2 ) );
  // WordPressが設定した複製先の選択を補正する処理の完了待ち
  await Promise.resolve();
  expect( store.getBlockSelectionStart() ).toBe( id );
  expect( store.getBlockSelectionEnd() ).toBe( id );
  edit.duplicateBlocks( ids.slice( 0, 2 ) );
  edit.selectBlock( ids[ 5 ] );
  await Promise.resolve();
  expect( store.getBlockSelectionStart() ).toBe( ids[ 5 ] );
  stop();
} );

test.each( [
  'タイムラインのタイトル',
  'Timeline title',
  'Zeitleistentitel',
  '任意の見出し',
  '',
  '<strong>日程</strong> &amp; <em>Time</em>',
] )( '旧形式の省略されたタイトル「%s」の復元と再編集', ( title ) => {
  const parent = setUpTimeline( 2 );
  // 記事の作成言語で既定値と一致し、コメントにタイトルがない保存形式
  const markup = serialize( [ parent ] )
    .replace( ' not-nested-style cocoon-block-timeline', '' )
    .replace( 'タイムラインのタイトル', title );
  const [ restored ] = parse( markup );
  expect( restored.isValid ).toBe( true );
  expect( console ).toHaveInformed();
  expect( restored.attributes.title ).toBe( title );
  expect( restored.attributes.notNestedStyle ).toBe( false );
  const [ reopened ] = parse( serialize( [ restored ] ) );
  expect( reopened.isValid ).toBe( true );
  expect( reopened.attributes.title ).toBe( title );
  expect( serialize( reopened.innerBlocks ) ).toBe(
    serialize( parent.innerBlocks )
  );
} );

test( '現行形式での作成言語の異なる親子の初期値と削除ロックの保持', () => {
  const child = createBlock( item.name, { lock: { remove: true } } );
  const parent = createBlock( timeline.name, {}, [ child ] );
  const saved = serialize( [ parent ] )
    .replace( 'タイムラインのタイトル', 'Timeline title' )
    .replace( 'ラベル', 'Label' )
    .replace( 'タイトル', 'Title' );
  const [ restored ] = parse( saved );
  expect( restored.isValid ).toBe( true );
  expect( restored.attributes.notNestedStyle ).toBe( true );
  expect( restored.attributes.title ).toBe( 'Timeline title' );
  expect( restored.innerBlocks[ 0 ].isValid ).toBe( true );
  expect( restored.innerBlocks[ 0 ].attributes ).toMatchObject( {
    title: 'Title',
    label: 'Label',
    lock: { remove: true },
  } );
  expect( console ).toHaveInformed();
  expect( parse( serialize( [ restored ] ) )[ 0 ].isValid ).toBe( true );
} );

test.each( [ '', '独自タイトル', '<b>装飾</b>' ] )(
  '保存属性で明示した旧タイトル「%s」の優先',
  ( title ) => {
    const block = createBlock( timeline.name, { title } );
    const [ restored ] = parse(
      serialize( [ block ] ).replace(
        ' not-nested-style cocoon-block-timeline',
        ''
      )
    );
    expect( console ).toHaveInformed();
    expect( restored.isValid ).toBe( true );
    expect( restored.attributes.title ).toBe( title );
  }
);

test( '旧タイトルの属性とHTMLが食い違う場合の検証エラーの維持', () => {
  const block = createBlock( timeline.name, { title: '指定' } );
  const markup = serialize( [ block ] )
    .replace( ' not-nested-style cocoon-block-timeline', '' )
    .replace( '>指定<', '>不一致<' );
  expect( parse( markup )[ 0 ].isValid ).toBe( false );
  expect( console ).toHaveWarned();
  expect( console ).toHaveErrored();
} );

test( 'v1のアイコン付き見出しとアイテムを移行した後の再読込', () => {
  const child = createBlock( item.name, { label: '初日', title: '式典' } );
  const legacy =
    '<!-- wp:cocoon-blocks/timeline {"title":"イベント"} -->' +
    '<div class="wp-block-cocoon-blocks-timeline iconlist-box list-caret-right block-box">' +
    '<div class="iconlist-title">イベント</div>' +
    serialize( [ child ] ) +
    '</div><!-- /wp:cocoon-blocks/timeline -->';
  const [ restored ] = parse( legacy );
  expect( restored.isValid ).toBe( true );
  expect( console ).toHaveInformed();
  expect( restored.attributes.title ).toBe( 'イベント' );
  const [ reopened ] = parse( serialize( [ restored ] ) );
  expect( reopened.isValid ).toBe( true );
  expect( reopened.innerBlocks[ 0 ].attributes ).toMatchObject( {
    label: '初日',
    title: '式典',
  } );
} );

test( 'v2のCSS変数を使わない旧形式の枠線色と英語見出しの保持', () => {
  const parent = createBlock( timeline.name, { customBorderColor: '#123456' } );
  // v3と区別できる、枠線のクラスだけを持つ旧形式
  const markup = serialize( [ parent ] )
    .replace( ' not-nested-style cocoon-block-timeline', '' )
    .replace( 'タイムラインのタイトル', 'Timeline title' );
  const [ restored ] = parse( markup );
  expect( restored.isValid ).toBe( true );
  expect( console ).toHaveInformed();
  expect( restored.attributes ).toMatchObject( {
    customBorderColor: '#123456',
    title: 'Timeline title',
    notNestedStyle: false,
  } );
  expect( parse( serialize( [ restored ] ) )[ 0 ].isValid ).toBe( true );
} );

test( '旧見出し外の不正なHTMLを含むブロックの検証エラーの維持', () => {
  const markup = serialize( [ setUpTimeline( 1 ) ] )
    .replace( ' not-nested-style cocoon-block-timeline', '' )
    .replace( '<ul class="timeline">', '<p>破損</p><ul class="timeline">' );
  expect( parse( markup )[ 0 ].isValid ).toBe( false );
  expect( console ).toHaveWarned();
  expect( console ).toHaveErrored();
} );
