<?php //関連記事関係の関数
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

//関連記事の共通引数を取得
if ( !function_exists( 'get_common_related_args' ) ):
function get_common_related_args($post_id){
  // 元記事の削除後に投稿タイプの指定が失われて通常投稿が混ざることの防止
  $post_type = $post_id ? get_post_type($post_id) : false;
  if (!$post_type) {
    return array();
  }

  $related_args = array(
    'post_type' => $post_type,
    'post__not_in' => array($post_id),
    'posts_per_page' => get_related_entry_count() ?: 6,
    'orderby' => 'rand',
    // 分類が空のときも件数や取得期間を超える先頭固定記事の追加を防止
    'ignore_sticky_posts' => true,
    'no_found_rows' => true,
  );
  // 取得期間の指定
  $period = get_related_entry_period();
  if ($period) {
    $ago = wp_date('Y-m-d 0:0:0', strtotime($period));
    $related_args['date_query'] = array(
      array(
        'after'     => $ago,
        'inclusive' => true
      ),
    );
  }
  return $related_args;
}
endif;

// 関連性の設定に応じたカテゴリーまたはタグの検索条件
if ( !function_exists( 'get_related_term_query_args' ) ):
function get_related_term_query_args($post_id, $post_type, $by_category){
  $type = get_post_type_object($post_type);
  $is_custom = $type && !$type->_builtin;
  $taxonomies = $is_custom ? get_object_taxonomies($post_type, 'objects') : array();

  // 標準分類と独自分類を併用する記事では、選択した側の標準タームを優先
  $standard = $by_category ? 'category' : 'post_tag';
  if (!$is_custom || isset($taxonomies[$standard])) {
    // 標準分類でも未設定と取得エラーを区別できるタームの取得
    $terms = get_the_terms($post_id, $standard);
    if (is_wp_error($terms)) {
      // 反対側の分類への切り替えや無条件の抽選を防ぐための空のIN条件
      return array('tax_query' => array(array('taxonomy' => $standard, 'terms' => array())));
    }
    if ($terms || !$is_custom) {
      $key = $by_category ? 'category__in' : 'tag__in';
      return array($key => $terms ? wp_list_pluck($terms, 'term_id') : array());
    }
  }

  $clauses = array();
  foreach ($taxonomies as $taxonomy) {
    // 公開中の独自分類のうち、カテゴリーなら階層あり、タグなら階層なしの分類だけが対象
    if ($taxonomy->_builtin || !$taxonomy->public || (bool) $taxonomy->hierarchical !== $by_category) {
      continue;
    }
    $terms = get_the_terms($post_id, $taxonomy->name);
    if (!$terms) {
      continue;
    }
    // 取得エラーによる無条件の抽選を防ぐため、失敗した分類は一致が0件になる空のIN条件
    $clauses[] = array(
      'taxonomy' => $taxonomy->name,
      // 分類ごとのID変換クエリを省くため、投稿との紐付けに使われているIDを直接指定
      'field' => 'term_taxonomy_id',
      'terms' => is_wp_error($terms) ? array() : wp_list_pluck($terms, 'term_taxonomy_id'),
      'include_children' => false,
    );
  }
  if (!$clauses) {
    return array();
  }

  // WordPressが後から加える除外カテゴリーとANDで結ぶため、一致条件だけを内側のORに集約
  return array(
    'tax_query' => array(
      'relation' => 'AND',
      array_merge(array('relation' => 'OR'), $clauses),
    ),
  );
}
endif;

// 関連記事の検索引数の取得
if ( !function_exists( 'get_related_wp_query_args' ) ):
function get_related_wp_query_args(){
  global $post;
  // 管理画面のプレビュー用の記事をグローバル変数に残さないためのローカルな取得
  $source = !$post && is_admin() ? get_random_posts(1) : $post;
  $post_id = $source->ID ?? 0;
  $args = get_common_related_args($post_id);
  if ($args) {
    // 管理画面の検索で自動的に候補に入る下書きや予約投稿の除外
    if (is_admin()) {
      $args['post_status'] = get_post_stati(array('public' => true));
    }
    $args += get_related_term_query_args($post_id, $args['post_type'], is_related_association_type_category());

    // 現在の記事とアーカイブに出力しない記事の除外
    $args['post__not_in'] = array_merge($args['post__not_in'], get_archive_exclude_post_ids());
  }

  return apply_filters('get_related_wp_query_args', $args, $post_id);
}
endif;

//投稿に属するカテゴリーIDを取得
if ( !function_exists( 'get_the_category_ids' ) ):
function get_the_category_ids($post_id){
  $categories = get_the_category($post_id);
  $category_IDs = array();
  foreach($categories as $category):
    array_push( $category_IDs, $category->cat_ID);
  endforeach ;
  return $category_IDs;
}
endif;

//投稿に属するタグIDを取得
if ( !function_exists( 'get_the_tag_ids' ) ):
function get_the_tag_ids($post_id){
  $tags = wp_get_post_tags($post_id);
  if (is_wp_error($tags)) {
    return array();
  }
  $tag_IDs = array();
  foreach($tags as $tag):
    array_push( $tag_IDs, $tag->term_id);
  endforeach ;
  return $tag_IDs;
}
endif;

// 代わりの分類と除外カテゴリーの適用
add_filter('get_related_wp_query_args', 'get_additional_related_wp_query_args', 10, 2);
if ( !function_exists( 'get_additional_related_wp_query_args' ) ):
function get_additional_related_wp_query_args($args, $post_id = null) {
  global $post;
  // 元記事のないプレビューで除外カテゴリーだけの検索が始まることの防止
  if (!$args) {
    return apply_filters('get_additional_related_wp_query_args', $args);
  }

  // ターム未設定時だけ、除外投稿や期間を残したまま反対側の分類に切り替え
  $post_id = $post_id ?? $post->ID ?? 0;
  if ($post_id && isset($args['post_type']) &&
      empty($args['category__in']) && empty($args['tag__in']) && empty($args['tax_query'])) {
    $by_category = is_related_association_type_category();
    unset($args[$by_category ? 'category__in' : 'tag__in']);
    $args = array_merge($args, get_related_term_query_args($post_id, $args['post_type'], !$by_category));
  }

  //除外カテゴリーの処理を追加
  $exclude_category_ids = get_archive_exclude_category_ids();
  if ($exclude_category_ids && is_array($exclude_category_ids)) {
    $args += array(
      'category__not_in' => $exclude_category_ids,
    );
  }

  return apply_filters('get_additional_related_wp_query_args', $args);
}
endif;

//関連記事エントリーカードのサムネイルサイズ
if ( !function_exists( 'get_related_entry_card_thumbnail_size' ) ):
  function get_related_entry_card_thumbnail_size(){
    $thumbnail_size = null;
    //適切なサムネイルサイズの選択
    switch (get_related_entry_type()) {
      case 'vertical_card_3':
        $thumbnail_size = THUMB320;
        break;
      case 'mini_card':
        $thumbnail_size = THUMB120;
        break;
      default:
        $thumbnail_size = THUMB160;
        break;
    }
    return apply_filters('get_related_entry_card_thumbnail_size', $thumbnail_size);
  }
  endif;
