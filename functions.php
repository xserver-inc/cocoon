<?php
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

//クラシックエディタースタイルを適用
add_editor_style();

//ファイルのディレクトリパスを取得する（最後の/付き）
if ( !function_exists( 'abspath' ) ):
function abspath($file){return dirname($file).'/';}
endif;

//定数を定義
require_once abspath(__FILE__).'lib/_defins.php';
//インポートファイルの読み込み
require_once abspath(__FILE__).'lib/_imports.php';

/**
 * ダウンロード配信サーバーの参照先を取得する関数
 *
 * @param int $new_sv_weight 新サーバーを参照するウェイト（1～100）
 * @return string $url アップデートサーバーのURL
 */
function fetch_updater_url( $new_sv_weight ) {
  $uri = get_cocoon_template_directory_uri();

  // サイトURLをベースに符号化（数値化）
  $crc = abs( crc32( $uri ) ) ;

  // 符号化した値をシード値として用いて0～100の乱数を生成
  srand( $crc );

  $percent = rand( 1, 100 );

  srand();

  // 指定したウェイトよりも小さい数であれば新サーバー、それ以外は既存を見に行く
  if ( $percent <= $new_sv_weight ) {
    $url = 'https://download.wp-cocoon.com/v1/update.php?action=get_metadata&slug=cocoon-master';
  } else {
    $url = 'https://raw.githubusercontent.com/xserver-inc/cocoon/master/update-info.json';
  }

  return $url;
}

//アップデートチェックの初期化
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;
add_action( 'init', function() {
    require_once abspath(__FILE__).'lib/plugin-update-checker/plugin-update-checker.php';
    $myUpdateChecker = PucFactory::buildUpdateChecker(
        fetch_updater_url(100), //JSONファイルのURL
        __FILE__,
        'cocoon-master'
    );
    // 更新ZIP内の動作要件に基づくファイル置換前の環境確認
    require_once abspath(__FILE__).'lib/theme-update-requirements.php';
    new Cocoon_Theme_Update_Requirements(basename(get_cocoon_template_directory()));
});


//本文部分の冒頭を綺麗に抜粋する
if ( !function_exists( 'get_content_excerpt' ) ):
function get_content_excerpt($content, $length = 120){
  $content = apply_filters( 'content_excerpt_before', $content);
  $content = cancel_blog_card_deactivation($content, false);
  $content = preg_replace('/<!--more-->.+/is', '', $content); //moreタグ以降削除
  $content = strip_tags($content);//タグの除去
  $content = strip_shortcodes($content);//ショートコード削除
  $content = str_replace('&nbsp;', '', $content);//特殊文字の削除（今回はスペースのみ）
  $content = preg_replace('/\[.+?\]/i', '', $content); //ショートコードを取り除く
  $content = preg_replace(URL_REG, '', $content); //URLを取り除く
  $content = $content ?? '';
  $content = str_replace(array("\r\n", "\r", "\n"), '', $content); //改行部分を取り除く
  $content = preg_replace('/\s+/', ' ', $content); // 連続するスペースを1つにまとめる
  $content = preg_replace('/\A[\x00\s]++|[\x00\s]++\z/u', '', $content); // 先頭と末尾から空白文字を取り除く
  $content = html_entity_decode($content); //HTML エンティティを対応する文字に変換する

  //$lengthが整数じゃなかった場合の処理
  if (!is_numeric($length)) {
    $length = 120;
  }

  $over    = intval(mb_strlen($content)) > $length;
  $content = mb_substr($content, 0, $length);//文字列を指定した長さで切り取る
  if ( $over && $more = get_entry_card_excerpt_more() ) {
    $content = $content.$more;
  }
  $content = esc_html($content);

  $content = apply_filters( 'content_excerpt_after', $content);

  return $content;
}
endif;

if ( !function_exists( 'cocoon_is_filtering_automatic_excerpt' ) ):
function cocoon_is_filtering_automatic_excerpt(){
  global $wp_current_filter;

  // 抜粋の中で別の本文フィルターが呼ばれる場合を除いた、抜粋本文の判定
  return current_filter() === 'the_content'
    && ($wp_current_filter[count($wp_current_filter) - 2] ?? null) === 'get_the_excerpt';
}
endif;

