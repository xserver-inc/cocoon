import { afterEach, describe, expect, test } from '@jest/globals';
import {
  createBlock,
  parse,
  registerBlockType,
  serialize,
  unregisterBlockType,
} from '@wordpress/blocks';

const cases = [
  [
    'block/button',
    'Button',
    { url: '/link', target: '_blank', isShine: true },
  ],
  [ 'block/search-box', 'Keywords', {} ],
  [ 'block/toggle-box', 'Accordion heading', { dateID: '3479' } ],
  [ 'block-universal/caption-box', 'Heading', { icon: 'fa fa-star' } ],
  [ 'block-universal/label-box', 'Heading', { icon: 'fa fa-star' } ],
  [ 'block-universal/tab-caption-box', 'Heading', { icon: 'fa fa-star' } ],
  [ 'micro/micro-balloon', 'Microcopy balloon', { icon: 'fa fa-star' } ],
  [ 'micro/micro-text', 'Microcopy text', { icon: 'fa fa-star' } ],
];

// 旧保存処理の変更で正解まで変わらないよう固定した初期形式のHTML
const legacy = {
  'block/button': [
    { url: '/old', target: '_blank', color: '#e60033' },
    '<div class="button-block"><a href="/old" class="btn btn-red" target="_blank">TEXT</a></div>',
    { url: '/old', target: '_blank', backgroundColor: 'red' },
  ],
  'block/search-box': [
    {},
    '<div class="search-form block-box"><div class="sform">TEXT</div><div class="sbtn">Search</div></div>',
    { searchLabel: 'Search' },
  ],
  'block/toggle-box': [
    { dateID: '12', color: '#e60033' },
    '<div class="toggle-wrap tb-red block-box"><input id="toggle-checkbox-12" class="toggle-checkbox" type="checkbox"/><label class="toggle-button" for="toggle-checkbox-12">TEXT</label><div class="toggle-content"></div></div>',
    { dateID: '12', borderColor: 'red', notNestedStyle: false },
  ],
  'micro/micro-balloon': [
    { style: 'micro-bottom', color: '#e60033', isCircle: true },
    '<div class="micro-balloon micro-bottom mc-red mc-circle micro-copy block-box">TEXT</div>',
    { type: 'micro-bottom', backgroundColor: 'red', isCircle: true },
  ],
  'micro/micro-text': [
    { style: 'micro-bottom' },
    '<div class="micro-copy micro-bottom block-box">TEXT</div>',
    { type: 'micro-bottom' },
  ],
};

for ( const [ box, prefix ] of [
  [ 'caption-box', 'cb' ],
  [ 'label-box', 'lb' ],
  [ 'tab-caption-box', 'tcb' ],
] ) {
  legacy[ 'block-universal/' + box ] = [
    { icon: 'fa fa-star', color: '#e60033' },
    `<div class="${ box } ${ prefix }-red block-box"><div class="${ box }-label block-box-label fa fa-star"><span class="${ box }-label-text block-box-label-text">TEXT</span></div><div class="${ box }-content"></div></div>`,
    { icon: 'fa fa-star', borderColor: 'red', notNestedStyle: false },
  ];
}

