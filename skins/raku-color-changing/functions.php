<?php //スキンから親テーマの定義済み関数等をオーバーライドして設定の書き換えが可能
if ( !defined( 'ABSPATH' ) ) exit;

require_once __DIR__.'/settings.php';

class SkinRakuColorChanging {
    // DBに保存するためのオプション名
    const COLOR1    = SkinRakuColorChangingSettings::COLOR1;
    const COLOR2    = SkinRakuColorChangingSettings::COLOR2;
    const COLOR3    = SkinRakuColorChangingSettings::COLOR3;
    const COLOR4    = SkinRakuColorChangingSettings::COLOR4;
    const OPACITY   = SkinRakuColorChangingSettings::OPACITY;
    const DURATION  = SkinRakuColorChangingSettings::DURATION;
    const SIDE_TITLE      = SkinRakuColorChangingSettings::SIDE_TITLE;
    const SIDE_OPACITY    = SkinRakuColorChangingSettings::SIDE_OPACITY;
    const ARTICLE_TITLE   = SkinRakuColorChangingSettings::ARTICLE_TITLE;
    const ARTICLE_OPACITY = SkinRakuColorChangingSettings::ARTICLE_OPACITY;
    const ARTICLE_H3_OPACITY = SkinRakuColorChangingSettings::ARTICLE_H3_OPACITY;
    // 言語を変更しても意味が変わらない固定の保存値
    const APPLY = SkinRakuColorChangingSettings::APPLY;
    const DO_NOT_APPLY = SkinRakuColorChangingSettings::DO_NOT_APPLY;
    // 各色
    private $color = [
        'color1' => '',
        'color2' => '',
        'color3' => '',
        'color4' => '',
    ];
    private $opacity = [
        'bg'         => '',
        'side'       => '',
        'article'    => '',
        'article_h3' => '',
    ];
    private $duration = '';
    private $side_title = self::APPLY;
    private $article_title = self::APPLY;

