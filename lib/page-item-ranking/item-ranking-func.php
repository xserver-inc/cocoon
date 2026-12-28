<?php //ランキング関係の関数
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

//関数テキストテーブルのバージョン
global $wpdb;
define('ITEM_RANKINGS_TABLE_VERSION', DEBUG_MODE ? rand(0, 99) : '0.0');
define('ITEM_RANKINGS_TABLE_NAME',  $wpdb->prefix . THEME_NAME . '_item_rankings');

//関数テキスト移動用URL
define('IR_LIST_URL',   add_query_arg(array('action' => false,   'id' => false, 'paged' => false)));
define('IR_NEW_URL',    add_query_arg(array('action' => 'new',   'id' => false)));

//テーブルのバージョン取得
define('OP_ITEM_RANKINGS_TABLE_VERSION', 'item_rankings_table_version');
if ( !function_exists( 'get_item_rankings_table_version' ) ):
function get_item_rankings_table_version(){
  return get_theme_option(OP_ITEM_RANKINGS_TABLE_VERSION);
}
endif;

//テーブルが存在するか
if ( !function_exists( 'is_item_rankings_table_exist' ) ):
function is_item_rankings_table_exist(){
  return is_db_table_exist(ITEM_RANKINGS_TABLE_NAME);
}
endif;

//レコードを追加
if ( !function_exists( 'insert_item_ranking_record' ) ):
function insert_item_ranking_record($posts){
  $table = ITEM_RANKINGS_TABLE_NAME;
  $now = current_time('mysql');
  //_v($posts);
  $data = array(
    'date' => $now,
    'modified' => $now,
    'title' => $posts['title'],
    'item_ranking' => serialize($posts['item_ranking']),
    'count' => $posts['count'],
    'visible' => !empty($posts['visible']) ? $posts['visible'] : 0,
  );
  //_v($data);
  $format = array(
    '%s',
    '%s',
    '%s',
    '%s',
    '%d',
    '%d',
  );
  return insert_db_table_record($table, $data, $format);
}
endif;

// 未入力の追加欄と書きかけの商品・未知の項目の区別
function cocoon_ranking_backport_blank($item, $fields) {
  if (!is_array($item) || !isset($item['name'], $item['description'])) return false;
  foreach ($item as $field => $value) {
    if (!isset($fields[$field]) || ($value !== '' && !($field === 'rating' && $value === 'none'))) return false;
  }
  return true;
}

// 管理画面と公開表示で共通の実在する順位だけの抽出
function cocoon_ranking_backport_ranks($items, $limit) {
  $ranks = array();
  if (!is_array($items)) return $ranks;
  foreach ($items as $rank => $item) {
    if (is_int($rank) && $rank > 0 && $rank <= $limit && is_array($item)) $ranks[$rank] = $rank;
  }
  ksort($ranks, SORT_NUMERIC);
  return $ranks;
}

// 編集可能な順位・次の追加欄・旧版での並べ替え可否の一括判定
function cocoon_ranking_backport_source($id) {
  $raw = get_db_table_record(ITEM_RANKINGS_TABLE_NAME, $id);
  if (!$raw) return false;
  $items = $raw->item_ranking === '' ? array() : @unserialize($raw->item_ranking, array('allowed_classes' => false));
  if (!is_array($items)) return false;
  // 公開表示と同じくゼロとNULLでの表示上限は1位
  $limit = empty($raw->count) ? 1 : (int) $raw->count;
  $fields = array_fill_keys(array('name', 'rating', 'image_tag', 'description', 'link_tag', 'detail_url', 'link_url'), true);
  $ranks = cocoon_ranking_backport_ranks($items, $limit);
  // 通常の入力欄で編集できない値を含む行の保護
  foreach ($ranks as $rank) {
    foreach (array_intersect_key($items[$rank], $fields) as $value) {
      if ($value !== null && !is_scalar($value)) unset($ranks[$rank]);
    }
  }
  // 表示数の直後にある従来の空欄だけを除外し、書きかけや未知の値は原本のまま保護
  $blank = $limit < PHP_INT_MAX && cocoon_ranking_backport_blank($items[$limit + 1] ?? null, $fields);
  $protected = $limit < 1 || count($items) !== count($ranks) + (int) $blank;
  // 欠番を埋めず実在する最終順位の次に一つだけ追加欄を用意
  $last = $ranks ? end($ranks) : 0;
  $append = !$protected && $last < PHP_INT_MAX ? $last + 1 : 0;
  $reorder = $append && $last === (int) $raw->count && $last === count($ranks);
  $hash = hash('sha256', serialize($raw));
  return compact('raw', 'items', 'fields', 'ranks', 'append', 'reorder', 'hash');
}