add_filter('the_content', 'cocoon_limit_automatic_excerpt_source', PHP_INT_MAX);
if ( !function_exists( 'cocoon_limit_automatic_excerpt_source' ) ):
function cocoon_limit_automatic_excerpt_source($content){
  if (!is_string($content) || strlen($content) < 65536 || !cocoon_is_filtering_automatic_excerpt() ||
      has_filter('wp_trim_words') || !function_exists('mb_check_encoding') || !function_exists('wp_get_word_count_type') ||
      strpos(wp_get_word_count_type(), 'characters') !== 0 ||
      !preg_match('/^utf-?8$/i', get_option('blog_charset'))) {
    return $content;
  }

  // WordPress本体の翻訳を利用した抜粋の既定文字数
  $length = (int) translate_with_gettext_context('55', 'excerpt_length', 'default');
  if (has_filter('excerpt_length')) {
    // WordPressの投稿の抜粋ブロックで最後に指定される固定の文字数
    $last_callbacks = $GLOBALS['wp_filter']['excerpt_length']->callbacks[PHP_INT_MAX] ?? array();
    if (array_key_last($last_callbacks) !== 'block_core_post_excerpt_excerpt_length' ||
        !function_exists('block_core_post_excerpt_excerpt_length')) {
      return $content;
    }
    $length = (int) block_core_post_excerpt_excerpt_length();
  }
  if ($length < 1 || $length >= strlen($content) - 2) {
    return $content;
  }

  // WordPress本体と同じタグ除去と空白の正規化
  $text = trim(preg_replace('/[\n\r\t ]+/', ' ', wp_strip_all_tags($content)) ?? '', ' ');
  if (!mb_check_encoding($text, 'UTF-8')) {
    return $content;
  }

  // 省略記号の判定に必要な文字と、末尾の空白を見込んだ先頭部分
  $prefix = mb_substr($text, 0, $length + 2, 'UTF-8');
  if ($prefix === $text || wp_strip_all_tags($prefix) !== trim($prefix) ||
      mb_strlen(trim($prefix), 'UTF-8') <= $length) {
    return $content;
  }
  return $prefix;
}
endif;

//images/no-image.pngを使用するimgタグに出力するサイズ関係の属性
if ( !function_exists( 'get_noimage_sizes_attr' ) ):
function get_noimage_sizes_attr($image = null){
  if (!$image) {
    $image = get_no_image_160x90_url();
  }
  $w = THUMB160WIDTH;
  $h = THUMB160HEIGHT;
  $sizes = ' srcset="'.$image.' '.$w.'w" width="'.$w.'" height="'.$h.'" sizes="(max-width: '.$w.'px) '.$w.'vw, '.$h.'px"';
  return $sizes;
}
endif;

//投稿ナビのサムネイルタグを取得する
if ( !function_exists( 'get_post_navi_thumbnail_tag' ) ):
function get_post_navi_thumbnail_tag($id, $width = THUMB120WIDTH, $height = THUMB120HEIGHT){
  $thumbnail_size = 'thumb'.strval($width);
  $thumbnail_size = apply_filters('get_post_navi_thumbnail_size', $thumbnail_size);
  $thumb = get_the_post_thumbnail( $id, $thumbnail_size, array('alt' => '') );
  if ( !$thumb ) {
    $image = get_cocoon_template_directory_uri().'/images/no-image-%s.png';

    //表示タイプ＝デフォルト
    if ($width == THUMB120WIDTH) {
      $w = THUMB120WIDTH;
      $h = THUMB120HEIGHT;
      $image = get_no_image_160x90_url($id);
    } else {//表示タイプ＝スクエア
      $image = get_no_image_150x150_url($id);
      $w = THUMB150WIDTH;
      $h = THUMB150HEIGHT;
    }
    $thumb = get_original_image_tag($image, $w, $h, 'no-image post-navi-no-image');
  }
  return $thumb;
}
endif;

