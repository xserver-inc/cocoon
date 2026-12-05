<?php //スキン設定に必要な定数や関数
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

require_once dirname(__FILE__).'/skin-translations.php';

//スキンIDの取得
define('OP_SKIN_URL', 'skin_url');
if ( !function_exists( 'get_skin_url' ) ):
function get_skin_url(){
  $skin_url = get_theme_option(OP_SKIN_URL, '');
  $skin_url = apply_filters('get_skin_url', $skin_url);
  return $skin_url;
}
endif;

//スキンのjavascript.jsを取得
if ( !function_exists( 'get_skin_js_url' ) ):
function get_skin_js_url(){
  return str_ireplace('style.css', 'javascript.js', get_skin_url());
}
endif;

//スキンのfunctions.phpを取得
if ( !function_exists( 'get_skin_php_url' ) ):
function get_skin_php_url(){
  return str_ireplace('style.css', 'functions.php', get_skin_url());
}
endif;

//スキンのoption.csvを取得
if ( !function_exists( 'get_skin_csv_url' ) ):
function get_skin_csv_url(){
  return str_ireplace('style.css', 'option.csv', get_skin_url());
}
endif;

//スキンのoption.jsonを取得
if ( !function_exists( 'get_skin_json_url' ) ):
function get_skin_json_url(){
  return str_ireplace('style.css', 'option.json', get_skin_url());
}
endif;

//親フォルダのスキンを含める
define('OP_INCLUDE_SKIN_TYPE', 'include_skin_type');
if ( !function_exists( 'get_include_skin_type' ) ):
function get_include_skin_type(){
  return get_theme_option(OP_INCLUDE_SKIN_TYPE, 'all');
}
endif;

//全てのスキンを有効
if ( !function_exists( 'is_all_skins_enable' ) ):
function is_all_skins_enable(){
  return get_include_skin_type() == 'all';
}
endif;

//親テーマのスキンのみ有効
if ( !function_exists( 'is_parent_skins_only_enable' ) ):
function is_parent_skins_only_enable(){
  return get_include_skin_type() == 'parent_only';
}
endif;

//子テーマのスキンのみ有効
if ( !function_exists( 'is_child_skins_only_enable' ) ):
function is_child_skins_only_enable(){
  return get_include_skin_type() == 'child_only';
}
endif;

//スキンファイルリストの並べ替え用の関数
if ( !function_exists( 'skin_files_comp' ) ):
  function skin_files_comp($a, $b) {
    // 優先度を数値として取得（未設定の場合はデフォルト値を使用）
    $f1 = (float)($a['priority'] ?? 99999999999);
    $f2 = (float)($b['priority'] ?? 99999999999);
    //優先度（priority）で比較する
    if ($f1 === $f2) {
      //優先度が同じ場合はスキン名（アルファベット順）で比較する
      $n1 = $a['skin_name'] ?? '';
      $n2 = $b['skin_name'] ?? '';
      return $n1 <=> $n2;
    }
    return $f1 <=> $f2;
  }
endif;


//フォルダ以下のファイルをすべて取得
if ( !function_exists( 'get_skin_dirs' ) ):
function get_skin_dirs($dir) {
  $list = array();
  $files = @scandir($dir);
  if ($files === false) {
    return $list;
  }
  foreach($files as $file){
    if($file == '.' || $file == '..'){
      continue;
    } else if (is_dir($dir . $file)){
      $list[] = $dir . $file;
    }
  }
  return $list;
}
endif;

// 同梱スキン用ローカル軽量サムネイルURLの取得
if ( !function_exists( 'get_skin_thumbnail_uri' ) ):
function get_skin_thumbnail_uri($skin_dir, $screenshot_uri = null, $thumbs_dir = null, $thumbs_uri = null){
  $slug = basename(rtrim((string) $skin_dir, '/\\'));
  // 不正なディレクトリ名による意図しないファイル参照の防止
  if ($slug !== '' && preg_match('/^[a-zA-Z0-9._-]+$/', $slug)) {
    if (null === $thumbs_dir) {
      $thumbs_dir = get_cocoon_template_directory().'/images/skin-thumbs';
    }
    if (null === $thumbs_uri) {
      $thumbs_uri = get_cocoon_template_directory_uri().'/images/skin-thumbs';
    }
    $local_file = rtrim($thumbs_dir, '/\\').'/'.$slug.'.webp';
    if (is_file($local_file)) {
      return rtrim($thumbs_uri, '/').'/'.$slug.'.webp';
    }
  }
  return $screenshot_uri;
}
endif;

