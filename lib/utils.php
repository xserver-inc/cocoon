<?php //汎用関数
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

//カテゴリーラベルのスタイルタグ属性を取得
if ( !function_exists( 'get_category_label_style_attr' ) ):
function get_category_label_style_attr($cat_id){
  $color = get_category_color($cat_id);
  if ($color) {
   return ' style="background-color: '.$color.';border-color: '.$color.';"';
  }
}
endif;


//リンクのないカテゴリーの取得（複数）
if ( !function_exists( 'get_the_nolink_categories' ) ) :
function get_the_nolink_categories() {
  $categories = null;
  $post_id = get_the_ID();
  $terms = null;

  // 現在の投稿タイプを取得
  $post_type = get_post_type($post_id);

  // 通常投稿の場合、カテゴリーを取得
  if ($post_type === 'post') {
    // 投稿に関連付けられたカテゴリーを取得
    $taxonomy = 'category';
    $taxonomy_obj = get_taxonomy($taxonomy);

    if ($taxonomy_obj && !$taxonomy_obj->hierarchical) {
      return $categories;
    }

    $terms = get_the_terms($post_id, $taxonomy);

  } else {
    // カスタム投稿の場合、階層型タクソノミーを取得
    $taxonomies = get_object_taxonomies($post_type, 'objects');
    $taxonomy = null;

    // カスタムタクソノミーを取得（階層型のみ）
    foreach ($taxonomies as $tax) {
      if ($tax->hierarchical) {
        $taxonomy = $tax->name;
        break;
      }
    }

    // タクソノミーが見つかった場合
    if ($taxonomy) {
      $terms = get_the_terms($post_id, $taxonomy);
    }
  }

  if (isset($terms) && $terms && !is_wp_error($terms)) {
    // ターム名をA-Zにソート
    usort($terms, function($a, $b) {
      return strcmp($a->name, $b->name);
    });

    foreach ($terms as $term) {
      $id = $term->term_id;
      $classes = array(
        'entry-category',
        'cat-label-' . $id,
      );
      $classes = apply_filters('nolink_category_label_classes', $classes, $term);
      $implode_class = implode(' ', $classes);
      $categories .= '<span class="' . $implode_class . '">' . $term->name . '</span>';
    }
  }

  return $categories;
}
endif;


//リンクのないカテゴリーの出力（複数）
if ( !function_exists( 'the_nolink_categories' ) ):
function the_nolink_categories(){
  echo get_the_nolink_categories();
}
endif;



// カテゴリーリンクの取得
if ( !function_exists( 'get_the_category_links' ) ):
function get_the_category_links(){
  $categories = null;
  $category_list = get_the_category();

  if (is_array($category_list)) {
    // メインカテゴリーの先頭への移動
    $main_cat_id = get_the_page_main_category();

    if ($main_cat_id && in_category($main_cat_id)) {
      foreach ($category_list as $key => $category) {
        if ($category->cat_ID == $main_cat_id) {
          unset($category_list[$key]);
          array_unshift($category_list, $category);
          break;
        }
      }
    }

    // カテゴリーリンクを生成
    foreach($category_list as $category){
      $style = null;
      $categories .= '<a class="cat-link cat-link-'.$category->cat_ID.'" href="'.get_category_link( $category->cat_ID ).'"'.$style.'><span class="fa fa-folder cat-icon tax-icon" aria-hidden="true"></span>'.$category->cat_name.'</a>';
    }
  }

  return $categories;
}
endif;


//カテゴリリンクの出力
if ( !function_exists( 'the_category_links' ) ):
function the_category_links(){
  echo get_the_category_links();
}
endif;

// カードラベルと前後記事ナビで共用するカテゴリーの選択
if ( !function_exists( 'get_category_for_label' ) ):
function get_category_for_label($id = null){
  // 投稿オブジェクトから対象記事IDへの統一
  if ($id instanceof WP_Post) {
    $id = $id->ID;
  }

  if ($id) {
    $categories = get_the_category($id);
  } else {
    $categories = get_the_category();
  }

  // 所属が確認できるメインカテゴリーの優先
  $category = isset($categories[0]) ? $categories[0] : null;
  $main_cat_id = get_the_page_main_category($id);
  if ($main_cat_id && in_category($main_cat_id, $id)) {
    $category = get_category($main_cat_id);
  }

  // 既存の選択フィルターへの対象記事IDの追加
  $post_id = $id ? $id : get_the_ID();
  return apply_filters('get_the_nolink_category', $category, $categories, $post_id);
}
endif;


// リンクのないカテゴリーラベルの取得
if ( !function_exists( 'get_the_nolink_category' ) ):
function get_the_nolink_category($id = null, $is_visible = true){
  if (!$is_visible) {
    return;
  }

  $category = get_category_for_label($id);
  if (isset($category->cat_ID) && isset($category->cat_name)) {
    return '<span class="cat-label cat-label-'.$category->cat_ID.'">'.$category->cat_name.'</span>';
  }
}
endif;

add_filter('get_the_nolink_category', function($category, $categories, $post_id = null) {
  $post_id = $post_id ? $post_id : get_the_ID();
  $post_type = get_post_type($post_id);

  // カスタム投稿に関連する分類の取得
  if ($post_type && $post_type !== 'post') {
    $taxonomies = get_object_taxonomies($post_type);

    // 階層型の分類への絞り込み
    $hierarchical_taxonomies = array_filter($taxonomies, 'is_taxonomy_hierarchical');

    // 階層型の分類がない場合の既存結果の維持
    if (empty($hierarchical_taxonomies)) {
      return $category;
    }

    // 対象記事のメインタームの取得
    $main_cat_id = get_the_page_main_category($post_id);
    if ($main_cat_id) {
      $main_term = get_term($main_cat_id);
      if (!is_wp_error($main_term) && $main_term) {
        $category = (object) array(
          'cat_ID'   => $main_term->term_id,
          'cat_name' => $main_term->name
        );
        return $category;
      }
    }

    // 最初の階層型分類から名前順で選ぶ代替タームの取得
    $args = array(
      'order'   => 'ASC',
      'orderby' => 'name',
    );
    $terms = wp_get_post_terms($post_id, reset($hierarchical_taxonomies), $args);

    if (!empty($terms) && !is_wp_error($terms)) {
      $term = $terms[0];

      // ラベル用カテゴリーの形式への統一
      $category = (object) array(
        'cat_ID'   => $term->term_id,
        'cat_name' => $term->name
      );
    }
  }

  return $category;
}, 10, 3);



//リンクのないカテゴリーの出力
if ( !function_exists( 'the_nolink_category' ) ):
function the_nolink_category($id = null, $is_visible = true){
  $is_visible = apply_filters( 'is_category_label_visible', $is_visible );
  echo get_the_nolink_category($id, $is_visible);
}
endif;


//PR表記小の出力
if ( !function_exists( 'generate_small_pr_label_tag' ) ):
function generate_small_pr_label_tag(){
  if (apply_filters( 'is_small_pr_label_visible', true )) {
    $small_caption = get_pr_label_small_caption();
    if (empty($small_caption)) {
    $small_caption= PR_LABEL_SMALL_CAPTION;
    }
    echo '<span class="pr-label pr-label-s">'.$small_caption.'</span>'; //PR表記出力
  }
}
endif;


//PR表記（大）の出力
if ( !function_exists( 'generate_large_pr_label_tag' ) ):
function generate_large_pr_label_tag(){
  if (apply_filters( 'is_large_pr_label_visible', true )) {
    $large_caption = get_pr_label_large_caption();
    if (empty($large_caption)) {
      $large_caption = PR_LABEL_LARGE_CAPTION;
    }
    echo '<div class="pr-label pr-label-l">'.$large_caption.'</div>'; //PR表記出力
  }
}
endif;


//タグリンクの取得
if ( !function_exists( 'get_the_tag_links' ) ):
function get_the_tag_links(){
  $tags = null;
  $posttags = get_the_tags();
  if ( $posttags ) {
    foreach(get_the_tags() as $tag){
      $tags .= '<a class="tag-link tag-link-'.$tag->term_id.' border-element" href="'.get_tag_link( $tag->term_id ).'"><span class="fa fa-tag tag-icon tax-icon" aria-hidden="true"></span>'.$tag->name.'</a>';
    }
  }
  return $tags;
}
endif;


//タグリンクの出力
if ( !function_exists( 'the_tag_links' ) ):
function the_tag_links(){
  echo get_the_tag_links();
}
endif;

//コメントが許可されているか
if ( !function_exists( 'is_comment_open' ) ):
function is_comment_open(){
  // global $post;
  // if ( isset($post->comment_status) ) {
  //   return $post->comment_status == 'open';
  // }
  // return false;

  // コードの簡略化
  return comments_open();
}
endif;

//コメントが許可されているか（is_comment_openのエイリアス）
if ( !function_exists( 'is_comment_allow' ) ):
function is_comment_allow(){
  return is_comment_open();
}
endif;


//現在のカテゴリーをカンマ区切りテキストで取得する
if ( !function_exists( 'get_category_ids' ) ):
function get_category_ids(){
  if ( is_single() ) {//投稿ページでは全カテゴリー取得
    $categories = get_the_category();
    $category_IDs = array();
    foreach($categories as $category):
      array_push( $category_IDs, $category -> cat_ID);
    endforeach ;
    return $category_IDs;
  } elseif ( is_category() ) {//カテゴリーページではトップカテゴリーのみ取得
    $obj = get_queried_object();
    return array( $obj->cat_ID );
  }
  return null;
}
endif;


//AdSense用のフォーマットに変換
if ( !function_exists( 'to_adsense_format' ) ):
function to_adsense_format($format){
  switch ($format) {
    case AD_FORMAT_SINGLE_RECTANGLE:
      $format = DATA_AD_FORMAT_RECTANGLE;
      break;
    case AD_FORMAT_DABBLE_RECTANGLE:
      $format = DATA_AD_FORMAT_RECTANGLE;
      break;
  }
  return $format;
}
endif;

//フォーマットを指定して広告テンプレートファイル呼び出す
if ( !function_exists( 'get_template_part_with_ad_format' ) ):
function get_template_part_with_ad_format($format = DATA_AD_FORMAT_AUTO, $wrap_class = null, $label_visible = 1, $ad_code = null){
  if (isset($wrap_class)) {
    $wrap_class = ' '.trim($wrap_class).' ad-'.$format;
  }
  if ($label_visible) {
    $wrap_class .= ' ad-label-visible';
  } else {
    $wrap_class .= ' ad-label-invisible';
  }
  //$format変数をテンプレートファイルに渡す
  set_query_var('format', $format);
  //$wrap_class変数をテンプレートファイルに渡す
  set_query_var('wrap_class', $wrap_class);
  //$ad_code変数をテンプレートファイルに渡す
  set_query_var('ad_code', $ad_code);
  //広告テンプレートの呼び出し
  cocoon_template_part('tmp/ad');
}
endif;

//オプション付きのテンプレート呼び出し
if ( !function_exists( 'get_template_part_with_option' ) ):
function get_template_part_with_option($slug, $option = null){
  //$option変数をテンプレートファイルに渡す
  set_query_var('option', $option);
  //広告テンプレートの呼び出し
  cocoon_template_part($slug);
}
endif;

//スキンオプションが存在するか
if ( !function_exists( 'is_skin_option' ) ):
function is_skin_option($name){
  global $_THEME_OPTIONS;
  return isset($_THEME_OPTIONS[$name]);
}
endif;

//スキンオプションの取得
if ( !function_exists( 'get_skin_option' ) ):
function get_skin_option($name){
  global $_THEME_OPTIONS;
  //スキンにより固定値がある場合は採用する
  if (isset($_THEME_OPTIONS[$name])) {
    return $_THEME_OPTIONS[$name];
  }
}
endif;

//スキン制御があるか確認する
if ( !function_exists( 'is_form_skin_option' ) ):
function is_form_skin_option($name, $value = 1){
  global $_FORM_SKIN_OPTIONS;
  $name = str_replace('[]', '', $name);
  if (isset($_FORM_SKIN_OPTIONS[$name]) && is_array($_FORM_SKIN_OPTIONS[$name])) {
    return true;
  }
  //スキンにより固定値がある場合は採用する
  if (isset($_FORM_SKIN_OPTIONS[$name])) {
    return true;
  }
}
endif;

//get_form_skin_option→is_form_skin_optionに関数変更しても互換関係を保つためのエイリアス
if ( !function_exists( 'get_form_skin_option' ) ):
function get_form_skin_option($name, $value = 1){
  return is_form_skin_option($name, $value);
}
endif;

//オプションの値をデータベースに保存する
if ( !function_exists( 'update_theme_option' ) ):
function update_theme_option($option_name){
  $opt_val = isset($_POST[$option_name]) ? $_POST[$option_name] : '';
  set_theme_mod($option_name, $opt_val);
}
endif;

// テーマオプション用：配列データの各要素を再帰的にサニタイズする
if ( !function_exists( 'cocoon_sanitize_option_array' ) ):
function cocoon_sanitize_option_array($array) {
  $sanitized = array();
  foreach ($array as $key => $value) {
    $key = sanitize_text_field($key);
    if (is_array($value)) {
      $sanitized[$key] = cocoon_sanitize_option_array($value);
    } else {
      $sanitized[$key] = sanitize_text_field($value);
    }
  }
  return $sanitized;
}
endif;

//オプションの値をデータベースから取得する
if ( !function_exists( 'get_theme_option' ) ):
function get_theme_option($option_name, $default = null){
  //スキンにより固定値がある場合は採用する
  $skin_option = get_skin_option($option_name);
  if (!is_null($skin_option)) {
    if ($skin_option == '0') {
      $skin_option = 0;
    }
    return $skin_option;
  }

  return get_theme_mod($option_name, $default);
}
endif;

//highlight-jsのCSS URLを取得
if ( !function_exists( 'get_highlight_js_css_url' ) ):
function get_highlight_js_css_url(){
  return get_cocoon_template_directory_uri() . '/plugins/highlight-js/styles/'.get_code_highlight_style().'.css';
}
endif;

//親テーマstyle.cssの読み込み
if ( !function_exists( 'wp_enqueue_style_theme_style' ) ):
function wp_enqueue_style_theme_style(){
  wp_enqueue_style( THEME_NAME.'-style', PARENT_THEME_STYLE_CSS_URL );
}
endif;

//親テーマkeyframes.cssの読み込み
if ( !function_exists( 'wp_enqueue_style_theme_keyframes' ) ):
function wp_enqueue_style_theme_keyframes(){
  if (file_exists(PARENT_THEME_KEYFRAMES_CSS_FILE)) {
    wp_enqueue_style( THEME_NAME.'-keyframes', PARENT_THEME_KEYFRAMES_CSS_URL );
  }
}
endif;

//子テーマstyle.cssの読み込み
if ( !function_exists( 'wp_enqueue_style_theme_child_style' ) ):
function wp_enqueue_style_theme_child_style(){
  if (is_child_theme()) {
    wp_enqueue_style( THEME_NAME.'-child-style', CHILD_THEME_STYLE_CSS_URL );
  }
}
endif;

//子テーマkeyframes.cssの読み込み
if ( !function_exists( 'wp_enqueue_style_theme_child_keyframes' ) ):
function wp_enqueue_style_theme_child_keyframes(){
  if (is_child_theme() && file_exists(CHILD_THEME_KEYFRAMES_CSS_FILE)) {
    wp_enqueue_style( THEME_NAME.'-child-keyframes', CHILD_THEME_KEYFRAMES_CSS_URL );
  }
}
endif;

//スキンスタイルの読み込み
if ( !function_exists( 'wp_enqueue_style_theme_skin_style' ) ):
function wp_enqueue_style_theme_skin_style(){
  if ($skin_url = get_skin_url()) {
    wp_enqueue_style( THEME_NAME.'-skin-style', $skin_url );
  }
}
endif;

//スキンスタイルの読み込み
if ( !function_exists( 'wp_enqueue_style_theme_skin_keyframes' ) ):
function wp_enqueue_style_theme_skin_keyframes(){
  if ($skin_url = get_skin_url()) {
    $skin_keyframes_url = get_theme_skin_keyframes_url();
    //_v($skin_keyframes_url);
    if ($skin_keyframes_url) {
      wp_enqueue_style( THEME_NAME.'-skin-keyframes', $skin_keyframes_url );
    }
  }
}
endif;

//スキンのkeyframes.css URLを取得
if ( !function_exists( 'get_theme_skin_keyframes_url' ) ):
function get_theme_skin_keyframes_url(){
  if ($skin_url = get_skin_url()) {
    $keyframes_url = str_replace('style.css', 'keyframes.css', $skin_url);
    $keyframes_file = url_to_local($keyframes_url);
    if (file_exists($keyframes_file)) {
      return $keyframes_url;
    } else {
      return ;
    }
  } else {
    return ;
  }
}
endif;

//Font Awesomeの読み込み
if ( !function_exists( 'wp_enqueue_style_font_awesome' ) ):
function wp_enqueue_style_font_awesome(){
  wp_enqueue_style( 'font-awesome-style', get_site_icon_font_url() );
  if (is_site_icon_font_font_awesome_5()) {
    wp_enqueue_style( 'font-awesome5-update-style', FONT_AWESOME_5_UPDATE_URL );
  }
}
endif;

//IcoMoonの読み込み
if ( !function_exists( 'wp_enqueue_style_icomoon' ) ):
function wp_enqueue_style_icomoon(){
  wp_enqueue_style( 'icomoon-style', FONT_ICOMOON_URL );
  $inline_css = "
  @font-face {
    font-family: 'icomoon';
    src: url(" . FONT_ICOMOON_WOFF_URL . ") format('woff');
    font-weight: normal;
    font-style: normal;
    font-display: swap;
  }";
  wp_add_inline_style( 'icomoon-style', $inline_css );
}
endif;


//親テーマのjavascript.jsの読み込み
if ( !function_exists( 'wp_enqueue_script_theme_js' ) ):
function wp_enqueue_script_theme_js(){

  wp_enqueue_script( THEME_JS, THEME_JS_URL, array( 'jquery' ), false, true );

  //親テーマのjavascript.jsに設定値を渡す
  $name = apply_filters( 'cocoon_localize_script_options_name', 'cocoon_localize_script_options' );
  $value = apply_filters( 'cocoon_localize_script_options_value', array(
    'is_lazy_load_enable' => is_lazy_load_enable(),
    'is_fixed_mobile_buttons_enable' => is_fixed_mobile_buttons_enable(),
    'is_google_font_lazy_load_enable' => is_google_font_lazy_load_enable() && !is_admin(),
  ) );
  wp_localize_script( THEME_JS, $name, $value );

  // グループブロックリンク化JS
  $group_link_js = get_cocoon_template_directory() . '/js/group-link.js';
  if ( file_exists( $group_link_js ) ) {
    wp_enqueue_script( 'cocoon-group-link', get_cocoon_template_directory_uri() . '/js/group-link.js', array(), filemtime( $group_link_js ), true );
  }

  // // TODO: ファイル読みこみ位置 もしくは HTML側に直接出力など よい方法を考慮
  // wp_enqueue_script( 'set-event-passive', SET_EVENT_PASSIVE_JS_URL, array( ), false, true );
}
endif;

//Lazy Loadの読み込み
//https://apoorv.pro/lozad.js/
//https://qiita.com/yukagil/items/369a9972fd45223677fd
//https://qiita.com/ryo_hisano/items/42f5980720bc832e6e09
if ( !function_exists( 'wp_enqueue_lazy_load' ) ):
function wp_enqueue_lazy_load(){
  if (is_lazy_load_enable() && !is_admin() && !is_login_page()) {
    wp_enqueue_script( 'lazy-load-js', get_cocoon_template_directory_uri() . '/plugins/lozad.js-master/dist/lozad.min.js', array(), false, true );
    $data = 'const observer = lozad(".lozad", {rootMargin: "0px 500px 500px"});observer.observe();';
    wp_add_inline_script( 'lazy-load-js', $data, 'after' ) ;
  }
}
endif;

//スキンのjavascript.jsの読み込み
if ( !function_exists( 'wp_enqueue_script_theme_skin_js' ) ):
function wp_enqueue_script_theme_skin_js(){
  $js_url = get_skin_js_url();
  $js_path = url_to_local($js_url);
  //javascript.jsファイルがスキンフォルダに存在する場合
  if ($js_url && file_exists($js_path)) {
    wp_enqueue_script( THEME_SKIN_JS, $js_url, array( 'jquery', THEME_JS ), false, true );
  }
}
endif;

