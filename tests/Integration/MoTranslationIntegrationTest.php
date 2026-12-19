<?php
/**
 * 同名のPHP翻訳が正常でも見落とさないMO単体の互換性検査
 *
 * @package Cocoon
 */

namespace Cocoon\Tests\Integration;

/**
 * WordPressの翻訳ファイル読み込みの回帰テスト
 */
class MoTranslationIntegrationTest extends IntegrationTestCase {

	/**
	 * 翻訳ファイルの配布対象言語
	 *
	 * @return array テスト用のロケール一覧。
	 */
	public static function locales(): array {
		$locales = array( 'de_DE', 'en_US', 'es_ES', 'fr_FR', 'ko_KR', 'pt_PT', 'zh_CN', 'zh_TW' );
		return array_combine( $locales, array_chunk( $locales, 1 ) );
	}

	/**
	 * 旧POMOと標準のMOリーダーによるコンテキストと複数形を含む全訳文の照合
	 *
	 * @dataProvider locales
	 * @param string $locale 検証対象のロケール。
	 */
	public function testMoReaders( string $locale ): void {
		$base     = dirname( __DIR__, 2 ) . '/languages/' . $locale;
		$expected = ( require $base . '.l10n.php' )['messages'];
		ksort( $expected, SORT_STRING );
		$mo = new \MO();
		$this->assertTrue( $mo->import_from_file( $base . '.mo' ) );
		$legacy = array();
		foreach ( $mo->entries as $id => $entry ) {
			// 複数形の各訳文をWordPressの翻訳カタログと同じ区切りに統一.
			$legacy[ $id ] = implode( "\0", $entry->translations );
		}
		ksort( $legacy, SORT_STRING );
		// PHPカタログで省略される未翻訳の空文字だけを除外し、文字列の「0」は比較対象として保持.
		$this->assertSame( $expected, array_filter( $legacy, static fn( $value ) => '' !== $value ) );

		if ( class_exists( \WP_Translation_File::class ) ) {
			$reader = \WP_Translation_File::create( $base . '.mo', 'mo' );
			$this->assertInstanceOf( \WP_Translation_File_MO::class, $reader );
			$actual = $reader->entries();
			ksort( $actual, SORT_STRING );
			$this->assertSame( $legacy, $actual );
		}
	}

	/**
	 * 通常の翻訳と同名のPHPファイルが存在しない環境でのMOへの切り替え
	 *
	 * @dataProvider locales
	 * @param string $locale 検証対象のロケール。
	 */
	public function testLoadTextdomainWithAndWithoutPhp( string $locale ): void {
		$base     = dirname( __DIR__, 2 ) . '/languages/' . $locale;
		$messages = ( require $base . '.l10n.php' )['messages'];
		// 既存のカタログやキャッシュから独立したMOだけの一時ファイル.
		$copy = get_temp_dir() . 'cocoon-' . wp_generate_uuid4() . '.mo';
		$this->assertTrue( copy( $base . '.mo', $copy ) );
		try {
			foreach ( array( $base . '.mo', $copy ) as $index => $file ) {
				$domain = 'cocoon-test-' . $locale . '-' . $index;
				try {
					$this->assertTrue( load_textdomain( $domain, $file ) );
					foreach ( array( 'アイテム数', '以下の内容を削除しますか？', 'タイムラインのタイトル' ) as $key ) {
						$this->assertSame( $messages[ $key ], translate( $key, $domain ) );
					}
				} finally {
					unload_textdomain( $domain, true );
				}
			}
		} finally {
			wp_delete_file( $copy );
		}
	}
}