// スタイルシートの置換や更新を検知するファイル属性の取得
if ( !function_exists( 'cocoon_get_skin_stylesheet_signature' ) ):
function cocoon_get_skin_stylesheet_signature($file){
  $stat = @stat($file);
  if (!$stat || !is_file($file)) {
    return null;
  }
  return array(
    'mtime' => $stat['mtime'],
    'ctime' => $stat['ctime'],
    'size' => $stat['size'],
    'dev' => $stat['dev'],
    'ino' => $stat['ino'],
  );
}
endif;

// 翻訳やURL変換を行う前のスキン情報の抽出
if ( !function_exists( 'cocoon_parse_skin_metadata' ) ):
function cocoon_parse_skin_metadata($css){
  if (!preg_match('/(Skin )?Name: *(.+)/i', $css, $matches)) {
    return null;
  }

  $metadata = array('skin_name' => trim(strip_tags($matches[2])));
  foreach (array('skin_group' => 'Group', 'skin_label' => 'Label') as $key => $header) {
    $metadata[$key] = preg_match('/^[ \t*]*Skin '.$header.':[ \t]*([^\r\n]+)/mi', $css, $matches)
      ? trim(strip_tags($matches[1]))
      : '';
  }
  $metadata['skin_color'] = preg_match('/^[ \t*]*Skin Color:[ \t]*(#[a-f0-9]{6})(?=[ \t\r\n]|$)/mi', $css, $matches)
    ? $matches[1]
    : '';

  // パネルを優先するカスタマイザーの遷移先
  $metadata['customizer'] = array();
  foreach (array('panel', 'section') as $type) {
    if (preg_match('~^[ \t/*]*Skin Customizer '.$type.':[ \t]*([^\r\n]*)~mi', $css, $matches)) {
      $target_id = trim(explode('*/', $matches[1], 2)[0]);
      if ($target_id !== '') {
        $metadata['customizer'] = array($type => $target_id);
        break;
      }
    }
  }

  $metadata['priority'] = preg_match('/Priority: *(.+)/i', $css, $matches)
    ? floatval(trim($matches[1]))
    : 99999999999;
  $metadata['skin_page_uri'] = preg_match('/Skin (Page )?URI: *(.+)/i', $css, $matches) ? $matches[2] : null;
  $headers = array(
    'description' => 'Description',
    'author' => 'Author',
    'author_uri' => 'Author URI',
    'screenshot_uri' => 'Screenshot URI',
    'version' => 'Version',
  );
  foreach ($headers as $key => $header) {
    $metadata[$key] = preg_match('/'.$header.': *(.+)/i', $css, $matches) ? trim($matches[1]) : null;
  }
  $metadata['visibility'] = !preg_match('/Visibility: *(.+)/i', $css, $matches) || str_to_bool(trim($matches[1]));
  return $metadata;
}
endif;

// 保存済みの解析結果に必要な項目と型の検証
if ( !function_exists( 'cocoon_is_valid_cached_skin_metadata' ) ):
function cocoon_is_valid_cached_skin_metadata($metadata){
  if ($metadata === null) {
    return true;
  }
  if (!is_array($metadata)) {
    return false;
  }
  foreach (array('skin_name', 'skin_group', 'skin_label', 'skin_color') as $key) {
    if (!is_string($metadata[$key] ?? null)) {
      return false;
    }
  }
  foreach (array('description', 'author', 'author_uri', 'screenshot_uri', 'version', 'skin_page_uri') as $key) {
    if (!array_key_exists($key, $metadata) || ($metadata[$key] !== null && !is_string($metadata[$key]))) {
      return false;
    }
  }
  $customizer = $metadata['customizer'] ?? null;
  $priority = $metadata['priority'] ?? null;
  if (!is_array($customizer) || !(is_int($priority) || is_float($priority)) || !is_bool($metadata['visibility'] ?? null)) {
    return false;
  }
  return !$customizer || (count($customizer) === 1 && is_string($customizer['panel'] ?? $customizer['section'] ?? null));
}
endif;