// アーカイブタイトルの取得
if ( !function_exists( 'get_archive_chapter_title' ) ) :
function get_archive_chapter_title(){
  $chapter_title = '';

  if( is_category() ) { // カテゴリーページの場合
    $icon_font = '<span class="fa fa-folder-open" aria-hidden="true"></span>';
    $category = get_queried_object();
    if ( $category && isset($category->name) ) {
      $chapter_title .= $icon_font . esc_html($category->name);
    } else {
      $chapter_title .= single_cat_title($icon_font, false);
    }
  } elseif( is_tag() || is_tax()) { // タグ・タクソノミページの場合
    $icon_font = '<span class="fa fa-tags" aria-hidden="true"></span>';

    // 現在のタームのタクソノミーを取得
    $tag = get_queried_object();

    if ( is_tax() ) {
      $taxonomy = $tag->taxonomy; // 現在のタクソノミーを取得

      // 階層型タクソノミーの場合はフォルダアイコン、階層型でない場合はタグアイコン
      if ( is_taxonomy_hierarchical($taxonomy) ) {
        $icon_font = '<span class="fa fa-folder-open" aria-hidden="true"></span>';
      } else {
        $icon_font = '<span class="fa fa-tags" aria-hidden="true"></span>';
      }
    }

    if ( $tag ) {
      $chapter_title .= $icon_font . esc_html($tag->name);
    } else {
      $chapter_title .= single_tag_title($icon_font, false);
    }
  } elseif( is_search() ) { // 検索結果ページ
    $search_query = trim(strip_tags(get_search_query()));
    if (empty($search_query)) {
      $search_query = __( 'キーワード指定なし', THEME_NAME ); // THEME_NAME を適切なテキストドメインに変更
    }
    $chapter_title .= '<span class="fa fa-search" aria-hidden="true"></span>"' . esc_html($search_query) . '"';
  } elseif (is_day()) { // 日別アーカイブ
    $chapter_title .= '<span class="fa fa-calendar" aria-hidden="true"></span>' . get_the_time('Y-m-d');
  } elseif (is_month()) { // 月別アーカイブ
    $chapter_title .= '<span class="fa fa-calendar" aria-hidden="true"></span>' . get_the_time('Y-m');
  } elseif (is_year()) { // 年別アーカイブ
    $chapter_title .= '<span class="fa fa-calendar" aria-hidden="true"></span>' . get_the_time('Y');
  } elseif (is_author()) { // 著者ページ
    $chapter_title .= '<span class="fa fa-user" aria-hidden="true"></span>' . esc_html(get_the_author());

  } elseif ( is_post_type_archive() ) { // カスタム投稿タイプアーカイブ
    $post_type = get_query_var('post_type');
    // get_query_var('post_type') が配列を返す可能性があるため、文字列に変換
    if ( is_array( $post_type ) ) {
      // 配列の場合は先頭要素を取得して文字列に変換（get_post_type_object()は文字列を期待するため）
      $post_type = reset( $post_type );
    }
    // 投稿タイプオブジェクトを取得（ラベル名などの情報を取得するため）
    $pt_obj = get_post_type_object($post_type);
    if ( $pt_obj ) {
      $chapter_title .= '<span class="fa fa-folder-open" aria-hidden="true"></span>' . esc_html( $pt_obj->labels->name );
    } else {
      $chapter_title .= __( 'Archives', THEME_NAME );
    }

  } elseif (is_paged()) { // 2ページ目以降
    $chapter_title .= __( 'Archives', THEME_NAME );
  } else { // その他
    $chapter_title .= __( 'Archives', THEME_NAME );
  }

  return apply_filters('get_archive_chapter_title', $chapter_title);
}
endif;



//アーカイブ見出しの取得
if ( !function_exists( 'get_archive_chapter_text' ) ):
function get_archive_chapter_text(){
  $chapter_text = null;

  //アーカイブタイトルの取得
  $chapter_text .= get_archive_chapter_title();

  //返り値として返す
  return $chapter_text;
}
endif;

