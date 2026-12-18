<?php //SEOカスタムフィールドを設置する
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

///////////////////////////////////////
// カスタムボックスの追加
///////////////////////////////////////
add_action('admin_menu', 'add_seo_custom_box');
if ( !function_exists( 'add_seo_custom_box' ) ):
function add_seo_custom_box(){
  //SEOボックス
  add_meta_box( 'singular_seo_settings',__( 'SEO', THEME_NAME ), 'seo_custom_box_view', 'post', 'normal', 'core' );
  add_meta_box( 'singular_seo_settings',__( 'SEO', THEME_NAME ), 'seo_custom_box_view', 'page', 'normal', 'core' );
  //カスタム投稿タイプに登録
  add_meta_box_custom_post_types( 'singular_seo_settings',__( 'SEO', THEME_NAME ), 'seo_custom_box_view', 'custom_post', 'normal', 'core' );
}
endif;

///////////////////////////////////////
// SEO設定
///////////////////////////////////////
//SEO設定の文字カウント
if (is_admin_editor_counter_visible()) {
  add_action( 'admin_head-post-new.php', 'seo_settings_admin_script' );
  add_action( 'admin_head-post.php', 'seo_settings_admin_script' );
  add_action( 'admin_head-page-new.php', 'seo_settings_admin_script' );
  add_action( 'admin_head-page.php', 'seo_settings_admin_script' );
  add_action( 'admin_head-topic-new.php', 'seo_settings_admin_script' );
  add_action( 'admin_head-topic.php', 'seo_settings_admin_script' );
}

if ( !function_exists( 'seo_settings_admin_script' ) ):
function seo_settings_admin_script() {?>
<script type="text/javascript">
jQuery(function($) {
  var label = '<?php echo esc_js( __( '文字数', THEME_NAME ) ); ?>:';

  // 投稿一覧のmb_strlenに合わせた、全角空白や「𠮷」も1文字と数える処理
  function countCharacters(text) {
    return Array.from(text).length;
  }

  // 入力欄とカウンターの対応付け
  function bindCounter(inputSelector, counterSelector) {
    var input = $(inputSelector);
    var counter = $(counterSelector);
    if (!input.length || !counter.length) return;

    // 全削除時の0を含む初期値と入力後の文字数の表示
    function update() {
      counter.text(countCharacters(input.val()));
    }
    input.on('input change', update);
    update();
  }

  bindCounter('#the_page_seo_title', '.seo-title-count');
  bindCounter('#the_page_meta_description', '.meta-description-count');

  // クラシックエディターのタイトル欄の右上に置くカウンター
  if ($('#titlewrap #title').length) {
    $('<div class="str-wp-title-count">').text(label)
      .append('<span class="wp-title-count"></span>').insertAfter('#titlewrap');
    bindCounter('#title', '.wp-title-count');
    return;
  }

  // ブロックエディターの画面切り替えで作り直されるタイトル欄の取得
  if (!document.body.classList.contains('block-editor-page')) return;
  setInterval(function() {
    var canvas = document.querySelector('iframe[name="editor-canvas"]');
    var doc = canvas ? canvas.contentDocument : document;
    var title = doc && doc.querySelector('.editor-post-title');
    if (!title) return;

    // 通常編集でも使われるiframeと端末プレビューの区別
    var select = window.wp?.data?.select;
    var editor = select?.('core/editor');
    var device = editor?.getDeviceType
      ? editor.getDeviceType()
      : select?.('core/edit-post')?.__experimentalGetPreviewDeviceType?.();
    if (device === 'Tablet' || device === 'Mobile') {
      title.removeAttribute('data-title-count');
      return;
    }

    // 見出し形式と旧エディターのテキストエリア形式への対応
    var text = title.tagName === 'H1' ? title.textContent : title.querySelector('textarea')?.value;
    if (text == null) return;

    // 空のタイトルにWordPressが置くプレースホルダー用の不可視文字だけを除外
    if (title.tagName === 'H1' && text === '\uFEFF' && title.querySelector('[data-rich-text-placeholder]')) {
      text = '';
    }
    var count = String(countCharacters(text));
    if (title.dataset.titleCount !== count) {
      title.dataset.titlePrefix = label + ' ';
      title.dataset.titleCount = count;
    }
  }, 500);
});
</script><?php
}
endif;