//スキン情報の取得
if ( !function_exists( 'get_skin_infos' ) ):
function get_skin_infos(){
  if (!defined('FS_METHOD')) {
    define( 'FS_METHOD', 'direct' );
  }

  // 表示設定に応じた親テーマ・子テーマの検索範囲
  $has_child_theme = is_child_theme();
  $include_child = $has_child_theme && !is_parent_skins_only_enable();
  $include_parent = !$has_child_theme || !is_child_skins_only_enable();
  $child_root = get_cocoon_stylesheet_directory().'/skins/';
  $parent_root = get_cocoon_template_directory().'/skins/';
  $child_dirs = $include_child ? get_skin_dirs($child_root) : array();
  $parent_dirs = $include_parent ? get_skin_dirs($parent_root) : array();
  $skin_dirs = array_merge($child_dirs, $parent_dirs);

  // 同梱スキンのカスタマイザーの遷移先
  $bundled_customizers = array(
    'skin-made-in-heaven' => array('panel' => 'hvn_cocoon'),
    'skin-grayish-topfull' => array('panel' => 'font_pat_panel'),
    'nagi' => array('panel' => 'nagi_customizer_panel'),
    'one' => array('section' => 'theme_setting'),
    'skin-neumorphism' => array('section' => 'section_neumorphism'),
    'skin-tegakinote-blue-coral' => array('section' => 'font_pattern_section'),
    'skin-tegakinote-dark-sky' => array('section' => 'font_pattern_section'),
    'skin-tegakinote-green-orange' => array('section' => 'font_pattern_section'),
    'skin-tegakinote-pink-lemon' => array('section' => 'font_pattern_section'),
    'skin-tegakinote-white-banana' => array('section' => 'font_pattern_section'),
  );

  // 翻訳や設定値に依存しない解析結果の一括保存
  $cache_key = 'cocoon_skin_metadata_v1';
  $cached = get_transient($cache_key);
  $cached = is_array($cached) ? $cached : array();
  $current_cache = array();
  // 一時的に表示対象から外れたテーマの解析結果の保持
  if ($has_child_theme && $parent_root !== $child_root && (!$include_parent || !$include_child)) {
    $skipped_root = $include_parent ? $child_root : $parent_root;
    $current_cache = array_filter($cached, static function ($path) use ($skipped_root) {
      return is_string($path) && str_starts_with($path, $skipped_root);
    }, ARRAY_FILTER_USE_KEY);
  }

  $results = array();
  foreach ($skin_dirs as $dir) {
    $style_css_file = $dir.'/style.css';
    $signature = cocoon_get_skin_stylesheet_signature($style_css_file);
    if (!$signature) {
      continue;
    }

    // 未来の更新時刻を許容し、同じ秒に連続更新されたファイルを除外する判定
    $now = time();
    $cacheable = $signature['ctime'] < $now && $signature['mtime'] !== $now;
    $entry = $cached[$style_css_file] ?? array();
    if ($cacheable && is_array($entry) && ($entry['signature'] ?? null) === $signature &&
        array_key_exists('metadata', $entry) && cocoon_is_valid_cached_skin_metadata($entry['metadata'])) {
      $metadata = $entry['metadata'];
      $current_cache[$style_css_file] = $entry;
    } else {
      $css = wp_filesystem_get_contents($style_css_file);
      if (!is_string($css)) {
        continue;
      }
      $metadata = cocoon_parse_skin_metadata($css);
      // 読み取り途中で置き換わったファイルの保存防止
      if ($cacheable) {
        clearstatcache();
        if (cocoon_get_skin_stylesheet_signature($style_css_file) === $signature) {
          $current_cache[$style_css_file] = array('signature' => $signature, 'metadata' => $metadata);
        }
      }
    }
    if ($metadata === null) {
      continue;
    }

    $name = $metadata['skin_name'];
    $skin_name = translate_skin_metadata($name);
    $skin_label = get_skin_list_label($name, $skin_name, $metadata['skin_label']);
    $description = $metadata['description'] === null ? null : translate_skin_metadata($metadata['description']);
    $customizer = $metadata['customizer'];
    if (!$customizer && in_array($dir, $parent_dirs, true)) {
      $customizer = $bundled_customizers[basename($dir)] ?? array();
    }

    $file_url = local_to_url($style_css_file);
    $dir_url = local_to_url($dir);
    $is_child_skin = $has_child_theme && strpos($file_url, get_cocoon_stylesheet_directory_uri()) !== false;
    if ($is_child_skin) {
      $skin_name = '[Child]'.$skin_name;
      $skin_label = '[Child]'.$skin_label;
    }
    // 親テーマ同梱スキンのローカル軽量サムネイルの優先取得
    $screenshot_uri = $metadata['screenshot_uri'];
    $thumbnail_uri = $screenshot_uri;
    if ($screenshot_uri && !$is_child_skin) {
      $thumbnail_uri = get_skin_thumbnail_uri($dir, $screenshot_uri);
    }
    $results[] = array(
      'skin_name' => $skin_name,
      'skin_label' => $skin_label,
      'skin_group' => $metadata['skin_group'],
      'skin_color' => $metadata['skin_color'],
      'customizer' => $customizer,
      'description' => $description,
      'dir_url' => $dir_url,
      'priority' => $metadata['priority'],
      'file_url' => $file_url,
      'skin_page_uri' => $metadata['skin_page_uri'],
      'author' => $metadata['author'],
      'author_uri' => $metadata['author_uri'],
      'screenshot_uri' => $screenshot_uri,
      'thumbnail_uri' => $thumbnail_uri,
      'version' => $metadata['version'],
      'visibility' => $metadata['visibility'],
    );
  }

  // 削除分の除外と、表示範囲による並び順の差を除いた変更分の保存
  ksort($current_cache, SORT_STRING);
  if ($current_cache !== $cached) {
    set_transient($cache_key, $current_cache, DAY_IN_SECONDS);
  }

  uasort($results, 'skin_files_comp');//スキンを優先度順に並び替え

  return $results;
}
endif;