//子テーマのjavascript.jsの読み込み
if ( !function_exists( 'wp_enqueue_script_theme_child_js' ) ):
function wp_enqueue_script_theme_child_js(){
  // 子テーマに実ファイルがある場合だけの読み込み
  if (is_child_theme() && is_file(get_cocoon_stylesheet_directory() . '/javascript.js')) {
    wp_enqueue_script( THEME_CHILD_JS, THEME_CHILD_JS_URL, array( 'jquery', THEME_JS ), false, true );
  }
}
endif;

//はてなシェアボタンスクリプトの読み込み
if ( !function_exists( 'wp_enqueue_script_hatebu_share_button_js' ) ):
function wp_enqueue_script_hatebu_share_button_js(){
  if ( is_bottom_hatebu_share_button_visible() && is_singular() ){
    wp_enqueue_script( 'st-hatena-js', '//b.st-hatena.com/js/bookmark_button.js', array(), false, true );
  }
}
endif;

//clipboard.jsスクリプトの読み込み
if ( !function_exists( 'wp_enqueue_script_clipboard_js' ) ):
function wp_enqueue_script_clipboard_js(){
  if ( is_singular() && (is_top_copy_share_button_visible() || is_bottom_copy_share_button_visible()) ){
    wp_enqueue_script( 'clipboard-js', get_cocoon_template_directory_uri().'/plugins/clipboard.js-master/dist/clipboard.min.js', array( 'jquery' ), false, true );
    $data = "
    (function($){
      var clipboard = new Clipboard('.copy-button');//clipboardで使う要素を指定
      clipboard.on('success', function(e) {
        $('.copy-info').fadeIn(500).delay(1000).fadeOut(500);

        e.clearSelection();
      });
    })(jQuery);
    ";
    wp_add_inline_script( 'clipboard-js', $data, 'after' ) ;
  }
}
endif;

//ソースコードのハイライト表示に必要なリソースの読み込み
if ( !function_exists( 'wp_enqueue_highlight_js' ) ):
function wp_enqueue_highlight_js(){
  //global $pagenow;
  if ( (is_code_highlight_enable() && is_singular()) || is_admin_php_page() ) {
    if (is_code_highlight_package_light()) {
      $file_name = 'highlight.min.js';
    } else {
      $file_name = 'highlight.all.min.js';
    }
    //ソースコードハイライト表示用のスタイル
    wp_enqueue_style( 'code-highlight-style',  get_highlight_js_css_url() );
    //ソースコードハイライト表示用のライブラリ
    $url = get_cocoon_template_directory_uri() . '/plugins/highlight-js/'.$file_name;
    $url = apply_filters( 'code_highlight_js_url', $url );
    wp_enqueue_script( 'code-highlight-js', $url, array( 'jquery' ), false, true );
    if (is_admin_php_page()) {
      $selector = CODE_HIGHLIGHT_CSS_SELECTOR;
    } else {
      $selector = get_code_highlight_css_selector();
      if ($selector === '') {
        $selector = CODE_HIGHLIGHT_CSS_SELECTOR;
      }
    }

    $data = '
          (function($){
           $("'.$selector.'").each(function(i, block) {
            hljs.highlightBlock(block);
           });
          })(jQuery);
        ';
    wp_add_inline_script( 'code-highlight-js', $data, 'after' ) ;
  }
}
endif;


//Lightboxの読み込み
if ( !function_exists( 'wp_enqueue_lightbox' ) ):
function wp_enqueue_lightbox(){
 if ( ((is_lightbox_effect_enable() && is_lightboxable_page()) || is_admin_php_page()) ) {
    //Lightboxスタイルの呼び出し
    wp_enqueue_style( 'lightbox-style', get_cocoon_template_directory_uri() . '/plugins/lightbox2/dist/css/lightbox.min.css' );
    //Lightboxスクリプトの呼び出し
    wp_enqueue_script( 'lightbox-js', get_cocoon_template_directory_uri() . '/plugins/lightbox2/dist/js/lightbox.min.js', array( 'jquery' ), false, true  );

    $data = '
            (function($){
              lightbox.option({
                "disableScrolling": true
              });
            })(jQuery);
          ';
    wp_add_inline_script('lightbox-js', $data);
  }
}
endif;

//lityの読み込み
if ( !function_exists( 'wp_enqueue_lity' ) ):
function wp_enqueue_lity(){
 if ( ((is_lity_effect_enable() && is_lightboxable_page()) || is_admin_php_page()) ) {
    //lityスタイルの呼び出し
    wp_enqueue_style( 'lity-style', get_cocoon_template_directory_uri() . '/plugins/lity/dist/lity.min.css' );
    //lityスクリプトの呼び出し
    wp_enqueue_script( 'lity-js', get_cocoon_template_directory_uri() . '/plugins/lity/dist/lity.min.js', array( 'jquery' ), false, true  );
  }
}
endif;


//baguetteboxの読み込み
if ( !function_exists( 'wp_enqueue_baguettebox' ) ):
function wp_enqueue_baguettebox(){
 if ( ((is_baguettebox_effect_enable() && is_lightboxable_page()) || is_admin_php_page()) ) {
    //baguetteboxスタイルの呼び出し
    wp_enqueue_style( 'baguettebox-style', get_cocoon_template_directory_uri() . '/plugins/baguettebox/dist/baguetteBox.min.css' );
    //baguetteboxスクリプトの呼び出し
    wp_enqueue_script( 'baguettebox-js', get_cocoon_template_directory_uri() . '/plugins/baguettebox/dist/baguetteBox.min.js', array( 'jquery' ), false, true  );
    $selector = '.entry-content';
    $data = '
          (function($){
           baguetteBox.run("'.$selector.'");
          })(jQuery);
        ';
    wp_add_inline_script( 'baguettebox-js', $data, 'after' ) ;
  }
}
endif;


//Spotlightの読み込み
if ( !function_exists( 'wp_enqueue_spotlight' ) ):
function wp_enqueue_spotlight(){
 if ( ((is_spotlight_effect_enable() && is_lightboxable_page()) || is_admin_php_page()) ) {
    //spotlightスクリプトの呼び出し
    wp_enqueue_script( 'spotlight-js', get_cocoon_template_directory_uri() . '/plugins/spotlight-master/dist/spotlight.bundle.js', array(), false, true  );
  }
}
endif;


//clingifyの読み込み
if ( !function_exists( 'wp_enqueue_clingify' ) ):
function wp_enqueue_clingify(){
  //グローバルナビ追従が有効な時
  if ( is_header_fixed() ) {
    //clingifyスタイルの呼び出し
    wp_enqueue_style( 'clingify-style', get_cocoon_template_directory_uri() . '/plugins/clingify/clingify.css' );
    //clingifyスクリプトの呼び出し
    wp_enqueue_script( 'clingify-js', get_cocoon_template_directory_uri() . '/plugins/clingify/jquery.clingify.min.js', array( 'jquery' ), false, true  );
    if (is_header_fixed()) {
      $selector = '.header-container';
      $detached_classes = get_additional_header_container_classes();
      $options = null;
      if (is_header_layout_type_center_logo()) {
        $options = '
        detached : function() {
          $(".header-container-in").removeClass().addClass("header-container-in'.$detached_classes.'");
          adjustHeader();
        },
        locked : function() {
          $(".header-container-in").removeClass().addClass("header-container-in hlt-top-menu wrap");
          adjustHeader();
        },
        ';
      }
      $data = '
              (function($){
                function adjustHeader(){
                  $(".js-clingify-placeholder").height($("#header-container").height());
                }

                $("'.$selector.'").clingify({
                  extraClass: "fixed-header-wrapper",
                  breakpointWidth: 834,
                  throttle: 500,
                  '.$options.'
                });
              })(jQuery);
            ';
      wp_add_inline_script( 'clingify-js', $data, 'after' );
    }
  }
}
endif;


//Slickの読み込み
if ( !function_exists( 'wp_enqueue_slick' ) ):
function wp_enqueue_slick(){
  if (is_carousel_visible()) {
    wp_enqueue_style( 'slick-theme-style', get_cocoon_template_directory_uri() . '/plugins/slick/slick-theme.css' );
    //Slickスクリプトの呼び出し
    wp_enqueue_script( 'slick-js', get_cocoon_template_directory_uri() . '/plugins/slick/slick.min.js', array( 'jquery' ), false, true  );
    $autoplay = null;
    if (is_carousel_autoplay_enable()) {
      $autoplay = 'autoplay: true,';
    }
    $data = '
              (function($){
                $(".carousel-content").slick({
                  dots: true,'.
                  $autoplay.
                  'autoplaySpeed: '.strval(intval(get_carousel_autoplay_interval())*1000).',
                  infinite: true,
                  slidesToShow: 6,
                  slidesToScroll: 6,
                  responsive: [
                      {
                        breakpoint: 1241,
                        settings: {
                          slidesToShow: 5,
                          slidesToScroll: 5
                        }
                      },
                      {
                        breakpoint: 1024,
                        settings: {
                          slidesToShow: 4,
                          slidesToScroll: 4
                        }
                      },
                      {
                        breakpoint: 835,
                        settings: {
                          slidesToShow: 3,
                          slidesToScroll: 3
                        }
                      },
                      {
                        breakpoint: 481,
                        settings: {
                          slidesToShow: 2,
                          slidesToScroll: 2
                        }
                      }
                    ]
                });

              })(jQuery);
            ';
    wp_add_inline_script( 'slick-js', $data, 'after' ) ;
  }

}
endif;

