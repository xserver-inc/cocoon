<?php
if ( !defined( 'ABSPATH' ) ) exit;

class SkinRakuFadeinSettings {
    const BASE_SKIN_OPTION_NAME = 'raku_base_skin_url';
    const FADEIN_TYPE_OPTION_NAME = 'raku_fadein_type';

    public static function get_base_skin_url() {
        return get_theme_option(self::BASE_SKIN_OPTION_NAME, '');
    }

    public static function get_fadein_type() {
        return get_theme_option(self::FADEIN_TYPE_OPTION_NAME, self::FADEIN_TYPE_OPTION_NAME.'1');
    }

    public static function render($skin_options) {
        $fadein_types = array(
            self::FADEIN_TYPE_OPTION_NAME.'1' => esc_html__( '１．ふわっと', THEME_NAME ),
            self::FADEIN_TYPE_OPTION_NAME.'2' => esc_html__( '２．下からふわっと', THEME_NAME ),
            self::FADEIN_TYPE_OPTION_NAME.'3' => esc_html__( '３．メインは左から、サイドは右からふわっと', THEME_NAME ),
            self::FADEIN_TYPE_OPTION_NAME.'4' => esc_html__( '４．ヘッダー部分は上から、メインは左から、サイドは右からふわっと', THEME_NAME ),
        );
        $skin_base = self::get_base_skin_url();

        // カード一覧と共通の正式名と、ベース指定による自己参照の除外
        $self_path = '/raku-add-fadein/';
        $base_options = array();
        foreach ($skin_options as $url => $info) {
            if (strpos($info['file_url'] ?? $url, $self_path) === false) {
                $base_options[$url] = $info['skin_name'];
            }
        }
        // 一覧の絞り込みで非表示になった保存済みのベーススキンの保持
        if ($skin_base !== '' && !isset($base_options[$skin_base]) && strpos($skin_base, $self_path) === false) {
            $base_options[$skin_base] = basename(dirname($skin_base));
        }
        ?>
        <table class="form-table">
            <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'ふわっとタイプ', THEME_NAME ); ?></th>
                    <td>
                        <fieldset>
                            <legend class="screen-reader-text"><?php esc_html_e( 'ふわっとタイプ', THEME_NAME ); ?></legend>
                            <?php generate_radiobox_tag(self::FADEIN_TYPE_OPTION_NAME, $fadein_types, self::get_fadein_type()); ?>
                        </fieldset>
                        <?php generate_tips_tag(esc_html__( 'ふわっとのタイプを選択してください。', THEME_NAME ).'<br>'.esc_html__( '（詳しくは実際にご確認ください）', THEME_NAME )); ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="<?php echo esc_attr(self::BASE_SKIN_OPTION_NAME); ?>"><?php esc_html_e( 'スキン一覧表示（ベース）', THEME_NAME ); ?></label>
                    </th>
                    <td>
                        <select id="<?php echo esc_attr(self::BASE_SKIN_OPTION_NAME); ?>" name="<?php echo esc_attr(self::BASE_SKIN_OPTION_NAME); ?>" data-skin-settings-base>
                            <?php foreach ($base_options as $url => $name): ?>
                                <option value="<?php echo esc_attr($url); ?>"<?php selected($skin_base, $url); ?>><?php echo esc_html($name); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php
                        generate_tips_tag(
                            esc_html__( 'スキンを選択してください。', THEME_NAME ).
                            esc_html__( 'こちらで選択したスキンが表示されます。', THEME_NAME ).'<br>'.
                            sprintf(esc_html__( '※現在選択中の【%s】は動作を追加するものです', THEME_NAME ), esc_html__( 'ふわっと追加', THEME_NAME ))
                        );
                        ?>
                    </td>
                </tr>
            </tbody>
        </table>
        <?php
    }
}