    // コンストラクタ
    function __construct() {
        /*----------------------------------------------------
         色・フラグの保存
        ----------------------------------------------------*/
        if (is_admin()) {
            if (isset($_POST[self::COLOR1])) {
                update_theme_option(self::COLOR1);
            }
            if (isset($_POST[self::COLOR2])) {
                update_theme_option(self::COLOR2);
            }
            if (isset($_POST[self::COLOR3])) {
                update_theme_option(self::COLOR3);
            }
            if (isset($_POST[self::COLOR4])) {
                update_theme_option(self::COLOR4);
            }
            if (isset($_POST[self::OPACITY])) {
                update_theme_option(self::OPACITY);
            }
            if (isset($_POST[self::DURATION])) {
                update_theme_option(self::DURATION);
            }
            if (isset($_POST[self::SIDE_TITLE])) {
                update_theme_option(self::SIDE_TITLE);
            }
            if (isset($_POST[self::SIDE_OPACITY])) {
                update_theme_option(self::SIDE_OPACITY);
            }
            if (isset($_POST[self::ARTICLE_TITLE])) {
                update_theme_option(self::ARTICLE_TITLE);
            }
            if (isset($_POST[self::ARTICLE_OPACITY])) {
                update_theme_option(self::ARTICLE_OPACITY);
            }
            if (isset($_POST[self::ARTICLE_H3_OPACITY])) {
                update_theme_option(self::ARTICLE_H3_OPACITY);
            }
        }
        /*----------------------------------------------------
         色・フラグの取得・設定
        ----------------------------------------------------*/
        $options = SkinRakuColorChangingSettings::get_options();
        $this->color['color1'] = $options[self::COLOR1];
        $this->color['color2'] = $options[self::COLOR2];
        $this->color['color3'] = $options[self::COLOR3];
        $this->color['color4'] = $options[self::COLOR4];
        $this->duration = $options[self::DURATION];
        $this->opacity['bg'] = $options[self::OPACITY];
        $this->article_title = $options[self::ARTICLE_TITLE];
        $this->opacity['article'] = $options[self::ARTICLE_OPACITY];
        $this->opacity['article_h3'] = $options[self::ARTICLE_H3_OPACITY];
        $this->side_title = $options[self::SIDE_TITLE];
        $this->opacity['side'] = $options[self::SIDE_OPACITY];
        /*----------------------------------------------------
         要素追加
        ----------------------------------------------------*/
        if (!is_admin()) {
            add_action('get_template_part_tmp/body-top', function() { ?><div class="raku-changing"></div><?php });
        }
        /*----------------------------------------------------
         css追加
        ----------------------------------------------------*/
        add_action('get_template_part_tmp/css-custom', [$this, 'add_css'], 11);
    }
    /*----------------------------------------------------
     css追加
    ----------------------------------------------------*/
    public function add_css(){
        echo '.raku-changing {';
        echo 'background: linear-gradient(225deg, '.$this->color['color1'].', '.$this->color['color2'].', '.$this->color['color3'].', '.$this->color['color4'].');';
        echo 'background-position: 100% 0%;';
        echo 'background-size: 800% 800%;';
        echo 'opacity: '.(intval($this->opacity['bg'])/100).';';
        echo 'animation-duration: '.$this->duration.'s;';
        echo '}';
        // 記事内のタイトル
        if($this->article_title === self::APPLY) {
            // h2
            echo '.article h2:nth-of-type(4n+1) { background: '.$this->color_code('color1', 'article').'; }';
            echo '.article h2:nth-of-type(4n+2) { background: '.$this->color_code('color2', 'article').'; }';
            echo '.article h2:nth-of-type(4n+3) { background: '.$this->color_code('color3', 'article').'; }';
            echo '.article h2:nth-of-type(4n)   { background: '.$this->color_code('color4', 'article').'; }';
            echo '.article h2.skincolor1:nth-of-type(n) { background: '.$this->color_code('color1', 'article').'; }';
            echo '.article h2.skincolor2:nth-of-type(n) { background: '.$this->color_code('color2', 'article').'; }';
            echo '.article h2.skincolor3:nth-of-type(n) { background: '.$this->color_code('color3', 'article').'; }';
            echo '.article h2.skincolor4:nth-of-type(n) { background: '.$this->color_code('color4', 'article').'; }';
            // h3
            echo '.article h3:nth-of-type(4n+1) { border-color: '.$this->color_code('color1', 'article').'; border-left-color: '.$this->color_code('color1', 'article_h3').'; }';
            echo '.article h3:nth-of-type(4n+2) { border-color: '.$this->color_code('color2', 'article').'; border-left-color: '.$this->color_code('color2', 'article_h3').'; }';
            echo '.article h3:nth-of-type(4n+3) { border-color: '.$this->color_code('color3', 'article').'; border-left-color: '.$this->color_code('color3', 'article_h3').'; }';
            echo '.article h3:nth-of-type(4n)   { border-color: '.$this->color_code('color4', 'article').'; border-left-color: '.$this->color_code('color4', 'article_h3').'; }';
            echo '.article h3.skincolor1:nth-of-type(n) { border-color: '.$this->color_code('color1', 'article').'; border-left-color: '.$this->color_code('color1', 'article_h3').'; }';
            echo '.article h3.skincolor2:nth-of-type(n) { border-color: '.$this->color_code('color2', 'article').'; border-left-color: '.$this->color_code('color2', 'article_h3').'; }';
            echo '.article h3.skincolor3:nth-of-type(n) { border-color: '.$this->color_code('color3', 'article').'; border-left-color: '.$this->color_code('color3', 'article_h3').'; }';
            echo '.article h3.skincolor4:nth-of-type(n) { border-color: '.$this->color_code('color4', 'article').'; border-left-color: '.$this->color_code('color4', 'article_h3').'; }';
            // h4, h5, h6
            echo '.article h4:nth-of-type(4n+1), .article h5:nth-of-type(4n+1), .article h6:nth-of-type(4n+1) { border-color: '.$this->color_code('color1', 'article').'; }';
            echo '.article h4:nth-of-type(4n+2), .article h5:nth-of-type(4n+2), .article h6:nth-of-type(4n+2) { border-color: '.$this->color_code('color2', 'article').'; }';
            echo '.article h4:nth-of-type(4n+3), .article h5:nth-of-type(4n+3), .article h6:nth-of-type(4n+3) { border-color: '.$this->color_code('color3', 'article').'; }';
            echo '.article h4:nth-of-type(4n),   .article h5:nth-of-type(4n),   .article h6:nth-of-type(4n)   { border-color: '.$this->color_code('color4', 'article').'; }';
            echo '.article h4.skincolor1:nth-of-type(n), .article h5.skincolor1:nth-of-type(n), .article h6.skincolor1:nth-of-type(n) { border-color: '.$this->color_code('color1', 'article').'; }';
            echo '.article h4.skincolor2:nth-of-type(n), .article h5.skincolor2:nth-of-type(n), .article h6.skincolor2:nth-of-type(n) { border-color: '.$this->color_code('color2', 'article').'; }';
            echo '.article h4.skincolor3:nth-of-type(n), .article h5.skincolor3:nth-of-type(n), .article h6.skincolor3:nth-of-type(n) { border-color: '.$this->color_code('color3', 'article').'; }';
            echo '.article h4.skincolor4:nth-of-type(n), .article h5.skincolor4:nth-of-type(n), .article h6.skincolor4:nth-of-type(n) { border-color: '.$this->color_code('color4', 'article').'; }';
        }
        // サイドバーのタイトル
        if($this->side_title === self::APPLY) {
            // sidebar
            echo '.widget-sidebar .widget-sidebar-title.skincolor1 { background: '.$this->color_code('color1', 'side').'; }';
            echo '.widget-sidebar .widget-sidebar-title.skincolor2 { background: '.$this->color_code('color2', 'side').'; }';
            echo '.widget-sidebar .widget-sidebar-title.skincolor3 { background: '.$this->color_code('color3', 'side').'; }';
            echo '.widget-sidebar .widget-sidebar-title.skincolor4 { background: '.$this->color_code('color4', 'side').'; }';
        }
    }
    /*----------------------------------------------------
     値変換・取得
    ----------------------------------------------------*/
    public function color_code($key_color, $key_opacity) {
        $code_red   = hexdec(substr($this->color[$key_color], 1, 2));
        $code_green = hexdec(substr($this->color[$key_color], 3, 2));
        $code_blue  = hexdec(substr($this->color[$key_color], 5, 2));
        $opacity = intval($this->opacity[$key_opacity]) / 100;
        return 'rgba('.$code_red.','.$code_green.','.$code_blue.','.$opacity.')';
    }

}