// スキン一覧とベーススキン選択で共通の表示候補
if ( !function_exists( 'get_cocoon_skin_picker_options' ) ):
function get_cocoon_skin_picker_options() {
  $options = array(
    '' => array('skin_name' => __( 'なし', THEME_NAME )),
  );
  foreach (get_skin_infos() as $info) {
    $file_url = $info['file_url'];
    if (!DEBUG_MODE && (!$info['visibility'] || is_exclude_skin($file_url))) {
      continue;
    }
    $file_url = apply_filters('cocoon_skin_file_url', $file_url);
    if (!isset($options[$file_url])) {
      $options[$file_url] = $info;
    }
  }
  return $options;
}
endif;

//除外スキン設定
if ( !function_exists( 'get_exclude_skins' ) ):
function get_exclude_skins(){
  //除外するスキンのフォルダ名を追加していく
  $exclude_skins = array(
    // 'veilnui-simplog-cyan',
    // 'veilnui-simplog-deep-orange',
    // 'veilnui-simplog-light-blue',
    // 'veilnui-simplog-light-green',
    // 'veilnui-simplog-lime',
    // 'veilnui-simplog-purple',
    // 'veilnui-simplog-yellow',
  );
  return apply_filters('get_exclude_skins', $exclude_skins);
}
endif;

//エディター除外スキン設定
if ( !function_exists( 'get_editor_exclude_skins' ) ):
function get_editor_exclude_skins(){
  //除外するスキンのフォルダ名を追加していく
  $exclude_skins = array(
    'skin-dark-enji',
    'skin-dark-ruri',
    'skin-dark-kamonoha',
  );
  return apply_filters('get_editor_exclude_skins', $exclude_skins);
}
endif;

//除外するスキンかどうか
if ( !function_exists( 'is_exclude_skin' ) ):
function is_exclude_skin($url, $exclude_skins = array()){
  if (empty($exclude_skins)) {
    $exclude_skins = get_exclude_skins();
  }
  foreach ($exclude_skins as $exclude_skin) {
    if (includes_string($url, $exclude_skin.'/style.css')) {
      return true;
    }
  }
  return false;
}
endif;