//投稿管理画面のカテゴリーリストの階層を保つ
add_filter('wp_terms_checklist_args', 'solecolor_wp_terms_checklist_args', 10, 2);
if ( !function_exists( 'solecolor_wp_terms_checklist_args' ) ):
function solecolor_wp_terms_checklist_args( $args, $post_id ){
 if ( isset($args['checked_ontop']) && ($args['checked_ontop'] !== false )){
    $args['checked_ontop'] = false;
 }
 return $args;
}
endif;

//リダイレクト
add_action( 'wp','wp_singular_page_redirect', 0 );
if ( !function_exists( 'wp_singular_page_redirect' ) ):
function wp_singular_page_redirect() {
  //リダイレクト
  if (is_singular() && $redirect_url = get_singular_redirect_url()) {
    //URL形式にマッチする場合
    if (preg_match(URL_REG, $redirect_url)) {
      redirect_to_url($redirect_url);
    }
  }
}
endif;

//マルチページページャーの現在のページにcurrentクラスを追加
add_filter('wp_link_pages_link', 'wp_link_pages_link_custom');
if ( !function_exists( 'wp_link_pages_link_custom' ) ):
function wp_link_pages_link_custom($link){
  //リンク内にAタグが含まれていない場合は現在のページ
  if (!includes_string($link, '</a>')) {
    $link = str_replace('class="page-numbers"', 'class="page-numbers current"', $link);
  }
  return $link;
}
endif;

//メインクエリの出力変更
add_action( 'pre_get_posts', 'custom_main_query_pre_get_posts' );
if ( !function_exists( 'custom_main_query_pre_get_posts' ) ):
function custom_main_query_pre_get_posts( $query ) {
  if (is_admin()) return;

  //メインループ内
  if ($query->is_main_query()) {

    //順番変更
  if (!is_index_sort_orderby_date() && !is_search()) {
    //投稿日順じゃないときは設定値を挿入する
    $query->set( 'orderby', get_index_sort_orderby() );
  }

    //カテゴリーの除外
    $exclude_category_ids = get_archive_exclude_category_ids();
    if (!is_singular() && $exclude_category_ids && is_array($exclude_category_ids)) {
      $query->set( 'category__not_in', $exclude_category_ids );
    }

    //除外投稿
    //WordPressによる固定表示投稿の再挿入より除外カテゴリーを優先する
    $exclude_post_ids = merge_home_category_excluded_sticky_post_ids(
      $query,
      get_archive_exclude_post_ids(),
      $exclude_category_ids
    );
    if (!is_singular() && $exclude_post_ids && is_array($exclude_post_ids)) {
      $query->set( 'post__not_in', $exclude_post_ids );
    }

  }

  //フィード
  if ($query->is_feed) {
    $exclude_post_ids = get_rss_exclude_post_ids();
    if ($exclude_post_ids && is_array($exclude_post_ids)) {
      $query->set( 'post__not_in', $exclude_post_ids );
    }
  }
}
endif;

//強制付与されるnoreferrer削除
add_filter( 'wp_targeted_link_rel', 'wp_targeted_link_rel_custom', 10, 2 );
if ( !function_exists( 'wp_targeted_link_rel_custom' ) ):
function wp_targeted_link_rel_custom( $rel_value, $link_html ){
  $rel_value = str_replace('noopener noreferrer', '', $rel_value);
  return $rel_value;
}
endif;

//SmartNewsフィード追加
add_action('init', 'smartnews_feed_init');
if ( !function_exists( 'smartnews_feed_init' ) ):
function smartnews_feed_init(){
  add_feed('smartnews', 'smartnews_feed');
}
endif;

//domain.com/?feed=smartnewsで表示
if ( !function_exists( 'smartnews_feed' ) ):
function smartnews_feed() {
  cocoon_template_part('/tmp/smartnews');
}
endif;