// スキン初期化関数（二重読み込み防止用）
if ( !function_exists( 'cocoon_skin_raku_color_changing_init' ) ):
function cocoon_skin_raku_color_changing_init(){
  // 既にインスタンスが存在する場合は何もしない
  if (isset($GLOBALS['skin_raku_color_changing_instance']) && ($GLOBALS['skin_raku_color_changing_instance'] instanceof SkinRakuColorChanging)) {
    return;
  }
  $GLOBALS['skin_raku_color_changing_instance'] = new SkinRakuColorChanging();
}
endif;

// 管理画面ではなるべく早く読み込まれるフックを使用
// 公開ページではafter_setup_themeフックを使用
if (is_admin()) {
  // 管理画面の場合
  if (did_action('admin_init')) {
    // admin_initが既に実行済みの場合は即座に初期化
    cocoon_skin_raku_color_changing_init();
  } else {
    // admin_initフックで初期化
    add_action('admin_init', 'cocoon_skin_raku_color_changing_init');
  }
} else {
  // 公開ページの場合
  if (did_action('after_setup_theme')) {
    // after_setup_themeが既に実行済みの場合は即座に初期化
    // （保存後にcocoon_skin_settings()で読み込まれる場合に対応）
    cocoon_skin_raku_color_changing_init();
  } else {
    // after_setup_themeフックで初期化
    add_action('after_setup_theme', 'cocoon_skin_raku_color_changing_init');
  }
}
