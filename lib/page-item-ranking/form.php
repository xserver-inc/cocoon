<?php //ランキングフォーム
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit; ?>

<p><?php _e( 'ランキングを作成します。次のランキングを入力するには保存ボタンを押してください。', THEME_NAME ) ?></p>
<?php //IDがある場合はIDの取得（編集モードの場合）
$id = isset($_GET['id']) ? intval($_GET['id']) : null;
// 編集画面へ転送されずに残った商品操作の失敗通知
if ($id && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && in_array($_GET['action'] ?? '', array('move', 'item_delete'), true)) {
  generate_error_message_tag(__( 'ランキングを更新できませんでした。', THEME_NAME ));
}
 ?>
<?php if ($id): ?>
  <p class="preview-label" style="max-width: 1000px;"><?php _e( 'プレビュー', THEME_NAME ) ?></p>
  <div class="demo" style="width: 1000px; max-width: 100%; box-sizing: border-box; height: 460px; overflow: auto; margin-bottom: 2em; resize: both;">
        <?php
        ob_start();
        generate_item_ranking_tag($id);
        $tag = change_fa(ob_get_clean());
        echo $tag; ?>
  </div>
<?php endif ?>



<style>
  /* 狭い画面での評価ボタンとラベルの組ごとの折り返し */
  #ranking-items .ranking-item-rating ul { flex-wrap: wrap; }
  #ranking-items .ranking-item-rating li { white-space: nowrap; }
</style>
<form name="form1" id="ranking-items" method="post" action="">
  <?php

  // 共通の入力欄でのタグ除去と文字参照の変換からの保護
  $ranking_input = static function ($value) {
    return wp_slash(esc_attr(str_replace('&', '&#038;', (string) $value)));
  };
  $reorder = false;
  $append = 1;
  $ranks = array();
  if ($id) {
    $action = 'edit';

    // 入力欄と競合判定用のハッシュに共通する一度の読み取り
    $source = cocoon_ranking_backport_source($id);
    if (!$source) {
      generate_error_message_tag(__( 'ランキングを更新できませんでした。', THEME_NAME ));
      echo '</form>';
      return;
    }
    $ranks = $source['ranks'];
    $append = $source['append'];
    $reorder = $source['reorder'];
    $record = cocoon_ranking_backport_record($id, clone $source['raw']);
    $title = $record->title;
    $items = $record->item_ranking;
    $count = $append ?: max(1, (int) $record->count);
    echo '<input type="hidden" name="ranking_source_hash" value="' . esc_attr($source['hash']) . '">';
    //var_dump($record);
    $visible = $record->visible;
    // 同じ原本と送信者を確認できたタイトルエラーのときだけの入力復元
    if (($_POST['action'] ?? '') === 'edit' && ($_POST['id'] ?? '') === (string) $id
      && is_string($_POST['title'] ?? null) && !cocoon_ranking_has_text($_POST['title'])
      && (is_array($_POST['item_ranking'] ?? null) || (!$ranks && !$append && !array_key_exists('item_ranking', $_POST)))
      && is_string($_POST[HIDDEN_FIELD_NAME] ?? null) && wp_verify_nonce($_POST[HIDDEN_FIELD_NAME], 'item-ranking')
      && ($_POST['ranking_source_hash'] ?? '') === $source['hash']) {
      $title = wp_unslash($_POST['title']);
      $visible = ($_POST['visible'] ?? '0') === '1';
      // 編集可能な入力欄と追加欄に限った文字列の復元
      foreach (array_merge($ranks, $append ? array($append) : array()) as $rank) {
        $row = $_POST['item_ranking'][$rank] ?? null;
        if (!is_array($row)) continue;
        $values = array_intersect_key($row, $source['fields']);
        $items[$rank] = wp_unslash(array_filter($values, 'is_string')) + ($items[$rank] ?? array());
      }
    }
    //_v($items);
  // _v($action);
  // _v($count);
    //var_dump($record);


  } else {
    $action = 'new';
    $id = '';
    // 初回表示とエラー後の再表示の区別、表示用の値だけのスラッシュ解除
    $retry = isset($_POST['action']) && $_POST['action'] === 'new';
    $title = $retry && is_string($_POST['title'] ?? null) ? wp_unslash($_POST['title']) : '';
    $items = $retry && is_array($_POST['item_ranking'] ?? null) ? wp_unslash($_POST['item_ranking']) : array();
    $count = 1;
    $visible = !$retry || ($_POST['visible'] ?? '0') === '1';
  }
  ?>


