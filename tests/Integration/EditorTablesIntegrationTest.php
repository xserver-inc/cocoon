<?php
/**
 * 投稿画面のデータ取得に必要なテーブルの準備順とSQL件数
 *
 * @package Cocoon
 */

namespace Cocoon\Tests\Integration;

/**
 * エディター初期化時のSQL実行順序の回帰テスト
 */
class EditorTablesIntegrationTest extends IntegrationTestCase {

	/**
	 * テーマ切り替えと投稿画面のドロップダウン登録より前の初期化の確認
	 */
	public function testEditorTablesArePreparedBeforeEditorHooks(): void {
		$this->assertNotFalse( has_action( 'after_switch_theme', 'cocoon_update_editor_tables' ) );
		$priority = has_action( 'admin_init', 'update_db_tables' );
		$this->assertNotFalse( $priority );
		$this->assertLessThan( 10, $priority );
		$this->assertFalse( has_action( 'admin_head', 'update_db_tables' ) );
	}

	/**
	 * 既存の一覧との一致と同じ画面内での重複照会の防止
	 */
	public function testEditorListsReuseQueriesOnlyForTheEditor(): void {
		global $wpdb;
		cocoon_update_editor_tables();
		$expected = array(
			SPEECH_BALLOONS_TABLE_NAME => get_speech_balloons( null, 'title' ),
			AFFILIATE_TAGS_TABLE_NAME  => get_affiliate_tags( null, 'title' ),
			FUNCTION_TEXTS_TABLE_NAME  => get_function_texts( null, 'title' ),
			ITEM_RANKINGS_TABLE_NAME   => get_item_rankings( null, 'title' ),
		);
		$queries  = array();
		$record   = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $record );
		try {
			foreach ( $expected as $table => $rows ) {
				$this->assertStringStartsWith( $wpdb->prefix, $table );
				$this->assertEquals( $rows, cocoon_get_editor_records( $table ) );
				$this->assertSame( '', $wpdb->last_error );
			}
			// 一覧の取得は各1回、テーブルの有無は最大1回の一括確認.
			$this->assertLessThanOrEqual( count( $expected ) + 1, count( $queries ) );
			$queries = array();
			foreach ( $expected as $table => $rows ) {
				$this->assertEquals( $rows, cocoon_get_editor_records( $table ) );
			}
			$this->assertSame( array(), $queries );
			$this->assertSame( array(), cocoon_get_editor_records( 'unknown' ) );
			$this->assertSame( array(), $queries );
		} finally {
			remove_filter( 'query', $record );
		}
	}
}
