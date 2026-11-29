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
  $files = scandir($dir);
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

//スキン情報の取得
if ( !function_exists( 'get_skin_infos' ) ):
function get_skin_infos(){
  if (!defined('FS_METHOD')) {
    define( 'FS_METHOD', 'direct' );
  }

  $skin_dirs  = array();
  $child_dirs  = array();
  $parent_dirs  = array();

  //子skinsフォルダ内を検索
  $dir = get_cocoon_stylesheet_directory().'/skins/';
  if(is_child_theme() && file_exists($dir)){
    if (!is_parent_skins_only_enable()) {
      $child_dirs = get_skin_dirs($dir);
    }

  }

  //親skinsフォルダ内を検索
  if ( !is_child_skins_only_enable() || !is_child_theme() ){
    $dir = get_cocoon_template_directory().'/skins/';
    $parent_dirs = get_skin_dirs($dir);
  }

  //親テーマと子テーマのファイル配列をマージ
  $skin_dirs = array_merge( $child_dirs, $parent_dirs );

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

  $results = array();
  foreach($skin_dirs as $dir){
    $style_css_file = $dir.'/style.css';

    //スキンフォルダ内にstyle.cssがある場合
    if (file_exists($style_css_file)){

      //CSS内容の取得
      $css = wp_filesystem_get_contents($style_css_file);

      if ( $css ) {
        //Skin Name:の記述があるとき
        if (preg_match('/(Skin )?Name: *(.+)/i', $css, $matches)) {
          $name = trim(strip_tags($matches[2]));
          $skin_name = translate_skin_metadata($name);
          // 既存CSSに記載された任意のシリーズ名の取得
          $skin_group = '';
          if (preg_match('/^[ \t*]*Skin Group:[ \t]*([^\r\n]+)/mi', $css, $m)) {
            $skin_group = trim(strip_tags($m[1]));
          }
          // 一覧で使う任意の短い名前
          $skin_label = '';
          if (preg_match('/^[ \t*]*Skin Label:[ \t]*([^\r\n]+)/mi', $css, $m)) {
            $skin_label = trim(strip_tags($m[1]));
          }
          $skin_label = get_skin_list_label($name, $skin_name, $skin_label);
          // 色見本の6桁のカラーコード
          $skin_color = '';
          if (preg_match('/^[ \t*]*Skin Color:[ \t]*(#[a-f0-9]{6})(?=[ \t\r\n]|$)/mi', $css, $m)) {
            $skin_color = $m[1];
          }
          // ヘッダーのパネル優先と同梱スキンの既定の遷移先
          $customizer = array();
          foreach (array('panel', 'section') as $type) {
            if (preg_match('~^[ \t/*]*Skin Customizer '.$type.':[ \t]*([^\r\n]*)~mi', $css, $m)) {
              $target_id = trim(explode('*/', $m[1], 2)[0]);
              if ($target_id !== '') {
                $customizer = array($type => $target_id);
                break;
              }
            }
          }
          if (!$customizer && in_array($dir, $parent_dirs, true)) {
            $customizer = $bundled_customizers[basename($dir)] ?? array();
          }
          //優先度（順番）が設定されている場合は順番取得
          if (preg_match('/Priority: *(.+)/i', $css, $m)) {
            $priority = floatval(trim($m[1]));
          } else {
            $priority = 99999999999;
          }
          //説明文が設定されている場合
          $description = null;
          if (preg_match('/Description: *(.+)/i', $css, $m)) {
            $description = translate_skin_metadata(trim($m[1]));
          }
          //スキンURLが設定されている場合
          $skin_page_uri = null;
          if (preg_match('/Skin (Page )?URI: *(.+)/i', $css, $m)) {
            $skin_page_uri = $m[2];
          }
          //作者が設定されている場合
          $author = null;
          if (preg_match('/Author: *(.+)/i', $css, $m)) {
            $author = trim($m[1]);
          }
          //作者サイトが設定されている場合
          $author_uri = null;
          if (preg_match('/Author URI: *(.+)/i', $css, $m)) {
            $author_uri = trim($m[1]);
          }
          //スキンスクリーンショットが設定されている場合
          $screenshot_uri = null;
          if (preg_match('/Screenshot URI: *(.+)/i', $css, $m)) {
            $screenshot_uri = trim($m[1]);
          }
          //バージョンが設定されている場合
          $version = null;
          if (preg_match('/Version: *(.+)/i', $css, $m)) {
            $version = trim($m[1]);
          }
          //スキンの設定画面表示
          $visibility = true;
          if (preg_match('/Visibility: *(.+)/i', $css, $m)) {
            $visibility = str_to_bool(trim($m[1]));
          }
          if (is_pwa_enable()) {
            //AMP記述がある場合
            $amp = true;
            if (preg_match('/AMP: *(.+)/i', $css, $m)) {
              $amp = str_to_bool(trim($m[1]));
            }
          }

          $file_url = local_to_url($style_css_file);
          $dir_url = local_to_url($dir);
          $is_child_skin = is_child_theme() && strpos($file_url, get_cocoon_stylesheet_directory_uri()) !== false;
          if ($is_child_skin) {
            $skin_name = '[Child]'.$skin_name;
            $skin_label = '[Child]'.$skin_label;
          }
          // 親テーマ同梱スキンのローカル軽量サムネイルの優先取得
          $thumbnail_uri = $screenshot_uri;
          if ($screenshot_uri && !$is_child_skin) {
            $thumbnail_uri = get_skin_thumbnail_uri($dir, $screenshot_uri);
          }
          //返り値の設定
          $results[] = array(
            'skin_name' => $skin_name,
            'skin_label' => $skin_label,
            'skin_group' => $skin_group,
            'skin_color' => $skin_color,
            'customizer' => $customizer,
            'description' => $description,
            'dir_url' => $dir_url,
            'priority' => $priority,
            'file_url' => $file_url,
            'skin_page_uri' => $skin_page_uri,
            'author' => $author,
            'author_uri' => $author_uri,
            'screenshot_uri' => $screenshot_uri,
            'thumbnail_uri' => $thumbnail_uri,
            'version' => $version,
            'visibility' => $visibility,
          );
        }
      }
    }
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