<div class="postbox">
  <div class="inside">

  <div class="ranking-title">
    <?php
    echo '<h2>';
    generate_label_tag('title', __('タイトル', THEME_NAME).' '.__('（※必須）', THEME_NAME) );
    echo '</h2>';
    generate_textbox_tag('title', $ranking_input($title),  __('タイトルを入力',THEME_NAME ));
    generate_tips_tag(__( 'ランキングを識別するためのタイトルを入力してください。', THEME_NAME ));
    echo '<br>';

    //TinyMCE表示
    generate_checkbox_tag('visible' , $visible, __( 'エディターのリストに表示する', THEME_NAME ));
    generate_tips_tag(__( 'エディターのドロップダウンリストに表示しなくて良い場合は、無効にしてください。', THEME_NAME ));
    echo '<br>';

    submit_button(__( '保存', THEME_NAME ));
    echo '<br>';
    ?>
  </div>

  <?php
  // var_dump('$count:'.$count);
  // var_dump('$action:'.$action);
  // var_dump('$id:'.$id);
  // 保存時と同じ実在順位と追加欄だけの表示
  if ($append) $ranks[] = $append;
  foreach ($ranks as $i):

    //var_dump($i);
    //$index = $i - 1;
    $name = $ranking_input($items[$i]['name'] ?? '');
    $rating = $items[$i]['rating'] ?? 'none';
    $image_tag = cocoon_ranking_escape_textarea($items[$i]['image_tag'] ?? '');
    $description = cocoon_ranking_escape_textarea($items[$i]['description'] ?? '');
    $detail_url = $ranking_input($items[$i]['detail_url'] ?? '');
    $link_url = $ranking_input($items[$i]['link_url'] ?? '');
    $link_tag = cocoon_ranking_escape_textarea($items[$i]['link_tag'] ?? '');
    $submit_text = ($i === $append) ? __( '追加', THEME_NAME ) : __( '変更を保存', THEME_NAME );

    //var_dump($items);
   ?>

    <div class="ranking-item demo">
      <div class="ranking-item-name">
        <div class="ranking-item-name-crown">
          <?php generate_ranking_crown_tag($i); ?>
        </div>
        <div class="ranking-item-name-text">
        <?php
        //generate_label_tag('', __('名前：', THEME_NAME) );
        generate_textbox_tag('item_ranking['.$i.'][name]', $name,  __('商品名等、見出しとなる名前を入力してください（※必須）',THEME_NAME ));
        generate_tips_tag(__( '項目の名前です。タグ・ショートコード入力も可能です。', THEME_NAME ));
         ?>
        </div>

      </div>
      <div class="ranking-item-rating">
      <label style="float:left;"><?php _e('評価：', THEME_NAME); ?></label>
        <?php
        $options = array(
          'none' => __( 'なし', THEME_NAME ),
          '0.0'    => __( '0',    THEME_NAME ),
          '0.5'  => __( '0.5',  THEME_NAME ),
          '1.0'    => __( '1',    THEME_NAME ),
          '1.5'  => __( '1.5',  THEME_NAME ),
          '2.0'    => __( '2',    THEME_NAME ),
          '2.5'  => __( '2.5',  THEME_NAME ),
          '3.0'    => __( '3',    THEME_NAME ),
          '3.5'  => __( '3.5',  THEME_NAME ),
          '4.0'    => __( '4',    THEME_NAME ),
          '4.5'  => __( '4.5',  THEME_NAME ),
          '5.0'    => __( '5',    THEME_NAME ),
        );
        //_v($rating);
        generate_radiobox_tag('item_ranking['.$i.'][rating]', $options, $rating);
        generate_tips_tag(__( '商品等を星の数で評価します。「なし」を選択した場合は表示されません。', THEME_NAME ));
        ?>
      </div>
      <div class="ranking-item-img-desc">
        <div class="ranking-item-image-tag">
          <?php
          generate_label_tag('', __('画像・バナータグ', THEME_NAME) );
          echo '<br>';
          generate_textarea_tag('item_ranking['.$i.'][image_tag]', $image_tag, __( '商品画像、もしくはバナーのタグを入力してください。ショートコード入力も可能です。', THEME_NAME ), 5) ;
          generate_tips_tag(__( 'イメージ画像のタグを入力してください。※入力していない場合は表示されません。', THEME_NAME ));
          ?>
        </div>
        <div class="ranking-item-description">
          <?php
          generate_label_tag('', __('説明文（※必須）', THEME_NAME) );
          echo '<br>';
          generate_textarea_tag('item_ranking['.$i.'][description]', $description,  __( '商品等の説明文を入力してください。', THEME_NAME ), 5);
          generate_tips_tag(__( '紹介文を入力してください。タグ・ショートコード入力も可能です。', THEME_NAME ));
           ?>
        </div>
      </div>
      <div class="ranking-item-link-buttons">
        <div class="ranking-item-detail-url">
          <?php
          generate_label_tag('', __('詳細ページURL', THEME_NAME) );
          echo '<br>';
          generate_textbox_tag('item_ranking['.$i.'][detail_url]', $detail_url,  __('http://',THEME_NAME ));
          generate_tips_tag(__( '詳細ページへリンクするためのURLを入力してください。', THEME_NAME ));
          ?>
        </div>
        <div class="ranking-item-link-tag">
          <?php
          generate_label_tag('', __('公式ページURL', THEME_NAME) );
          echo '<br>';
          generate_textbox_tag('item_ranking['.$i.'][link_url]', $link_url,  __('http://',THEME_NAME ));
          generate_tips_tag(__( '公式ページ等のURLを入力してください。「リンクタグ」と双方入力されている場合はこちらが優先されます。', THEME_NAME ));

          $style = $link_tag ? ' style="display: block;"' : '';
          echo '<span class="toggle"><span class="toggle-link">'.__( 'タグで入力', THEME_NAME ).'</span><div class="toggle-content"'.$style.'>';

          generate_label_tag('', __('リンクタグ', THEME_NAME) );
          echo '<br>';
          generate_textarea_tag('item_ranking['.$i.'][link_tag]', $link_tag, __( '公式ページ等のリンク（アフィリエイト）タグを入力してください。', THEME_NAME ), 3) ;
          generate_tips_tag(__( 'アフィリエイトタグを直接入力する場合。タグ変更が無効なASP用設定です。ショートコードも入力できます。', THEME_NAME ));

          echo '</div></span>'
          ?>
        </div>
      </div>
      <div class="opration-area">
        <div class="opration-submit">
          <?php submit_button($submit_text); ?>
        </div>

        <div class="opration-menu-links">
          <?php //アイテム移動リンク
          //最後尾（$i == $count）のような未入力枠には移動リンクを表示しない
          if ($reorder && $i < $count): ?>

            <?php //「上に移動」リンク：1番目以外に表示
            if ($i > 1):
              // nonce付きURL生成（上移動用）
              $move_up_url = wp_nonce_url(add_query_arg(
                array(
                  'action' => 'move',
                  'id' => $id,
                  'from' => $i,
                  'to' => $i - 1,
                )
              ), cocoon_ranking_backport_action($source, $i, $i - 1));
             ?>
              <a href="<?php echo esc_url($move_up_url); ?>"><?php _e( 'アイテムを上に移動', THEME_NAME ) ?></a>
            <?php endif ?>

            <?php //「下に移動」リンク：最後尾のアイテム（$count - 1）以外に表示
            if ($i < ($count - 1)):
              // nonce付きURL生成（下移動用）
              $move_down_url = wp_nonce_url(add_query_arg(
                array(
                  'action' => 'move',
                  'id' => $id,
                  'from' => $i,
                  'to' => $i + 1,
                )
              ), cocoon_ranking_backport_action($source, $i, $i + 1));
             ?>
              <a href="<?php echo esc_url($move_down_url); ?>"><?php _e( 'アイテムを下に移動', THEME_NAME ) ?></a>
            <?php endif ?>
          <?php endif ?>
          <?php //削除リンク
          //最後は削除しないための判別
          $is_delete_link_visible = $reorder && ($i != $count);
          if ($is_delete_link_visible):
            // nonce付きURL生成（削除用）
            $delete_url = wp_nonce_url(add_query_arg(
              array(
                'action' => 'item_delete',
                'id' => $id,
                'del_no' => $i,
                'conf_no' => $i,
              )
            ), cocoon_ranking_backport_action($source, $i, null)); ?>
            <a href="<?php echo esc_url($delete_url); ?>" onclick="if(!confirm(<?php echo esc_attr( wp_json_encode( __( '本当に削除してもいいですか？', THEME_NAME ) ) ); ?>))return false"><?php _e( '削除', THEME_NAME ) ?></a>
          <?php endif ?>
        </div>

      </div>

    </div>

  <?php endforeach ?>

  <input type="hidden" name="count" value="<?php echo esc_attr($count); ?>">
  <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">
  <input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
  <input type="hidden" name="<?php echo HIDDEN_FIELD_NAME; ?>" value="<?php echo wp_create_nonce('item-ranking');?>">

  </div>
</div>
</form>