describe.each( cases )( '%s', ( path, english, settings ) => {
  const metadata = require( './' + path + '/block.json' );
  const { name, attributes } = metadata;
  const japanese = attributes.content.default;

  function register( content ) {
    registerBlockType( name, {
      ...metadata,
      title: name,
      category: 'text',
      attributes: {
        ...attributes,
        content: { ...attributes.content, default: content },
      },
      edit: () => null,
      save: require( './' + path + '/save' ).default,
      deprecated: require( './' + path + '/deprecated' ).default,
    } );
  }

  afterEach( () => unregisterBlockType( name ) );

  test.each( [
    [ english, japanese ],
    [ japanese, english ],
    [ '海外の訳文 &amp; <strong>装飾</strong>', japanese ],
  ] )( '省略された「%s」を「%s」環境で復元', ( saved, current ) => {
    register( current );
    // 作成時の既定値がコメントに含まれず、HTMLだけに残る投稿
    const raw = serialize( [ createBlock( name, settings ) ] );
    expect( raw.split( '-->' )[ 0 ] ).not.toContain( '"content"' );
    const original = raw.replace( '>' + current + '<', '>' + saved + '<' );
    const [ block ] = parse( original );
    expect( console ).toHaveInformed();
    expect( block.isValid ).toBe( true );
    expect( block.attributes ).toMatchObject( { ...settings, content: saved } );
    expect( block.attributes.notNestedStyle ).toBe(
      attributes.notNestedStyle?.default
    );
    const next = serialize( [ block ] );
    expect( next.split( '-->' )[ 1 ] ).toBe( original.split( '-->' )[ 1 ] );
    expect( next ).not.toContain( 'contentHtml' );
    const [ reopened ] = parse( next );
    expect( reopened.isValid ).toBe( true );
    expect( reopened.attributes ).toEqual( block.attributes );
  } );

  test.each( [
    '',
    '0',
    '変更した値',
    '<em>見出し</em><br>本文',
    '🌱 &amp; <strong>春</strong><br>花',
  ] )( '明示値「%s」と現行の保存形式を維持', ( content ) => {
    register( english );
    const raw = serialize( [ createBlock( name, { ...settings, content } ) ] );
    const [ block ] = parse( raw );
    expect( block.isValid ).toBe( true );
    expect( block.attributes.content ).toBe( content );
    expect( serialize( [ block ] ) ).toBe( raw );
  } );

  test( '英語の初期値を日本語で保存して英語に戻したときの完全一致', () => {
    register( english );
    // 検索ボタンの文言を含めた英語での新規保存
    const initial =
      path === 'block/search-box'
        ? { ...settings, searchLabel: 'Search' }
        : settings;
    const original = serialize( [ createBlock( name, initial ) ] );
    expect( original.split( '-->' )[ 0 ] ).not.toContain( '"content"' );

    unregisterBlockType( name );
    register( japanese );
    const [ restored ] = parse( original );
    expect( console ).toHaveInformed();
    expect( restored.isValid ).toBe( true );
    expect( restored.attributes ).toMatchObject( {
      ...initial,
      content: english,
    } );
    const saved = serialize( [ restored ] );
    expect( saved.split( '-->' )[ 0 ] ).not.toMatch(
      /"(?:contentHtml|searchLabel)"/
    );

    unregisterBlockType( name );
    register( english );
    const [ reopened ] = parse( saved );
    expect( reopened.isValid ).toBe( true );
    expect( serialize( [ reopened ] ) ).toBe( original );
  } );

  test( '明示した空文字と保存HTMLの不一致は無効', () => {
    register( japanese );
    const raw = serialize( [
      createBlock( name, { ...settings, content: '相違' } ),
    ] );
    const [ block ] = parse(
      raw.replace( '"content":"相違"', '"content":""' )
    );
    expect( console ).toHaveWarned();
    expect( console ).toHaveErrored();
    expect( block.isValid ).toBe( false );
  } );

  test( '翻訳以外の破損を検出', () => {
    register( japanese );
    const raw = serialize( [ createBlock( name, settings ) ] );
    const [ block ] = parse(
      raw
        .replace( japanese, english )
        .replace( '<div ', '<div data-broken="1" ' )
    );
    expect( console ).toHaveWarned();
    expect( console ).toHaveErrored();
    expect( block.isValid ).toBe( false );
  } );

  if ( attributes.notNestedStyle ) {
    test( '旧形式では入れ子のスタイルを継承', () => {
      register( japanese );
      // スタイル継承の切替が導入される前のクラス構成
      const raw = serialize( [ createBlock( name, settings ) ] )
        .replace( ' not-nested-style', '' )
        .replace(
          / cocoon-block-(?:toggle|caption-box|label-box|tab-caption-box)/,
          ''
        )
        .replace( japanese, english );
      const [ block ] = parse( raw );
      expect( console ).toHaveInformed();
      expect( block.isValid ).toBe( true );
      expect( block.attributes ).toMatchObject( {
        ...settings,
        content: english,
        notNestedStyle: false,
      } );
      expect( parse( serialize( [ block ] ) )[ 0 ].isValid ).toBe( true );
    } );
  }

  // 配布中の翻訳辞書で確認する、特定言語の固定値に依存しない移行
  test.each( [
    'de_DE',
    'en_US',
    'es_ES',
    'fr_FR',
    'ko_KR',
    'pt_PT',
    'zh_CN',
    'zh_TW',
  ] )( '%s で作成した既定の文言と検索ボタンを復元', ( locale ) => {
    register( japanese );
    const messages = require(
      '../../languages/cocoon-' + locale + '-cocoon-blocks-js.json'
    ).locale_data.messages;
    const translated = messages[ japanese ][ 0 ];
    const raw = serialize( [ createBlock( name, settings ) ] )
      .replace( '>' + japanese + '<', '>' + translated + '<' )
      .replace( '>検索<', '>' + messages[ '検索' ][ 0 ] + '<' );
    const [ block ] = parse( raw );
    expect( console ).toHaveInformed();
    expect( block.isValid ).toBe( true );
    expect( block.attributes.content ).toBe( translated );
    expect( serialize( [ block ] ).split( '-->' )[ 1 ] ).toBe(
      raw.split( '-->' )[ 1 ]
    );
  } );

  if ( attributes.customTextColor ) {
    test( 'v2のコメントに残った文字色と省略値を移行', () => {
      register( japanese );
      // CSS変数の導入前はカスタム色がブロックのコメントにだけ残る形式
      const raw = serialize( [ createBlock( name, settings ) ] )
        .replace( '{', '{"customTextColor":"#156789",' )
        .replace( ' not-nested-style', '' )
        .replace(
          / cocoon-block-(?:toggle|caption-box|label-box|tab-caption-box)/,
          ''
        )
        .replace(
          'micro-balloon micro-top micro-copy"',
          'micro-balloon micro-top micro-copy has-text-color"'
        )
        .replace( japanese, english );
      const [ block ] = parse( raw );
      expect( console ).toHaveInformed();
      expect( block.isValid ).toBe( true );
      expect( block.attributes ).toMatchObject( {
        ...settings,
        content: english,
        customTextColor: '#156789',
      } );
      const saved = serialize( [ block ] );
      expect( saved ).toContain( '--cocoon-custom-text-color:#156789' );
      expect( parse( saved )[ 0 ].isValid ).toBe( true );
    } );
  }

  test( '初期形式の省略値と個別設定を移行', () => {
    register( japanese );
    const [ old, html, expected ] = legacy[ path ];
    // 初期形式でもWordPressが自動で付ける最上位のブロッククラス
    const wrapper = 'wp-block-' + name.replace( '/', '-' );
    const saved = html.replace(
      '<div class="',
      '<div class="' + wrapper + ' '
    );
    const raw = `<!-- wp:${ name } ${ JSON.stringify(
      old
    ) } -->\n${ saved.replace( 'TEXT', english ) }\n<!-- /wp:${ name } -->`;
    const [ migrated ] = parse( raw );
    expect( console ).toHaveInformed();
    expect( migrated.isValid ).toBe( true );
    expect( migrated.attributes ).toMatchObject( {
      ...expected,
      content: english,
    } );
    const [ reopened ] = parse( serialize( [ migrated ] ) );
    expect( reopened.isValid ).toBe( true );
    expect( reopened.attributes ).toMatchObject( {
      ...expected,
      content: english,
    } );
  } );

  test( '既定値のまま同じ言語で読み込む場合は無変更', () => {
    register( japanese );
    const raw = serialize( [ createBlock( name, settings ) ] );
    const [ current ] = parse( raw );
    expect( current.isValid ).toBe( true );
    expect( current.attributes.content ).toBe( japanese );
    expect( serialize( [ current ] ) ).toBe( raw );
  } );

  if ( path.startsWith( 'micro/' ) ) {
    test( 'アイコンなしの装飾は本文のまま保持', () => {
      register( japanese );
      const rich = '<span class="marker">見出し</span>';
      const raw = serialize( [ createBlock( name ) ] ).replace(
        japanese,
        rich
      );
      const [ block ] = parse( raw );
      expect( console ).toHaveInformed();
      expect( block.isValid ).toBe( true );
      expect( block.attributes.content ).toBe( rich );
    } );
  }

  if ( path === 'block/search-box' ) {
    test( 'キーワードの再編集後も作成時の検索ボタン表記を維持', () => {
      register( japanese );
      const raw = serialize( [
        createBlock( name, { content: '花' } ),
      ] ).replace( '>検索<', '>Search &amp; find<' );
      const [ block ] = parse( raw );
      expect( block.isValid ).toBe( true );
      block.attributes.content = '春の花';
      const next = serialize( [ block ] );
      expect( next ).toContain( '>Search &amp; find<' );
      expect( next ).not.toContain( '"searchLabel"' );
      expect( parse( next )[ 0 ].isValid ).toBe( true );
    } );
  }
} );
