<?php

// 同期パターンにブロックが組まれているか
if ( !function_exists( 'has_block_in_patterns' ) ):
function has_block_in_patterns($post_content, $block) {
  // `wp:block {"ref":ID}` のパターンを取得
  preg_match_all('/wp:block\s*\{\s*"ref"\s*:\s*(\d+)\s*\}/', $post_content, $matches);

  if (!empty($matches[1])) {
      foreach ($matches[1] as $pattern_id) {
          // パターンの投稿データを取得
          $pattern_post = get_post($pattern_id);
          if ($pattern_post && isset($pattern_post->post_content) && includes_string($pattern_post->post_content, $block) !== false) {
              return true; // `cocoon-blocks/radar` を含むパターンが見つかった
          }
      }
  }

  return false; // `cocoon-blocks/radar` を含むパターンが見つからなかった
}
endif;

// 共通のChart.js読み込み
if ( !function_exists( 'cocoon_enqueue_radar_chart_script' ) ):
function cocoon_enqueue_radar_chart_script() {
  wp_enqueue_script('chart-js', 'https://cdn.jsdelivr.net/npm/chart.js', array(), null, true);
}
endif;

// ブロックエディターと公開ページのChart.js読み込み
add_action('enqueue_block_editor_assets', 'enqueue_block_editor_assets_radar');
add_action('wp_enqueue_scripts', 'enqueue_block_editor_assets_radar');
if ( !function_exists( 'enqueue_block_editor_assets_radar' ) ):
function enqueue_block_editor_assets_radar() {
  // 使用例：段落ブロックがあるかどうかをチェック
  $post_id = get_the_ID();
  if ($post_id) {
    $post_content = get_post_field('post_content', $post_id);

    // 管理画面での本文判定の省略
    if (
      is_admin()
      || has_specific_blocks($post_content, array('cocoon-blocks/radar'))
      || has_block_in_patterns($post_content, 'cocoon-blocks/radar')
    ) {
      cocoon_enqueue_radar_chart_script();
    }
  }
}
endif;

// ブロック名は一致するか
if ( !function_exists( 'has_block_type_name' ) ):
function has_block_type_name($block_name, $block_type_names){
  if (is_array($block_type_names)) {
    foreach ($block_type_names as $block_type_name) {
      if ($block_name === $block_type_name) {
        return true;
      }
    }
  } elseif (is_string($block_type_names)) {
    return $block_name === $block_type_names;
  }
  return false;
}
endif;


// 本文中に特定のブロックが使われているか
if ( !function_exists( 'has_specific_blocks' ) ):
function has_specific_blocks($post_content, $block_type_names) {
  // ショートコードが使われている場合
  if (preg_match('/\[radar_chart\s+.*?\]/', $post_content)) {
    return true; // ショートコードが見つかった場合
  }

  if (class_exists('WP_Block_Processor')) {
    // 入れ子を含むブロック名だけの走査
    $processor = new WP_Block_Processor($post_content);
    while ($processor->next_block()) {
      if (has_block_type_name($processor->get_block_type(), $block_type_names)) {
        return true;
      }
    }
    return false;
  }

  // WordPress 6.8以前のブロック解析
  $blocks = parse_blocks($post_content);

  // 入れ子の深さにかかわらず全ブロックを調べるための走査
  while ($blocks) {
    $block = array_pop($blocks);
    if (isset($block['blockName']) && has_block_type_name($block['blockName'], $block_type_names)) {
      return true;
    }
    foreach ($block['innerBlocks'] ?? [] as $inner_block) {
      $blocks[] = $inner_block;
    }
  }
  return false; // 特定のブロックが見つからなかった場合
}
endif;