if ( !function_exists( 'seo_custom_box_view' ) ):
function seo_custom_box_view(){
  // CSRF対策用のnonceフィールドを出力
  wp_nonce_field('cocoon_seo_custom_box', 'cocoon_seo_custom_box_nonce');
  $the_page_seo_title = get_the_page_seo_title();
  $the_page_meta_description = get_the_page_meta_description();
  $the_page_meta_keywords = get_the_page_meta_keywords();
  $the_page_noindex = is_the_page_noindex();
  $the_page_nofollow = is_the_page_nofollow();
  $the_page_canonical_url = get_the_page_canonical_url();

  //タイトル
  $meta_title_count_tag = null;
  if (is_admin_editor_counter_visible()) {
    $meta_title_count_tag = '<span class="str-count">'.__( '文字数', THEME_NAME ).':<span class="seo-title-count">0</span></span>';
  }
  generate_label_tag('the_page_seo_title', __('SEOタイトル', THEME_NAME).$meta_title_count_tag );
  generate_textbox_tag('the_page_seo_title', $the_page_seo_title, __( 'タイトルを入力してください。', THEME_NAME ));
  generate_howto_tag(__( '検索エンジンに表示させたいタイトルを入力してください。記事のタイトルより、こちらに入力したテキストが優先的にタイトルタグ(&lt;title&gt;)に挿入されます。', THEME_NAME ).__( '一般的に日本語の場合は、32文字以内が最適とされています。（※ページやインデックスの見出し部分には「記事のタイトル」が利用されます）', THEME_NAME ), 'the_page_seo_title');


  //メタディスクリプション
  $meta_description_count_tag = null;
  if (is_admin_editor_counter_visible()) {
    $meta_description_count_tag = '<span class="str-count">'.__( '文字数', THEME_NAME ).':<span class="meta-description-count">0</span></span>';
  }
  generate_label_tag('the_page_meta_description', __('メタディスクリプション', THEME_NAME).$meta_description_count_tag  );

  generate_textarea_tag('the_page_meta_description', $the_page_meta_description, __( '記事の説明文を入力してください。', THEME_NAME ), 3, DEFAULT_INPUT_COLS, 'width:100%') ;
  generate_howto_tag(__( '記事の説明を入力してください。日本語では、およそ120文字前後の入力をおすすめします。スマートフォンではそのうちの約50文字が表示されます。こちらに入力したメタディスクリプションはブログカードのスニペット（抜粋文部分）にも利用されます。こちらに入力しない場合は、「抜粋」に入力したものがメタディスクリプションとして挿入されます。', THEME_NAME ), 'the_page_meta_description');

  //メタキーワード
  generate_label_tag('the_page_meta_keywords', __('メタキーワード', THEME_NAME) );
  generate_textbox_tag('the_page_meta_keywords', $the_page_meta_keywords, __( '記事の関連キーワードを半角カンマ区切りで入力してください。', THEME_NAME ));
  generate_howto_tag(__( '記事に関連するキーワードを,（カンマ）区切りで入力してください。入力しない場合は、カテゴリー名などから自動で設定されます。', THEME_NAME ), 'the_page_meta_keywords');

  //noindex
  generate_checkbox_tag('the_page_noindex' , $the_page_noindex, __( 'インデックスしない（noindex）', THEME_NAME ));
  generate_howto_tag(__( 'このページが検索エンジンにインデックスされないようにメタタグを設定します。', THEME_NAME ), 'the_page_noindex');

  //nofollow
  generate_checkbox_tag('the_page_nofollow' , $the_page_nofollow, __('リンクをフォローしない（nofollow）', THEME_NAME));
  generate_howto_tag(__( '検索エンジンがこのページ上のリンクをフォローしないようにメタタグを設定します。', THEME_NAME ), 'the_page_nofollow');

  //canonical
  $canonical_form = get_label_tag('the_page_canonical_url', __( 'canonical', THEME_NAME ));
  $canonical_form .= '<input type="text" style="width:100%" placeholder="'.__( 'canonical URLの入力', THEME_NAME ).'" name="the_page_canonical_url" value="'.$the_page_canonical_url.'" />';
  $canonical_form .= get_howto_tag(__( 'ページ内容が類似もしくは重複しているURLが複数存在する場合に、検索エンジンからのページ評価が分散されないよう、正規のURLがどれなのかを検索エンジンに示すために用いる記述です。コンテンツが重複している場合は、正規ページのURLを入力してください。', THEME_NAME ), 'the_page_canonical_url');
  generate_toggle_area(__( '詳細設定', THEME_NAME ), $canonical_form);
}
endif;

