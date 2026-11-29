<?php
if ( !defined( 'ABSPATH' ) ) exit;

class SkinRakuColorChangingSettings {
    // DBに保存するためのオプション名
    const COLOR1    = 'raku_color_changing_color1';
    const COLOR2    = 'raku_color_changing_color2';
    const COLOR3    = 'raku_color_changing_color3';
    const COLOR4    = 'raku_color_changing_color4';
    const OPACITY   = 'raku_color_changing_opacity';
    const DURATION  = 'raku_color_changing_duration';
    const SIDE_TITLE      = 'raku_color_changing_side_title';
    const SIDE_OPACITY    = 'raku_color_changing_side_opacity';
    const ARTICLE_TITLE   = 'raku_color_changing_article_title';
    const ARTICLE_OPACITY = 'raku_color_changing_article_opacity';
    const ARTICLE_H3_OPACITY = 'raku_color_changing_article_h3_opacity';
    // 言語を変更しても意味が変わらない固定の保存値
    const APPLY = 'apply';
    const DO_NOT_APPLY = 'do_not_apply';

    public static function get_options() {
        return array(
            self::COLOR1 => get_theme_option(self::COLOR1, '#ff0000'),
            self::COLOR2 => get_theme_option(self::COLOR2, '#ffa500'),
            self::COLOR3 => get_theme_option(self::COLOR3, '#0000ff'),
            self::COLOR4 => get_theme_option(self::COLOR4, '#ff00ff'),
            self::OPACITY => get_theme_option(self::OPACITY, '10'),
            self::DURATION => get_theme_option(self::DURATION, '60'),
            self::SIDE_TITLE => self::normalize_apply_option(get_theme_option(self::SIDE_TITLE, self::APPLY)),
            self::SIDE_OPACITY => get_theme_option(self::SIDE_OPACITY, '20'),
            self::ARTICLE_TITLE => self::normalize_apply_option(get_theme_option(self::ARTICLE_TITLE, self::APPLY)),
            self::ARTICLE_OPACITY => get_theme_option(self::ARTICLE_OPACITY, '20'),
            self::ARTICLE_H3_OPACITY => get_theme_option(self::ARTICLE_H3_OPACITY, '50'),
        );
    }

    // 旧版で保存された翻訳済みラベルの固定値への読み替え
    private static function normalize_apply_option($value) {
        $legacy_apply_values = [
            '適用する',
            'Apply',
            'Anwenden',
            'Aplicar',
            'Appliquer',
            '적용',
            '应用',
            '應用',
        ];

        return in_array($value, array_merge([self::APPLY], $legacy_apply_values), true)
            ? self::APPLY
            : self::DO_NOT_APPLY;
    }

    // スキンタブに表示する色と適用先の設定
    public static function render() {
        $options = self::get_options();
        $colors = array(
            self::COLOR1 => $options[self::COLOR1],
            self::COLOR2 => $options[self::COLOR2],
            self::COLOR3 => $options[self::COLOR3],
            self::COLOR4 => $options[self::COLOR4],
        );
        $apply_options = array(
            self::APPLY => esc_html__( '適用する', THEME_NAME ),
            self::DO_NOT_APPLY => esc_html__( '適用しない', THEME_NAME ),
        );
        ?>
        <table class="form-table">
            <tbody>
                <tr>
                    <th scope="row">
                        <?php esc_html_e( 'スキンカラー', THEME_NAME ); ?>
                        <?php generate_select_color_tip_tag(); ?>
                    </th>
                    <td>
                        <ul>
                            <?php foreach ($colors as $name => $value): ?>
                                <li><?php generate_color_picker_tag($name, $value, ''); ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php generate_tips_tag(esc_html__( '4色 選択してください。', THEME_NAME )); ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo wp_kses_post(__( '背景アニメーション<br><small>（選択した4色がゆっくり入れ替わる）</small>', THEME_NAME )); ?></th>
                    <td>
                        <p><?php esc_html_e( '【一通り変化するまでの時間】', THEME_NAME ); ?></p>
                        <p><?php generate_number_tag(self::DURATION, esc_attr($options[self::DURATION]), '', 1, 120); ?><?php esc_html_e( '秒（1～120秒）', THEME_NAME ); ?></p>
                        <?php generate_tips_tag(esc_html__( '時間を短くする程「早く」、長くする程「ゆっくり」変化します。', THEME_NAME )); ?>
                        <p><?php esc_html_e( '【不透明度】', THEME_NAME ); ?></p>
                        <p><?php generate_number_tag(self::OPACITY, esc_attr($options[self::OPACITY])); ?>%（1～100%）</p>
                        <?php
                        generate_tips_tag(
                            esc_html__( '数字を小さくする程、透明になります。', THEME_NAME ).'<br>'.
                            esc_html__( '透明にする程、【Cocoon設定 > 全体】の「サイト背景色」や「サイト背景画像」がより透けて見えます。', THEME_NAME ).'<br>'.
                            esc_html__( '設定していない場合は単純に色が薄くなります。', THEME_NAME )
                        );
                        ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo wp_kses_post(__( '記事内のタイトル<br><small>（選択した4色を順に適用する）</small>', THEME_NAME )); ?></th>
                    <td>
                        <?php generate_radiobox_tag(self::ARTICLE_TITLE, $apply_options, $options[self::ARTICLE_TITLE]); ?>
                        <p><?php esc_html_e( '【不透明度（背景と線の色）】', THEME_NAME ); ?></p>
                        <p><?php generate_number_tag(self::ARTICLE_OPACITY, esc_attr($options[self::ARTICLE_OPACITY])); ?>%（1～100%）</p>
                        <?php generate_tips_tag(esc_html__( '数字を小さくする程、色が薄くなります。', THEME_NAME )); ?>
                        <p><?php esc_html_e( '【不透明度（H3タイトルの左側の線の色）】', THEME_NAME ); ?></p>
                        <p><?php generate_number_tag(self::ARTICLE_H3_OPACITY, esc_attr($options[self::ARTICLE_H3_OPACITY])); ?>%（1～100%）</p>
                        <?php generate_tips_tag(esc_html__( ' H3タイトルの左側の線だけ色が濃い方が綺麗なため、個別に設定できます。', THEME_NAME )); ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo wp_kses_post(__( 'サイドバー内のタイトル<br><small>（選択した4色を順に適用する）</small>', THEME_NAME )); ?></th>
                    <td>
                        <?php generate_radiobox_tag(self::SIDE_TITLE, $apply_options, $options[self::SIDE_TITLE]); ?>
                        <p><?php esc_html_e( '【不透明度（背景色）】', THEME_NAME ); ?></p>
                        <p><?php generate_number_tag(self::SIDE_OPACITY, esc_attr($options[self::SIDE_OPACITY])); ?>%（1～100%）</p>
                        <?php generate_tips_tag(esc_html__( '数字を小さくする程、色が薄くなります。', THEME_NAME )); ?>
                    </td>
                </tr>
            </tbody>
        </table>
        <?php
    }
}