//SmartNewsのHTTP header for Content-type
add_filter( 'feed_content_type', 'smartnews_feed_content_type', 10, 2 );
if ( !function_exists( 'smartnews_feed_content_type' ) ):
function smartnews_feed_content_type( $content_type, $type ) {
  if ( 'smartnews' === $type ) {
    return feed_content_type( 'rss2' );
  }
  return $content_type;
}
endif;

//サイトマップにnoindex設定を反映させる
add_filter('wp_sitemaps_posts_query_args', 'wp_sitemaps_posts_query_args_noindex_custom');
if ( !function_exists( 'wp_sitemaps_posts_query_args_noindex_custom' ) ):
function wp_sitemaps_posts_query_args_noindex_custom($args){
  $args['post__not_in'] = get_noindex_post_ids();
  return $args;
}
endif;

//サイトマップにカテゴリー・タグのnoindex設定を反映させる
add_filter('wp_sitemaps_taxonomies_query_args', 'wp_sitemaps_taxonomies_query_args_noindex_custom');
if ( !function_exists( 'wp_sitemaps_taxonomies_query_args_noindex_custom' ) ):
function wp_sitemaps_taxonomies_query_args_noindex_custom($args){
  //カテゴリーの除外
  $category_ids = get_noindex_category_ids();
  if (($args['taxonomy'] == 'category') && $category_ids) {
    $args['exclude'] = $category_ids;
  }

  //タグの除外
  $tag_ids = get_noindex_tag_ids();
  if (($args['taxonomy'] == 'post_tag') && $tag_ids) {
    $args['exclude'] = $tag_ids;
  }
  return $args;
}
endif;

//サイトマップにカテゴリー・タグのnoindex設定を反映させる
add_filter('wp_sitemaps_taxonomies', 'wp_sitemaps_taxonomies_custum');
if ( !function_exists( 'wp_sitemaps_taxonomies_custum' ) ):
function wp_sitemaps_taxonomies_custum( $taxonomies ) {
  //サイトマップにカテゴリーを出力しない
  if (is_category_page_noindex()) {
    unset( $taxonomies['category'] );
  }

  //サイトマップにタグを出力しない
  if (is_tag_page_noindex()) {
    unset( $taxonomies['post_tag'] );
  }

  return $taxonomies;
}
endif;

//サイトマップにその他のアーカイブのnoindex設定を反映する
add_filter('wp_sitemaps_add_provider', 'wp_sitemaps_add_provider_custom', 10, 2);
if ( !function_exists( 'wp_sitemaps_add_provider_custom' ) ):
function wp_sitemaps_add_provider_custom( $provider, $name ) {
  if ( is_other_archive_page_noindex() && 'users' === $name ) {
      return false;
  }

  return $provider;
}
endif;

//ウィジェットの「最近の投稿」から「アーカイブ除外ページ」を削除
add_filter('widget_posts_args', 'remove_no_archive_pages_from_widget_recent_entries');
if ( !function_exists( 'remove_no_archive_pages_from_widget_recent_entries' ) ):
function remove_no_archive_pages_from_widget_recent_entries($args){
  $archive_exclude_post_ids = get_archive_exclude_post_ids();
  if ($archive_exclude_post_ids) {
    $args['post__not_in'] = $archive_exclude_post_ids;
  }
  return $args;
}
endif;

