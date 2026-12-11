<?php /**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;

$skin_options = get_cocoon_skin_picker_options();
$selected_skin_url = get_skin_url();
if (!is_string($selected_skin_url)) {
  $selected_skin_url = '';
}
$skin_images_uri = get_cocoon_template_directory_uri().'/images';
$skin_none_image_uri = $skin_images_uri.'/skin-none.svg';
$skin_no_image_uri = $skin_images_uri.'/skin-no-image.svg';
?>

<div class="metabox-holder">

<!-- スキン -->
<div id="skin" class="postbox">
  <h2 class="hndle"><?php _e( 'スキン設定', THEME_NAME ) ?></h2>
  <div class="inside">

    <p><?php _e( 'スキンを変更することで、サイトのデザインを手軽に変更できます。', THEME_NAME ) ?></p>
    <?php if (DEBUG_ADMIN_DEMO_ENABLE && apply_filters('cocoon_setting_preview_skins', true)):
      $skin_demo_thumbnail = $skin_options[$selected_skin_url]['thumbnail_uri'] ?? '';
      $skin_demo_image = $selected_skin_url ? $skin_no_image_uri : $skin_none_image_uri;
      $skin_demo_image_alt = '';
      // 初期表示で使用する同梱サムネイルと代替画像の選択
      if (str_starts_with($skin_demo_thumbnail, $skin_images_uri.'/skin-thumbs/')) {
        $skin_demo_image = $skin_demo_thumbnail;
        $skin_demo_image_alt = $skin_options[$selected_skin_url]['skin_name'];
      }
      cocoon_render_settings_iframe_preview('skin', array(
        'thumbnail' => $skin_demo_image,
        'thumbnail_alt' => $skin_demo_image_alt,
      ));
    endif; ?>


    <!-- スキン一覧 -->
    <div class="cocoon-skin-picker-section">
      <div class="cocoon-skin-picker-heading">
        <?php generate_label_tag(OP_SKIN_URL, __('スキン一覧', THEME_NAME) ); ?>
      </div>
      <?php
      $skin_directory = get_cocoon_template_directory().'/skins';
      $fadein_skin_url = local_to_url($skin_directory.'/raku-add-fadein/style.css');
      $settings_titles = array(
        'raku-add-fadein' => __( 'ふわっと追加', THEME_NAME ),
        'raku-color-changing' => __( 'ゆっくり色が変化', THEME_NAME ),
      );
      $settings_panels = array();
      // インストール済みの同梱スキンだけを対象にした設定欄の準備
      foreach ($settings_titles as $slug => $title) {
        $directory = $skin_directory.'/'.$slug;
        $source_url = local_to_url($directory.'/style.css');
        if (!$source_url || !is_file($directory.'/settings.php')) {
          continue;
        }
        require_once $directory.'/settings.php';
        $settings_panels[$source_url] = array('id' => $slug.'-settings', 'title' => $title, 'url' => $source_url);
      }
      $settings_label = __( 'オプション設定', THEME_NAME );
      $details_label = __( '詳細設定', THEME_NAME );
      $can_customize = current_user_can('customize');
      $option_groups = array();
      $group_authors = array();
      foreach ($skin_options as $file_url => $info) {
        $source_url = $info['file_url'] ?? '';
        // URLフィルター適用後のカードと設定欄の対応
        if (isset($settings_panels[$source_url])) {
          $settings_panels[$source_url]['url'] = $file_url;
        }
        $author = (string) ($info['author'] ?? '');
        $author_uri = esc_url($info['author_uri'] ?? '');
        $author_name = esc_html($author);
        if ($author_name && $author_uri) {
          $author_name = '<a href="'.$author_uri.'" target="_blank" rel="noopener">'.$author_name.'</a>';
        }
        $author_label = $author_name ? esc_html__( '作者', THEME_NAME ).': '.$author_name : '';
        $skin_options[$file_url]['author_label'] = $author_label;

        $group = $info['skin_group'] ?? '';
        if ($group !== '') {
          $option_groups[$file_url] = $group;
          $group_authors[$group][$author] ??= $author_label;
        }
      }

      // 表示対象が複数あり、全候補に共通する作者名の集約
      $group_captions = array();
      $group_counts = array_count_values($option_groups);
      foreach ($group_authors as $group => $authors) {
        if ($group_counts[$group] > 1 && count($authors) === 1) {
          $group_captions[$group] = reset($authors);
        }
      }

      $options = array();
      $has_preview = false;
      $selected_status = '<span class="cocoon-skin-selection-status" aria-hidden="true">✓ '.esc_html__( '選択中', THEME_NAME ).'</span>';
      foreach ($skin_options as $file_url => $info) {
        $group = $option_groups[$file_url] ?? '';
        $author_label = empty($group_captions[$group]) ? $info['author_label'] : '';
        $skin_name = $info['skin_name'];
        $list_label = ($group_counts[$group] ?? 0) > 1 ? ($info['skin_label'] ?? $skin_name) : $skin_name;
        $skin_page_uri = esc_url($info['skin_page_uri'] ?? '');
        $screenshot_uri = esc_url($info['screenshot_uri'] ?? '');
        // 一覧サムネイル用のローカル軽量画像URLと外部URLフォールバック
        $thumbnail_uri = esc_url($info['thumbnail_uri'] ?? $screenshot_uri);
        $swatch = sanitize_hex_color($info['skin_color'] ?? '');

        // 短い表示名と読み上げ・ベーススキン選択用の正式名
        $name_label = esc_html($list_label);
        if ($list_label !== $skin_name) {
          $series_label = '<span class="cocoon-skin-series-name" aria-hidden="true">'.esc_html($group).' ・ </span>';
          $name_label = $series_label.'<span aria-hidden="true">'.$name_label.'</span><span class="screen-reader-text">'.esc_html($skin_name).'</span>';
        }
        $color_label = $swatch
          ? '<span class="cocoon-skin-swatch" style="background-color: '.esc_attr($swatch).'" aria-hidden="true"></span>'
          : '';
        $label = sprintf(
          '<span class="cocoon-skin-option-label" data-skin-name="%1$s" data-skin-label="%2$s" data-skin-color="%3$s"><span class="cocoon-skin-option-name">%4$s</span>%5$s%6$s</span>',
          esc_attr($skin_name),
          esc_attr($list_label),
          esc_attr($swatch),
          $name_label,
          $color_label,
          $selected_status
        );
        $controls = '';
        if ($screenshot_uri) {
          $has_preview = true;
          $controls = sprintf(
            '<span class="cocoon-skin-option-thumbnail" aria-hidden="true"><img src="%1$s" alt="" width="360" height="225" loading="lazy" decoding="async" fetchpriority="low" referrerpolicy="no-referrer"></span>'.
            '<a class="button cocoon-skin-option-action cocoon-skin-preview-trigger" href="%2$s" target="_blank" rel="noopener" aria-label="%3$s" data-skin-intro="%4$s" data-skin-description="%5$s">%6$s</a>',
            $thumbnail_uri,
            $screenshot_uri,
            esc_attr(__( 'プレビュー', THEME_NAME ).' – '.$skin_name),
            $skin_page_uri,
            esc_attr(wp_strip_all_tags($info['description'] ?? '')),
            esc_html__( 'プレビュー', THEME_NAME )
          );
        } else {
          if ('' === $file_url) {
            // スキン未適用項目用のアイコン表示
            $controls = sprintf(
              '<span class="cocoon-skin-option-thumbnail is-no-image is-none" aria-hidden="true"><img src="%1$s" alt="" width="360" height="225" loading="lazy" decoding="async" fetchpriority="low"></span>',
              esc_url($skin_none_image_uri)
            );
          } else {
            // 画像未設定スキン用のNo Image表示
            $controls = sprintf(
              '<span class="cocoon-skin-option-thumbnail is-no-image" aria-hidden="true"><img src="%1$s" alt="" width="360" height="225" loading="lazy" decoding="async" fetchpriority="low"></span>',
              esc_url($skin_no_image_uri)
            );
          }
          if ($skin_page_uri) {
            $controls .= '<a class="button cocoon-skin-option-action" href="'.$skin_page_uri.'" target="_blank" rel="noopener">'.esc_html__( '詳細', THEME_NAME ).'</a>';
          }
        }
        // 設定のあるスキンの無効ボタンと保存済みの遷移先
        if ($can_customize && !empty($info['customizer'])) {
          $details_name = esc_attr($details_label.' – '.$skin_name);
          $details_content = '<span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>'.esc_html($details_label);
          $details = sprintf(
            '<button type="button" class="button" aria-label="%1$s" disabled>%2$s</button>',
            $details_name,
            $details_content
          );
          if ($file_url === $selected_skin_url) {
            $details_url = add_query_arg(
              'autofocus',
              array_map('rawurlencode', $info['customizer']),
              admin_url('customize.php')
            );
            $details = sprintf(
              '<a class="button" href="%1$s" target="_blank" rel="noopener" aria-label="%2$s">%3$s</a>',
              esc_url($details_url),
              $details_name,
              $details_content
            ).$details;
          } else {
            $details .= '<span class="cocoon-skin-option-details-hint">'.
              esc_html__( '保存後に詳細設定を開けます。', THEME_NAME ).'</span>';
          }
          $controls = '<div class="cocoon-skin-option-details">'.$details.'</div>'.$controls;
        }
        if ($author_label) {
          $controls = '<span class="cocoon-skin-option-author">'.$author_label.'</span>'.$controls;
        }
        $settings_panel = $settings_panels[$info['file_url'] ?? ''] ?? null;
        if ($settings_panel) {
          $controls .= sprintf(
            '<button type="button" class="button cocoon-skin-settings-trigger" aria-controls="%1$s" aria-label="%2$s" disabled>%3$s</button>',
            esc_attr($settings_panel['id']),
            esc_attr($settings_label.' – '.$skin_name),
            esc_html($settings_label)
          );
        }
        $options[$file_url] = array('label' => $label, 'controls' => $controls);
      }
      ?>
      <div class="cocoon-skin-options"
        data-no-image-uri="<?php echo esc_url($skin_no_image_uri); ?>"
        data-variant-label="<?php esc_attr_e( '種類を選ぶ', THEME_NAME ); ?>"
        data-show-variants="<?php /* translators: %d: 代表候補を除いたシリーズ内の候補数 */ echo esc_attr__( 'ほかの候補 (%d)', THEME_NAME ); ?>"
        data-hide-variants="<?php esc_attr_e( '候補を閉じる', THEME_NAME ); ?>">
        <?php generate_radiobox_tag(OP_SKIN_URL, $options, $selected_skin_url, null, $option_groups, $group_captions); ?>
      </div>
      <?php generate_tips_tag(__( 'スキンを選択してください。', THEME_NAME )); ?>
    </div>

    <div class="cocoon-skin-settings" data-selected-skin="<?php echo esc_attr($selected_skin_url); ?>">
      <?php
      $fadein_active = isset($settings_panels[$fadein_skin_url])
        && in_array($selected_skin_url, array($fadein_skin_url, $settings_panels[$fadein_skin_url]['url']), true);
      $base_skin_url = $fadein_active ? SkinRakuFadeinSettings::get_base_skin_url() : '';
      foreach ($settings_panels as $source_url => $panel):
        // 選択済みスキンと「ふわっと追加」のベーススキンの初期表示
        $panel_urls = array($source_url, $panel['url']);
        $visible = in_array($selected_skin_url, $panel_urls, true) || in_array($base_skin_url, $panel_urls, true);
        $heading_id = $panel['id'].'-title';
        ?>
        <section id="<?php echo esc_attr($panel['id']); ?>" class="postbox cocoon-skin-settings-panel"
          aria-labelledby="<?php echo esc_attr($heading_id); ?>" tabindex="-1"
          data-skin-settings-url="<?php echo esc_attr($panel['url']); ?>"
          data-skin-source-url="<?php echo esc_attr($source_url); ?>"<?php echo $visible ? '' : ' hidden'; ?>>
          <h3 id="<?php echo esc_attr($heading_id); ?>" class="hndle"><?php echo esc_html($panel['title']); ?></h3>
          <fieldset class="inside"<?php echo $visible ? '' : ' disabled'; ?>>
            <?php
            if ($source_url === $fadein_skin_url) {
              SkinRakuFadeinSettings::render($skin_options);
            } else {
              SkinRakuColorChangingSettings::render();
            }
            ?>
          </fieldset>
        </section>
      <?php endforeach; ?>
    </div>

    <table class="form-table">
      <tbody>

        <!-- スキン一覧表示 -->
        <tr>
          <th scope="row">
            <?php generate_label_tag(OP_INCLUDE_SKIN_TYPE, __('スキン一覧表示', THEME_NAME) ); ?>
          </th>
          <td>
            <?php
            $options = array(
              'all' => __( '全てのスキンを表示する', THEME_NAME ),
              'parent_only' => __( '親テーマのスキンのみ表示する', THEME_NAME ),
              'child_only' => __( '子テーマのスキンのみ表示する', THEME_NAME ),
            );
            generate_radiobox_tag(OP_INCLUDE_SKIN_TYPE, $options, get_include_skin_type());
            generate_tips_tag(__( 'スキン一覧に含めて表示するスキンを選択してください。', THEME_NAME ));
            ?>
          </td>
        </tr>

        <!-- 同梱スキン募集中 -->
        <tr>
          <th scope="row">
            <?php generate_label_tag('', __('オリジナルスキン', THEME_NAME) ); ?>
          </th>
          <td>
            <p><?php _e( 'もしスキンを作成された際には、是非ご連絡ください。サイトで紹介させていただければと思います。', THEME_NAME ) ?></p>
            <p><?php _e( '詳しくはこちら', THEME_NAME ) ?> <span class="fa fa-arrow-right" aria-hidden="true"></span> <a href="https://wp-cocoon.com/skin-make/" target="_blanl"><?php _e( 'オリジナルスキンのCocoonサイト紹介について', THEME_NAME ) ?></a></p>
          </td>
        </tr>

      </tbody>
    </table>

    <?php if ($has_preview): ?>
      <dialog id="cocoon-skin-preview" class="cocoon-skin-preview-dialog" aria-labelledby="cocoon-skin-preview-title">
        <div class="cocoon-skin-preview-header">
          <h3 id="cocoon-skin-preview-title"></h3>
          <button type="button" class="button cocoon-skin-preview-close" autofocus><?php esc_html_e( '閉じる', THEME_NAME ); ?></button>
        </div>
        <div class="cocoon-skin-preview-body">
          <div class="cocoon-skin-preview-media"></div>
          <p class="cocoon-skin-preview-error" role="status" hidden><?php esc_html_e( '画像を読み込めませんでした。', THEME_NAME ); ?></p>
          <p class="cocoon-skin-preview-description" hidden></p>
          <a class="cocoon-skin-preview-intro" target="_blank" rel="noopener" hidden><?php esc_html_e( '詳細', THEME_NAME ); ?></a>
        </div>
      </dialog>
    <?php endif; ?>

  </div>
</div>

</div><!-- /.metabox-holder -->