//SEO保存データ
add_action('save_post', 'seo_custom_box_save_data');
if ( !function_exists( 'seo_custom_box_save_data' ) ):
function seo_custom_box_save_data($post_id){
  // nonce検証（CSRF対策）
  if (!isset($_POST['cocoon_seo_custom_box_nonce']) || !wp_verify_nonce($_POST['cocoon_seo_custom_box_nonce'], 'cocoon_seo_custom_box')) return;
  // 自動保存時はスキップ
  if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
  // 投稿の編集権限をチェック
  if (!current_user_can('edit_post', $post_id)) return;
  $id = $post_id;
  //タイトル
  $the_page_seo_title = null;
  if ( isset( $_POST['the_page_seo_title'] ) ){
    $the_page_seo_title = sanitize_text_field($_POST['the_page_seo_title']);
    $the_page_seo_title_key = 'the_page_seo_title';
    add_post_meta($id, $the_page_seo_title_key, $the_page_seo_title, true);
    update_post_meta($id, $the_page_seo_title_key, $the_page_seo_title);
    if (is_migrate_from_simplicity()) {
      add_post_meta($id, 'seo_title', $the_page_seo_title, true);
      update_post_meta($id, 'seo_title', $the_page_seo_title);
    }
  }
  //メタディスクリプション
  $the_page_meta_description = null;
  if ( isset( $_POST['the_page_meta_description'] ) ){
    $the_page_meta_description = sanitize_textarea_field($_POST['the_page_meta_description']);
    $the_page_meta_description_key = 'the_page_meta_description';
    add_post_meta($id, $the_page_meta_description_key, $the_page_meta_description, true);
    update_post_meta($id, $the_page_meta_description_key, $the_page_meta_description);
    if (is_migrate_from_simplicity()) {
      add_post_meta($id, 'meta_description', $the_page_meta_description, true);
      update_post_meta($id, 'meta_description', $the_page_meta_description);
    }
  }
  //メタキーワード
  $the_page_meta_keywords = null;
  if ( isset( $_POST['the_page_meta_keywords'] ) ){
    $the_page_meta_keywords = sanitize_text_field($_POST['the_page_meta_keywords']);
    $the_page_meta_keywords_key = 'the_page_meta_keywords';
    add_post_meta($id, $the_page_meta_keywords_key, $the_page_meta_keywords, true);
    update_post_meta($id, $the_page_meta_keywords_key, $the_page_meta_keywords);
    if (is_migrate_from_simplicity()) {
      add_post_meta($id, 'meta_keywords', $the_page_meta_keywords, true);
      update_post_meta($id, 'meta_keywords', $the_page_meta_keywords);
    }
  }
  //noindex
  $the_page_noindex = !empty($_POST['the_page_noindex']) ? 1 : 0;
  $the_page_noindex_key = 'the_page_noindex';
  add_post_meta($id, $the_page_noindex_key, $the_page_noindex, true);
  update_post_meta($id, $the_page_noindex_key, $the_page_noindex);
  if (is_migrate_from_simplicity()) {
    add_post_meta($id, 'is_noindex', $the_page_noindex, true);
    update_post_meta($id, 'is_noindex', $the_page_noindex);
  }
  //nofollow
  $the_page_nofollow = !empty($_POST['the_page_nofollow']) ? 1 : 0;
  $the_page_nofollow_key = 'the_page_nofollow';
  add_post_meta($id, $the_page_nofollow_key, $the_page_nofollow, true);
  update_post_meta($id, $the_page_nofollow_key, $the_page_nofollow);
  if (is_migrate_from_simplicity()) {
    add_post_meta($id, 'is_nofollow', $the_page_nofollow, true);
    update_post_meta($id, 'is_nofollow', $the_page_nofollow);
  }
  //canonical
  $the_page_canonical_url = null;
  if ( isset( $_POST['the_page_canonical_url'] ) ){
    $the_page_canonical_url = esc_url_raw($_POST['the_page_canonical_url']);
    $the_page_canonical_url_key = 'the_page_canonical_url';
    add_post_meta($id, $the_page_canonical_url_key, $the_page_canonical_url, true);
    update_post_meta($id, $the_page_canonical_url_key, $the_page_canonical_url);
  }
}
endif;


