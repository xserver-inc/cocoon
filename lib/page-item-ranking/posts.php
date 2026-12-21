<?php //内容の保存
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

$title = cocoon_ranking_has_text($_POST['title'] ?? null) ? $_POST['title'] : null;
$items = isset($_POST['item_ranking']) && is_array($_POST['item_ranking']) ? $_POST['item_ranking'] : null;
$count = isset($_POST['count']) && is_scalar($_POST['count']) ? $_POST['count'] : null;
// 表示範囲の末尾や全順位が欠番の場合のタイトル変更への対応
$existing = isset($_POST['ranking_source_hash'], $_POST['action']) && $_POST['action'] === 'edit';
$result = null;

if ($title !== null &&
    (!empty($items) || $existing) &&
    !empty($count) &&
    !empty($_POST['action'])
   ) {

  //var_dump($_POST);
  if ($_POST['action'] == 'new') {
    $result = null;
    // 新規作成時は末尾以外も含めた全商品の必須欄の確認
    $valid = (int) $count > 0 && (string) (int) $count === (string) $count && isset($items[$count]);
    foreach ($items as $rank => $item) {
      if (is_int($rank) && !is_ranking_item_available(wp_unslash($item))) {
        $valid = false;
        break;
      }
    }
    if ($valid) {
      $result = insert_item_ranking_record($_POST);
    }

    //_v($_POST);
    //_v($result);
    //編集モードに変更
    if ($result) {
      global $wpdb;
      $_GET['action'] = 'edit';
      $_GET['id'] = $wpdb->insert_id;
      generate_notice_message_tag(__( 'ランキングを新規作成しました。', THEME_NAME ));
    } else {
      generate_error_message_tag(__( '「名前」と「説明文」は必須入力項目です。', THEME_NAME ));
      echo '<br>';
      generate_error_message_tag(__( 'ランキングを新規作成できませんでした。', THEME_NAME ));
    }
    //_v($result);
  } else {
    //_v('edit');
    $id = isset($_POST['id']) ? intval($_POST['id']) : '';
    if ($id) {
      $skipped_rank = 0;
      $result = update_item_ranking_record($id, $_POST, $skipped_rank);
      if ($result) {
        // 通常の空欄と区別した入力途中の追加行だけの通知
        if ($skipped_rank) {
          generate_notice_message_tag(sprintf(__( '%d位のアイテムは、「名前」や「説明文」が入力されていないため追加保存は行っていません。', THEME_NAME ), $skipped_rank));
          echo '<br>';
        }
        $_GET['id'] = $id;
        generate_notice_message_tag(__( 'ランキングを更新しました。', THEME_NAME ));
      } else {
        generate_error_message_tag(__( 'ランキングを更新できませんでした。', THEME_NAME ));
      }
    }
  }
} else {
  $message = '';
  if ($title === null) {
    $message .= __( 'タイトルが入力されていません。', THEME_NAME ).'<br>';
  }
  if (empty($items) && !$existing) {
    $message .= __( 'ランキングアイテムが作成されていません。', THEME_NAME ).'<br>';
  }
  if (empty($count)) {
    $message .= __( 'アイテムカウントが設定されていません。', THEME_NAME ).'<br>';
  }
  if (empty($_POST['action'])) {
    $message .= __( '入力内容が不正です。', THEME_NAME ).'<br>';
  }
  generate_error_message_tag($message);
}

// タイトルエラーと更新失敗のどちらでも別タブの最新値に古い入力を重ねないための退避
if ($existing && !$result && current_user_can('manage_options')
  && is_string($_POST['id'] ?? null) && preg_match('/^[1-9][0-9]*$/D', $_POST['id'])
  && $_POST['id'] === ($_GET['id'] ?? '') && $_POST['id'] === (string) (int) $_POST['id']
  && is_string($_POST[HIDDEN_FIELD_NAME] ?? null) && wp_verify_nonce($_POST[HIDDEN_FIELD_NAME], 'item-ranking')
  && is_string($_POST['ranking_source_hash']) && preg_match('/^[a-f0-9]{64}$/D', $_POST['ranking_source_hash'])) {
  $latest = cocoon_ranking_backport_source((int) $_POST['id']);
  $conflict = $latest && !hash_equals($latest['hash'], $_POST['ranking_source_hash']);
  if ($conflict) {
    generate_error_message_tag(__('別の画面でランキングが変更されました。今回の入力は保存していません。最新の内容を確認してください。', THEME_NAME));
  }
  // タイトル未入力で同じ原本に入力欄を復元できる場合を除く更新失敗時の控え
  if ($conflict || $title !== null) cocoon_ranking_render_input_backup($_POST);
}
