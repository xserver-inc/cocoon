import {
  createBlock,
  registerBlockType,
  unregisterBlockType,
  parse,
  serialize,
} from '@wordpress/blocks';
import { dispatch, select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/block-editor';
import timeline from './block/timeline/block.json';
import item from './block/timeline-item/block.json';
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
    '内容0', 'タイトル', '内容1', '内容1', 'タイトル', '内容2',
  ] );
  expect( blocks.map( ( block ) => block.attributes.label ) ).toEqual( [
    '日付0', 'ラベル', '日付1', '日付1', 'ラベル', '日付2',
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