// wpForoの添付画像のプレビュー表示
add_filter('wpforo_body_text_filter', function ($text) {
  // 引用符で囲まれた属性値も含めた、添付枠とリンクの切り出し
  $attributes = '(?:[^<>"\']++|"[^"]*"|\'[^\']*\')*+';
  $pattern = '#(?<opening><div\s+(?<wrapper_attrs>'.$attributes.')>\s*<a\s+(?<link_attrs>'.$attributes.')>)'
    .'(?:[^<]++|<(?!/?(?:a|div)\b))*+(?<closing></a>\s*</div>)#i';
  $allowed_protocols = wp_allowed_protocols();

  return preg_replace_callback($pattern, function ($attachment) use ($allowed_protocols) {
    // 属性名とクラス名による既定の添付リンクの判定
    $wrapper = wp_kses_hair($attachment['wrapper_attrs'], $allowed_protocols);
    $link = wp_kses_hair($attachment['link_attrs'], $allowed_protocols);
    if (!preg_match('/\Awpfa-\d+\z/i', $wrapper['id']['value'] ?? '') ||
        !preg_match('/(?:\A|\s)wpforo-attached-file(?:\s|\z)/i', $wrapper['class']['value'] ?? '') ||
        !preg_match('/(?:\A|\s)wpforo-default-attachment(?:\s|\z)/i', $link['class']['value'] ?? '')) {
      return $attachment[0];
    }

    // URLのパス部分の拡張子による画像の判定
    $url = html_entity_decode($link['href']['value'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $path = wp_parse_url($url, PHP_URL_PATH);
    $src = esc_url($url);
    if (!preg_match('#(?:'.IMAGE_RECOGNITION_EXTENSIONS_REG.')\z#i', (string) $path) || '' === $src) {
      return $attachment[0];
    }

    return $attachment['opening'].'<i class="fas fa-paperclip paperclip"></i><img alt="" src="'.$src.'" />'.$attachment['closing'];
  }, $text) ?? $text;
});

//ウィジェットブロックエディターの停止
add_action( 'after_setup_theme', 'remove_widgets_block_editor' );
if ( !function_exists( 'remove_widgets_block_editor' ) ):
function remove_widgets_block_editor() {
  remove_theme_support( 'widgets-block-editor' );
}
endif;

//カスタムヘッダーサポートの削除
add_action( 'after_setup_theme', 'remove_custom_header_support' );
if ( !function_exists( 'remove_custom_header_support' ) ):
function remove_custom_header_support() {
  remove_theme_support( 'custom-header' );
}
endif;

//FAQブロック
//参考：SILKスキンのコード（ろこさん作成）
//URL：https://dateqa.com/cocoon/
//参考にしたコード：https://github.com/yhira/cocoon/blob/20cdc9efc15c9074a8ce445af926fe70d6dec3f7/skins/silk/functions.php#L1034
add_filter('render_block_cocoon-blocks/faq', 'cocoon_blocks_faq', 10, 2);

function cocoon_blocks_faq($content, $block) {
  // 同一リクエスト内で処理済みのブロックを管理する静的変数
  static $processed_faq_blocks = [];

  // ブロック属性と内容からハッシュを生成し、重複レンダリングを検出
  $block_id = md5(serialize($block['attrs']) . $block['innerHTML']);

  // 処理済みの場合はフッターへのデータ登録をスキップしてHTMLのみ返す
  if (isset($processed_faq_blocks[$block_id])) {
    return $content;
  }

  // 未処理としてマーク
  $processed_faq_blocks[$block_id] = true;

  add_filter('cocoon_faq_entity', function ($faq) use ($content, $block) {
    return cocoon_add_faq($content, $block, $faq, 'question');
  });

  return $content;
}

function cocoon_add_faq($content, $block, $faq, $question) {
  $name = array_key_exists($question, $block['attrs']) ? strip_tags($block['attrs'][$question]) : '';
  $answer = '';
  $innerBlocks = $block['innerBlocks'];
  foreach ($innerBlocks as $innerBlock) {

    //WordPress 6.1以上の場合
    if (is_wp_6_1_or_over()) {
      //リストブロックかどうか
      if ($innerBlock['blockName'] === 'core/list') {
        $lis = isset($innerBlock['innerBlocks']) ? $innerBlock['innerBlocks'] : '';
        if ($lis) {
          //<ul> or <ol>
          $answer .= $innerBlock['innerContent'][0];
          //liを取得する
          foreach ($lis as $li) {
            $answer .= trim($li['innerHTML']);
          }
          //</ul> or </ol>
          $answer .= $innerBlock['innerContent'][count($innerBlock['innerContent']) - 1];
        }
      } else {
        //リストブロック以外
        $answer .= trim($innerBlock['innerHTML']);
      }
    } else {
      //ONE PIECE 6.1未満の場合
      $answer .= trim($innerBlock['innerHTML']);
    }
  }
  $text = strip_tags(str_replace(["\n", "\r"], '', $answer), '<h1><h2><h3><h4><h5><h6><br><ol><ul><li><a><p><div><b><strong><i><em>');

  $faq[count($faq)] = [
    '@type'          => 'Question',
    'name'           => $name,
    'acceptedAnswer' => [
      '@type' => 'Answer',
      'text'  => $text
    ]
  ];

  return $faq;
}

if (apply_filters('cocoon_json_ld_faq_visible', true)) {
  add_action('wp_footer', 'cocoon_footer_faq_script');
}

function cocoon_footer_faq_script() {
  $faq = apply_filters('cocoon_faq_entity', []);

  if (!empty($faq)) {
    $entity = [];

    foreach ($faq as $key => $value) {
      $entity[] = $value;
    }

    echo '<!-- '.THEME_NAME_CAMEL.' FAQ JSON-LD -->'.PHP_EOL;
    echo '<script type="application/ld+json">'.json_encode([
      '@context'   => 'https://schema.org',
      '@type'      => 'FAQPage',
      'mainEntity' => $entity
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).'</script>';
  }
}

//oembedプロバイダーからread.amazonを削除
add_filter('oembed_providers', function ($providers){
  foreach ($providers as $key => $value) {
    if (includes_string($value[0], 'read.amazon.')) {
      unset($providers[$key]);
    }
  }
  return $providers;
});

//WordPress6.3から画像ブロックの表示比率が崩れる不具合の対応コード追加（WordPress側で対応されたら解除する）
//参考：https://github.com/WordPress/gutenberg/issues/53555#issuecomment-1675107104
add_filter( 'render_block_core/image', __NAMESPACE__ . '\fix_img_v63', 10, 2 );
function fix_img_v63( $block_content, $block ) {
  $attrs = $block['attrs'] ?? [];
  $w = $attrs['width'] ?? '';
  $h = $attrs['height'] ?? '';
  if ( $w && $h ) {
    $size_style    = "width:{$w}px;height:{$h}px";
    $ratio         = "{$w}/{$h}";
    $block_content = str_replace( $size_style, "aspect-ratio:{$ratio}", $block_content );
  }
  return $block_content;
}


//ダッシュボードにブロックパターンメニューを追加
add_action('admin_menu', 'add_reuse_block_menu_page');
if ( !function_exists( 'add_reuse_block_menu_page' ) ):
function add_reuse_block_menu_page() {
  if (is_admin() && !is_wp_6_5_or_over() && !is_classicpress()) {
    add_menu_page(
      __( 'パターン一覧', THEME_NAME ),
      __( 'パターン一覧', THEME_NAME ),
      'manage_options',
      'edit.php?post_type=wp_block',
      '',
      'dashicons-image-rotate',
      26
    );
  }
}
endif;

//sizes="auto"対策
add_filter ( 'wp_img_tag_add_auto_sizes' ,  '__return_false' );


// タクソノミ対応カテゴリー・タグリンク
add_filter('cocoon_part__tmp/categories-tags', function($content) {
  $post_type = get_post_type();

  // カスタム投稿の場合
  if ($post_type !== 'post') {
    // 投稿タイプに関連付けられたタクソノミーを取得
    $taxonomies = get_object_taxonomies($post_type);

    // タームを取得
    $terms = wp_get_post_terms(get_the_ID(), $taxonomies, [
      'order'   => 'ASC',
      'orderby' => 'name',
    ]);

    if ($terms && !is_wp_error($terms)) {
      $categories = [];
      $tags = [];

      // カテゴリーとタグを分類
      foreach ($terms as $term) {
        if (is_taxonomy_hierarchical($term->taxonomy)) {
          $categories[] = $term;
        } else {
          $tags[] = $term;
        }
      }

      // メインカテゴリーの先頭への移動
      $main_cat_id = get_the_page_main_category(get_the_ID());

      if ($main_cat_id) {
        foreach ($categories as $key => $term) {
          if ($term->term_id == $main_cat_id) {
            $main_category = $term;
            unset($categories[$key]);
            array_unshift($categories, $main_category);
            break;
          }
        }
      }

      // カテゴリーHTMLを生成
      $categories_html = '';

      foreach ($categories as $term) {
        $categories_html .= '<a class="cat-link cat-link-' . $term->term_id . '" href="' . esc_url(get_term_link($term)) . '">
          <span class="fa fa-folder cat-icon tax-icon" aria-hidden="true"></span>' . esc_html($term->name) . '</a>';
      }

      // タグHTMLを生成
      $tags_html = '';

      foreach ($tags as $term) {
        $tags_html .= '<a class="tag-link tag-link-' . $term->term_id . '" href="' . esc_url(get_term_link($term)) . '">
          <span class="fa fa-tag tag-icon tax-icon" aria-hidden="true"></span>' . esc_html($term->name) . '</a>';
      }

      // カテゴリーがある場合は出力
      if ($categories_html) {
        $categories_html = '<div class="entry-categories">' . $categories_html . '</div>';
      }

      // タグがある場合は出力
      if ($tags_html) {
        $tags_html = '<div class="entry-tags">' . $tags_html . '</div>';
      }

      // 最終的なHTMLを構築
      $content = '<div class="entry-categories-tags ' . esc_attr(get_additional_categories_tags_area_classes() ?: '') . '">'
                . $categories_html . $tags_html . '</div>';
    }
  }

  return $content;
});

// bbPressが非アクティブな場合、特定のページテンプレートを非表示にする
add_filter( 'theme_page_templates', 'hide_bbpress_templates_if_inactive' );
function hide_bbpress_templates_if_inactive( $page_templates ) {
  // bbPressがインストールされている場合は何もしない
  if ( is_bbpress_exist() ) {
    return $page_templates;
  }

  // 非アクティブな場合、非表示にしたいbbPressテンプレートのファイル名またはパスを定義
  $bbpress_templates_to_remove = [
    'templates/page-create-topic.php',
    'templates/page-front-forums.php',
  ];

  // 現在のテンプレートから、上記で定義したbbPressテンプレートを非表示
  foreach ( $bbpress_templates_to_remove as $template ) {
    unset( $page_templates[ $template ] );
  }

  return $page_templates;
}

// bbPressが非アクティブな場合に、特定のbbPressテンプレートをpage.phpで上書きする
add_filter( 'template_include', 'override_bbpress_templates_if_inactive' );
function override_bbpress_templates_if_inactive( $template ) {
  // bbPressがインストールされている場合は何もしない
  if ( is_bbpress_exist() ) {
    return $template;
  }

  // 非アクティブな場合、上書きしたいbbPressテンプレートのファイル名またはパスを定義
  // ここで定義されたテンプレートがもし現在読み込まれている場合、page.phpに切り替えます。
  $bbpress_templates_to_override = [
    'templates/page-create-topic.php',
    'templates/page-front-forums.php',
  ];

  // 現在のテンプレートが、上書き対象のbbPressテンプレートのいずれかと一致するか確認
  foreach ( $bbpress_templates_to_override as $bbpress_template ) {
    if ( basename( $template ) === basename( $bbpress_template ) ) {
      // WordPressのテンプレート階層に従い、page.phpを探して返す
      $new_template = locate_template( 'page.php' );
      if ( !empty( $new_template ) ) {
          return $new_template; // page.phpが見つかったら、それを読み込む
      }
    }
  }

  return $template;
}

// ナビゲーションメニューの日本語IDを削除する
add_filter( 'wp_nav_menu_args', 'cocoon_wp_nav_menu_args_custom' );
if ( !function_exists( 'cocoon_wp_nav_menu_args_custom' ) ):
function cocoon_wp_nav_menu_args_custom( $args ) {
  // フォーラムの提案通り、コンテナとIDを削除してシンプルなリストにする
  $args['container'] = false;
  $args['items_wrap'] = '<ul class="%2$s">%3$s</ul>';
  return $args;
}
endif;