//レコードの編集
if ( !function_exists( 'update_item_ranking_record' ) ):
function update_item_ranking_record($id, $posts, &$skipped_rank = 0){
  // 表示時の原本と保存直前の原本の照合
  $source = cocoon_ranking_backport_source($id);
  if (!$source) return false;
  $raw = $source['raw'];
  if (isset($posts['action']) || isset($posts['ranking_source_hash'])) {
    if (!isset($posts['action'], $posts['ranking_source_hash']) || $posts['action'] !== 'edit'
      || !is_string($posts['ranking_source_hash']) || !hash_equals($source['hash'], $posts['ranking_source_hash'])) return false;
    $items = $source['items'];
    $submitted = $posts['item_ranking'] ?? array();
    if (!is_array($submitted) || ($source['ranks'] && !$submitted)) return false;
    $posts['count'] = $raw->count;
    foreach ($submitted as $rank => $item) {
      if (!is_int($rank) || $rank < 1 || !is_array($item)) return false;
      foreach ($item as $field => $value) {
        if (!isset($source['fields'][$field]) || !is_string($value)) return false;
      }
      // 必須欄がそろった追加行だけの保存と元の表示数の維持
      if ($rank === $source['append']) {
        if (!is_ranking_item_available(wp_unslash($item))) {
          if (!cocoon_ranking_backport_blank($item, $source['fields'])) $skipped_rank = $rank;
          continue;
        }
        $items[$rank] = $item;
        // 表示数ゼロでの初回追加を除き、ゼロ・NULLのまま1位までに保つ公開範囲
        if ($raw->count !== null && ($rank === 1 || (int) $raw->count > 0)) {
          $posts['count'] = max((int) $raw->count, $rank);
        }
        continue;
      }
      if (!isset($source['ranks'][$rank])) return false;
      // 未定義の項目、数値型、元のキー順を維持する変更欄だけの置換
      foreach ($item as $field => $value) {
        $stored = $items[$rank][$field] ?? ($field === 'rating' ? 'none' : '');
        if (!is_scalar($stored)) return false;
        if ((string) $stored === $value) continue;
        if ($field === 'rating' && is_numeric($stored) && is_numeric($value) && $stored == $value) continue;
        $items[$rank][$field] = $value;
      }
      if (!is_ranking_item_available(cocoon_ranking_unslash_item($items[$rank]), cocoon_ranking_unslash_item($source['items'][$rank]))) return false;
    }
    $posts['item_ranking'] = $items;
    // 無変更の再保存で別のタブの編集を妨げないための更新日時の保持
    if ($items === $source['items'] && $posts['title'] === $raw->title
      && (string) ($posts['visible'] ?? '0') === (string) $raw->visible && $posts['count'] === $raw->count) return true;
  } elseif (!$source['reorder']) {
    // ハッシュのない旧版の移動・削除操作による非表示商品の再採番防止
    return false;
  }

  return cocoon_ranking_backport_write($id, $source, $posts);
}
endif;

// 編集・移動・削除で読み取った同じ原本を使った条件付き更新
function cocoon_ranking_backport_write($id, $source, $posts) {
  global $wpdb;
  $raw = $source['raw'];
  $table = ITEM_RANKINGS_TABLE_NAME;
  $now = current_time('mysql');

  $data = array(
    'modified' => $now,
    'title' => $posts['title'],
    'item_ranking' => $posts['item_ranking'] === $source['items'] ? $raw->item_ranking : serialize($posts['item_ranking']),
    'count' => $posts['count'],
    'visible' => !empty($posts['visible']) ? $posts['visible'] : 0,
  );
  // 読み取り直後の割り込みも検出する原本照合と更新の一体化
  $set = array();
  $where = array($wpdb->prepare('`id` = %d AND `date` = %s', $id, $raw->date));
  foreach ($data as $column => $value) {
    $format = in_array($column, array('visible', 'count'), true) ? '%d' : '%s';
    // 通常の更新APIと同じ列長・文字コードの検査
    if ($format === '%s' && $value !== null && $wpdb->strip_invalid_text_for_column($table, $column, $value) !== $value) return false;
    $set[] = "`$column` = " . ($value === null ? 'NULL' : $wpdb->prepare($format, $value));
    // 大文字と小文字や末尾の空白も区別するバイト単位の比較
    if ($raw->$column === null) {
      $where[] = "`$column` IS NULL";
    } elseif ($column === 'title' || $column === 'item_ranking') {
      $where[] = $wpdb->prepare("CAST(`$column` AS BINARY) = CAST(%s AS BINARY)", $raw->$column);
    } else {
      $where[] = $wpdb->prepare("`$column` = $format", $raw->$column);
    }
  }
  return $wpdb->query("UPDATE `$table` SET " . implode(', ', $set) . ' WHERE ' . implode(' AND ', $where));
}

//初期データの入力
if ( !function_exists( 'add_default_item_ranking_records' ) ):
function add_default_item_ranking_records(){
  // $posts = array();
  // $posts['title'] = __( '[SAMPLE 01] 男性（左）', THEME_NAME );
  // $posts['name']  = __( '太郎', THEME_NAME );
  // $posts['icon']  = SB_DEFAULT_MAN_ICON;
  // $posts['style'] = SBS_STANDARD;
  // $posts['position'] = SBP_LEFT;
  // $posts['iconstyle'] = SBIS_CIRCLE_BORDER;
  // $posts['visible'] = 1;
  // insert_item_ranking_record($posts);
}
endif;