//Swiper
if ( !function_exists( 'wp_enqueue_swiper' ) ):
function wp_enqueue_swiper(){
  wp_enqueue_style( 'swiper-style', 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css');
}
endif;

//SlickNav
if ( !function_exists( 'wp_enqueue_slicknav' ) ):
function wp_enqueue_slicknav(){
  if (is_slicknav_visible() || is_admin_php_page()) {
    //wp_enqueue_style( 'slicknav-style', get_cocoon_template_directory_uri() . '/plugins/slicknav/slicknav.css' );
    //SlickNavスクリプトの呼び出し
    wp_enqueue_script( 'slicknav-js', get_cocoon_template_directory_uri() . '/plugins/slicknav/jquery.slicknav.min.js', array( 'jquery' ), false, true  );
    $data = '
              (function($){
                $(".menu-header").slicknav({
                  label: "'.apply_filters('wp_enqueue_slicknav_label', 'MENU').'",
                  parentTag: "div",
                  allowParentLinks: true,
                });
              })(jQuery);
            ';
    wp_add_inline_script( 'slicknav-js', $data, 'after' ) ;

  }
}
endif;


//ScrollHint
if ( !function_exists( 'wp_enqueue_scrollhint' ) ):
function wp_enqueue_scrollhint(){
  if (is_responsive_table_enable() && (is_singular() || (is_category() && !is_paged())|| (is_tag() && !is_paged()))) {
    //ScrollHintスタイルの呼び出し
    wp_enqueue_style( 'scrollhint-style', get_cocoon_template_directory_uri() . '/plugins/scroll-hint-master/css/scroll-hint.css' );
    //ScrollHintスクリプトの呼び出し
    wp_enqueue_script( 'scrollhint-js', get_cocoon_template_directory_uri() . '/plugins/scroll-hint-master/js/scroll-hint.min.js', array( 'jquery' ), false, true  );
    $data = '
          (function($){
            new ScrollHint(".scrollable-table", {
              suggestiveShadow: true,
              i18n: {
                scrollable: "'.__( 'スクロールできます', THEME_NAME ).'"
              }
            });
          })(jQuery);
        ';
    wp_add_inline_script( 'scrollhint-js', $data, 'after' ) ;

  }
}
endif;

//stickyfillの読み込み（IEのposition:sticky;対応用の関数だったが、IEコート終了により削除。ただ独自カスタマイズでエラーとならないようにするために外枠だけ残す：後で消す）
if ( !function_exists( 'wp_enqueue_stickyfill' ) ):
function wp_enqueue_stickyfill(){
}
endif;

//Masonryの読み込み
if ( !function_exists( 'wp_enqueue_jquery_masonry' ) ):
function wp_enqueue_jquery_masonry(){
    if ((is_entry_card_type_tile_card() || is_admin()) && !is_singular()) {
      //wp_deregister_script('jquery-masonry');
      wp_register_script('jquery-masonry', false, array('jquery'), false, true);
      wp_enqueue_script('jquery-masonry');

      $common_code = '
        $(".ect-tile-card").masonry({
          itemSelector: ".entry-card-wrap",
          isAnimated: false
        });
      ';
      $admin_code = null;
      if (1 || is_admin()) {
        $admin_code = '
          $(function(){
            setInterval(function(){'.
              $common_code
            .'},100);
          });
        ';
      }
      //実行コードの記入
      $code = '
        (function($){'.
          $common_code.
          $admin_code
        .'})(jQuery);
            ';
        wp_add_inline_script( 'jquery-masonry', $code, 'after' );
      }

}
endif;

//投稿画面ポスト時の確認ダイアログ
if ( !function_exists( 'wp_enqueue_confirmation_before_publish' ) ):
function wp_enqueue_confirmation_before_publish(){
  if (is_confirmation_before_publish()) {
    $post_text = __( '公開', THEME_NAME );
    $confirm_text = __( '記事を公開してもよろしいですか？', THEME_NAME );
    $data = <<< EOM
window.onload = function() {
  var id = document.getElementById('publish');
  if (id && id.value.indexOf("$post_text", 0) != -1) {
    id.onclick = publish_confirm;
  }
}
function publish_confirm() {
  if (window.confirm("$confirm_text")) {
    return true;
  } else {
    var elements = document.getElementsByTagName('span');
    for (var i = 0; i < elements.length; i++) {
      var element = elements[i];
      if (element.className.indexOf("spinner", 0) != -1) {
        element.classList.remove('spinner');
      }
    }
    document.getElementById('publish').classList.remove('button-primary-disabled');
    document.getElementById('save-post').classList.remove('button-disabled');

      return false;
  }
}
EOM;
    wp_add_inline_script( 'admin-javascript', $data, 'after' ) ;
  }
}
endif;


//Google Fontsの読み込み（Googleフォント以外のサイトフォント含む）
if ( !function_exists( 'wp_enqueue_google_fonts' ) ):
function wp_enqueue_google_fonts(){
  // ローカルフォントの場合は何もしない
  if (is_site_font_family_local()) {
    return ;
  }

  // 管理ページの時はフォントレイジーロードがいうこんな時もCSSで読み込む
  if (is_admin() || !is_google_font_lazy_load_enable()) {
    wp_enqueue_style( 'site-font-'.get_site_font_source(), get_site_font_source_url() );
  }

  if (!is_admin() && is_google_font_lazy_load_enable() && !get_site_font_family_pretendard()) {
    $code = "window.WebFontConfig = {
      google: { families: ['".get_site_font_source_family().get_site_font_source_weight()."'] },
      active: function() {
        sessionStorage.fonts = true;
      }
    };

    (function() {
      var wf = document.createElement('script');
      wf.src = 'https://ajax.googleapis.com/ajax/libs/webfont/1.6.26/webfont.js';
      wf.type = 'text/javascript';
      wf.async = 'true';
      var s = document.getElementsByTagName('script')[0];
      s.parentNode.insertBefore(wf, s);
    })();";
    wp_add_inline_script( THEME_JS, $code, 'after' );
  }
}
endif;


//設定変更CSSを読み込む
if ( !function_exists( 'wp_add_css_custome_to_inline_style' ) ):
function wp_add_css_custome_to_inline_style(){
  ob_start();//バッファリング
  cocoon_template_part('tmp/css-custom');
  $css_custom = ob_get_clean();
  //CSSの縮小化
  $css_custom = minify_css($css_custom);
  //HTMLにインラインでスタイルを書く
  if (get_skin_url()) {
    //スキンがある場合
    $skin_keyframes_url = get_theme_skin_keyframes_url();
    if ($skin_keyframes_url) {
      wp_add_inline_style( THEME_NAME.'-skin-keyframes', $css_custom );
    } else {
      wp_add_inline_style( THEME_NAME.'-skin-style', $css_custom );
    }
  } else {
    //スキンを使用しない場合
    wp_add_inline_style( THEME_NAME.'-style', $css_custom );
  }
}
endif;


//ブログカードラベルの翻訳済み文言をCSS変数として取得
//（ラベル文言はCSSのcontentで描画されるため、翻訳を反映するにはCSS変数の上書きが必要）
if ( !function_exists( 'get_blogcard_label_css_variables' ) ):
function get_blogcard_label_css_variables(){
  //CSS変数の接尾辞 => array( SCSS側のフォールバック文言, 翻訳済み文言 )
  $labels = array(
    'none'           => array( 'ラベルなし', __( 'ラベルなし', THEME_NAME ) ),
    'related'        => array( '関連記事', __( '関連記事', THEME_NAME ) ),
    'reference'      => array( '参考記事', __( '参考記事', THEME_NAME ) ),
    'reference-link' => array( '参考リンク', __( '参考リンク', THEME_NAME ) ),
    'popular'        => array( '人気記事', __( '人気記事', THEME_NAME ) ),
    'pickup'         => array( 'ピックアップ', __( 'ピックアップ', THEME_NAME ) ),
    'check'          => array( 'チェック', __( 'チェック', THEME_NAME ) ),
    'together'       => array( 'あわせて読みたい', __( 'あわせて読みたい', THEME_NAME ) ),
    'detail'         => array( '詳細はこちら', __( '詳細はこちら', THEME_NAME ) ),
    'official'       => array( '公式サイト', __( '公式サイト', THEME_NAME ) ),
    'dl'             => array( 'ダウンロード', __( 'ダウンロード', THEME_NAME ) ),
    'prev'           => array( '前回の記事', __( '前回の記事', THEME_NAME ) ),
    'next'           => array( '続きの記事', __( '続きの記事', THEME_NAME ) ),
  );

  $properties = '';
  foreach ($labels as $suffix => $label) {
    list($default, $translated) = $label;
    //未翻訳の場合はSCSS側のフォールバック値がそのまま使われるため出力しない
    if ($translated === $default) {
      continue;
    }
    $properties .= '--cocoon-bct-'.$suffix.'-text:"'.escape_css_content_string($translated, $default).'";';
  }

  //日本語サイトなど上書きが不要な場合は何も出力しない
  if (!$properties) {
    return '';
  }

  return ':root{'.$properties.'}';
}
endif;


//スキンの疑似要素で使用する翻訳済み文言をCSS変数として取得
if ( !function_exists( 'get_skin_text_css_variables' ) ):
function get_skin_text_css_variables(){
  //CSS変数名 => array( 日本語フォールバック, 翻訳済み文言 )
  $labels = array(
    'ranking'         => array( 'ランキング', __( 'ランキング', THEME_NAME ) ),
    'rating'          => array( '評価：', __( '評価：', THEME_NAME ) ),
    'action'          => array( 'する', __( 'する', THEME_NAME ) ),
    'read-more'       => array( '続きを読む', __( '続きを読む', THEME_NAME ) ),
    'helpful-question'=> array( 'この記事は参考になりましたか？', __( 'この記事は参考になりましたか？', THEME_NAME ) ),
    'previous-article'=> array( '前の記事を読む', __( '前の記事を読む', THEME_NAME ) ),
    'next-article'    => array( '次の記事を読む', __( '次の記事を読む', THEME_NAME ) ),
    'useful-question' => array( 'この記事は役に立ちましたか？', __( 'この記事は役に立ちましたか？', THEME_NAME ) ),
    'control'         => array( 'スキン制御', __( 'スキン制御', THEME_NAME ) ),
  );

  $properties = '';
  foreach ($labels as $name => $label) {
    list($default, $translated) = $label;
    //日本語表示では各スキン側のフォールバック文言を使用する
    if ($translated === $default) {
      continue;
    }
    $properties .= '--cocoon-skin-'.$name.'-text:"'.escape_css_content_string($translated, $default).'";';
  }

  return $properties ? ':root{'.$properties.'}' : '';
}
endif;


//CSSのcontent用文字列をエスケープする
if ( !function_exists( 'escape_css_content_string' ) ):
function escape_css_content_string($text, $fallback = ''){
  // 不正なUTF-8による正規表現の失敗を防ぐため、有効な既定文言または空文字へ置換
  if (1 !== preg_match('//u', $text)) {
    $text = 1 === preg_match('//u', $fallback) ? $fallback : '';
  }
  //style要素からの脱出を防ぐためタグ文字を除去
  $text = str_replace(array('<', '>'), '', $text);
  //改行はCSS文字列リテラルに含められないため空白へ置換
  $text = preg_replace('/[\r\n]+/u', ' ', $text);
  //バックスラッシュとダブルクォートをエスケープ
  return str_replace(array('\\', '"'), array('\\\\', '\\"'), $text);
}
endif;


//投稿を1つランダム取得
if ( !function_exists( 'get_random_posts' ) ):
function get_random_posts($count = 1){
  $count = intval($count);
  $posts = get_posts('numberposts='.$count.'&orderby=rand');
  if ($count == 1) {
    foreach( $posts as $post ) {
      return $post;
    }
  } else {
    return $posts;
  }
}
endif;


//最新の投稿を取得
if ( !function_exists( 'get_latest_posts' ) ):
function get_latest_posts($count = 1){
  $count = intval($count);
  $posts = get_posts('numberposts='.$count);
  if ($count == 1) {
    foreach( $posts as $post ) {
      return $post;
    }
  } else {
    return $posts;
  }
}
endif;


// 通常ナビとモバイルボタンで共通の前後記事の取得
if ( !function_exists( 'get_post_navi_adjacent_post' ) ):
function get_post_navi_adjacent_post($previous){
  $in_same_term = is_post_navi_same_category_enable();
  $post_type = get_post_type();
  // 階層型分類がない場合に使う先頭の分類と、分類未登録時の標準カテゴリー
  $taxonomies = $post_type ? get_object_taxonomies($post_type) : array();
  $taxonomy = $taxonomies[0] ?? 'category';

  // 同一カテゴリーの判定では、タグよりもカテゴリーラベルと同じ最初の階層型分類を優先
  if ($in_same_term && count($taxonomies) > 1) {
    foreach ($taxonomies as $candidate) {
      if (is_taxonomy_hierarchical($candidate)) {
        $taxonomy = $candidate;
        break;
      }
    }
  }

  return get_adjacent_post(
    $in_same_term,
    sanitize_array(get_post_navi_exclude_category_ids()),
    $previous,
    apply_filters('post_navi_taxonomy', $taxonomy)
  );
}
endif;

//更新日の取得（更新日がない場合はnullを返す）
if ( !function_exists( 'get_update_time' ) ):
function get_update_time($format = null, $post_id = null) {
  if (empty($format)) {
    $format = get_site_date_format();
  }
  //タイムスタンプ（Unix時間）で取得して型を揃える（不正な更新日ではfalseが返る）
  $ptime = get_post_timestamp($post_id, 'date');
  $mtime = get_post_timestamp($post_id, 'modified');
  //取得できない（不正値含む）、または投稿日が更新日以降（日付逆転・予約投稿）は更新日なしとする
  if (!$ptime || !$mtime || $ptime >= $mtime) {
    return null;
  }
  //年月日単位で同じ日付の場合も更新日なしとする
  if (wp_date('Ymd', $ptime) === wp_date('Ymd', $mtime)) {
    return null;
  }
  // 文字列 '0' を有効な日付として扱うための戻り値の正規化
  $update_time = wp_date($format, $mtime);
  return $update_time === false || $update_time === '' ? null : $update_time;
}
endif;


//ターゲットに文字列が含まれているか
if ( !function_exists( 'includes_string' ) ):
function includes_string($target, $searchstr){
  if (strpos((string)$target, (string)$searchstr) === false) {
    return false;
  } else {
    return true;
  }
}
endif;

//サイトアドレスが含まれているか
if ( !function_exists( 'includes_site_url' ) ):
function includes_site_url($url){
  //URLにサイトアドレスが含まれている場合
  if (strpos($url, site_url()) === false) {
    return false;
  } else {
    return true;
  }
}
endif;

//ホームアドレスが含まれているか
if ( !function_exists( 'includes_home_url' ) ):
function includes_home_url($url){
  //URLにホームアドレスが含まれていない場合
  if (includes_string($url, home_url())) {
    return true;
  } else {
    return false;
  }
}
endif;

//WordPressインストールフォルダが含まれているか
if ( !function_exists( 'includes_abspath' ) ):
function includes_abspath($local){
  //パスにサイトアドレスが含まれている場合
  if (includes_string($local, ABSPATH)) {
    return true;
  } else {
    return false;
  }
}
endif;

//site_urlに対するフォルダパスが含まれているか
if ( !function_exists( 'includes_site_path' ) ):
function includes_site_path($local){
  return includes_abspath($local);
}
endif;

//ホームパスが含まれているか
if ( !function_exists( 'includes_home_path' ) ):
function includes_home_path($local){
  //URLにホームアドレスが含まれていない場合
  if (!includes_string($local, get_abs_home_path())) {
    return false;
  } else {
    return true;
  }
}
endif;

//内部URLをローカルパスに変更（サイトURLを置換）
if ( !function_exists( 'url_to_local' ) ):
function url_to_local($url){
  //URLにサイトアドレスが含まれていない場合
  if (!includes_site_url($url)) {
    return false;
  }

  $path = str_replace(site_url('/'), ABSPATH, $url);
  $path = str_replace('//', '/', $path);
  $path = str_replace('\\', '/', $path);

  return $path;
}
endif;

//ローカルパスを内部URLに変更（サイトパス[ABSPATH：インストールパス]を置間）
if ( !function_exists( 'local_to_url' ) ):
function local_to_url($local){
  //パスにサイトアドレスが含まれていない場合
  if (!includes_site_path($local)) {
    return false;
  }
  $url = str_replace(ABSPATH, site_url('/'), $local);
  $url = str_replace('\\', '/', $url);

  return $url;
}
endif;

//ローカルパスを内部ホームURLに変更
if ( !function_exists( 'local_to_home_url' ) ):
function local_to_home_url($local){
  //パスにサイトアドレスが含まれていない場合
  if (!includes_home_path($local)) {
    return false;
  }
  $url = str_replace(get_abs_home_path(), home_url('/'), $local);
  $url = str_replace('\\', '/', $url);

  return $url;
}
endif;

//テーマのリソースディレクトリ
if ( !function_exists( 'get_theme_resources_path' ) ):
function get_theme_resources_path(){
  $dir = WP_CONTENT_DIR.'/uploads/'.THEME_NAME.'-resources/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//生成アイキャッチディレクトリ
if ( !function_exists( 'get_theme_featured_images_path' ) ):
function get_theme_featured_images_path(){
  $dir = WP_CONTENT_DIR.'/uploads/'.COCOON_FEATURED_IMAGES_DIR_NAME.'/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//生成SNSディレクトリ
if ( !function_exists( 'get_theme_sns_images_path' ) ):
function get_theme_sns_images_path(){
  $dir = WP_CONTENT_DIR.'/uploads/'.COCOON_SNS_IMAGES_DIR_NAME.'/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//テーマの汎用キャッシュディレクトリ
if ( !function_exists( 'get_theme_cache_path' ) ):
function get_theme_cache_path(){
  $dir = get_theme_resources_path().'cache/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//テーマのブログカードキャッシュディレクトリ
if ( !function_exists( 'get_theme_blog_card_cache_path' ) ):
function get_theme_blog_card_cache_path(){
  $dir = get_theme_resources_path().'blog-card-cache/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//AMPキャッシュディレクトリ
if ( !function_exists( 'get_theme_amp_cache_path' ) ):
function get_theme_amp_cache_path(){
  $dir = get_theme_resources_path().'amp-cache/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//テーマのCSSキャッシュディレクトリ
if ( !function_exists( 'get_theme_css_cache_path' ) ):
function get_theme_css_cache_path(){
  $dir = get_theme_resources_path().'css-cache/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//テーマのPWAキャッシュディレクトリ
if ( !function_exists( 'get_theme_pwa_cache_path' ) ):
function get_theme_pwa_cache_path(){
  $dir = get_theme_resources_path().'pwa-cache/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  return $dir;
}
endif;

//テーマのログディレクトリ
if ( !function_exists( 'get_theme_logs_path' ) ):
function get_theme_logs_path(){
  $dir = get_theme_resources_path().'logs/';
  if (!file_exists($dir)) mkdir($dir, 0777, true);
  protect_theme_directory($dir);
  return $dir;
}
endif;

//ディレクトリへの外部アクセスを遮断するファイルを設置
if ( !function_exists( 'protect_theme_directory' ) ):
function protect_theme_directory($dir){
  $htaccess = $dir.'.htaccess';
  if (!file_exists($htaccess)) {
    //Apache2.2と2.4のどちらでも拒否されるように両方の書式を記述
    @file_put_contents($htaccess, '<IfModule mod_authz_core.c>'.PHP_EOL.'  Require all denied'.PHP_EOL.'</IfModule>'.PHP_EOL.'<IfModule !mod_authz_core.c>'.PHP_EOL.'  Order allow,deny'.PHP_EOL.'  Deny from all'.PHP_EOL.'</IfModule>'.PHP_EOL);
  }
  //.htaccessが効かない環境での一覧表示対策
  $index = $dir.'index.php';
  if (!file_exists($index)) {
    @file_put_contents($index, '<?php // Silence is golden.'.PHP_EOL);
  }
}
endif;

//Amazonログファイル
if ( !function_exists( 'get_theme_amazon_product_error_log_file' ) ):
function get_theme_amazon_product_error_log_file(){
  return get_theme_logs_path().'amazon_product_error.log';
}
endif;

//楽天ログファイル
if ( !function_exists( 'get_theme_rakuten_product_error_log_file' ) ):
function get_theme_rakuten_product_error_log_file(){
  return get_theme_logs_path().'rakuten_product_error.log';
}
endif;

//PWAのマニフェストファイルへのパス
if ( !function_exists( 'get_theme_pwa_manifest_json_file' ) ):
function get_theme_pwa_manifest_json_file(){
  return get_abs_home_path().THEME_NAME.'-manifest.json';
}
endif;

//PWAのマニフェストファイルへのURL
if ( !function_exists( 'get_theme_pwa_manifest_json_url' ) ):
function get_theme_pwa_manifest_json_url(){
  return local_to_home_url(get_theme_pwa_manifest_json_file());
}
endif;

//PWAのサービスワーカーへのパス
if ( !function_exists( 'get_theme_pwa_service_worker_js_file' ) ):
function get_theme_pwa_service_worker_js_file(){
  return get_abs_home_path().THEME_NAME.'-service-worker.js';
}
endif;

//PWAのサービスワーカーへのパス
if ( !function_exists( 'get_theme_pwa_service_worker_js_url' ) ):
function get_theme_pwa_service_worker_js_url(){
  return local_to_home_url(get_theme_pwa_service_worker_js_file());
}
endif;

//テーマのカスタムCSSファイル
if ( !function_exists( 'get_theme_css_cache_file' ) ):
function get_theme_css_cache_file(){
  $file = get_theme_css_cache_path().'css-custom.css';
  //キャッシュファイルが存在しない場合はからのファイルを生成
  if (!file_exists($file)) {
    wp_filesystem_put_contents($file,  '');
  }
  return $file;
}
endif;

//テーマカスタマイザーCSSファイルの書き出し
if ( !function_exists( 'put_theme_css_cache_file' ) ):
function put_theme_css_cache_file(){
  ob_start();
  cocoon_template_part('tmp/css-custom');
  $custum_css = ob_get_clean();
  if ($custum_css) {
    $custum_css_file = get_theme_css_cache_file();
    //エディター用CSSファイルの書き出し
    wp_filesystem_put_contents($custum_css_file, $custum_css);
  }
}
endif;

//テーマのカスタムCSSファイルURL
if ( !function_exists( 'get_theme_css_cache_file_url' ) ):
function get_theme_css_cache_file_url(){
  $url = local_to_url(get_theme_css_cache_file());
  return $url;
}
endif;

//ビジュアルエディターのカスタムカラーパレットCSSファイル
if ( !function_exists( 'get_visual_color_palette_css_cache_file' ) ):
function get_visual_color_palette_css_cache_file(){
  $file = get_theme_css_cache_path().'visual-color-palette.css';
  return $file;
}
endif;

//ビジュアルエディターのカスタムカラーパレットCSSファイルURL
if ( !function_exists( 'get_visual_color_palette_css_cache_url' ) ):
function get_visual_color_palette_css_cache_url(){
  $url = local_to_url(get_visual_color_palette_css_cache_file());
  return $url;
}
endif;

//ブロックエディターのカスタムカラーパレットCSSファイル
if ( !function_exists( 'get_block_color_palette_css_cache_file' ) ):
function get_block_color_palette_css_cache_file(){
  $file = get_theme_css_cache_path().'block-color-palette.css';
  return $file;
}
endif;

//ブロックエディターのカスタムカラーパレットCSSファイルURL
if ( !function_exists( 'get_block_color_palette_css_cache_url' ) ):
function get_block_color_palette_css_cache_url(){
  $url = local_to_url(get_block_color_palette_css_cache_file());
  return $url;
}
endif;

//画像URLから幅と高さを取得する（同サーバー内ファイルURLのみ）
if ( !function_exists( 'get_image_width_and_height' ) ):
function get_image_width_and_height($image_url){

  //相対パスの場合はURLを追加
  if (preg_match('{^/wp-content/uploads/}', $image_url)) {
    $image_url = site_url() . $image_url;
  }

  //URLにサイトアドレスが含まれていない場合
  if (!includes_site_url($image_url)) {
    return false;
  }

  $image_file = url_to_local($image_url);

  if (file_exists($image_file)) {
    $imagesize = getimagesize($image_file);
    if ($imagesize) {
      $res = array();
      $res['width'] = $imagesize[0];
      $res['height'] = $imagesize[1];

      return $res;
    }
  }
}
endif;

//エディターページか
if ( !function_exists( 'is_screen_editor_page' ) ):
function is_screen_editor_page(){
  // 管理画面内でのみ実行
  if (is_admin()) {
    // 現在の画面オブジェクトを取得
    $current_screen = get_current_screen();

    // 画面オブジェクトが取得できた場合
    if ($current_screen) {
      // エディター画面である場合に true を返す
      if (($current_screen->base === 'post') || ($current_screen->base === 'site-editor')) {
          return true;
      }
    }
  }
  // エディター画面ではない場合は false を返す
  return false;
}
endif;

//テーマ設定ページか
if ( !function_exists( 'is_admin_php_page' ) ):
function is_admin_php_page(){
  global $pagenow;
  $is_theme_settings = isset($_GET['page']) && $_GET['page'] == THEME_SETTINGS_PAGE;
  return $pagenow == 'admin.php' && $is_theme_settings;
}
endif;

//投稿新規作成ページ
if ( !function_exists( 'is_admin_post_new_php_page' ) ):
function is_admin_post_new_php_page(){
  global $pagenow;
  return $pagenow == 'post-new.php';
}
endif;

//投稿ページ
if ( !function_exists( 'is_admin_post_php_page' ) ):
function is_admin_post_php_page(){
  global $pagenow;
  return $pagenow == 'post.php';
}
endif;

//テーマ設定テンプレートページか
if ( !function_exists( 'is_admin_theme_func_text_php_page' ) ):
function is_admin_theme_func_text_php_page(){
  global $pagenow;
  $is_func_text = isset($_GET['page']) && $_GET['page'] == 'theme-func-text';
  return $pagenow == 'admin.php' && $is_func_text;
}
endif;

//Jetpackの統計ページか
if ( !function_exists( 'is_admin_jetpack_stats_page' ) ):
function is_admin_jetpack_stats_page(){
  global $pagenow;
  $is_stats_text = isset($_GET['page']) && $_GET['page'] == 'stats';
  return $pagenow == 'admin.php' && $is_stats_text;
}
endif;

//Cocoon設定ページか
if ( !function_exists( 'is_admin_cocoon_settings_page' ) ):
function is_admin_cocoon_settings_page(){
  global $pagenow;
  $is_cocoon_settings = isset($_GET['page']) && $_GET['page'] == 'theme-settings';
  return $pagenow == 'admin.php' && $is_cocoon_settings;
}
endif;

//カテゴリ・タグ・カスタム分類編集ページか
if ( !function_exists( 'is_admin_term_php_page' ) ):
function is_admin_term_php_page(){
  global $pagenow;
  return $pagenow == 'term.php';
}
endif;

//投稿・新規作成ページかどうか
if ( !function_exists( 'is_admin_post_page' ) ):
function is_admin_post_page(){
  return is_admin_post_new_php_page() || is_admin_post_php_page() || is_admin_theme_func_text_php_page() || is_admin_term_php_page();
}
endif;

//ウィジェットページか
if ( !function_exists( 'is_widgets_php_page' ) ):
function is_widgets_php_page(){
  global $pagenow;
  return $pagenow == 'widgets.php';
}
endif;



//サイトのドメインを取得
if ( !function_exists( 'get_the_site_domain' ) ):
function get_the_site_domain(){
  //ドメイン情報を$results[1]に取得する
  if (preg_match( '/https?:\/\/(.+?)\//i', admin_url(), $results )) {
    return $results[1];
  } else {
    return get_domain_name(home_url());
  }
}
endif;



//URLからドメインを取得
if ( !function_exists( 'get_domain_name' ) ):
function get_domain_name($url){
  if (empty($url)) return;
  $host = wp_parse_url($url, PHP_URL_HOST);
  return $host ? $host : null;
}
endif;


//拡張子のみを取得する
if ( !function_exists( 'get_extention' ) ):
function get_extention($filename){
  return preg_replace('/^.*\.([^.]+)$/D', '$1', $filename);
}
endif;


//ファイル名のみを取得する
if ( !function_exists( 'get_basename' ) ):
function get_basename($filename){
  $p = pathinfo($filename);
  return basename ( $filename, ".{$p['extension']}" );
}
endif;

//bbPressがインストールされているか
if ( !function_exists( 'is_bbpress_exist' ) ):
function is_bbpress_exist(){
  return class_exists( 'bbPress' );
}
endif;

//bbPressのページかどうか
if ( !function_exists( 'is_bbpress_page' ) ):
function is_bbpress_page(){
  if (is_bbpress_exist()) {
    if (bbp_is_topic() ||
        bbp_is_forum() ||
        bbp_is_forum_archive() ||
        bbp_is_single_forum() ||
        bbp_is_forum_edit() ||
        bbp_is_single_topic() ||
        bbp_is_topic_archive() ||
        bbp_is_topic_edit() ||
        bbp_is_topic_tag() ||
        bbp_is_topic_tag_edit() ||
        bbp_is_reply()||
        bbp_is_reply_edit() ||
        bbp_is_single_reply() ||
        bbp_is_favorites() ||
        bbp_is_subscriptions()) {
      return true;
    }
  }
}
endif;

//BuddyPressが存在するか
if ( !function_exists( 'is_buddypress_exist' ) ):
function is_buddypress_exist(){
  return class_exists('BuddyPress');
}
endif;

//buddypressのページかどうか
if ( !function_exists( 'is_buddypress_page' ) ):
function is_buddypress_page(){
  if (is_buddypress_exist()) {
    //bp-core-template.phpファイルから
    if (!bp_is_blog_page()
      ) {
      return true;
    }
  }
}
endif;

//wpForoが存在するか
if ( !function_exists( 'is_wpforo_exist' ) ):
function is_wpforo_exist(){
  return function_exists('is_wpforo_page');
}
endif;

//wpforoのページかどうか
if ( !function_exists( 'is_wpforo_plugin_page' ) ):
function is_wpforo_plugin_page($url = ''){
  if (is_wpforo_exist() && !is_admin()) {
    //functions-template.phpファイルから
    if (
        is_wpforo_page($url)
      ) {
      return true;
    }
  }
}
endif;

//スクロール追従領域が有効化
if ( !function_exists( 'is_scrollable_sidebar_enable' ) ):
function is_scrollable_sidebar_enable(){
  return is_active_sidebar('sidebar-scroll');
}
endif;

//bbPress、BuddyPress、wpForo大インストールされているか
if ( !function_exists( 'is_plugin_fourm_exist' ) ):
function is_plugin_fourm_exist(){
  if (
       is_bbpress_exist()
    || is_buddypress_exist()
    || is_wpforo_exist()
  ) {
    return true;
  }
}
endif;

//bbPress、BuddyPress、wpForoフォーラムページかどうか
if ( !function_exists( 'is_plugin_fourm_page' ) ):
function is_plugin_fourm_page(){
  if (
       is_bbpress_page()
    || is_buddypress_page()
    || is_wpforo_plugin_page()
  ) {
    return true;
  }
}
endif;

//スクロール追従領域が有効化
if ( !function_exists( 'is_scrollable_main_enable' ) ):
function is_scrollable_main_enable(){
  return is_active_sidebar('main-scroll');
}
endif;

//ブラウザ情報の取得
//http://web-pixy.com/php-device-browser/
if ( !function_exists( 'get_browser_info' ) ):
function get_browser_info(){

  $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
  $browser_name = $browser_version = $webkit_version = $platform = NULL;
  $is_webkit = false;

  //Browser
  if(preg_match('/Edge/i', $ua)){

    $browser_name = 'Edge';

    if(preg_match('/Edge\/([0-9.]*)/', $ua, $match)){

      $browser_version = $match[1];
    }

  }elseif(preg_match('/(MSIE|Trident)/i', $ua)){

    $browser_name = 'IE';

    if(preg_match('/MSIE\s([0-9.]*)/', $ua, $match)){

      $browser_version = $match[1];

    }elseif(preg_match('/Trident\/7/', $ua, $match)){

      $browser_version = 11;
    }

  }elseif(preg_match('/Presto|OPR|OPiOS/i', $ua)){

    $browser_name = 'Opera';

    if(preg_match('/(Opera|OPR|OPiOS)\/([0-9.]*)/', $ua, $match)) $browser_version = $match[2];

  }elseif(preg_match('/Firefox/i', $ua)){

    $browser_name = 'Firefox';

    if(preg_match('/Firefox\/([0-9.]*)/', $ua, $match)) $browser_version = $match[1];

  }elseif(preg_match('/Chrome|CriOS/i', $ua)){

    $browser_name = 'Chrome';

    if(preg_match('/(Chrome|CriOS)\/([0-9.]*)/', $ua, $match)) $browser_version = $match[2];

  }elseif(preg_match('/Safari/i', $ua)){

    $browser_name = 'Safari';

    if(preg_match('/Version\/([0-9.]*)/', $ua, $match)) $browser_version = $match[1];
  }

  //Webkit
  if(preg_match('/AppleWebkit/i', $ua)){

    $is_webkit = true;

    if(preg_match('/AppleWebKit\/([0-9.]*)/', $ua, $match)) $webkit_version = $match[1];
  }

  //Platform
  if(preg_match('/ipod/i', $ua)){

    $platform = 'iPod';

  }elseif(preg_match('/iphone/i', $ua)){

    $platform = 'iPhone';

  }elseif(preg_match('/ipad/i', $ua)){

    $platform = 'iPad';

  }elseif(preg_match('/android/i', $ua)){

    $platform = 'Android';

  }elseif(preg_match('/windows phone/i', $ua)){

    $platform = 'Windows Phone';

  }elseif(preg_match('/linux/i', $ua)){

    $platform = 'Linux';

  }elseif(preg_match('/macintosh|mac os/i', $ua)) {

    $platform = 'Mac';

  }elseif(preg_match('/windows/i', $ua)){

    $platform = 'Windows';
  }

  return array(

    'ua' => $ua,
    'browser_name' => $browser_name,
    'browser_version' => intval($browser_version),
    'is_webkit' => $is_webkit,
    'webkit_version' => intval($webkit_version),
    'platform' => $platform
  );
}//get_browser_info()
endif;


//サイトフォントソースコードの取得
if ( !function_exists( 'get_site_font_source' ) ):
function get_site_font_source(){
  $font_source = get_site_font_family();
  //空白を取り除く
  $font_source = str_replace('_', '', $font_source);
  //大文字を小文字に
  $font_source = strtolower($font_source);
  return $font_source;
}
endif;

//サイトフォントソースフォント名の取得
if ( !function_exists( 'get_site_font_source_family' ) ):
function get_site_font_source_family(){
  switch (get_site_font_family()) {
    case 'noto_sans_jp':
      $font_source_family = 'Noto+Sans+JP';
      break;
    case 'noto_serif_jp':
      $font_source_family = 'Noto+Serif+JP';
      break;
    case 'mplus_1p':
      $font_source_family = 'M+PLUS+1p';
      break;
    case 'rounded_mplus_1c':
      $font_source_family = 'M+PLUS+Rounded+1c';
      break;
    case 'kosugi':
      $font_source_family = 'Kosugi';
      break;
    case 'kosugi_maru':
      $font_source_family = 'Kosugi+Maru';
      break;
    case 'sawarabi_gothic':
      $font_source_family = 'Sawarabi+Gothic';
      break;
    case 'sawarabi_mincho':
      $font_source_family = 'Sawarabi+Mincho';
      break;
    case 'noto_sans_korean':
      $font_source_family = 'Noto+Sans+KR';
      break;
    case 'noto_sans_tc':
      $font_source_family = 'Noto+Sans+TC';
      break;
    default:
    $font_source_family = null;
      break;
  }
  return $font_source_family;
}
endif;

//サイトフォントソースフォントウェイト（太さ）の取得
if ( !function_exists( 'get_site_font_source_weight' ) ):
function get_site_font_source_weight(){
  switch (get_site_font_family()) {
    case 'noto_sans_jp':
      $font_source_weight = ':wght@100..900';
      break;
    case 'noto_serif_jp':
      $font_source_weight = ':wght@200..900';
      break;
    case 'mplus_1p':
      $font_source_weight = ':wght@100;300;400;500;700;800;900';
      break;
    case 'rounded_mplus_1c':
      $font_source_weight = ':wght@100;300;400;500;700;800;900';
      break;
    case 'kosugi':
      $font_source_weight = '';
      break;
    case 'kosugi_maru':
      $font_source_weight = '';
      break;
    case 'sawarabi_gothic':
      $font_source_weight = '';
      break;
    case 'sawarabi_mincho':
      $font_source_weight = '';
      break;
    case 'noto_sans_korean':
      $font_source_weight = ':wght@100..900';
      break;
    case 'noto_sans_tc':
      $font_source_weight = ':wght@100..900';
      break;
    default:
    $font_source_weight = null;
      break;
  }
  return $font_source_weight;
}
endif;


//サイトフォントソースコードURLの取得
if ( !function_exists( 'get_site_font_source_url' ) ):
function get_site_font_source_url(){
  $url = 'https://fonts.googleapis.com/css2?family='.get_site_font_source_family().get_site_font_source_weight().'&display=swap';
  //Pretendardフォント
  if (get_site_font_family_pretendard()) {
    $url = 'https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/static/pretendard.min.css';
  }
  return $url;
}
endif;

//カラーコードをRGBに変換
if ( !function_exists( 'colorcode_to_rgb' ) ):
function colorcode_to_rgb($colorcode){
  $colorcode = str_replace('#', '', $colorcode);
  $a['red'] = hexdec(substr($colorcode, 0, 2));
  $a['green'] = hexdec(substr($colorcode, 2, 2));
  $a['blue'] = hexdec(substr($colorcode, 4, 2));
  return $a;
}
endif;

//カラーコードをRGBのCSSコードに変換
if ( !function_exists( 'colorcode_to_rgb_css_code' ) ):
function colorcode_to_rgb_css_code($colorcode, $opacity = 0.2){
  $a = colorcode_to_rgb($colorcode);
  return 'rgba('.$a['red'].', '.$a['green'].', '.$a['blue'].', '.$opacity.')';
}
endif;

//投稿者が書いたページかどうか
if ( !function_exists( 'in_authors' ) ):
function in_authors($authers){
  global $post;
  if ($post && isset($post->post_author)) {
    return in_array($post->post_author, $authers);
  } else {
    return false;
  }
}
endif;

//投稿者リストページか
if ( !function_exists( 'is_authors' ) ):
function is_authors($authers){
  foreach ($authers as $auther) {
    if (is_author($auther)) {
      return true;
    }
  }
  return false;
}
endif;

//テキストリストを配列に変換
if ( !function_exists( 'list_text_to_array' ) ):
function list_text_to_array($list){
  $array = explode("\n", $list); // とりあえず行に分割
  $array = array_map('trim', $array); // 各行にtrim()をかける
  $array = array_filter($array, 'strlen'); // 文字数が0の行を取り除く
  $array = array_values($array); // これはキーを連番に振りなおしてるだけ
  return $array;
}
endif;

//Rubyタイプのデバッグ関数
if ( !function_exists( 'p' ) ):
function p($value){
  var_dump($value);
}
endif;

//フォルダごとファイルを全て削除
if ( !function_exists( 'remove_all_directory' ) ):
function remove_all_directory($dir) {
  //ディレクトリが存在しないときは何もしない
  if ( !file_exists($dir) ) {
    return ;
  }
  //ディレクトリが存在する時はすべて削除する
  if ($handle = opendir("$dir")) {
    while (false !== ($item = readdir($handle))) {
      if ($item != "." && $item != "..") {
        if (is_dir("$dir/$item")) {
          remove_all_directory("$dir/$item");
        } else {
          unlink("$dir/$item");
        }
      }
    }
  closedir($handle);
  rmdir($dir);
  return true;
  }
}
endif;

//リダイレクト
if ( !function_exists( 'redirect_to_url' ) ):
function redirect_to_url($url){
  wp_redirect($url, 301);
  exit;
}
endif;

//カンマテキストのサニタイズ
if ( !function_exists( 'sanitize_comma_text' ) ):
function sanitize_comma_text($value){
  $value = str_replace(' ', '', $value);
  $value = str_replace('、', ',', $value);
  return trim($value);
}
endif;

//配列のサニタイズ
if ( !function_exists( 'sanitize_array' ) ):
function sanitize_array($array){
  if (is_array($array)) {
    return $array;
  } else {
    return array();
  }
}
endif;

//アクセステーブル用の現在の日時文字列
if ( !function_exists( 'get_current_db_date' ) ):
function get_current_db_date(){
  return wp_date('Y-m-d');
}
endif;

//アクセステーブル用の現在の日時文字列（$days日分の期間開始日）
if ( !function_exists( 'get_current_db_date_before' ) ):
function get_current_db_date_before($days){
  // popular_list などの「days=◯日分」の指定に合わせて、
  // 「今日を含めて $days 日分」を取得できるようにする。
  // 例）days=1 → 今日のみ, days=7 → 今日＋過去6日間（7日分）
  $days = intval($days);

  // 1日以下は「今日」スタート
  if ( $days <= 1 ) {
    return get_current_db_date();
  }

  // 2日以上は「$days - 1 日前」を開始日とする
  return wp_date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
}
endif;

//ユーザーが管理者か
if ( !function_exists( 'is_user_administrator' ) ):
function is_user_administrator(){
  $cocoon_admin_capability = apply_filters('cocoon_admin_capability', 'administrator');
  $res = current_user_can( $cocoon_admin_capability );
  return apply_filters('is_user_administrator', $res);
}
endif;

//ファイル内容の取得
if ( !function_exists( 'wp_filesystem_get_contents' ) ):
function wp_filesystem_get_contents($file, $is_exfile = false, $credentials_enable = true){
  //$creds = false;

  //ファイルが存在しないときはfalseを返す
  if (!file_exists($file) && !$is_exfile) {
    return false;
  }

  $options = array(
    'http' => array(
        'method'  => 'GET',
        'timeout' => 1.5, // タイムアウト時間
        //'protocol_version'  => '1.1',
    )
  );

  if (!$is_exfile) {//ローカル
    if (!is_dir($file)) {
      return file_get_contents($file);
    }
  } else {//外部URL
    return @file_get_contents($file, false, stream_context_create($options));
  }
}
endif;
if ( !function_exists( 'get_file_contents' ) ):
function get_file_contents($file){
  return wp_filesystem_get_contents($file);
}
endif;

if (!defined('FS_CHMOD_FILE')) {
  $abspath_index = ABSPATH . 'index.php';
  if (file_exists($abspath_index)) {
    define( 'FS_CHMOD_FILE', ( fileperms( $abspath_index ) & 0777 | 0644 ) );
  } else {
    define( 'FS_CHMOD_FILE', 0644 );
  }
}
//ファイル内容の出力
if ( !function_exists( 'wp_filesystem_put_contents' ) ):
function wp_filesystem_put_contents($new_file, $file_data, $chmod = 0 ){
  return file_put_contents($new_file, $file_data, $chmod);
}
endif;
if ( !function_exists( 'put_file_contents' ) ):
function put_file_contents($file, $data){
  return wp_filesystem_put_contents($file, $data);
}
endif;

//ファイルの削除
if ( !function_exists( 'wp_filesystem_delete' ) ):
function wp_filesystem_delete($file){
  $creds = false;
  if (is_request_filesystem_credentials_enable())
    $creds = request_filesystem_credentials('', '', false, false, null);

  if (WP_Filesystem($creds)) {//WP_Filesystemの初期化
    global $wp_filesystem;//$wp_filesystemオブジェクトの呼び出し
    return $wp_filesystem->delete($file);
  }
}
endif;

//最初の投稿の年を取得
if ( !function_exists( 'get_first_post_year' ) ):
function get_first_post_year(){
  $year = null;
  $args = array(
    'posts_per_page' => 1,
    'order' => 'ASC',
    'no_found_rows' => true,
  );

  //記事を古い順に1件だけ取得
  $query = new WP_Query( $args );
  if ( $query -> have_posts() ) : while ( $query -> have_posts() ) : $query -> the_post();
    $year = intval(get_the_time('Y'));//最初の投稿の年を取得
  endwhile; endif;
  wp_reset_postdata();
  return $year;
}
endif;

//URLエンコード後の文字列を返す
if ( !function_exists( 'get_encoded_url' ) ):
function get_encoded_url($url){
  $url = str_replace('&amp;', '&', $url);
  $url = urlencode($url);
  return $url;
}
endif;

//現在表示しているページのURL
if ( !function_exists( 'get_requested_url' ) ):
function get_requested_url(){
  $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
  $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
  return (!is_ssl() ? 'http://' : 'https://') . $host . $uri;
}
endif;

//クエリを取り除いたURLを取得
if ( !function_exists( 'get_query_removed_url' ) ):
function get_query_removed_url($url){
  $url = preg_replace('{\?.+$}', '', $url);
  return $url;
}
endif;

//現在表示しているページのURL（クエリを取り除く）
if ( !function_exists( 'get_query_removed_requested_url' ) ):
function get_query_removed_requested_url(){
  $url = get_requested_url();
  $url = get_query_removed_url($url);
  $url = user_trailingslashit($url);
  return $url;
}
endif;

if ( !function_exists( 'object_to_array' ) ):
function object_to_array($object){
  return json_decode(json_encode($object), true);
}
endif;

if ( !function_exists( 'add_admin_menu_separator' ) ):
function add_admin_menu_separator($position) {
  global $menu;
  $index = 0;
  foreach($menu as $offset => $section) {
    if (substr($section[2],0,9)=='separator')
      $index++;
    if ($offset>=$position) {
      $menu[$position] = array('','read',"separator{$index}",'','wp-menu-separator');
      break;
    }
  }
  ksort( $menu );
}
endif;

//ユーザーエージェントが、Windows Live Writer、もしくはOpen Live Writerかどうか
if ( !function_exists( 'is_user_agent_live_writer' ) ):
function is_user_agent_live_writer(){
  $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';// ユーザエージェントを取得
  if((strpos($ua, 'Windows Live Writer') !== false)
      || (strpos($ua, 'Open Live Writer') !== false)
    ){
    return true;
  }
  return false;
}
endif;

//ユーザーエージェントがボットかどうか
if ( !function_exists( 'is_useragent_robot' ) ):
function is_useragent_robot(){
  if (!isset($_SERVER['HTTP_USER_AGENT'])) {
    return false;
  }
  $useragents = array(
    // 'Googlebot', //http://www.google.com/bot.html
    // 'YPBot', //http://www.yellowpages.com/about/legal/crawl
    // 'Yahoo! Slurp', //http://help.yahoo.com/help/us/ysearch/slurp
    // 'bingbot', //http://www.bing.com/bingbot.htm
    // 'Yeti', //http://help.naver.com/robots/
    // 'Baiduspider', //http://www.baidu.com/search/spider.html
    // 'Feedfetcher-Google', //http://www.google.com/feedfetcher.html
    // 'livedoor FeedFetcher', //http://reader.livedoor.com/
    // 'ia_archiver', //http://www.alexa.com/site/help/webmasters
    // 'YandexBot', //http://yandex.com/bots
    // 'SISTRIX Crawler', //http://crawler.sistrix.net/
    // 'msnbot', //http://search.msn.com/msnbot.htm
    // 'zenback bot', //http://www.logly.co.jp/
    // 'Y!J-BRI', //http://help.yahoo.co.jp/help/jp/search/indexing/indexing-15.html
    // 'TurnitinBot', //http://www.turnitin.com/robot/crawlerinfo.html
    // 'Google Desktop', //http://desktop.google.com/
    // 'newzia crawler', //http://www.logly.co.jp/
    // 'BaiduMobaider', //http://www.baidu.jp/spider/
    'Y!J-SRD', //検索 日本最大のポータルサイト Yahoo Japan の携帯向け検索ロボット
    'Y!J-MBS/1.0', //検索 日本最大のポータルサイト Yahoo Japan の携帯向け検索ロボット
    'Yahoo! Slurp', //検索 日本最大のポータルサイト Yahoo Japan のＰＣ向け検索ロボット
    'Yahoo! DE Slurp', //検索 日本最大のポータルサイト Yahoo Japan のＰＣ向け検索ロボット
    'Googlebot-Mobile/', //検索 世界最大の検索サイト Google の携帯向け検索ロボット
    'Googlebot/', //検索 世界最大の検索サイト Google のＰＣ向け検索ロボット
    'Google Page Speed Insights', //PageSpeed Insights
    'adsence-Google', //広告 Google社の広告確認用ロボット
    'msnbot', //検索 マイクロソフト社の検索ロボット
    'bingbot/', //検索 マイクロソフト系のMSN の検索ロボット
    'Hatena', //検索 株式会社はてな の検索ロボット
    'MicroAd/', //広告 MicroAd社の広告確認用ロボット
    'Baidu', //検索 中国最大の検索サイト 百度(バイドゥー)の検索ロボット
    'MJ12bo', //検索 majestic12.co.uk という、英国のサイト。集中攻撃を受けた。
    'Steeler', //検索 東京大学の教育用の検索ロボット。害はない。
    'YodaoBot', //検索 中国系とされる検索エンジン。集中攻撃を受けた。
    'OutfoxBot', //検索 正体不明。そうアクセスが多くないので無視。
    'Pockey', //検索 正体不明。そうアクセスが多くないので無視。
    'psbot', //検索 http://www.picsearch.com/ のイメージ検索エンジン。
    'Yeti/', //検索 韓国最大の検索サイト Never の検索ロボット(2007年からか？)
    'Websi', //検索 正体不明。そうアクセスが多くないので無視。
    'Wget/', //検索 正体不明。そうアクセスが多くないので無視。
    'NaverBot', //検索 韓国最大の検索サイト Never の検索ロボット
    'BecomeBot', //検索 ショッピングリサーチツールのアメリカ Become.comの検索ロボット
    'heritr', //検索 Web Archive 製のオープンソースのクローラ
    'DotBot', //検索 アメリカ、シアトルのクローズの検索ロボット？
    'Twiceler', //検索 http://cuil.com/ の検索ロボット。集中攻撃で悪評、サイトも消去か？
    'ichiro', //検索 NTTレゾナント株式会社(goo を提供)の検索ロボット
    'archive.org_bot', //検索 書籍、動画、音楽のライブラリ www.archive.org の検索ロボット
    'YandexBot/', //検索 ロシアの画像系の検索サイト
    'ICC-Crawler', //検索 情報通信研究機構による学術研究用の検索ロボット
    'SiteBot/', //検索 正体不明の検索ロボット。なんだろう？悪さもしない。
    'TurnitinBot/', //検索 turnitin.comの検索ロボット。悪さもしない。
    'Purebot/', //検索 puritysearchの検索ロボット。悪さはしないが、ＨＰは偽装だと思う。
    'GTmetrix', //GTmetrix
    'seocheki', //SEOチェキ
    'validator', //各種バリデーター
  );
  $pattern = '{'.implode('|', $useragents).'}i';
  return preg_match($pattern, $_SERVER['HTTP_USER_AGENT']);
}
endif;

//カスタムフィールドのショートコードをロケーションURIに置換
if ( !function_exists( 'replace_directory_uri' ) ):
function replace_directory_uri($code){
  $code = str_replace('[template_directory_uri]', get_cocoon_template_directory_uri(), $code);
  $code = str_replace('[stylesheet_directory_uri]', get_cocoon_stylesheet_directory_uri(), $code);
  $code = str_replace('<?php echo get_template_directory_uri(); ?>', get_cocoon_template_directory_uri(), $code);
  $code = str_replace('<?php echo get_stylesheet_directory_uri(); ?>', get_cocoon_stylesheet_directory_uri(), $code);
  return $code;
}
endif;

if ( !function_exists( 'is_field_checkbox_value_default' ) ):
function is_field_checkbox_value_default($value){
  if ($value === '' || is_null($value)) {
    return true;
  } else {
    return false;
  }
}
endif;

//URL最後が/でない場合スラッシュをつける
if ( !function_exists( 'add_delimiter_to_url_if_last_nothing' ) ):
function add_delimiter_to_url_if_last_nothing($url){
  if (!preg_match('{^.+/$}', $url)) {
    $url = $url.'/';
  }
  return $url;
}
endif;

//マルチページの2ページ目以降か
if ( !function_exists( 'is_multi_paged' ) ):
function is_multi_paged(){
  global $page;
  //2ページ目以降の場合
  return $page != 1;
}
endif;

//投稿日の取得
if ( !function_exists( 'get_the_postdate_time' ) ):
function get_the_postdate_time(){
  return the_time(get_site_date_format());
}
endif;

//更新日の取得（更新日がないときは投稿日）
if ( !function_exists( 'get_the_update_time' ) ):
function get_the_update_time(){
  $update_time = get_update_time(get_site_date_format());
  if ($update_time !== null) {
    return $update_time;
  } else {
    return get_the_postdate_time();
  }

}
endif;

//指定されたURLはWordPressホームURLかどうか
if ( !function_exists( 'is_home_url' ) ):
function is_home_url($url){
  return $url == home_url() || $url == home_url('/');
}
endif;

//POSTリクエストか
if ( !function_exists( 'is_server_request_post' ) ):
function is_server_request_post(){
  $res = false;
  if (isset($_SERVER['REQUEST_METHOD'])) {
    $res = $_SERVER['REQUEST_METHOD'] == 'POST';
  }
  return $res;
}
endif;

//GETリクエストか
if ( !function_exists( 'is_server_request_get' ) ):
function is_server_request_get(){
  $res = false;
  if (isset($_SERVER['REQUEST_METHOD'])) {
    $res = $_SERVER['REQUEST_METHOD'] == 'GET';
  }
  return $res;
}
endif;

//リクエストURIがダウンロードボタンか
if ( !function_exists( 'is_server_request_uri_backup_download_php' ) ):
function is_server_request_uri_backup_download_php(){
  $res = false;
  if (isset($_SERVER['REQUEST_URI'])) {
    $res = $_SERVER['REQUEST_URI'] == '/wp-content/themes/cocoon-master/lib/page-backup/backup-download.php';
  }
  return $res;
}
endif;

//リクエストURIが/app/public/index.phpか（再利用ブロック対策）
if ( !function_exists( 'is_server_request_uri_app_public_index_php' ) ):
function is_server_request_uri_app_public_index_php(){
  $res = false;
  if (isset($_SERVER['REQUEST_URI'])) {
    $res = $_SERVER['REQUEST_URI'] == '/app/public/index.php';
  }
  return $res;
}
endif;

//service-worker.js除外
if ( !function_exists( 'includes_service_worker_js_in_http_referer' ) ):
function includes_service_worker_js_in_http_referer(){
  $res = false;
  if (isset($_SERVER['HTTP_REFERER'])) {
    $res = includes_string($_SERVER['HTTP_REFERER'], 'service-worker.js');
  }
  return $res;
}
endif;

//cron除外
if ( !function_exists( 'includes_wp_cron_php_in_request_uri' ) ):
function includes_wp_cron_php_in_request_uri(){
  $res = false;
  if (isset($_SERVER['REQUEST_URI'])) {
    $res = includes_string($_SERVER['REQUEST_URI'], '/wp-cron.php');
  }
  return $res;
}
endif;

//管理画面除外（再利用ブロック対策）
if ( !function_exists( 'includes_wp_admin_in_request_uri' ) ):
function includes_wp_admin_in_request_uri(){
  $res = false;
  if (isset($_SERVER['REQUEST_URI'])) {
    $res = includes_string($_SERVER['REQUEST_URI'], '/wp-admin/');
  }
  return $res;
}
endif;

//現在のページでサイドバーが表示されるか
if ( !function_exists( 'is_the_page_sidebar_visible' ) ):
function is_the_page_sidebar_visible(){
  //サイドバー表示設定
  $is_sidebar_visible = true;
  //var_dump(get_sidebar_display_type());
  switch (get_sidebar_display_type()) {
    case 'no_display_all':
      $is_sidebar_visible = false;
      break;
    case 'no_display_front_page':
      if (is_front_top_page()) {
        $is_sidebar_visible = false;
      }
      break;
    case 'no_display_index_pages':
      if (!is_singular()) {
        $is_sidebar_visible = false;
      }
      break;
    case 'no_display_pages':
      if (is_page()) {
        $is_sidebar_visible = false;
      }
      break;
    case 'no_display_singles':
      if (is_single()) {
        $is_sidebar_visible = false;
      }
      break;
    case 'no_display_404_pages':
      if (is_404()) {
        $is_sidebar_visible = false;
      }
      break;
    default:

      break;
  }

  //投稿管理画面で「1カラム」が選択されている場合
  if (is_singular() && is_singular_page_type_column1()) {
    $is_sidebar_visible = false;
  }

  //投稿管理画面で「本文のみ」が選択されている場合
  if (is_singular() && is_singular_page_type_content_only()) {
    $is_sidebar_visible = false;
  }

  //投稿管理画面で「狭い」が選択されている場合
  if (is_singular() && is_singular_page_type_narrow()) {
    $is_sidebar_visible = false;
  }

  //投稿管理画面で「広い」が選択されている場合
  if (is_singular() && is_singular_page_type_wide()) {
    $is_sidebar_visible = false;
  }

  //サイドバーにウィジェットが入っていない場合
  ob_start();
  dynamic_sidebar( 'sidebar' );
  dynamic_sidebar( 'sidebar-scroll' );
  $sidebar = ob_get_clean();

  if ( trim( $sidebar ) == '' ) {
    $is_sidebar_visible = false;
  }

  return apply_filters('is_the_page_sidebar_visible', $is_sidebar_visible);
}
endif;

//インデックスページでサイドバーが表示されるか
if ( !function_exists( 'is_index_page_sidebar_visible' ) ):
function is_index_page_sidebar_visible(){
  $is_sidebar_visible = true;

  switch (get_sidebar_display_type()) {
    case 'no_display_all':
      $is_sidebar_visible = false;
      break;
    case 'no_display_index_pages':
      if (!is_singular()) {
        $is_sidebar_visible = false;
      }
      break;
  }

  //サイドバーにウィジェットが入っていない場合
  if (!is_active_sidebar( 'sidebar' )) {
    $is_sidebar_visible = false;
  }
  return apply_filters('is_index_page_sidebar_visible', $is_sidebar_visible);
}
endif;

//フロントトップページかどうか
if ( !function_exists( 'is_front_top_page' ) ):
function is_front_top_page(){
  $is_front = is_front_page();
  //「ホームページの表示＝固定ページ」なのにページが未割り当て（ID 0）の矛盾設定では
  // WordPress は投稿一覧（is_home）を表示するが is_front_page() は false になる。
  // この場合 Cocoon の各種フロントトップ判定が崩れるため、実質フロントトップとして扱う。
  if ( ! $is_front
    && is_home()
    && get_option( 'show_on_front' ) === 'page'
    && ! (int) get_option( 'page_on_front' )
  ) {
    $is_front = true;
  }
  return $is_front && !is_paged() && !isset($_GET['cat']);
}
endif;

//「ホームページの表示」が「固定ページ」だが表示ページ未割り当ての矛盾設定を管理画面で警告
add_action( 'admin_notices', 'cocoon_front_page_misconfig_notice' );
if ( ! function_exists( 'cocoon_front_page_misconfig_notice' ) ):
function cocoon_front_page_misconfig_notice() {
  //権限のないユーザーには表示しない
  if ( ! current_user_can( 'manage_options' ) ) {
    return;
  }
  if ( get_option( 'show_on_front' ) === 'page' && ! (int) get_option( 'page_on_front' ) ) {
    echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Cocoon：', THEME_NAME ) . '</strong>'
      . esc_html__( '「ホームページの表示」が「固定ページ」になっていますが、表示するページが選択されていません。このままでは設定が正常に反映されない場合があります。', THEME_NAME )
      . ' <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">'
      . esc_html__( '表示設定を開く', THEME_NAME ) . '</a></p></div>';
  }
}
endif;

//アクセス解析を行うか
if ( !function_exists( 'is_analytics' ) ):
function is_analytics(){
  return !is_user_administrator() || is_analytics_admin_include();
}
endif;

// htmlspecialcharsを簡略化して関数化する
if ( !function_exists( 'h' ) ):
function h($s) {
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
endif;

//IDに配列が適切か
if ( !function_exists( 'is_ids_exist' ) ):
function is_ids_exist($array){
  return !empty($array) && isset($array[0]) && is_numeric($array[0]);
}
endif;

//ファビコンを取得
if ( !function_exists( 'get_site_favicon_url' ) ):
function get_site_favicon_url(){
  $url = get_site_icon_url();
  if (!$url) {
    $url = get_cocoon_template_directory_uri().'/images/site-icon32x32.png';
  }
  return apply_filters('get_site_favicon_url', $url);
}
endif;

//ブログカード用のURLデコード
if ( !function_exists( 'ampersand_urldecode' ) ):
function ampersand_urldecode($url){
  //$url = urldecode($url);//urlエンコードされている場合に元に戻す（?が&amp;になっている時など）
  $url = str_replace('&amp;', '&', $url);
  $url = str_replace('#038;', '&', $url);
  $url = str_replace('&&', '&', $url);
  return $url;
}
endif;

//URLパラメーターを取得
if ( !function_exists( 'get_url_params' ) ):
function get_url_params($url){
  $url = ampersand_urldecode($url);
  $parse_url = wp_parse_url($url);//URLを配列に分解
  if (isset($parse_url['query'])) {
    $query = $parse_url['query'];//URLの中からクエリ部分を取り出す
    parse_str($query, $arr);//クエリを配列にする
    return $arr;
  }
}
endif;

//パブリシャーロゴのサイズ修正
if ( !function_exists( 'calc_publisher_image_sizes' ) ):
function calc_publisher_image_sizes($width, $height){
  //ロゴの幅が大きすぎる場合は仕様の範囲内（600px）にする
  if ($width > 600) {
    $height = round($height * (600/$width));
    $width = 600;
  }
  //ロゴの高さが大きすぎる場合は仕様の範囲内（60px）にする
  if ($height > 60) {
    $width = round($width * (60/$height));
    $height = 60;
  }
  $sizes = array();
  $sizes['width'] = $width;
  $sizes['height'] = $height;
  return $sizes;
}
endif;

//ショートコードの値をサニタイズする
if ( !function_exists( 'sanitize_shortcode_value' ) ):
function sanitize_shortcode_value($value){
  if ($value) {
    $value = strip_tags($value);
    $value = esc_html(trim($value));
    $value = str_replace('"', '', $value);
    $value = str_replace("'", '', $value);
    $value = str_replace('[', '', $value);
    $value = str_replace(']', '', $value);
  }
  return $value;
}
endif;

//改行を削除
if ( !function_exists( 'remove_crlf' ) ):
function remove_crlf($content){
  $content = str_replace(array("\r", "\n"), '', $content);
  return $content;
}
endif;

//wpautopがつけた段落を削除
if ( !function_exists( 'wpunautop' ) ):
function wpunautop($content){
  $content = str_replace(array('<p>', '</p>', '<br />'), '', $content);
  return $content;
}
endif;

//人間感覚的な時間取得
if ( !function_exists( 'get_human_time_diff_advance' ) ):
function get_human_time_diff_advance( $from, $to = '' ) {
  if ( empty($to) )
    $to = current_time('timestamp');
  $diff = (int) abs($to - $from);
  // 条件: 3600秒 = 1時間以下なら (元のまま)
  if ($diff <= 3600) {
    $mins = floor($diff / 60);
    if ($mins <= 1) {
      $mins = 1;
    }
    $since = sprintf(_n('%s min', '%s mins', $mins, THEME_NAME), $mins);
  }
  // 条件: 86400秒 = 24時間以下かつ、3600秒 = 1時間以上なら (元のまま)
  else if (($diff <= 86400) && ($diff > 3600)) {
    $hours = floor($diff / 3600);
    if ($hours <= 1) {
      $hours = 1;
    }
    $since = sprintf(_n('%s hour', '%s hours', $hours, THEME_NAME), $hours);
  }
  // 条件: 604800秒 = 7日以下かつ、86400秒 = 24時間以上なら (条件追加)
  elseif (($diff <= 604800) && ($diff > 86400)) {
    $days = floor($diff / 86400);
    if ($days <= 1) {
      $days = 1;
    }
    $since = sprintf(_n('%s day', '%s days', $days, THEME_NAME), $days);
  }
  // 条件: 2678400秒 = 31日以下かつ、2678400秒 = 7日以上なら (条件追加)
  elseif (($diff <= 2678400) && ($diff > 604800) ) {
    $weeks = floor($diff / 604800);
    if ($weeks <= 1) {
      $weeks = 1;
    }
    $since = sprintf(_n('%s週間', '%s週間', $weeks, THEME_NAME), $weeks);
  }
  // 条件: 31536000秒 = 365日以下かつ、2678400秒 = 31日以上なら (条件追加)
  elseif (($diff <= 31536000) && ($diff > 2678400) ) {
    $months = floor($diff / 2678400);
    if ($months <= 1) {
      $months = 1;
    }
    $since = sprintf(_n('%sヶ月', '%sヶ月', $months, THEME_NAME), $months);
  }
  // 条件: 31536000秒 = 365日以上なら (条件追加)
  elseif ($diff >= 31536000) {
    $years = floor($diff / 31536000);
    $months = floor(($diff % 31536000) / 2678400);
    if ($years <= 1) {
      $years = 1;
    }
    //3年以上経っている場合は年だけでOK
    if (($months == 0) || ($years >= 3)) {
      $since = sprintf(_n('%s年', '%s年', $years, THEME_NAME), $years);
    } else {
      //年と月を別々に複数形処理して、各言語に適した接続表現で結合する
      $year_text = sprintf(_n('%s年', '%s年', $years, THEME_NAME), $years);
      $month_text = sprintf(_n('%sヶ月', '%sヶ月', $months, THEME_NAME), $months);
      $since = sprintf(__('%1$s%2$s', THEME_NAME), $year_text, $month_text);
    }
  }
  return $since;
}
endif;

//人間感覚の年の取得
if ( !function_exists( 'get_human_years_ago' ) ):
function get_human_years_ago( $from, $unit = '' ) {
  $from = new DateTime(date('Y-m-d', $from));
  $to = new DateTime('today');
  $diff = $from->diff($to);
  $year = $diff->format('%y'.$unit);
  return $year;
}
endif;

//文字列をBoolean型に変換
if ( !function_exists( 'str_to_bool' ) ):
function str_to_bool($string){
  if (!$string || $string === '0' || $string === 'false') {
    return false;
  } else {
    return true;
  }
}
endif;

//カスタム投稿タイプの配列取得
if ( !function_exists( 'get_custum_post_types' ) ):
function get_custum_post_types(){
  $args = array(
    'public' => true,
    '_builtin' => false
  );
  $post_types = get_post_types( $args );
  return $post_types;
}
endif;

//カスタムポストタイプをまとめて登録
if ( !function_exists( 'add_meta_box_custom_post_types' ) ):
function add_meta_box_custom_post_types($id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $callback_args = null){
  $post_types = get_custum_post_types();
  foreach ($post_types as $post_type) {
    add_meta_box($id, $title, $callback, $post_type, $context, $priority, $callback_args);
  }
}
endif;

//別スキームのURLの取得
if ( !function_exists( 'get_another_scheme_url' ) ):
function get_another_scheme_url($url){
  if (preg_match('{^https://}', $url)) {
    $another_scheme_url = preg_replace('{^https://}', 'http://', $url);
  } else {
    $another_scheme_url = preg_replace('{^http://}', 'https://', $url);
  }
  return $another_scheme_url;
}
endif;

//ブログカードの無効化を解除
if ( !function_exists( 'cancel_blog_card_deactivation' ) ):
function cancel_blog_card_deactivation($the_content, $is_p = true){
  //テキストのみ（URLの後ろに文字列が続く場合も「!」を解除し、後続テキストは保持する）
  $not_url_reg = '!\s*(https?://[-_.!~*\'()a-zA-Z0-9;/?:\@&=+\$,%#]+.*?)';
  if ($is_p) {
    $pattern = '{^\s*<p[^>]*>\s*'.$not_url_reg.'\s*</p>\s*$}im';
    $append = '<p>$1</p>';
  } else {
    $pattern = '{^\s*'.$not_url_reg.'}im';
    $append = '$1';
  }
  $the_content = preg_replace($pattern, $append, $the_content);

  //URLリンク（<a>タグ内テキストの先頭・末尾スペースや!とaタグ間のスペースを許容。aタグ後ろに文字列が続く場合も解除する）
  //※ aタグ内テキストは「<」以外を許容（[^<]+）。日本語スラッグなど未エンコードのマルチバイトURLでも「!」を解除できるようにする
  $not_url_reg = '!\s*(<a[^>]+>\s*https?://[^<]+\s*</a>.*?)';
  if ($is_p) {
    $pattern = '{^\s*<p[^>]*>\s*'.$not_url_reg.'\s*</p>\s*$}im';
    $append = '<p>$1</p>';
  } else {
    $pattern = '{^\s*'.$not_url_reg.'}im';
    $append = '$1';
  }
  $the_content = preg_replace($pattern, $append, $the_content);

  return $the_content;
}
endif;

//投稿・固定ページのSNSシェア画像の取得（シェア画像優先）
if ( !function_exists( 'get_singular_sns_share_image_url' ) ):
function get_singular_sns_share_image_url(){
  //NO IMAGE画像で初期化
  $sns_image_url = get_no_image_url();
  //本文を取得
  global $post;
  $content = '';
  if ( isset( $post->post_content ) ){
    $content = $post->post_content;
  }
  //投稿にイメージがあるか調べるための正規表現
  $searchPattern = '/<img.*?src=(["\'])(.+?)\1.*?>/i';
  if ($singular_sns_image_url = get_singular_sns_image_url()) {
    $sns_image_url = $singular_sns_image_url;
  } else if (has_post_thumbnail()){//投稿にサムネイルがある場合の処理
    $image_id = get_post_thumbnail_id();
    $image = wp_get_attachment_image_src( $image_id, 'full');
    if (isset($image[0])) {
      $sns_image_url = $image[0];
      // _v($sns_image_url);
      // タイトルアイキャッチが生成されている場合
      if (preg_match('{/wp-content/uploads/'.COCOON_FEATURED_IMAGES_DIR_NAME.'/featured-image-\d+-[a-f0-9]{32}\.png}', $sns_image_url)) {

        // _v('m='.$sns_image_url);
        $tmp_image_url = str_replace(COCOON_FEATURED_IMAGES_DIR_NAME, COCOON_SNS_IMAGES_DIR_NAME, $sns_image_url);
        // SNS画像が存在している場合
        if (file_exists(url_to_local($tmp_image_url))) {
          // SNS画像URLに変更
          $sns_image_url = $tmp_image_url;
          // _v('r='.$sns_image_url);
        }
      }
    }
  } else if ( preg_match( $searchPattern, $content, $image ) && !is_archive() && is_auto_post_thumbnail_enable()) {//投稿にアイキャッチは無いが画像がある場合の処理
    if (isset($image[2])) {
      $sns_image_url = $image[2];
    }
  // 固定フロントページのホームイメージによる補完
  } else if ( is_front_page() && ( $ogp_home_image_url = get_ogp_home_image_url() ) ) {
    $sns_image_url = $ogp_home_image_url;
  } else if ( $no_image_url = get_no_image_url() ){//NO IMAGEが設定されている場合
    $sns_image_url = $no_image_url;
  } else if ( $ogp_home_image_url = get_ogp_home_image_url() ){//ホームイメージが設定されている場合
    $sns_image_url = $ogp_home_image_url;
  } else {
    $sns_image_url = NO_IMAGE_LARGE;
  }
  return apply_filters('get_singular_sns_share_image_url', $sns_image_url);
}
endif;

//投稿・固定ページのアイキャッチ画像の取得（アイキャッチ優先）
if ( !function_exists( 'get_singular_eyecatch_image_url' ) ):
function get_singular_eyecatch_image_url(){
  //本文を取得
  global $post;
  $content = '';
  if ( isset( $post->post_content ) ){
    $content = $post->post_content;
  }
  $eyecatch_image_url = NO_IMAGE_LARGE;
  //投稿にイメージがあるか調べるための正規表現
  $searchPattern = '/<img.*?src=(["\'])(.+?)\1.*?>/i';
  if (has_post_thumbnail()){//投稿にサムネイルがある場合の処理
    $image_id = get_post_thumbnail_id();
    $image = wp_get_attachment_image_src( $image_id, 'full');
    if (isset($image[0])) {
      $eyecatch_image_url = $image[0];
    }
  } else if ($singular_sns_image_url = get_singular_sns_image_url()) {
    $eyecatch_image_url = $singular_sns_image_url;
  } else if ( preg_match( $searchPattern, $content, $image ) && !is_archive() && is_auto_post_thumbnail_enable()) {//投稿にサムネイルは無いが画像がある場合の処理
    if (isset($image[2])) {
      $eyecatch_image_url = $image[2];
    }
  } else if ( $no_image_url = get_no_image_url() ){//NO IMAGEが設定されている場合
    $eyecatch_image_url = $no_image_url;
  } else if ( $ogp_home_image_url = get_ogp_home_image_url() ){//ホームイメージが設定されている場合
    $eyecatch_image_url = $ogp_home_image_url;
  }
  return apply_filters('get_singular_eyecatch_image_url', $eyecatch_image_url);
}
endif;

//wpForo URLが含まれている場合
if ( !function_exists( 'includes_wpforo_url' ) ):
function includes_wpforo_url($url){
  if (is_wpforo_exist()) {
    if (isset(WPF()->url)) {
      return includes_string($url, WPF()->url);
    }
  }
  return false;
}
endif;

//robots.txtページかどうか
if ( !function_exists( 'is_robots_txt_page' ) ):
function is_robots_txt_page(){
  return isset($_SERVER['REQUEST_URI']) && ($_SERVER['REQUEST_URI'] == '/robots.txt');
}
endif;

//access.phpページかどうか
if ( !function_exists( 'is_analytics_access_php_page' ) ):
function is_analytics_access_php_page(){
  return isset($_SERVER['REQUEST_URI']) && includes_string($_SERVER['REQUEST_URI'], '/lib/analytics/access.php?');
}
endif;

//ログインページかどうか
if ( !function_exists( 'is_login_page' ) ):
function is_login_page() {
  return in_array($GLOBALS['pagenow'], array('wp-login.php', 'wp-register.php'));
}
endif;

//ホームURLを除いた文字列
if ( !function_exists( 'get_remove_home_url' ) ):
function get_remove_home_url($url){
  return str_replace(home_url(), '', $url);
}
endif;

//WordPressで設定されているタイムゾーンを取得する
if ( !function_exists( 'get_wordpress_timezone' ) ):
function get_wordpress_timezone(){
  return get_option('timezone_string');

}
endif;

//WordPressで設定されているメールアドレス取得する
if ( !function_exists( 'get_wordpress_admin_email' ) ):
function get_wordpress_admin_email(){
  return get_option('admin_email');
}
endif;

//固定表示されている投稿IDを取得する
if ( !function_exists( 'get_sticky_post_ids' ) ):
function get_sticky_post_ids(){
  return get_option('sticky_posts');
}
endif;

//指定カテゴリーに属する固定表示投稿IDを取得する
if ( !function_exists( 'get_sticky_post_ids_in_categories' ) ):
function get_sticky_post_ids_in_categories($category_ids, $sticky_post_ids = null){
  //クエリに安全に渡せる正の整数IDへ揃える
  $category_ids = array_values(array_unique(array_filter(array_map('intval', (array)$category_ids))));
  if (is_null($sticky_post_ids)) {
    $sticky_post_ids = get_sticky_post_ids();
  }
  $sticky_post_ids = array_values(array_unique(array_filter(array_map('intval', (array)$sticky_post_ids))));

  if (!$category_ids || !$sticky_post_ids) {
    return array();
  }

  //IDの並び順が異なっても同じ組み合わせとして扱う
  sort($category_ids, SORT_NUMERIC);
  sort($sticky_post_ids, SORT_NUMERIC);

  //同一リクエスト内で同じ組み合わせを繰り返し検索しない
  static $post_ids_cache = array();
  $cache_key = implode(',', $category_ids).'|'.implode(',', $sticky_post_ids);
  if (isset($post_ids_cache[$cache_key])) {
    return $post_ids_cache[$cache_key];
  }

  //除外対象カテゴリーと固定表示投稿の両方に該当する投稿だけを取得する
  $post_ids = get_posts(array(
    'post__in' => $sticky_post_ids,
    'category__in' => $category_ids,
    'post_type' => 'post',
    'post_status' => 'publish',
    'posts_per_page' => -1,
    'ignore_sticky_posts' => true,
    'fields' => 'ids',
  ));

  $post_ids_cache[$cache_key] = array_values(array_unique(array_filter(array_map('intval', (array)$post_ids))));
  return $post_ids_cache[$cache_key];
}
endif;

//除外カテゴリー内の固定表示投稿IDを除外投稿IDへ統合する
if ( !function_exists( 'merge_category_excluded_sticky_post_ids' ) ):
function merge_category_excluded_sticky_post_ids($exclude_post_ids, $exclude_category_ids, $sticky_post_ids = null){
  //固定表示より明示的な除外設定を優先させる
  $exclude_post_ids = array_merge(
    (array)$exclude_post_ids,
    get_sticky_post_ids_in_categories($exclude_category_ids, $sticky_post_ids)
  );

  return array_values(array_unique(array_filter(array_map('intval', $exclude_post_ids))));
}
endif;

//ホームのメインクエリで除外カテゴリー内の固定表示投稿IDを統合する
if ( !function_exists( 'merge_home_category_excluded_sticky_post_ids' ) ):
function merge_home_category_excluded_sticky_post_ids($query, $exclude_post_ids, $exclude_category_ids, $sticky_post_ids = null){
  //WordPressが固定表示投稿を再挿入するホーム1ページ目だけを対象にする
  if (!$query->is_home() || $query->is_paged() || $query->get('ignore_sticky_posts')) {
    return (array)$exclude_post_ids;
  }

  return merge_category_excluded_sticky_post_ids(
    $exclude_post_ids,
    $exclude_category_ids,
    $sticky_post_ids
  );
}
endif;

//"を\"にエスケープする
if ( !function_exists( 'get_double_quotation_escape' ) ):
function get_double_quotation_escape($str){
  return str_replace('"', '\"', $str);
}
endif;

//.htaccessへの書き込み関数
if ( !function_exists( 'add_code_to_htaccess' ) ):
function add_code_to_htaccess($resoce_file, $begin, $end, $reg){

  //設定ファイルが存在しない場合
  if (!file_exists($resoce_file)) {
    return ;
  }

  ob_start();
  require_once($resoce_file);
  $code = ob_get_clean();
  $new_code = $begin.PHP_EOL.
                trim($code).PHP_EOL.
              $end;

  //.htaccessファイルが存在する場合
  if (file_exists(get_abs_htaccess_file())) {
    //書き込む前にバックアップファイルを用意する
    $htaccess_backup_file = get_abs_htaccess_file().'.'.THEME_NAME;
    if (copy(get_abs_htaccess_file(), $htaccess_backup_file)) {
      if ($current_htaccess = @wp_filesystem_get_contents(get_abs_htaccess_file())) {

        $res = preg_match($reg, $current_htaccess, $m);

        //テーマファイル用のブラウザキャッシュコードが書き込まれている場合
        if ($res && isset($m[0])) {

        } else {//書き込まれていない場合
          //.htaccessにブラウザキャッシュの書き込みがなかった場合には単に追記する
          $last_htaccess = rtrim($current_htaccess).PHP_EOL.
                                $new_code;
          //ブラウザキャッシュを.htaccessファイルに書き込む
          wp_filesystem_put_contents(
            get_abs_htaccess_file(),
            $last_htaccess,
            0644
          );
        }
      }//wp_filesystem_get_contents
    }//copy
  } else {//.htaccessが存在しない場合
    //.htaccessファイルがない場合は、新しく生成したブラウザキャッシュが最終.htaccess書き込みファイルになる
    $last_htaccess = $new_code;
    //ブラウザキャッシュを.htaccessファイルに書き込む
    wp_filesystem_put_contents(
      get_abs_htaccess_file(),
      $last_htaccess,
      0644
    );
  }//file_exists(get_abs_htaccess_file())
}
endif;

//.htaccessのコード削除関数
if ( !function_exists( 'remove_code_from_htacccess' ) ):
function remove_code_from_htacccess($reg){
  //.htaccessファイルが存在しているとき
  if (file_exists(get_abs_htaccess_file())) {
    if ($current_htaccess = @wp_filesystem_get_contents(get_abs_htaccess_file())) {
      $res = preg_match($reg, $current_htaccess, $m);
      //書き込まれたブラウザキャッシュが見つかった場合
      if ($res && $m[0]) {
        //正規表現にマッチした.htaccessに書き込まれている現在のブラウザキャッシュを取得
        $current_code = $m[0];
        //正規表現で見つかったブラウザキャッシュコードを正規表現で削除
        $last_htaccess = str_replace($current_code, '', $current_htaccess);
        //ブラウザキャッシュを削除したコードを.htaccessファイルに書き込む
        wp_filesystem_put_contents(
          get_abs_htaccess_file(),
          $last_htaccess,
          0644
        );
      }//$res && $[0]
    }
  }//file_exists(get_abs_htaccess_file())
}
endif;

//テキスト内にtarget="_blank"が含まれるか
if ( !function_exists( 'includes_target_blalk' ) ):
function includes_target_blalk($target){
  return includes_string($target, ' target="_blank"');
}
endif;

//XMLのエスケープ
if ( !function_exists( 'xmlspecialchars' ) ):
function xmlspecialchars($string){
  return preg_replace ('/[^\x{0009}\x{000a}\x{000d}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', ' ', $string);
}
endif;

//カンマテキストを配列にする
if ( !function_exists( 'comma_text_to_array' ) ):
function comma_text_to_array($comma_text){
  $comma_text = str_replace(' ', '', $comma_text);
  if (empty($comma_text)) {
    $array = array();
  } else {
    $array = explode(',', $comma_text);
  }
  return $array;
}
endif;

//エディターカラーパレット用のキーカラー
if ( !function_exists( 'get_editor_key_color' ) ):
function get_editor_key_color(){
  $site_key_color = get_site_key_color();
  if (!empty($site_key_color)) {
    $color = $site_key_color;
  } else {
    $color = DEFAULT_EDITOR_KEY_COLOR;
  }
  return apply_filters('get_editor_key_color', $color);
}
endif;

//httpコンテンツの取得
if ( !function_exists( 'get_http_content' ) ):
function get_http_content($url){
  // WordPress標準のHTTP APIでコンテンツを取得する
  $wp_response = wp_remote_get($url, array(
    'timeout' => 2,
  ));

  // リクエストが失敗した場合はfalseを返す
  if (is_wp_error($wp_response)) {
    return false;
  }

  // レスポンスのボディを返す
  $body = wp_remote_retrieve_body($wp_response);
  return $body ? $body : false;
}
endif;

//本文を読むのにかかる時間
if ( !function_exists( 'get_time_to_content_read' ) ):
function get_time_to_content_read($content){
  $count = get_post_content_word_count($content);
  if ($count === 0) {
    return 0;
  }
  $minutes = floor($count / 600) + 1;
  return $minutes;
}
endif;

//内部URLからカテゴリーオブジェクトを取得する
if ( !function_exists( 'url_to_category_object' ) ):
function url_to_category_object($url){
  // URLをパスとクエリに分解してパラメータによる誤解析を防ぐ
  $parsed_url = wp_parse_url($url);
  if (!$parsed_url) return null;

  $path  = isset($parsed_url['path']) ? $parsed_url['path'] : '';
  $query = isset($parsed_url['query']) ? $parsed_url['query'] : '';

  // カテゴリーベース名（デフォルトは'category'）をエスケープして取得
  $category_base = get_option('category_base');
  $category_base = $category_base ? preg_quote(trim($category_base, '/'), '/') : 'category';

  // パスからの取得判定（パーマリンク形式）
  if ($path) {
    // 階層構造（親/子カテゴリ）を考慮し、ベース名以降を丸ごと取得
    $reg = '{/'.$category_base.'/(.+)}';
    if (preg_match($reg, $path, $m)) {
      $category_path = trim($m[1], '/');
      if ($category_path) {
        $category = get_category_by_path($category_path, false);
        if ($category && !is_wp_error($category)) {
          return $category;
        }
      }
    }
  }

  // クエリからの取得判定（?cat=形式）
  if ($query) {
    parse_str($query, $query_params);
    if (!empty($query_params['cat'])) {
      $category = get_category($query_params['cat']);
      if ($category && !is_wp_error($category)) {
        return $category;
      }
    }
  }

  return null;
}
endif;

//内部URLからタグオブジェクトを取得する
if ( !function_exists( 'url_to_tag_object' ) ):
function url_to_tag_object($url){
  // URLをパスとクエリに分解
  $parsed_url = wp_parse_url($url);
  if (!$parsed_url) return null;

  $path  = isset($parsed_url['path']) ? $parsed_url['path'] : '';
  $query = isset($parsed_url['query']) ? $parsed_url['query'] : '';

  // タグベース名（デフォルトは'tag'）をエスケープして取得
  $tag_base = get_option('tag_base');
  $tag_base = $tag_base ? preg_quote(trim($tag_base, '/'), '/') : 'tag';

  // パスからの取得判定（パーマリンク形式）
  if ($path) {
    // タグは階層を持たないため、直後のスラッシュまでをスラグとして取得
    $reg = '{/'.$tag_base.'/([^/]+)}';
    if (preg_match($reg, $path, $m)) {
      $slug = trim($m[1], '/');
      if ($slug) {
        $tag = get_term_by('slug', $slug, 'post_tag');
        if ($tag && !is_wp_error($tag)) {
          return $tag;
        }
      }
    }
  }

  // クエリからの取得判定（?tag=形式）
  if ($query) {
    parse_str($query, $query_params);
    // パス判定用の $tag_base は preg_quote 済みのためクエリキーには使えず、元の値を再取得
    $tag_base_raw = get_option('tag_base') ?: 'tag';
    if (!empty($query_params[$tag_base_raw])) {
      $slug = $query_params[$tag_base_raw];
      $tag = get_term_by('slug', $slug, 'post_tag');
      if ($tag && !is_wp_error($tag)) {
        return $tag;
      }
    }
  }

  return null;
}
endif;

//有効なショートコードアイテムを保持しているか
if ( !function_exists( 'has_valid_shortcode_item' ) ):
function has_valid_shortcode_item($shortcodes){
  $items = array_filter($shortcodes, function($v, $k) { return $v->visible === "1"; }, ARRAY_FILTER_USE_BOTH);
  return !empty($items);
}
endif;

//不要なショートコードを除外した文字列を返す
if ( !function_exists( 'get_shortcode_removed_content' ) ):
function get_shortcode_removed_content($content){
  global $shortcode_tags;
  $removed_tags = array('toc', 'amazon', 'rakuten', 'navi', 'new_list', 'popular_list', 'author_box', 'rank', 'star');
  // 既存の除外対象に含まれる登録済み派生ショートコード名の取得
  foreach (array_keys((array) $shortcode_tags) as $tag) {
    if (preg_match('/^(?:toc|amazon|rakuten|navi|new_list|popular_list|author_box|rank|star)/', $tag)) {
      $removed_tags[] = $tag;
    }
  }
  // 隣接する別ショートコードを巻き込まないWordPress標準の構文による除去
  $removed_content = preg_replace('/' . get_shortcode_regex(array_unique($removed_tags)) . '/s', '', $content);
  // 隣接する通常のショートコードを維持したエスケープ表記の除去
  $removed_content = preg_replace('/\[\[[^\r\n]*?\]\]/', '', $removed_content);
  $removed_content = apply_filters('get_shortcode_removed_content', $removed_content);
  return $removed_content;
}
endif;

//get_template_partに関するフック付加
if ( !function_exists( 'cocoon_template_part' ) ):
function cocoon_template_part($slug, $name = null, $args = []){

  $args = apply_filters("cocoon_part_args__{$slug}", $args, $name);
  // 配列以外の値によるエラーを防止
  if (!is_array($args)) {
    $args = [];
  }

  // テンプレート読み込み前に発火させ、フック名「before」と実行順序を一致させる
  // WP内部で判定されるためhas_filterを省略
  do_action("cocoon_part_before__{$slug}", $name, $args);

  ob_start();
  get_template_part($slug, $name, $args);
  $content = ob_get_clean();

  // WP内部で判定されるためhas_filterを省略
  $content = apply_filters("cocoon_part__{$slug}", $content, $name, $args);

  // 配列等による表示崩れを防止
  echo (string) $content;

  // WP内部で判定されるためhas_filterを省略
  do_action("cocoon_part_after__{$slug}", $name, $args);
}
endif;

//テンプレートのタグ取得
if ( !function_exists( 'get_template_part_tag' ) ):
function get_template_part_tag($slug){
  ob_start();
  cocoon_template_part($slug);
  return ob_get_clean();
}
endif;

//モバイルメニューボタンタグの取得
if ( !function_exists( 'get_mobile_navi_button_tag' ) ):
function get_mobile_navi_button_tag(){
  return get_template_part_tag('tmp/mobile-navi-button');
}
endif;

//モバイルホームボタンタグの取得
if ( !function_exists( 'get_mobile_home_button_tag' ) ):
function get_mobile_home_button_tag(){
  return get_template_part_tag('tmp/mobile-home-button');
}
endif;

//モバイル検索ボタンタグの取得
if ( !function_exists( 'get_mobile_search_button_tag' ) ):
function get_mobile_search_button_tag(){
  return get_template_part_tag('tmp/mobile-search-button');
}
endif;

//モバイルトップボタンタグの取得
if ( !function_exists( 'get_mobile_top_button_tag' ) ):
function get_mobile_top_button_tag(){
  return get_template_part_tag('tmp/mobile-top-button');
}
endif;

//モバイルサイドバーボタンタグの取得
if ( !function_exists( 'get_mobile_sidebar_button_tag' ) ):
function get_mobile_sidebar_button_tag(){
  return get_template_part_tag('tmp/mobile-sidebar-button');
}
endif;

//モバイル目次ボタンタグの取得
if ( !function_exists( 'get_mobile_toc_button_tag' ) ):
function get_mobile_toc_button_tag(){
  return get_template_part_tag('tmp/mobile-toc-button');
}
endif;

//モバイルシェアボタンタグの取得
if ( !function_exists( 'get_mobile_share_button_tag' ) ):
function get_mobile_share_button_tag(){
  return get_template_part_tag('tmp/mobile-share-button');
}
endif;

//モバイルフォローボタンタグの取得
if ( !function_exists( 'get_mobile_follow_button_tag' ) ):
function get_mobile_follow_button_tag(){
  return get_template_part_tag('tmp/mobile-follow-button');
}
endif;

//モバイル前へボタンタグの取得
if ( !function_exists( 'get_mobile_prev_button_tag' ) ):
function get_mobile_prev_button_tag(){
  return get_template_part_tag('tmp/mobile-prev-button');
}
endif;

//モバイル次へボタンタグの取得
if ( !function_exists( 'get_mobile_next_button_tag' ) ):
function get_mobile_next_button_tag(){
  return get_template_part_tag('tmp/mobile-next-button');
}
endif;

//モバイルロゴボタンタグの取得
if ( !function_exists( 'get_mobile_logo_button_tag' ) ):
function get_mobile_logo_button_tag(){
  return get_template_part_tag('tmp/mobile-logo-button');
}
endif;

//コメントボタンタグの取得
if ( !function_exists( 'get_mobile_comments_button_tag' ) ):
function get_mobile_comments_button_tag(){
  return get_template_part_tag('tmp/mobile-comments-button');
}
endif;

//確実にホームパスを取得するget_home_path関数
if ( !function_exists( 'get_abs_home_path' ) ):
function get_abs_home_path(){
  $site_url = get_site_url(null, '/');
  $home_url = get_home_url(null, '/');

  if ($site_url == $home_url) {
    return ABSPATH;
  } else {
    if (includes_string($site_url, $home_url)) {
      $dir = str_replace($home_url, '', $site_url);

      $home_path = preg_replace('/'.preg_quote($dir, '/').'$/', '', ABSPATH);
      return $home_path;
    } else {
      return ABSPATH;
    }
  }
}
endif;

//.htaccessファイルの取得
if ( !function_exists( 'get_abs_htaccess_file' ) ):
function get_abs_htaccess_file(){
  return get_abs_home_path().'.htaccess';
}
endif;

//ブログカードコンテンツ
if ( !function_exists( 'fix_blogcard_content' ) ):
function fix_blogcard_content($the_content){
  $the_content = str_replace('</p><p>', "</p>\n<p>", $the_content);
  $the_content = preg_replace('{<p> +}', '<p>', $the_content);
  $the_content = preg_replace('{ +</p>}', '</p>', $the_content);
  return $the_content;
}
endif;


//タームのメタデーターが存在しているか
if ( !function_exists( 'term_metadata_exists' ) ):
function term_metadata_exists($term_id, $meta_key){
  return metadata_exists('term', $term_id, $meta_key);
}
endif;

//スキン制御変数をクリアしてバックアップする
if ( !function_exists( 'clear_global_skin_theme_options' ) ):
function clear_global_skin_theme_options(){
  global $_THEME_OPTIONS, $_FORM_SKIN_OPTIONS;
  $_FORM_SKIN_OPTIONS = $_THEME_OPTIONS;
  $_THEME_OPTIONS = array();
}
endif;

//スキン制御変数を元に戻す
if ( !function_exists( 'restore_global_skin_theme_options' ) ):
function restore_global_skin_theme_options(){
  global $_THEME_OPTIONS, $_FORM_SKIN_OPTIONS;
  $_THEME_OPTIONS = $_FORM_SKIN_OPTIONS;
}
endif;

//拡張エディターカラーのスタイル生成
if ( !function_exists( 'generate_block_editor_color_style' ) ):
function generate_block_editor_color_style($class, $name, $color_code, $is_all = false){?>
<?php if($class = 'bb-'.$name || $is_all): ?>
.blank-box.bb-<?php echo $name; ?> {
  border-color: <?php echo $color_code; ?>;
}

.blank-box.bb-tab.bb-<?php echo $name; ?>::before {
  background-color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'btn-wrap-'.$name || $is_all): ?>
.btn-<?php echo $name; ?>, .btn-wrap.btn-wrap-<?php echo $name; ?> > a {
  background-color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'mc-'.$name || $is_all): ?>
.mc-<?php echo $name; ?> {
  background-color: <?php echo $color_code; ?>;
  color: #fff;
  border: none;
}
.mc-<?php echo $name; ?>.micro-bottom::after {
  border-bottom-color: <?php echo $color_code; ?>;
  border-top-color: transparent;
}
.mc-<?php echo $name; ?>::before {
  border-top-color: transparent;
  border-bottom-color: transparent;
}
.mc-<?php echo $name; ?>::after {
  border-top-color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'cb-'.$name || $is_all): ?>
.cb-<?php echo $name; ?>.caption-box {
  border-color: <?php echo $color_code; ?>;
}
.cb-<?php echo $name; ?> .caption-box-label {
  background-color: <?php echo $color_code; ?>;
  color: #fff;
}
<?php endif; ?>

<?php if($class = 'tcb-'.$name || $is_all): ?>
.tcb-<?php echo $name; ?> .tab-caption-box-label {
  background-color: <?php echo $color_code; ?>;
  color: #fff;
}
.tcb-<?php echo $name; ?> .tab-caption-box-content {
  border-color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'lb-'.$name || $is_all): ?>
.lb-<?php echo $name; ?> .label-box-content {
  border-color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'tb-'.$name || $is_all): ?>
.tb-<?php echo $name; ?> .toggle-button {
  border: 2px solid <?php echo $color_code; ?>;
  background: <?php echo $color_code; ?>;
  color: #fff;
}
.tb-<?php echo $name; ?> .toggle-button::before {
  color: #ccc;
}
.tb-<?php echo $name; ?> .toggle-checkbox:checked ~ .toggle-content {
  border-color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'llc-'.$name || $is_all): ?>
.iic-<?php echo $name; ?> li::before {
  color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'has-'.$name.'-color' || $is_all): ?>
div .has-<?php echo $name; ?>-color {
  color: <?php echo $color_code; ?>;
}
<?php endif; ?>

<?php if($class = 'has-'.$name.'-background-color' || $is_all): ?>
div .has-<?php echo $name; ?>-background-color {
  background-color: <?php echo $color_code; ?>;
}
<?php endif; ?>
<?php
}
endif;

//拡張エディターカラーのスタイル取得
if ( !function_exists( 'get_block_editor_color_style' ) ):
function get_block_editor_color_style($class, $name, $color_code, $is_all = false){
  ob_start();
  generate_block_editor_color_style($class, $name, $color_code, $is_all);
  return ob_get_clean();
}
endif;

//タブレットをモバイルとしないモバイル判定関数
if ( !function_exists( 'is_mobile' ) ):
//スマートフォン表示分岐
function is_mobile(){
  if (!isset($_SERVER['HTTP_USER_AGENT'])) {
    return false;
  }
  $useragents = array(
    'iPhone', // iPhone
    'iPod', // iPod touch
    'Android.*Mobile', // 1.5+ Android *** Only mobile
    'Windows.*Phone', // *** Windows Phone
    'dream', // Pre 1.5 Android
    'CUPCAKE', // 1.5+ Android
    'blackberry9500', // Storm
    'blackberry9530', // Storm
    'blackberry9520', // Storm v2
    'blackberry9550', // Storm v2
    'blackberry9800', // Torch
    'webOS', // Palm Pre Experimental
    'incognito', // Other iPhone browser
    'webmate' ,// Other iPhone browser
    'Mobile.*Firefox', // Firefox OS
    'Opera Mini', // Opera Mini Browser
    'BB10', // BlackBerry 10
  );
  $pattern = '/'.implode('|', $useragents).'/i';
  return preg_match($pattern, $_SERVER['HTTP_USER_AGENT']);
}
endif;

//iOSかどうかを判定する
//https://net-viz.info/archives/409/
function is_ios() {
  if (!isset($_SERVER['HTTP_USER_AGENT'])) {
    return false;
  }
  $is_ipad = (bool) strpos($_SERVER['HTTP_USER_AGENT'],'iPad');
  global $is_iphone;
  if ($is_iphone || $is_ipad) {
    return true;
  }
}

//Font Awesome5変換
if ( !function_exists( 'change_fa' ) ):
function change_fa($buffer){
  if (
    is_site_icon_font_font_awesome_5()
    && preg_match_all('/<([a-z]+ [^>]*?class=")((fa fa-[a-z\-]+)[^"]*?)("[^>]*?)>/i', $buffer, $m)
  ) {
    $fa4_alls = $m[0];
    $befores = $m[1];
    $classes = $m[2];
    $fa4_classes = $m[3];
    $afters = $m[4];
    $list = get_font_awesome_exchange_list();
    $i = 0;
    foreach ($fa4_classes as $fa4_class) {
      $fa5_class = str_replace('fa ', 'fas ', $fa4_class);
      foreach ($list as $ex) {
        $fa4 = $ex[0];
        $fa5 = $ex[1];
        //_v($fa4.'============'.$fa4_class);
        if ($fa4 == $fa4_class) {
          //_v($fa4.'============'.$fa4_class);
          $fa5_class = $fa5;
          continue;
        }
      }
      $fa4_all_tag = $fa4_alls[$i];
      $fa5_all_tag = str_replace($fa4_class, $fa5_class, $fa4_all_tag);
      $buffer = str_replace($fa4_all_tag, $fa5_all_tag, $buffer);
      $i++;
    }
  } elseif (
    is_site_icon_font_font_awesome_4() &&
    preg_match_all('/<([a-z]+ [^>]*?class=")((fa[srb] fa-[a-z\-]+)[^"]*?)("[^>]*?)>/i', $buffer, $m)
  ){
    //_v($m);
    $fa5_alls = $m[0];
    $befores = $m[1];
    $classes = $m[2];
    $fa5_classes = $m[3];
    //_v($fa5_classes);
    $afters = $m[4];
    $list = get_font_awesome_exchange_list();
    $i = 0;
    foreach ($fa5_classes as $fa5_class) {
      //_v($i);
      $fa4_class = str_replace('fas ', 'fa ', $fa5_class);
      foreach ($list as $ex) {
        $fa5 = $ex[1];
        $fa4 = $ex[0];
        //_v($fa5.'============'.$fa5_class);
        if ($fa5 == $fa5_class) {
          //_v($fa5.'============'.$fa5_class);
          $fa4_class = $fa4;
          continue;
        }
      }
      $fa5_all_tag = $fa5_alls[$i];
      $fa4_all_tag = str_replace($fa5_class, $fa4_class, $fa5_all_tag);
      $buffer = str_replace($fa5_all_tag, $fa4_all_tag, $buffer);
      $i++;
    }
  }
  return $buffer;
}
endif;

//WordPress「表示設定」の「1ページに表示する最大投稿数」を取得する
if ( !function_exists( 'get_option_posts_per_page' ) ):
function get_option_posts_per_page(){
  return intval(get_option('posts_per_page'));
}
endif;

//カテゴリーIDからカテゴリー名を取得
if ( !function_exists( 'get_category_name_by_id' ) ):
function get_category_name_by_id($id){
  $category_name = '';
  //カテゴリIDからカテゴリ情報取得
  $category = get_category($id);
  if (isset($category->cat_name)) {
    //カテゴリー名表示
    $category_name = $category->cat_name;
  }
  return apply_filters('get_category_name_by_id', $category_name, $id);
}
endif;

//target=_blankの場合はrel=noopenerを取得
if ( !function_exists( 'get_rel_by_target' ) ):
function get_rel_by_target($target){
  if ($target == '_blank') {
    return ' rel="noopener"';
  }
}
endif;

//存在するカテゴリIDかどうか
if ( !function_exists( 'is_category_exist' ) ):
function is_category_exist($cat_id){
  $is_exist = is_numeric($cat_id) && get_category($cat_id);
  return apply_filters('is_category_exist', $is_exist, $cat_id);
}
endif;

//管理ページが投稿か
if ( !function_exists( 'is_admin_single' ) ):
function is_admin_single(){
  global $post_type;
  return $post_type !== 'page';
}
endif;

//管理ページが固定ページか
if ( !function_exists( 'is_admin_page' ) ):
function is_admin_page(){
  global $post_type;
  return $post_type === 'page';
}
endif;

//URLがAmazonかどうか
if ( !function_exists( 'is_amazon_site_page' ) ):
function is_amazon_site_page($URI){
  if (empty($URI) || !is_string($URI)) return false;
  return includes_string($URI, '//amzn.to/') || includes_string($URI, '//www.amazon.co');
}
endif;

//URLが楽天かどうか
if ( !function_exists( 'is_rakuten_site_page' ) ):
function is_rakuten_site_page($URI){
  if (empty($URI) || !is_string($URI)) return false;
  return includes_string($URI, '//a.r10.to/') || preg_match('{//.+\.rakuten\.co\.jp/}', $URI);
}
endif;

//投稿の個別noindex idをすべて取得する
if ( !function_exists( 'get_postmeta_value_enable_post_ids' ) ):
function get_postmeta_value_enable_post_ids($meta_key){
  global $wpdb;
  $query = $wpdb->prepare("SELECT DISTINCT GROUP_CONCAT(post_id) AS ids FROM `{$wpdb->prefix}postmeta` WHERE (meta_key = %s) AND (meta_value = 1)", $meta_key);
  $res = $wpdb->get_results($query);
  $result = (isset($res[0]) && $res[0]->ids) ? explode(',', $res[0]->ids) : array();
  return $result;
}
endif;

//カテゴリーの個別noindex idをすべて取得する
if ( !function_exists( 'get_termmeta_value_enable_ids' ) ):
function get_termmeta_value_enable_ids($meta_key){
  global $wpdb;
  $query = $wpdb->prepare("SELECT DISTINCT GROUP_CONCAT(term_id) AS ids FROM `{$wpdb->prefix}termmeta` WHERE (meta_key = %s) AND (meta_value = 1)", $meta_key);
  $res = $wpdb->get_results($query);
  $ids = (isset($res[0]) && $res[0]->ids) ? explode(',', $res[0]->ids) : array();
  $result = array();
  if ($meta_key === 'the_category_noindex') {
    foreach ($ids as $id) {
      if (get_category($id)) {
        array_push($result, $id);
      }
    }
  }
  if ($meta_key === 'the_tag_noindex') {
    foreach ($ids as $id) {
      if (get_tag($id)) {
        array_push($result, $id);
      }
    }
  }
  return $result;
}
endif;

//WordPressバージョンが5.5以上かどうか
if ( !function_exists( 'is_wp_5_5_or_over' ) ):
function is_wp_5_5_or_over(){
  return version_compare( get_bloginfo('version'), '5.5', '>=' );
}
endif;

//WordPressバージョンが5.8以上かどうか
if ( !function_exists( 'is_wp_5_8_or_over' ) ):
function is_wp_5_8_or_over(){
  return version_compare( get_bloginfo('version'), '5.8', '>=' );
}
endif;

//WordPressバージョンが6.1以上かどうか
if ( !function_exists( 'is_wp_6_1_or_over' ) ):
function is_wp_6_1_or_over(){
  return version_compare( get_bloginfo('version'), '6.1', '>=' );
}
endif;

//WordPressバージョンが6.2以上かどうか
if ( !function_exists( 'is_wp_6_2_or_over' ) ):
function is_wp_6_2_or_over(){
  return version_compare( get_bloginfo('version'), '6.2', '>=' );
}
endif;

//WordPressバージョンが6.5以上かどうか
if ( !function_exists( 'is_wp_6_5_or_over' ) ):
function is_wp_6_5_or_over(){
  return version_compare( get_bloginfo('version'), '6.5', '>=' );
}
endif;

//WordPress5.5からのLazy Loadが有効な環境かどうか
if ( !function_exists( 'is_wp_lazy_load_valid' ) ):
function is_wp_lazy_load_valid(){
  global $is_safari;
  return is_wp_5_5_or_over() && !$is_safari;
}
endif;

//エディターでページタイプでスタイルを変更する用のclassを出力
if ( !function_exists( 'get_editor_page_type_class' ) ):
function get_editor_page_type_class(){
  $page_type = '';
  if (is_singular_page_type_wide()) {
    $page_type = ' page-type-wide';
  } elseif (is_singular_page_type_full_wide()) {
    $page_type = ' page-type-full-wide';
  }
  return $page_type;
}
endif;

if ( !function_exists( 'use_gutenberg_editor' ) ):
function use_gutenberg_editor(){
  $current_screen = get_current_screen();
  // 画面情報がない場合はメソッド確認を省略し、旧Gutenbergの判定は残す。
  return ( $current_screen && method_exists( $current_screen, 'is_block_editor' ) && $current_screen->is_block_editor() ) || ( function_exists( 'is_gutenberg_page' ) && is_gutenberg_page() );
}
endif;

//ピクセル数を数字にする
if ( !function_exists( 'px_to_int' ) ):
function px_to_int($px){
  return intval(str_replace('px', '', $px));
}
endif;

//著者プロフィールページのURLを取得
if ( !function_exists( 'get_author_profile_page_url' ) ):
function get_author_profile_page_url(){
  if (is_post_author_visible() && get_the_author()) {
    $author_id = get_the_author_meta( 'ID' );
    $profile_page_url = get_the_author_profile_page_url($author_id);
    if ($profile_page_url) {
      $url = $profile_page_url;
    } else {
      $url = get_author_posts_url( $author_id );
    }
  } else {
    $url = home_url();
  }
  return $url;
}
endif;
//関数のエイリアス（後から削除する可能性あり）
if ( !function_exists( 'get_the_auther_profile_page_url' ) ):
function get_the_auther_profile_page_url(){
  return get_author_profile_page_url();
}
endif;

//著者プロフィール名前を取得
if ( !function_exists( 'get_author_profile_name' ) ):
function get_author_profile_name(){
  if (is_post_author_visible() && get_the_author()) {
    $name = get_the_author();
  } else {
    $name = get_bloginfo('name');
  }
  return $name;
}
endif;
//関数のエイリアス（後から削除する可能性あり）
if ( !function_exists( 'get_the_auther_profile_name' ) ):
function get_the_auther_profile_name(){
  return get_author_profile_name();
}
endif;


//フロントページタイプの取得
if ( !function_exists( 'get_front_page_type_class' ) ):
function get_front_page_type_class(){
  return 'front-page-type-'.str_replace('_', '-', get_front_page_type());;
}
endif;

//RESTリクエストかどうか
if ( !function_exists( 'is_rest' ) ):
function is_rest() {
  return ( defined( 'REST_REQUEST' ) && REST_REQUEST );
}
endif;

//HTML要素の最外部にエディター用のリンク無効化クラスを付与
if ( !function_exists( 'add_editor_no_link_click_class' ) ):
function add_editor_no_link_click_class( $html ) {
  // 想定外入力は無変換で返し、呼び出し側での表示崩れを防ぐ。
  if ( !is_string( $html ) || $html === '' ) {
    return $html;
  }

  // 先頭タグ前にHTMLコメントがあっても最初の開始タグを対象にする。
  // 属性値内の > で切れないよう、属性値を "..."/\'...\'/空白なし文字列 として個別にマッチさせる。
  $pattern = '/^(\s*(?:<!--[\s\S]*?-->\s*)*)<([a-zA-Z][a-zA-Z0-9:-]*)((?:\s+(?:[^>"\'=\s]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*))?|\s))*)>/s';
  // preg_replace_callback は PCRE エラー時に null を返すため、失敗時は元の HTML を維持する。
  $result = preg_replace_callback(
    $pattern,
    function( $matches ) {
      $prefix = $matches[1];
      $tag_name = $matches[2];
      $attrs = $matches[3];

      // class 属性がある場合は既存クラスを温存したまま先頭に追加する。
      // クォート付き（class="foo"）とクォート無し（class=foo）の両方に対応する。
      if ( preg_match( '/\bclass\s*=\s*([\'\"])(.*?)\1/is', $attrs, $class_matches ) ) {
        // クォート付き class 属性。
        $class_value = trim( $class_matches[2] );
        $classes = preg_split( '/\s+/', $class_value, -1, PREG_SPLIT_NO_EMPTY );
        if ( !in_array( 'cocoon-editor-no-link-click', $classes, true ) ) {
          array_unshift( $classes, 'cocoon-editor-no-link-click' );
        }
        $new_class = implode( ' ', $classes );
        $attrs = preg_replace_callback(
          '/\bclass\s*=\s*([\'\"])(.*?)\1/is',
          function( $class_attr_matches ) use ( $new_class ) {
            return 'class=' . $class_attr_matches[1] . $new_class . $class_attr_matches[1];
          },
          $attrs,
          1
        );
      } elseif ( preg_match( '/\bclass\s*=\s*([^\s>"\']+)/i', $attrs, $class_matches ) ) {
        // クォート無し class 属性（class=foo）。値は単一トークンのみ。
        $class_value = $class_matches[1];
        if ( $class_value !== 'cocoon-editor-no-link-click' ) {
          $new_class = 'cocoon-editor-no-link-click ' . $class_value;
        } else {
          $new_class = $class_value;
        }
        // クォート付きに正規化して置換する。
        $attrs = preg_replace(
          '/\bclass\s*=\s*[^\s>"\']+/i',
          'class="' . $new_class . '"',
          $attrs,
          1
        );
      } else {
        // class 属性がない要素には新規で付与する。
        $attrs .= ' class="cocoon-editor-no-link-click"';
      }

      return $prefix . '<' . $tag_name . $attrs . '>';
    },
    $html,
    1
  );
  if ( $result !== null ) {
    $html = $result;
  }

  // エディタープレビューではリンク遷移を防ぐために操作用属性を補助付与。
  // WP_HTML_Tag_Processor は属性値内の > やスクリプト・コメント内のタグを正しく扱える。
  if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
    $processor = new WP_HTML_Tag_Processor( $html );
    while ( $processor->next_tag( 'a' ) ) {
      if ( null === $processor->get_attribute( 'tabindex' ) ) {
        $processor->set_attribute( 'tabindex', '-1' );
      }
      if ( null === $processor->get_attribute( 'aria-disabled' ) ) {
        $processor->set_attribute( 'aria-disabled', 'true' );
      }
      if ( null === $processor->get_attribute( 'onclick' ) ) {
        $processor->set_attribute( 'onclick', 'return false;' );
      }
    }
    $html = $processor->get_updated_html();
  } else {
    // WP 6.2 未満のフォールバック: DOMDocument が使えれば正確にパースし、
    // 使えなければ正規表現で処理する（退避つき）。
    $html = _add_editor_a_tag_attrs_fallback( $html );
  }

  return $html;
}
endif;

// フォールバック用: a タグに遷移抑止属性を付与する内部関数。
// DOMDocument が利用可能ならパーサーベースで安全に処理し、
// 利用不可なら退避つき正規表現で処理する。
if ( !function_exists( '_add_editor_a_tag_attrs_fallback' ) ):
function _add_editor_a_tag_attrs_fallback( $html ) {
  // DOMDocument が利用可能ならパーサーベースで処理する。
  if ( class_exists( 'DOMDocument' ) ) {
    return _add_editor_a_tag_attrs_dom( $html );
  }

  // DOMDocument も WP_HTML_Tag_Processor もない環境: 退避つき正規表現で処理する。
  $placeholders = [];
  $counter = 0;

  // テキストコンテンツを持ちうる要素とコメントを退避して誤変換を防ぐ。
  $safe_html = preg_replace_callback(
    '/<!--.*?-->|<(script|style|textarea|pre|code|xmp|noscript)\b[^>]*>.*?<\/\1\s*>/is',
    function( $m ) use ( &$placeholders, &$counter ) {
      $key = "\x00PLACEHOLDER_" . $counter++ . "\x00";
      $placeholders[ $key ] = $m[0];
      return $key;
    },
    $html
  );
  if ( $safe_html === null ) {
    $safe_html = $html;
  }

  $a_tag_pattern = '/<a(\s+(?:[^>"\'=\s]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*))?|\s)*)>/is';
  $result = preg_replace_callback(
    $a_tag_pattern,
    function( $matches ) {
      $attrs = $matches[1];
      if ( !preg_match( '/(?:^|\s)tabindex\s*=/i', $attrs ) ) {
        $attrs .= ' tabindex="-1"';
      }
      if ( !preg_match( '/(?:^|\s)aria-disabled\s*=/i', $attrs ) ) {
        $attrs .= ' aria-disabled="true"';
      }
      if ( !preg_match( '/(?:^|\s)onclick\s*=/i', $attrs ) ) {
        $attrs .= ' onclick="return false;"';
      }
      return '<a' . $attrs . '>';
    },
    $safe_html
  );
  if ( $result !== null ) {
    $safe_html = $result;
  }

  return str_replace( array_keys( $placeholders ), array_values( $placeholders ), $safe_html );
}
endif;

// DOMDocument を使って a タグに遷移抑止属性を安全に付与する。
// HTML の構造を正確にパースするため、script/comment/pre 等の中身を誤変換しない。
if ( !function_exists( '_add_editor_a_tag_attrs_dom' ) ):
function _add_editor_a_tag_attrs_dom( $html ) {
  $doc = new DOMDocument();
  // HTMLフラグメントを扱うためラッパーで囲む。
  $wrapped = '<div id="cocoon-dom-root">' . $html . '</div>';
  // マルチバイト文字化け防止のためエンコーディングを明示する。
  $prev_errors = libxml_use_internal_errors( true );
  $doc->loadHTML(
    '<?xml encoding="UTF-8">' . $wrapped,
    LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
  );
  libxml_clear_errors();
  libxml_use_internal_errors( $prev_errors );

  $anchors = $doc->getElementsByTagName( 'a' );
  foreach ( $anchors as $a ) {
    if ( !$a->hasAttribute( 'tabindex' ) ) {
      $a->setAttribute( 'tabindex', '-1' );
    }
    if ( !$a->hasAttribute( 'aria-disabled' ) ) {
      $a->setAttribute( 'aria-disabled', 'true' );
    }
    if ( !$a->hasAttribute( 'onclick' ) ) {
      $a->setAttribute( 'onclick', 'return false;' );
    }
  }

  // ラッパーの中身のみ取り出す。
  $root = $doc->getElementById( 'cocoon-dom-root' );
  if ( !$root ) {
    return $html;
  }

  $inner = '';
  foreach ( $root->childNodes as $child ) {
    $inner .= $doc->saveHTML( $child );
  }

  return $inner;
}
endif;

//HTML内のAタグをSPANタグに変換（後方互換性用）
if ( !function_exists( 'replace_a_tags_to_span_tags' ) ):
function replace_a_tags_to_span_tags( $html ) {
  $html = str_replace('<a ', '<span ', $html);
  $html = str_replace('</a>', '</span>', $html);
  return $html;
}
endif;

//ブロックエディター画面かどうか
if ( !function_exists( 'is_block_editor_page' ) ):
function is_block_editor_page() {
  return is_admin() && has_blocks();
}
endif;

//クラシックエディター画面かどうか
if ( !function_exists( 'is_classic_editor' ) ):
function is_classic_editor() {
  // クラシックエディターが設定されているかどうかを確認
  if (class_exists('Classic_Editor') || !is_gutenberg_editor_enable() || is_classicpress()) {
      return true;
  }

  return false;
}
endif;

//色コードが暗い色かどうか（YIQ計算）
if ( !function_exists( 'is_dark_hexcolor' ) ):
function is_dark_hexcolor($hexcolor) {
  if (empty($hexcolor) || !is_string($hexcolor)) {
    return false;
  }
  // カラーコードから"#"を削除しトリム
  $hex = ltrim(trim($hexcolor), '#');

  // 半透明を含む場合(RGBA等)はアルファチャンネル部を無視する
  if (strlen($hex) === 8) {
    $hex = substr($hex, 0, 6);
  } elseif (strlen($hex) === 4) {
    $hex = substr($hex, 0, 3);
  }

  // 16進数文字列として有効かチェック（PHP 7.4+ で hexdec の Deprecated 警告を防止）
  // PHP 8.1未満では ctype_xdigit('') が true を返すため、空文字チェックを前に追加
  if ($hex === '' || !ctype_xdigit($hex)) {
    return false;
  }

  if (strlen($hex) == 3) {
    $r = hexdec(substr($hex, 0, 1).substr($hex, 0, 1));
    $g = hexdec(substr($hex, 1, 1).substr($hex, 1, 1));
    $b = hexdec(substr($hex, 2, 1).substr($hex, 2, 1));
  } elseif (strlen($hex) == 6) {
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
  } else {
    // 判定できない場合（カラーネーム等）はfalseを返す
    return false;
  }

  // W3CガイドラインによるYIQ輝度計算
  $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;

  // 輝度が128未満なら暗いと判定
  return $yiq < 128;
}
endif;

//使用言語が韓国語かどうか
if ( !function_exists( 'is_wp_language_korean' ) ):
function is_wp_language_korean() {
  // WordPressの現在の言語を取得
  $current_language = get_locale();

  // 言語が韓国語（`ko_KR`）であるかどうかを判別
  if ($current_language === 'ko_KR') {
      return true;
  } else {
      return false;
  }
}
endif;

//使用言語が繁體中文かどうか
if ( !function_exists( 'is_wp_language_traditional_chinese' ) ):
function is_wp_language_traditional_chinese() {
  // WordPressの現在の言語を取得
  $current_language = get_locale();

  // 言語が繁體中文（`zh_TW`）であるかどうかを判別
  if ($current_language === 'zh_TW') {
      return true;
  } else {
      return false;
  }
}
endif;

//文章内にtocショートコードが使われているか
if ( !function_exists( 'is_toc_shortcode_includes' ) ):
function is_toc_shortcode_includes($content) {
  return preg_match(TOC_SHORTCODE_REG, $content, $m);
}
endif;

//カレントページのURLを取得する
if ( !function_exists( 'get_current_page_url' ) ):
function get_current_page_url() {
  global $wp;

  // CLI/Cronなど $wp が未初期化の場合はホームURLを返す（Fatal回避）
  if (!is_object($wp) || !isset($wp->request)) {
    return home_url('');
  }

  return home_url(add_query_arg(array(), $wp->request));
}
endif;

//URLがカレントページと同じかどうか判定する（無限ループ防止用など）
if ( !function_exists( 'is_current_url_same' ) ):
function is_current_url_same($url) {
  if (empty($url) || !is_string($url)) return false;

  // 現在のページURL（フロント）を比較対象とする
  $urls_to_check = array(get_current_page_url());
  // アーカイブページ等では get_the_ID() がループ先頭の投稿IDを返し誤判定になるため
  // is_singular() のとき（個別の投稿・固定ページ）のみ投稿IDによるチェックを行う
  if ( is_singular() ) {
    $post_id = get_the_ID();
    if ($post_id) {
      $urls_to_check[] = get_permalink($post_id);
    }
  } elseif ( defined('REST_REQUEST') && REST_REQUEST ) {
    // REST API経由の描画時（Gutenbergブロックプレビュー等）は
    // is_singular() が false になるため get_post() から現在投稿を補完する
    $current_post = get_post();
    if ($current_post && $current_post->ID) {
      $urls_to_check[] = get_permalink($current_post->ID);
    }
  }

  $target = trim($url);
  $parsed_t = wp_parse_url($target);
  if (empty($parsed_t)) return false;

  $host_t = preg_replace('/^www\./i', '', strtolower(isset($parsed_t['host']) ? $parsed_t['host'] : ''));
  // ホスト名単体に対してPunycodeデコードを適用する
  // punycode_decode() はフルURL用ラッパーのため、ホスト名だけにはPunycodeクラスを直接使用する
  if (class_exists('Punycode') && $host_t) {
    $punycode = new Punycode();
    $host_t = $punycode->decode($host_t);
  }
  if (empty($host_t)) return false; // ホスト名が取得できない場合は別サイト（または相対パス等）とみなす

  $path_t = rawurldecode(isset($parsed_t['path']) ? $parsed_t['path'] : '');
  $path_t = untrailingslashit(preg_replace('#/+#', '/', ltrim($path_t, '/')));
  $query_t = isset($parsed_t['query']) ? $parsed_t['query'] : '';
  parse_str($query_t, $arr_t);

  foreach ($urls_to_check as $current) {
    if (empty($current) || !is_string($current)) continue;

    $parsed_c = wp_parse_url($current);
    if (empty($parsed_c)) continue;

    // ホスト名の比較
    $host_c = preg_replace('/^www\./i', '', strtolower(isset($parsed_c['host']) ? $parsed_c['host'] : ''));
    // ホスト名単体に対してPunycodeデコードを適用する
    if (class_exists('Punycode') && $host_c) {
      $punycode = new Punycode();
      $host_c = $punycode->decode($host_c);
    }
    if (empty($host_c) || $host_c !== $host_t) continue;

    // パスの比較
    $path_c = rawurldecode(isset($parsed_c['path']) ? $parsed_c['path'] : '');
    $path_c = untrailingslashit(preg_replace('#/+#', '/', ltrim($path_c, '/')));
    if ($path_c !== $path_t) continue;

    // クエリストリングの比較
    $query_c = isset($parsed_c['query']) ? $parsed_c['query'] : '';
    if ($query_c || $query_t) {
      parse_str($query_c, $arr_c);
      if ($arr_c != $arr_t) continue;
    }

    // 全て一致した（自己参照と判定）
    return true;
  }

  return false;
}
endif;

//JSON・CSVスキンが持つ表示文言の翻訳
if ( !function_exists( 'translate_skin_option_value' ) ):
function translate_skin_option_value($name, $value) {
  $translatable_option_names = array(
    'comment_information_message',
    'appeal_area_title',
    'appeal_area_message',
    'appeal_area_button_message',
  );

  if (!is_string($value) || !in_array($name, $translatable_option_names, true)) {
    return $value;
  }

  //初期化前の翻訳読込を避け、after_setup_themeでの再翻訳まで原文の維持
  if (!did_action('after_setup_theme')) {
    return $value;
  }

  //動的な設定値のPOT登録に必要な翻訳原文の静的な列挙
  $translations = array(
    '<div class="blank-box bb-red">誹謗中傷は予告なく削除します</div>' => __( '<div class="blank-box bb-red">誹謗中傷は予告なく削除します</div>', THEME_NAME ),
    'スキンから入力したタイトル' => __( 'スキンから入力したタイトル', THEME_NAME ),
    'スキンから入力したアピールエリアメッセージです。' => __( 'スキンから入力したアピールエリアメッセージです。', THEME_NAME ),
    'スキンボタンキャプション' => __( 'スキンボタンキャプション', THEME_NAME ),
  );

  return isset($translations[$value]) ? $translations[$value] : $value;
}
endif;

//テーマ翻訳の読込後における先行読込済みスキン表示文言の再翻訳
if ( !function_exists( 'translate_loaded_skin_options' ) ):
function translate_loaded_skin_options() {
  global $_THEME_OPTIONS;

  if (!is_array($_THEME_OPTIONS)) {
    return;
  }

  foreach ($_THEME_OPTIONS as $name => $value) {
    $_THEME_OPTIONS[$name] = translate_skin_option_value($name, $value);
  }
}
endif;
add_action( 'after_setup_theme', 'translate_loaded_skin_options', 20 );

// Cocoonスキンセッティング関数
if ( !function_exists( 'cocoon_skin_settings' ) ):
function cocoon_skin_settings() {
  global $_THEME_OPTIONS;
  $temp_options = $_THEME_OPTIONS;

  //スキン用のfunctions.phpがある場合
  $php_file_path = url_to_local(get_skin_php_url());
  if (file_exists($php_file_path)) {
    require_once $php_file_path;
  }

  //スキン制御がある場合は配列をマージ
  if (is_array($_THEME_OPTIONS)) {
    $_THEME_OPTIONS = array_merge($temp_options, $_THEME_OPTIONS);
  }
  //スキン側で関数で指定されている場合
  if ( function_exists( 'get_skin_theme_options' ) ){
    $options = get_skin_theme_options();
    if (is_array($options)) {
      $_THEME_OPTIONS = array_merge($_THEME_OPTIONS, $options);
    }
  }

  //スキン用のoption.csvがある場合
  $csv_file_path = url_to_local(get_skin_csv_url());
  if (file_exists($csv_file_path)) {
    $csv_file = new SplFileObject($csv_file_path);
    $csv_file->setFlags(SplFileObject::READ_CSV);
    foreach ($csv_file as $line) {
      //終端の空行を除く処理　空行の場合に取れる値は後述
      if(isset($line[0]) && isset($line[1])){
        $name = trim($line[0]);
        $value = trim($line[1]);
        //配列オプション名
        $array_opsion_mames = array(
          'exclude_widget_classes',
          'exclude_widget_area_ids',
        );
        if (in_array($name, $array_opsion_mames) && includes_string($value, ',')) {
          $value = explode(',', $value);
        }
        $_THEME_OPTIONS[$name] = translate_skin_option_value($name, $value);
      }
    }
  }

  //スキン用のoption.jsonがある場合
  $json_file_path = url_to_local(get_skin_json_url());
  if (file_exists($json_file_path)) {
    $json = wp_filesystem_get_contents($json_file_path);
    if ($json) {
      $json_options = json_decode($json, true);
      foreach ($json_options as $name => $value) {
        $json_options[$name] = translate_skin_option_value($name, $value);
      }
      $_THEME_OPTIONS = array_merge($_THEME_OPTIONS, $json_options);
    }
  }
}
endif;

//ショートコードのエスケープ
if ( !function_exists( 'escape_shortcodes' ) ):
function escape_shortcodes($content) {
  // ショートコードを実行できない文字列に置き換える
  $content = str_replace(['[', ']'], ['&#91;', '&#93;'], $content);
  return $content;
}
endif;

////////////////////////////////////////////////////
// 以下子テーマカスタマイズ時にエラーがないようにするためのエイリアス
////////////////////////////////////////////////////
//barba.jsスクリプトの読み込み
if ( !function_exists( 'wp_enqueue_script_barba_js' ) ):
function wp_enqueue_script_barba_js(){}
endif;
//barba.jsのネームスペース
if ( !function_exists( 'get_barba_name_space' ) ):
function get_barba_name_space(){}
endif;
//文字列内のスクリプトをbarba.js用に取り出して出力する
if ( !function_exists( 'generate_baruba_js_scripts' ) ):
function generate_baruba_js_scripts($tag){}
endif;
//ユニバーサルアナリティクスID
define('OP_GOOGLE_ANALYTICS_TRACKING_ID', 'google_analytics_tracking_id');
if ( !function_exists( 'get_google_analytics_tracking_id' ) ):
function get_google_analytics_tracking_id(){}
endif;
//Google Analyticsのスクリプト
define('OP_GOOGLE_ANALYTICS_SCRIPT', 'google_analytics_script');
if ( !function_exists( 'get_google_analytics_script' ) ):
function get_google_analytics_script(){}
endif;
if ( !function_exists( 'is_google_analytics_script_gtag_js' ) ):
function is_google_analytics_script_gtag_js(){}
endif;

// 本文の文字数を取得
if ( !function_exists( 'get_post_content_word_count' ) ):
function get_post_content_word_count($content) {
  // HTMLタグを削除
  $text = strip_tags($content);

  // HTMLエンティティを実体化
  $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

  // 改行を完全に削除
  $text = str_replace(["\r", "\n"], '', $text);

  // 文字数を取得
  return mb_strlen($text);
}
endif;
// URLから投稿IDへ変換しキャッシュ処理を行う
if ( !function_exists( 'cocoon_url_to_postid' ) ):
function cocoon_url_to_postid($url) {
  if (empty($url) || !is_string($url)) {
    return 0;
  }

  // キャッシュから検索結果を取得する
  $transient_key = 'cocoon_url_tpi_' . md5($url);
  $id = get_transient($transient_key);

  // キャッシュがない場合のみ、取得処理を実行して保存する
  if ($id === false) {
    $id = url_to_postid($url);

    // 記事が見つかった場合は1日間、見つからなかった場合(0)は1時間だけキャッシュする
    $cache_time = ($id > 0) ? DAY_IN_SECONDS : HOUR_IN_SECONDS;
    set_transient($transient_key, (int)$id, $cache_time);
  }

  return (int)$id;
}
endif;

// 背景色から見やすい文字色（白か黒系）を自動判定して返す
if ( !function_exists( 'get_text_color_from_background_color' ) ):
function get_text_color_from_background_color($bg_color, $light_color = '#fff', $dark_color = '#333'){
  if (empty($bg_color) || !is_string($bg_color)) {
    return $light_color;
  }

  // 背景色が暗ければ明るい文字色を返し、明るければ暗い文字色を返す
  // カラーコードのバリデーションはis_dark_hexcolor側で一元的に行う
  return is_dark_hexcolor($bg_color) ? $light_color : $dark_color;
}
endif;
