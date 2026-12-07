#!/usr/bin/env node

const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );

const themeDirectory = path.resolve( __dirname, '..' );
const languagesDirectory = path.join( themeDirectory, 'languages' );
const wpCli = path.join( themeDirectory, 'vendor', 'bin', 'wp-cli.phar' );
const poFiles = fs.readdirSync( languagesDirectory, { withFileTypes: true } )
  .filter( ( entry ) => entry.isFile() && entry.name.endsWith( '.po' ) )
  .map( ( entry ) => entry.name );

if ( poFiles.length === 0 ) {
  throw new Error( '対象の .po ファイルが見つかりませんでした。' );
}

const temporaryDirectory = fs.mkdtempSync( path.join( languagesDirectory, '.cocoon-l10n-' ) );

try {
  for ( const filename of poFiles ) {
    const po = fs.readFileSync( path.join( languagesDirectory, filename ), 'utf8' );
    // 古いソース参照に基づくWP-CLIのJavaScript専用判定を防ぐための一時コピー
    const catalog = po.replace( /^#:[^\r\n]*(?:\r?\n|$)/gm, '' );
    fs.writeFileSync( path.join( temporaryDirectory, filename ), catalog, 'utf8' );
  }

  execFileSync( 'php', [ wpCli, 'i18n', 'make-php', temporaryDirectory ], {
    cwd: themeDirectory,
    stdio: 'inherit',
  } );

  // 全言語の生成結果をそろえてから配布ファイルを置き換えるための検査
  const generatedFiles = poFiles.map( ( filename ) => {
    const output = filename.replace( /\.po$/, '.l10n.php' );
    const source = path.join( temporaryDirectory, output );
    if ( fs.statSync( source ).size === 0 ) {
      throw new Error( `翻訳ファイルの生成結果が空です。 ${ output }` );
    }
    return { source, destination: path.join( languagesDirectory, output ) };
  } );

  for ( const { source, destination } of generatedFiles ) {
    fs.renameSync( source, destination );
  }
} finally {
  fs.rmSync( temporaryDirectory, { recursive: true, force: true } );
}