//テーブルの作成
if ( !function_exists( 'create_item_rankings_table' ) ):
function create_item_rankings_table() {
  $add_default_records = false;
  //テーブルが存在しない場合初期データを挿入（テーブル作成時のみ挿入）
  if (!is_item_rankings_table_exist()) {
    $add_default_records = true;
  }
  // SQL文でテーブルを作る
  $sql = "CREATE TABLE `".ITEM_RANKINGS_TABLE_NAME."` (
    id bigint(20) NOT NULL AUTO_INCREMENT,
    date datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
    modified datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
    title varchar(126),
    item_ranking text NOT NULL,
    count bigint(20) DEFAULT 1,
    visible bit(1) DEFAULT 1 NOT NULL,
    PRIMARY KEY (id)
  )";
  $res = create_db_table($sql);

  //初期データの挿入
  if ($res && $add_default_records) {
    //データ挿入処理
    add_default_item_ranking_records();
  }

  set_theme_mod( OP_ITEM_RANKINGS_TABLE_VERSION, ITEM_RANKINGS_TABLE_VERSION );
  return $res;
}
endif;


//テーブルのアップデート
if ( !function_exists( 'update_item_rankings_table' ) ):
function update_item_rankings_table() {
  // オプションに登録されたデータベースのバージョンを取得
  $installed_ver = get_item_rankings_table_version();
  $now_ver = ITEM_RANKINGS_TABLE_VERSION;
  if ( is_update_db_table($installed_ver, $now_ver) ) {
    create_item_rankings_table();
  }
}
endif;


//テーブルのアンインストール
if ( !function_exists( 'uninstall_item_rankings_table' ) ):
function uninstall_item_rankings_table() {
  uninstall_db_table(ITEM_RANKINGS_TABLE_NAME);
  remove_theme_mod(OP_ITEM_RANKINGS_TABLE_VERSION);
}
endif;


//テーブルレコードの取得
if ( !function_exists( 'get_item_rankings' ) ):
function get_item_rankings( $keyword = null, $order_by = null, $limit = null, $offset = null ) {

  $table_name = ITEM_RANKINGS_TABLE_NAME;
  return get_db_table_records($table_name, 'title', $keyword, $order_by, $limit, $offset);
}
endif;

//レコード数の取得
if ( !function_exists( 'get_item_rankings_count' ) ):
function get_item_rankings_count( $keyword = null ) {
  $table_name = ITEM_RANKINGS_TABLE_NAME;
  return get_db_table_record_count_with_keyword($table_name, 'title', $keyword);
}
endif;


//テーブルレコードの取得
if ( !function_exists( 'get_item_ranking' ) ):
function get_item_ranking( $id ) {
  $table_name = ITEM_RANKINGS_TABLE_NAME;
  return cocoon_ranking_backport_record($id, get_db_table_record( $table_name, $id ));
}
endif;

// 復元できないオブジェクトや入れ子の未知項目には触れず、商品直下の文字列だけのスラッシュ解除
function cocoon_ranking_unslash_item($item) {
  if (!is_array($item)) return $item;
  foreach ($item as $field => $value) {
    if (is_string($value)) $item[$field] = stripslashes($value);
  }
  return $item;
}

// 公開表示と編集用の原本に共通の復元処理
function cocoon_ranking_backport_record($id, $record) {
  if ($record) {
    $record->title = isset($record->title) ? stripslashes_deep($record->title) : '';
    $items = !empty($record->item_ranking) ? maybe_unserialize($record->item_ranking) : array();
    $record->item_ranking = is_array($items) ? array_map('cocoon_ranking_unslash_item', $items) : array();
    $record->count = !empty($record->count) ? $record->count : 1;
    $record->visible = !empty($record->visible) ? $record->visible : 0;
  }

  // フィルターフックでレコードを外部から加工可能にする
  $record = apply_filters('cocoon_get_item_ranking', $record, $id);

  return $record;
}

//テーブルのレコードが空か
if ( !function_exists( 'is_item_rankings_record_empty' ) ):
function is_item_rankings_record_empty(){
  $table_name = ITEM_RANKINGS_TABLE_NAME;
  return is_db_table_record_empty($table_name);
}
endif;

//関数テキストレコードの削除
if ( !function_exists( 'delete_item_ranking' ) ):
function delete_item_ranking( $id ) {
  $table_name = ITEM_RANKINGS_TABLE_NAME;
  return delete_db_table_record( $table_name, $id );
}
endif;

//レーティングスタータグの取得
if ( !function_exists( 'get_rating_star_tag' ) ):
function get_rating_star_tag($rate, $max = 5, $number = false, $color = null){
  $rate = floatval($rate);
  $rate = floor($rate * 10) / 10;
  $max = intval($max);
  //数字じゃない場合
  if (!is_numeric($rate) || !is_numeric($max)) {
    return $rate;
  }
  //レーティングが100より多い場合は多すぎるので処理しない
  if ($rate > 100 && $max > 100) {
    return $rate;
  }
  $style = null;
  if ($color) {
    $style = ' style="color: '.$color.';"';
  }

  $tag = '<span class="rating-star">';

  //小数点で分割
  $rates = explode('.', $rate);
  if (!isset($rates[0])) {
    return $rate;
  }
  //小数点以下が5以上かどうか
  if (isset($rates[1])) {
    $has_herf = intval($rates[1]) >= 5;
  } else {
    $has_herf = false;
  }
  if ($has_herf) {
    $before = intval($rates[0]);
    $middle = 1;
    $after = $max - 1 - $before;
  } else {
    $before = intval($rate);
    $middle = 0;
    $after = $max - $before;
    //3.2とかの場合は小数点以下を切り捨てる
    //$rate = floor(floatval($rate));
  }
  //スターの出力
  for ($j=1; $j <= $before; $j++) {
    $tag .= '<span class="fa fa-star" aria-hidden="true"'.$style.'></span>';
  }
  //半分スターの出力
  for ($j=1; $j <= $middle; $j++) {
    $tag .= '<span class="fa fa-star-half-o" aria-hidden="true"'.$style.'></span>';
  }
  //空スターの出力
  for ($j=1; $j <= $after; $j++) {
    $tag .= '<span class="fa fa-star-o" aria-hidden="true"'.$style.'></span>';
  }

  if ($number) {
    $tag .= '<span class="rating-number">'.sprintf('%.1f', $rate).'</span>';
  }

  $tag .= '</span>';
  return change_fa($tag);
}
endif;