//SEO向けのタイトルを取得
if ( !function_exists( 'get_the_page_seo_title' ) ):
function get_the_page_seo_title($id = null){
  $the_id = $id ? $id : get_the_ID();
  $value = trim(get_post_meta($the_id, 'the_page_seo_title', true));

  if (is_migrate_from_simplicity())
    $value = $value !== '' ? $value : trim(get_post_meta($the_id,'seo_title', true));

  $value = htmlspecialchars($value);

  return apply_filters('the_page_seo_title', $value);
}
endif;


//メタディスクリプションを取得
if ( !function_exists( 'get_the_page_meta_description' ) ):
function get_the_page_meta_description($id = null){
  $the_id = $id ? $id : get_the_ID();
  $value = trim(get_post_meta($the_id, 'the_page_meta_description', true));

  if (is_migrate_from_simplicity())
    $value = $value ? $value : trim(get_post_meta($the_id,'meta_description', true));

  return htmlspecialchars($value);
}
endif;

//メタキーワードを取得
if ( !function_exists( 'get_the_page_meta_keywords' ) ):
function get_the_page_meta_keywords($id = null){
  $the_id = $id ? $id : get_the_ID();
  $value = trim(get_post_meta($the_id, 'the_page_meta_keywords', true));

  if (is_migrate_from_simplicity())
    $value = $value ? $value : trim(get_post_meta($the_id,'meta_keywords', true));

  return htmlspecialchars($value);
}
endif;


//noindexか
if ( !function_exists( 'is_the_page_noindex' ) ):
function is_the_page_noindex($id = null){
  $the_id = $id ? $id : get_the_ID();
  $value = get_post_meta($the_id, 'the_page_noindex', true);

  if (is_migrate_from_simplicity()){
    $simplicity_value = get_post_meta($the_id, 'is_noindex', true) ? 1 : 0;
    $value = $value ? $value : $simplicity_value;
  }

  return $value;
}
endif;


//nofollowか
if ( !function_exists( 'is_the_page_nofollow' ) ):
function is_the_page_nofollow($id = null){
  $the_id = $id ? $id : get_the_ID();
  $value = get_post_meta($the_id, 'the_page_nofollow', true);

  if (is_migrate_from_simplicity()){
    $simplicity_value = get_post_meta($the_id, 'is_nofollow', true) ? 1 : 0;
    $value = $value ? $value : $simplicity_value;
  }

  return $value;
}
endif;

//canonicalを取得
if ( !function_exists( 'get_the_page_canonical_url' ) ):
  function get_the_page_canonical_url($id = null){
    $the_id = $id ? $id : get_the_ID();
    $value = trim(get_post_meta($the_id, 'the_page_canonical_url', true));

    return $value;
  }
  endif;

//投稿のnoindexページIDの取得
if ( !function_exists( 'get_noindex_post_ids' ) ):
function get_noindex_post_ids(){
  return get_postmeta_value_enable_post_ids('the_page_noindex');
}
endif;

//カテゴリーのnoindexページIDの取得
if ( !function_exists( 'get_noindex_category_ids' ) ):
function get_noindex_category_ids(){
  return get_termmeta_value_enable_ids('the_category_noindex');
}
endif;

//タグのnoindexページIDの取得
if ( !function_exists( 'get_noindex_tag_ids' ) ):
function get_noindex_tag_ids(){
  return get_termmeta_value_enable_ids('the_tag_noindex');
}
endif;