<?php //データベース共通関数
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

// 有効化直後と、エディター用データの読み込みより前のバージョン確認.
add_action( 'after_switch_theme', 'cocoon_update_editor_tables' );
add_action( 'admin_init', 'update_db_tables', 1 );
if ( ! function_exists( 'update_db_tables' ) ) :
	/**
	 * アクセス統計とエディター用の各表を、必要な場合に限り更新します。
	 */
	function update_db_tables() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			update_accesses_table();
			// テーマ切り替えと同じリクエストでの二重更新の防止.
			if ( ! did_action( 'after_switch_theme' ) ) {
				cocoon_update_editor_tables();
			}
		}
	}
endif;

if ( ! function_exists( 'cocoon_update_editor_tables' ) ) :
	/**
	 * 既存のバージョン判定に従って、エディターで使う4表を準備します。
	 */
	function cocoon_update_editor_tables() {
		update_speech_balloons_table();
		update_affiliate_tags_table();
		update_function_texts_table();
		update_item_rankings_table();
	}
endif;

if ( ! function_exists( 'cocoon_get_editor_records' ) ) :
	/**
	 * TinyMCEとブロックエディターで、現在のリクエスト内だけ一覧を共有します。
	 *
	 * @param string $table 接頭辞を含むテーブル名。
	 * @return array タイトル順のレコード。利用できない場合は空配列。
	 */
	function cocoon_get_editor_records( $table ) {
		global $wpdb;
		static $available = null;
		static $records   = array();
		if ( isset( $records[ $table ] ) ) {
			return $records[ $table ];
		}

		$sources = array(
			SPEECH_BALLOONS_TABLE_NAME => array( 'create_speech_balloons_table', 'get_speech_balloons' ),
			AFFILIATE_TAGS_TABLE_NAME  => array( 'create_affiliate_tags_table', 'get_affiliate_tags' ),
			FUNCTION_TEXTS_TABLE_NAME  => array( 'create_function_texts_table', 'get_function_texts' ),
			ITEM_RANKINGS_TABLE_NAME   => array( 'create_item_rankings_table', 'get_item_rankings' ),
		);
		if ( ! isset( $sources[ $table ] ) ) {
			return array();
		}
		// バージョン情報だけが残った場合に備え、一覧が必要な画面でのみ4表を一括確認.
		if ( null === $available ) {
			$pattern   = $wpdb->esc_like( $wpdb->prefix . THEME_NAME . '_' ) . '%';
			$available = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $pattern ) );
			if ( $wpdb->last_error ) {
				$available = false;
			}
		}
		if ( false === $available ) {
			return array();
		}
		list($create, $get) = $sources[ $table ];
		if ( ! in_array( $table, $available, true ) ) {
			$records[ $table ] = array();
			// 欠けている表だけを既存の初期化処理で復元し、作成失敗時の参照を回避.
			if ( ! is_admin() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
				return array();
			}
			$create();
			if ( ! is_db_table_exist( $table ) ) {
				return array();
			}
		}
		$records[ $table ] = $get( null, 'title' );
		return $records[ $table ];
	}
endif;

//テーブル作成関数
if ( !function_exists( 'create_db_table' ) ):
function create_db_table( $sql ){
   global $wpdb;
   $charset_collate = null;

   // charsetを指定する
   if ( !empty($wpdb->charset) )
      $charset_collate = "DEFAULT CHARACTER SET {$wpdb->charset} ";

   // 照合順序を指定する（ある場合。通常デフォルトのutf8_general_ci）
   if ( !empty($wpdb->collate) )
      $charset_collate .= "COLLATE {$wpdb->collate}";

    // SQL文でテーブルを作る
    $sql = $sql." $charset_collate;";

   require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
   //_v($sql);
   $res = dbDelta( $sql );
   return $res;
}
endif;

//関数テキストテーブルのアップデート
if ( !function_exists( 'is_update_db_table' ) ):
function is_update_db_table($installed_ver, $now_ver) {
  if ( $installed_ver != $now_ver ) {
    return true;
  }
}
endif;