// 旧データの表示に使える項目だけを取り出した、保存内容に影響しない配列
function cocoon_ranking_display_item($item) {
  if (!is_array($item)) return array();

  $display = array();
  $has_content = false;
  foreach (array('name', 'image_tag', 'description', 'detail_url', 'link_url', 'link_tag') as $field) {
    // 配列やオブジェクトを文字列処理に渡さず、数値のゼロを残すための変換
    $value = $item[$field] ?? '';
    $text = is_scalar($value) ? (string) $value : '';
    // 空白だけのURLでリンクタグを隠さないための空欄判定
    $display[$field] = cocoon_ranking_has_text($text) ? $text : '';
    $has_content = $has_content || $display[$field] !== '';
  }
  // 評価なしと星ゼロの区別、異常な数値による大量の星の出力防止
  $rating = $item['rating'] ?? 'none';
  $display['rating'] = is_numeric($rating) && $rating >= 0 && $rating <= 5 ? $rating : 'none';
  return $has_content || $display['rating'] !== 'none' ? $display : array();
}

//HTMLを生成
if ( !function_exists( 'generate_item_ranking_tag' ) ):
function generate_item_ranking_tag($id, $is_first_only = false){
  // 商品内のショートコードが同じランキングに戻った場合だけの再帰防止
  static $rendering = array();
  $key = (int) $id;
  if (isset($rendering[$key])) return;
  $rendering[$key] = true;
  try {
    cocoon_render_ranking_items(get_item_ranking($id), $is_first_only);
  } finally {
    unset($rendering[$key]);
  }
}
endif;

// 表示上限内の商品の描画
function cocoon_render_ranking_items($record, $is_first_only) {
  $items = isset($record->item_ranking) ? $record->item_ranking : array();
  $count = isset($record->count) ? intval($record->count) : 1;
  // 欠番や過大な表示数による空の商品の出力防止
  $ranks = cocoon_ranking_backport_ranks($items, $is_first_only ? min(1, $count) : $count);
  // 順位を詰めず、管理画面の編集対象を変えない公開用の空欄除外
  $display_items = array();
  foreach ($ranks as $rank) {
    $item = cocoon_ranking_display_item($items[$rank]);
    if ($item) $display_items[$rank] = $item;
  }
  ?>
  <?php //アイテムが存在している場合
  if ($display_items): ?>
  <div class="ranking-items no-icon">
  <?php
  foreach ($display_items as $i => $item):

    $name = $item['name'];
    $rating = $item['rating'];
    $image_tag = $item['image_tag'];
    $description = $item['description'];
    $detail_url = $item['detail_url'];
    $link_url = $item['link_url'];
    $link_tag = $item['link_tag'];
    //改行を取り除く
    $name      = preg_replace('/\n/', '', $name);
    $image_tag = preg_replace('/\n/', '', $image_tag);
    $link_tag  = preg_replace('/\n/', '', $link_tag);
    //ショートコード実行用フィルター
    $name        = apply_filters( 'ranking_item_name',        $name                 );
    $image_tag   = apply_filters( 'ranking_item_image_tag',   $image_tag            );
    $description = apply_filters( 'ranking_item_description', wpautop($description) );
    $link_tag    = apply_filters( 'ranking_item_link_tag',    $link_tag             );
    // 旧版で公式URLのゼロより優先されていたリンクタグの維持
    if ($link_url === '0' && $link_tag !== '') $link_url = '';

   ?>

    <div class="ranking-item-<?php echo $i; ?> ranking-item border-element">

      <div class="ranking-item-name">
        <div class="ranking-item-name-crown">
          <?php generate_ranking_crown_tag($i); ?>
        </div>
        <div class="ranking-item-name-text">
          <?php echo $name; ?>
        </div>
      </div>

      <?php //評価が設定されている場合
      if ($rating !== 'none'){
        echo '<div class="ranking-item-rating">';
        echo get_rating_star_tag($rating);
        echo '</div>';
      } ?>

      <?php //continue; ?>

      <div class="ranking-item-img-desc">

        <?php //画像タグ情報があるとき
        if ($image_tag !== ''): ?>
        <div class="ranking-item-image-tag">
          <?php echo $image_tag; ?>
        </div>
        <?php endif ?>

        <div class="ranking-item-description">
          <?php echo $description; ?>
        </div>

      </div><!-- ./ranking-item-img-desc -->

      <?php //ボタン情報があるとき
      if ($detail_url !== '' || $link_url !== '' || $link_tag !== ''): ?>
      <div class="ranking-item-link-buttons">

        <?php //詳細ページURLがあるとき
        if ($detail_url !== ''):
          $target = apply_filters('cocoon_ranking_detail_page_target', '_self' );
        ?>
        <div class="ranking-item-detail">
          <a href="<?php echo esc_attr($detail_url); ?>" target="<?php echo esc_attr($target); ?>"><?php echo apply_filters('cocoon_ranking_detail_page_caption', __( '詳細ページ', THEME_NAME ) )  ?></a>
        </div>
        <?php endif ?>


        <?php //リンク情報があるとき
        if ($link_url !== '' || $link_tag !== ''): ?>
        <div class="ranking-item-link">
          <?php if ($link_url !== ''):
              $target = apply_filters('cocoon_ranking_official_page_target', '_blank' );
            ?>
            <a href="<?php echo esc_attr($link_url); ?>" target="<?php echo esc_attr($target); ?>"><?php echo apply_filters('cocoon_ranking_official_page_caption', __( '公式ページ', THEME_NAME )) ?></a>
          <?php else: ?>
            <?php echo $link_tag; ?>
          <?php endif ?>
        </div>
        <?php endif ?>

      </div><!-- /.ranking-item-link-buttons -->
      <?php endif ?>

    </div><!-- /.ranking-item -->

  <?php endforeach ?>

  </div><!-- /.ranking-items -->
  <?php endif ?>

<?php
}

//ランキングアイテム入力項目が全て空か
if ( !function_exists( 'is_ranking_item_all_empty' ) ):
function is_ranking_item_all_empty($item){
  return !cocoon_ranking_display_item($item);
}
endif;

// 文字列ゼロを残し、空白や不可視の書式文字だけの入力を除く判定
function cocoon_ranking_has_text($value) {
  if (!is_string($value)) return false;
  $text = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  return preg_match('/[^\s\p{Z}\p{Cf}\p{Cc}\x{FE00}-\x{FE0F}]/u', $text) === 1;
}

// HTMLの読み込み時に先頭の改行が一つ消えるtextareaだけの表示用の補正
function cocoon_ranking_escape_textarea($value) {
  $escaped = esc_textarea($value);
  return preg_match('/^[\r\n]/', $escaped) ? "\n" . $escaped : $escaped;
}

// 入力内容だけをコピーできる未保存データの退避欄
function cocoon_ranking_render_input_backup($request) {
  $received = array_intersect_key($request, array_flip(array('title', 'item_ranking', 'count', 'visible')));
  if (!isset($request['cocoon_ranking_form_version']) || ($request['cocoon_ranking_form_complete'] ?? '') === '1') {
    $received += array('visible' => '0');
  }
  echo '<details open><summary>' . esc_html__('今回受信した入力（未保存）', THEME_NAME) . '</summary><p>';
  echo esc_html__('以下の入力を控えて、画面に表示される最新の内容を確認してください。受信できなかった入力は復元できません。', THEME_NAME);
  echo '</p><textarea readonly class="widefat" rows="8">' . esc_textarea(wp_json_encode(wp_unslash($received), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) . '</textarea></details>';
}

// 括弧内の式と乗除算を先にまとめたSVGの長さ（空の単位は倍率や除数）
function cocoon_ranking_svg_expression($value, &$offset, $depth = 0, $priority = 0) {
  // 入力が深く入れ子になった場合の再帰の上限
  if ($depth > 32) return null;
  if (preg_match('/\G(?:calc)?\(\s*/', $value, $match, 0, $offset)) {
    $offset += strlen($match[0]);
    $left = cocoon_ranking_svg_expression($value, $offset, $depth + 1);
    if ($left === null || !preg_match('/\G\s*\)/', $value, $match, 0, $offset)) return null;
    $offset += strlen($match[0]);
  } else {
    if (!preg_match('/\G([+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?)([a-z]+|%)?/', $value, $match, 0, $offset)) return null;
    $offset += strlen($match[0]);
    $unit = $match[2] ?? '';
    $number = (float) $match[1];
    // 画面の大きさに依存しない絶対単位のpxへの換算
    $scale = array('in' => 96, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4, 'q' => 96 / 101.6, 'pt' => 96 / 72, 'pc' => 16);
    if (isset($scale[$unit])) {
      $number *= $scale[$unit];
      $unit = 'px';
    }
    if (!is_finite($number)) return null;
    $left = array($unit => $number);
  }

  // 加減算は両側に空白が必要なため指数の符号とは別の演算子
  while (preg_match('~\G(?:\s+[+-]\s+|\s*[*/]\s*)~', $value, $match, 0, $offset)) {
    $op = trim($match[0]);
    $next = ($op === '+' || $op === '-') ? 1 : 2;
    if ($next <= $priority) break;
    $offset += strlen($match[0]);
    $right = cocoon_ranking_svg_expression($value, $offset, $depth + 1, $next);
    if ($right === null) return null;
    if ($next === 1) {
      // 同じ単位同士の加減算と換算時の丸め誤差の吸収
      if (isset($left['']) !== isset($right[''])) return null;
      foreach ($right as $unit => $number) {
        $before = $left[$unit] ?? 0;
        $after = $op === '+' ? $before + $number : $before - $number;
        if (!is_finite($after)) return null;
        $left[$unit] = abs($after) <= PHP_FLOAT_EPSILON * max(abs($before), abs($number)) * 4 ? 0 : $after;
      }
    } else {
      // 乗算の片側と除算の右側だけに利用できる単位なしの係数
      if ($op === '*' && isset($left[''])) {
        $factor = $left[''];
        $left = $right;
      } else {
        if (!isset($right['']) || ($op === '/' && $right[''] == 0)) return null;
        $factor = $op === '/' ? 1 / $right[''] : $right[''];
      }
      foreach ($left as $unit => $number) {
        $left[$unit] = $number * $factor;
        if (!is_finite($left[$unit])) return null;
      }
    }
  }
  return $left;
}

// SVGの長さを単位ごとにまとめた成分（ゼロは空配列、解釈できない値はnull）
function cocoon_ranking_svg_length_terms($value) {
  $value = strtolower(trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
  if ($value === '') return null;
  // 計算式の外での演算や末尾に余分な文字がある値の除外
  $offset = 0;
  $terms = cocoon_ranking_svg_expression($value, $offset, 0, 2);
  if ($terms === null || $offset !== strlen($value) || $value[0] === '(') return null;
  if (isset($terms[''])) $terms = array('px' => $terms['']);
  return array_filter($terms);
}

// 表示領域に依存する割合と固定長が混在する場合の正の成分の確認
function cocoon_ranking_svg_positive_length($length) {
  $terms = cocoon_ranking_svg_length_terms($length);
  return $terms && max($terms) > 0;
}

// 親から引き継ぐ線の設定と、その要素に指定された属性・インラインスタイルの合成
function cocoon_ranking_svg_stroke($values, $inherited) {
  $properties = array('stroke', 'stroke-width', 'stroke-linecap', 'stroke-opacity');
  $local = array();
  foreach ($properties as $key) {
    if (isset($values[$key])) $local[$key] = $values[$key]['value'];
  }
  // 同じ項目の属性よりも優先されるstyle内の指定
  foreach (explode(';', $values['style']['value'] ?? '') as $declaration) {
    $pair = explode(':', $declaration, 2);
    $key = strtolower(trim($pair[0]));
    if (isset($pair[1]) && in_array($key, $properties, true)) $local[$key] = preg_replace('/\s*!important\s*$/i', '', $pair[1]);
  }
  foreach ($local as $key => $value) {
    $value = strtolower(trim($value));
    if ($value === '' || $value === 'inherit' || $value === 'unset') continue;
    if ($value === 'initial') unset($inherited[$key]);
    else $inherited[$key] = $value;
  }
  return $inherited;
}

// 線色・線幅・不透明度と、省略時の座標ゼロを含めた線の始点と終点の比較
function cocoon_ranking_svg_has_line($values, $stroke) {
  if (in_array($stroke['stroke'] ?? 'none', array('none', 'transparent'), true)
    || !cocoon_ranking_svg_positive_length($stroke['stroke-width'] ?? '1')
    || !cocoon_ranking_svg_positive_length($stroke['stroke-opacity'] ?? '1')) return false;
  foreach (array('x', 'y') as $axis) {
    $start = cocoon_ranking_svg_length_terms($values[$axis . '1']['value'] ?? '0');
    $end = cocoon_ranking_svg_length_terms($values[$axis . '2']['value'] ?? '0');
    if ($start !== null && $end !== null && $start != $end) return true;
  }
  // 同じ位置でも丸や四角の端点で描かれる点の保持
  return in_array($stroke['stroke-linecap'] ?? 'butt', array('round', 'square'), true);
}

// 終了タグまでの子要素の取り外しと、入れ子になったリストなどの境界の保護
function cocoon_ranking_close_element(&$stack, &$open, $name, $boundaries = array()) {
  if (empty($open[$name])) return;
  $index = end($open[$name]);
  foreach ($boundaries as $boundary) {
    if (!empty($open[$boundary]) && end($open[$boundary]) > $index) return;
  }
  while (count($stack) > $index) {
    $element = array_pop($stack);
    array_pop($open[$element['name']]);
  }
}

// 画面サイズによらず全候補が対象外になるメディア条件の除外
function cocoon_ranking_picture_source($values) {
  if (!cocoon_ranking_has_text($values['srcset']['value'] ?? '')) return false;
  $media = html_entity_decode($values['media']['value'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
  foreach (explode(',', $media) as $condition) {
    if (!preg_match('/^\s*not\s+all\s*$/iD', $condition)) return true;
  }
  return false;
}

// 表示用の文字や画像、動画、SVGを含む必須欄の判定
function cocoon_ranking_has_content($value) {
  if (strpos($value, '<') === false) return cocoon_ranking_has_text($value);
  $attributes = array(
    'img' => array('src', 'srcset', 'data-src', 'data-srcset'),
    'video' => array('src', 'poster'), 'audio' => array('src'), 'source' => array('src'),
    'iframe' => array('src', 'srcdoc'), 'object' => array('data'), 'embed' => array('src'),
  );
  $svg = array(
    'path' => array('d'), 'use' => array('href', 'xlink:href'), 'image' => array('href', 'xlink:href'),
    'circle' => array('r'), 'ellipse' => array('rx', 'ry'), 'rect' => array('width', 'height'),
    'line' => array('x1', 'y1', 'x2', 'y2'), 'polygon' => array('points'), 'polyline' => array('points'),
  );
  // テンプレートやSVGの定義内にある文字と図形の両方の除外
  $inert = array('template', 'script', 'style', 'title', 'defs', 'symbol', 'metadata', 'desc',
    'clippath', 'mask', 'pattern', 'marker', 'lineargradient', 'radialgradient', 'filter');
  $void = array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr');
  $end_p = array('address', 'article', 'aside', 'blockquote', 'details', 'dialog', 'div', 'dl', 'fieldset',
    'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'hr',
    'main', 'menu', 'nav', 'ol', 'p', 'pre', 'search', 'section', 'table', 'ul', 'li', 'dt', 'dd');
  // 開いているタグごとの位置と、子要素にだけ引き継ぐ表示状態
  $open = array();
  $stack = array(array('name' => '', 'skip' => false, 'svg' => false, 'text' => false, 'stroke' => array()));
  $markup = preg_replace('@<(script|style)\b[^>]*>.*?</\1>@si', '', $value);
  // 属性の引用符に囲まれた「>」を終了位置と誤認しないタグと本文の分割
  $parts = preg_split('~(<!--.*?-->|</?[a-z](?:[^"\'<>]++|"[^"]*"|\'[^\']*\')*+>)~is', $markup, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
  if ($parts === false) return false;
  foreach ($parts as $part) {
    if (!preg_match('/^<(\/?)([a-z][a-z0-9:-]*)(?=\s|\/?>)(.*?)>$/is', $part, $match)) {
      // SVGの文字要素以外とコメントを除いた通常の本文やショートコードの確認
      $parent = end($stack);
      if (!$parent['skip'] && (!$parent['svg'] || $parent['text']) && cocoon_ranking_has_text(wp_strip_all_tags($part))) return true;
      continue;
    }
    $name = strtolower($match[2]);
    if ($match[1] !== '') {
      cocoon_ranking_close_element($stack, $open, $name);
      continue;
    }
    // 次の段落や同じリストの次の項目で省略された終了タグの補完
    if (in_array($name, $end_p, true)) {
      cocoon_ranking_close_element($stack, $open, 'p', array('template', 'button', 'td', 'th'));
    }
    if ($name === 'li') {
      cocoon_ranking_close_element($stack, $open, 'li', array('ul', 'ol', 'menu', 'template'));
    }
    $parent = end($stack);
    $self_closed = substr($part, -2) === '/>';
    $attrs = trim($self_closed ? substr($match[3], 0, -1) : $match[3]);
    // WordPressのバージョンにより大文字のまま返る属性名の小文字への統一
    $values = !$parent['skip'] && $attrs !== '' ? array_change_key_case(wp_kses_hair($attrs, wp_allowed_protocols())) : array();
    // source自体の非表示指定に左右されない、同じpicture直下の画像候補
    if ($name === 'source' && $parent['name'] === 'picture') {
      if (cocoon_ranking_picture_source($values)) $stack[count($stack) - 1]['candidate'] = true;
      continue;
    }
    // SVG自身のhiddenも非表示の意図として扱う必須入力の判定
    $zero_svg = $name === 'svg' && (cocoon_ranking_svg_length_terms($values['width']['value'] ?? '') === array()
      || cocoon_ranking_svg_length_terms($values['height']['value'] ?? '') === array());
    $skip = $parent['skip'] || isset($values['hidden']) || $zero_svg || in_array($name, $inert, true);
    $in_svg = $name === 'svg' || $parent['svg'];
    $stroke = $in_svg && !$skip ? cocoon_ranking_svg_stroke($values, $parent['stroke']) : array();
    if (!$self_closed && !in_array($name, $void, true)) {
      $open[$name][] = count($stack);
      $stack[] = array('name' => $name, 'skip' => $skip, 'svg' => $in_svg,
        'text' => $in_svg && ($name === 'text' || $parent['text']), 'stroke' => $stroke);
    }
    if ($skip) continue;
    if ($name === 'source' && !in_array($parent['name'], array('video', 'audio'), true)) continue;
    // 代替テキストだけのimgを除いた画像候補または画像URLの確認
    if ($name === 'img' && !empty($parent['candidate'])) return true;
    $keys = $attributes[$name] ?? ($in_svg ? ($svg[$name] ?? array()) : array());
    if (!$keys) continue;
    if ($name === 'line') {
      if (cocoon_ranking_svg_has_line($values, $stroke)) return true;
      continue;
    }
    if ($name === 'circle' || $name === 'rect' || $name === 'ellipse') {
      $first = $values[$keys[0]]['value'] ?? '';
      $second = $name === 'circle' ? $first : ($values[$keys[1]]['value'] ?? '');
      // 楕円で片方の半径だけが指定された場合のもう一方への引き継ぎ
      if ($name === 'ellipse') {
        if ($first === '' || $first === 'auto') $first = $second;
        if ($second === '' || $second === 'auto') $second = $first;
      }
      if (cocoon_ranking_svg_positive_length($first) && cocoon_ranking_svg_positive_length($second)) return true;
      continue;
    }
    foreach ($keys as $key) {
      if (cocoon_ranking_has_text($values[$key]['value'] ?? '')) return true;
    }
  }
  return false;
}

// 商品名と説明文の必須入力の確認
if ( !function_exists( 'is_ranking_item_available' ) ):
function is_ranking_item_available($item, $original = null){
  if (!is_array($item)) return false;
  foreach (array('name', 'description') as $field) {
    $value = $item[$field] ?? '';
    if (!is_scalar($value)) return false;
    // 必須欄のない旧データをそのまま再保存する場合の互換性維持
    if ($original !== null && (string) $value === (string) ($original[$field] ?? '')) continue;
    if (!cocoon_ranking_has_content((string) $value)) return false;
  }
  return true;
}
endif;

if ( !function_exists( 'generate_ranking_crown_tag' ) ):
function generate_ranking_crown_tag($ranking_number){
  switch ($ranking_number) {
    case 1:
      echo '<div class="g-crown"><div class="g-crown-circle"></div></div>';
      break;
    case 2:
      echo '<div class="s-crown"><div class="s-crown-circle"></div></div>';
      break;
    case 3:
      echo '<div class="c-crown"><div class="c-crown-circle"></div></div>';
      break;
    default:

      break;
  }
}
endif;

// 保存フォームの送信と区別した商品リンクからの操作
function cocoon_ranking_handle_item_action() {
  $action = $_GET['action'] ?? '';
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !in_array($action, array('move', 'item_delete'), true)
    || !current_user_can('manage_options')) return;

  // 正の整数のIDと、表示時の商品に対応する確認値の検査
  $id = $_GET['id'] ?? '';
  $nonce = $_GET['_wpnonce'] ?? '';
  if (!is_string($id) || (int) $id < 1 || (string) (int) $id !== $id || !is_string($nonce) || $nonce === '') return;

  if ($action === 'move' && is_string($_GET['from'] ?? null) && is_string($_GET['to'] ?? null)) {
    move_ranking_item((int) $id, $_GET['from'], $_GET['to'], $nonce);
  } elseif ($action === 'item_delete' && is_string($_GET['del_no'] ?? null) && $_GET['del_no'] === ($_GET['conf_no'] ?? null)) {
    delete_ranking_item((int) $id, $_GET['del_no'], $nonce);
  }
}

if ( !function_exists( 'redirect_to_ranking_edit_page' ) ):
function redirect_to_ranking_edit_page($id){
  // 操作の再実行を防ぐため、順位や確認値を含まない編集画面への一時転送
  $url = add_query_arg(
    array(
      'page' => 'theme-ranking',
      'action' => 'edit',
      'id' => (int) $id,
    ),
    admin_url('admin.php')
  );
  if (wp_safe_redirect($url)) {
    exit;
  }
}
endif;

// 表示時の原本、操作対象の順位、移動先を結び付けた確認用の値
function cocoon_ranking_backport_action($source, $from, $to) {
  return 'ranking_item_action:' . $source['hash'] . ':' . $from . ':' . $to;
}

// 連番で全件表示中の商品のみを対象とした移動と削除
function cocoon_ranking_backport_change_rank($id, $from, $to, $nonce) {
  if (!is_user_administrator() || (!is_int($from) && !is_string($from))
    || ($to !== null && !is_int($to) && !is_string($to))) return false;
  $source = cocoon_ranking_backport_source($id);
  if (!$source || !$source['reorder'] || !isset($source['ranks'][$from])) return false;
  if ($to !== null && (!isset($source['ranks'][$to]) || (int) $from === (int) $to)) return false;
  // 古い画面の順位や他の商品への操作リンクの拒否
  if ($nonce !== null && (!is_string($nonce) || !wp_verify_nonce($nonce, cocoon_ranking_backport_action($source, $from, $to)))) return false;

  // 表示用のスラッシュ除去を通さない保存済みの文字列と未知フィールドの保持
  $posts = (array) $source['raw'];
  $items = $source['items'];
  if ($to === null) {
    // 末尾の追加欄を除いた画面上の順位順での詰め直し
    $remaining = array();
    foreach ($source['ranks'] as $rank) {
      if ($rank !== (int) $from) $remaining[count($remaining) + 1] = $items[$rank];
    }
    $items = $remaining;
    $posts['count'] = count($items);
  } else {
    $items[$from] = $source['items'][$to];
    $items[$to] = $source['items'][$from];
  }
  $posts['item_ranking'] = $items;
  return cocoon_ranking_backport_write($id, $source, $posts);
}

//ランキングアイテムの移動
if ( !function_exists( 'move_ranking_item' ) ):
function move_ranking_item($id, $from, $to, $nonce = null){
  if ($to !== null && cocoon_ranking_backport_change_rank($id, $from, $to, $nonce)) {
    redirect_to_ranking_edit_page($id);
  }
  return false;
}
endif;

//ランキングアイテムの削除
if ( !function_exists( 'delete_ranking_item' ) ):
function delete_ranking_item($id, $del_no, $nonce = null){
  if (cocoon_ranking_backport_change_rank($id, $del_no, null, $nonce)) {
    redirect_to_ranking_edit_page($id);
  }
  return false;
}
endif;