//汎用的なテーブルからレコードの取得
if ( !function_exists( 'get_db_table_records' ) ):
function get_db_table_records( $table_name, $column, $keyword = null, $order_by = null, $limit = null, $offset = null){
  global $wpdb;
  $where = null;
  if ($column && $keyword) {
    $where = $wpdb->prepare(' WHERE '.$column.' LIKE %s', '%'.$wpdb->esc_like($keyword).'%');
  }
  if ($order_by) {
    // 許可されたORDER BY値のホワイトリスト（SQLインジェクション対策）
    // generate_sort_options_tag()の選択肢と各ファイルのデフォルト値を網羅
    $allowed_order = array(
      'title',                    // タイトル昇順（TinyMCEドロップダウン + ソート選択）
      'title DESC',               // タイトル降順
      'title ASC',                // タイトル昇順（明示的）
      'date',                     // 作成日昇順
      'date DESC',                // 作成日降順（テンプレート/アフィリエイトのデフォルト）
      'date DESC, id DESC',       // 作成日降順+ID降順（ランキング/吹き出しのデフォルト）
      'date ASC, id ASC',         // 作成日昇順+ID昇順
      'modified',                 // 編集日昇順
      'modified DESC, id DESC',   // 編集日降順
      'id DESC',                  // ID降順
      'id ASC',                   // ID昇順
    );
    // ホワイトリストに含まれない場合はデフォルト値を使用
    if (!in_array($order_by, $allowed_order, true)) {
      $order_by = 'date DESC, id DESC';
    }
    $order_by = ' ORDER BY ' . $order_by;
  }

  $limit_query = '';
  if ($limit) {
    if ($offset) {
      $limit_query = $wpdb->prepare(' LIMIT %d, %d', $offset, $limit);
    } else {
      $limit_query = $wpdb->prepare(' LIMIT %d', $limit);
    }
  }

  $query = "SELECT * FROM `{$table_name}`".
              $where.
              $order_by.
              $limit_query;

  $records = $wpdb->get_results( $query );
  //_v($query);

  return $records;
}
endif;


//吹き出しテーブルのアンインストール
if ( !function_exists( 'uninstall_db_table' ) ):
function uninstall_db_table($table_name) {
  global $wpdb;

  $wpdb->query('DROP TABLE IF EXISTS `'.$table_name.'`');
}
endif;


//テーブルレコードの取得
if ( !function_exists( 'get_db_table_record' ) ):
function get_db_table_record( $table_name, $id ) {
  global $wpdb;

  $query = $wpdb->prepare("SELECT * FROM `{$table_name}`  WHERE id = %d", $id);

  $record = $wpdb->get_row( $query );

  return $record;
}
endif;


//テーブルレコードの削除
if ( !function_exists( 'delete_db_table_record' ) ):
function delete_db_table_record( $table_name, $id ) {
  global $wpdb;
  $res = $wpdb->delete( $table_name, array(
      'id' => $id,
    ),
    array('%d')
  );
  return $res;
}
endif;

//キャッシュレコードの削除
if ( !function_exists( 'delete_db_cache_records' ) ):
function delete_db_cache_records( $option_name_part ) {
  global $wpdb;
  $query = $wpdb->prepare("DELETE FROM `{$wpdb->options}` WHERE option_name LIKE %s", '%' . $wpdb->esc_like($option_name_part) . '%');
  return $wpdb->query($query);
}
endif;

//レコードを追加
if ( !function_exists( 'insert_db_table_record' ) ):
// 下位DBヘルパーの上書きを区別する、標準の挿入実装の目印
define('COCOON_DEFAULT_INSERT_DB_TABLE_RECORD', true);
function insert_db_table_record($table, $data, $format){
  global $wpdb;
  return $wpdb->insert( $table, $data, $format );
}
endif;

//レコードの編集
if ( !function_exists( 'update_db_table_record' ) ):
// 下位DBヘルパーの上書きを区別する、標準の更新実装の目印
define('COCOON_DEFAULT_UPDATE_DB_TABLE_RECORD', true);
function update_db_table_record($table, $data, $where, $format, $where_format){
  global $wpdb;
  return $wpdb->update( $table, $data, $where, $format, $where_format );
}
endif;

//レコード数を取得
if ( !function_exists( 'get_db_table_record_count' ) ):
function get_db_table_record_count($table){
  global $wpdb;
  $query = "SELECT COUNT(id) FROM `{$table}`";
  $count = $wpdb->get_var( $query );
  //var_dump($count);

  return intval($count);
}
endif;

//レコード数（検索条件付き）を取得
if ( !function_exists( 'get_db_table_record_count_with_keyword' ) ):
function get_db_table_record_count_with_keyword($table, $column, $keyword = null){
  global $wpdb;
  $where = '';
  if ($column && $keyword) {
    $where = $wpdb->prepare(' WHERE '.$column.' LIKE %s', '%'.$wpdb->esc_like($keyword).'%');
  }
  $query = "SELECT COUNT(id) FROM `{$table}`{$where}";
  $count = $wpdb->get_var( $query );

  return intval($count);
}
endif;

//テーブルのレコードが空か
if ( !function_exists( 'is_db_table_record_empty' ) ):
function is_db_table_record_empty($table){
  return get_db_table_record_count($table) <= 0;
}
endif;

//データベースにテーブルが存在するかどうか
if ( !function_exists( 'is_db_table_exist' ) ):
function is_db_table_exist($table){
  global $wpdb; //グローバル変数「$wpdb」を使うよっていう記述
  $query = $wpdb->prepare("SHOW TABLES FROM `" . DB_NAME . "` LIKE %s", $table); //「$wpdb->posts」テーブルがあるかどうか探す
  $table_search = $wpdb->get_row($query);
  if( $wpdb->num_rows == 1 ){ //結果を判別して条件分岐
    //テーブルがある場合の処理
    return true;
  } else {
    //テーブルがない場合の処理
    return false;
  }
}
endif;
