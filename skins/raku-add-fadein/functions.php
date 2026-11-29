<?php //スキンから親テーマの定義済み関数等をオーバーライドして設定の書き換えが可能
if ( !defined( 'ABSPATH' ) ) exit;

require_once __DIR__.'/settings.php';

// ベーススキン・・・スタイルを適用するスキン。実際に表示されるスキン（当スキンはフェイドインを追加するのみ）
class SkinRaku {
    // DBに保存するためのオプション名
    const BASE_SKIN_OPTION_NAME   = SkinRakuFadeinSettings::BASE_SKIN_OPTION_NAME;
    const FADEIN_TYPE_OPTION_NAME = SkinRakuFadeinSettings::FADEIN_TYPE_OPTION_NAME;
    // スキン
    const MYSKIN = 'raku-add-fadein';
    // ベーススキンの各種URL
    private $skin_base           = '';
    private $skin_base_keyframes = '';
    private $skin_base_js        = '';
    private $skin_base_func      = '';
    private $skin_base_csv       = '';
    private $skin_base_json      = '';
    private $skin_base_amp       = '';

    public $fadein_type;
    // コンストラクタ
    function __construct() {
        /*----------------------------------------------------
         ベーススキンの保存
        ----------------------------------------------------*/
        if (is_admin()) {
            if (isset($_POST[self::BASE_SKIN_OPTION_NAME])) {
                // スキン一覧表示（ベース）を保尊
                update_theme_option(self::BASE_SKIN_OPTION_NAME);
            }
            if (isset($_POST[self::FADEIN_TYPE_OPTION_NAME])) {
                // フェイドインタイプを保尊
                update_theme_option(self::FADEIN_TYPE_OPTION_NAME);
            }
        }
        /*----------------------------------------------------
         ベーススキンの情報取得・設定
        ----------------------------------------------------*/
        // フェイドインタイプ
        $this->fadein_type = SkinRakuFadeinSettings::get_fadein_type();
        // ベーススキンURL
        $this->skin_base = SkinRakuFadeinSettings::get_base_skin_url();
        // ベーススキンの各種URL
        $this->skin_base_keyframes = str_ireplace('style.css', 'keyframes.css', $this->skin_base);
        $this->skin_base_js        = str_ireplace('style.css', 'javascript.js', $this->skin_base);
        $this->skin_base_func      = str_ireplace('style.css', 'functions.php', $this->skin_base);
        $this->skin_base_csv       = str_ireplace('style.css', 'option.csv', $this->skin_base);
        $this->skin_base_json      = str_ireplace('style.css', 'option.json', $this->skin_base);
        $this->skin_base_amp       = str_ireplace('style.css', 'amp.css', $this->skin_base);
        /*----------------------------------------------------
        lib\amp.php(743)
        ----------------------------------------------------*/
        add_filter('amp_skin_css', [$this, 'amp_skin_css'], 1);
        add_filter('amp_skin_amp_css', [$this, 'amp_skin_amp_css'], 1);
        /*----------------------------------------------------
        lib\amp.php(825)
        ----------------------------------------------------*/
        add_filter('amp_skin_keyframes_css', [$this, 'amp_skin_keyframes_css'], 1);
        /*----------------------------------------------------
        lib\page-settings\skin-funcs.php(21)
        ----------------------------------------------------*/
        add_action('wp_enqueue_scripts', [$this, 'wp_enqueue_scripts_custom'], 2 );
        /*----------------------------------------------------
        lib\page-settings\skin-funcs.php(28)
        ----------------------------------------------------*/
        //スキン用のfunctions.phpがある場合
        $php_file_path = url_to_local($this->skin_base_func);
        if (file_exists($php_file_path)) {
            require_once $php_file_path;
        }
        /*----------------------------------------------------
        lib\page-settings\skin-funcs.php(35,42)
        ----------------------------------------------------*/
        $this->update_theme_option_by_csv_json();
        /*----------------------------------------------------
        lib\settings.php(134,136,138)
        ----------------------------------------------------*/
        add_filter('cocoon_gutenberg_stylesheets', [$this, 'cocoon_gutenberg_stylesheets'], 1);
        /*----------------------------------------------------
        lib\settings.php(197,199,201)
        ----------------------------------------------------*/
        ///////////////////////////////////////
        // GutenbergのCSSの読み込み順を変更する
        ///////////////////////////////////////
        add_action('enqueue_block_editor_assets', [$this, 'gutenberg_stylesheets_custom'], 11);
        /*----------------------------------------------------
        lib\utils.php(307,316,329,978)
        ----------------------------------------------------*/
        add_action('wp_enqueue_scripts_before_skin_style', [$this, 'wp_enqueue_style_theme_skin_style_keyframes'], 1 );
        /*----------------------------------------------------
        フェイドイン処理
        ----------------------------------------------------*/
        add_filter('body_class', [$this, 'add_body_class']);
    }
    /*----------------------------------------------------
    lib\amp.php(743)
    ----------------------------------------------------*/
    public function amp_skin_css ($css_all) {
        //通常のスキンスタイル
        $skin_css = css_url_to_css_minify_code($this->skin_base);
        if ($skin_css !== false) {
            $css_all .= $skin_css;
        }
        return $css_all;
    }
    public function amp_skin_amp_css ($css_all) {
        //AMPのスキンスタイル
        $amp_css = css_url_to_css_minify_code($this->skin_base_amp);
        if ($amp_css !== false) {
            $css_all .= $amp_css;
        }
        return $css_all;
    }
    /*----------------------------------------------------
    lib\amp.php(825)
    ----------------------------------------------------*/
    public function amp_skin_keyframes_css ($css_all) {
        //通常のスキンスタイル
        $skin_keyframes_css = css_url_to_css_minify_code($this->skin_base_keyframes);
        if ($skin_keyframes_css !== false) {
            $css_all .= $skin_keyframes_css;
        }
        return $css_all;
    }
    /*----------------------------------------------------
    lib\page-settings\skin-funcs.php(21)
    ----------------------------------------------------*/
    public function wp_enqueue_scripts_custom() {
        $js_path = url_to_local($this->skin_base_js);
        //javascript.jsファイルがスキンフォルダに存在する場合
        if ($this->skin_base_js && file_exists($js_path)) {
            wp_enqueue_script( THEME_SKIN_JS . '-base', $this->skin_base_js, array( 'jquery', THEME_JS ), false, true );
        }
    }
    /*----------------------------------------------------
    lib\page-settings\skin-funcs.php(35,42)
    ----------------------------------------------------*/
    private function update_theme_option_by_csv_json() {
        global $_THEME_OPTIONS;
        /*----------------------------------------------------
         35
        ----------------------------------------------------*/
        //スキン用のoption.csvがある場合
        $csv_file_path = url_to_local($this->skin_base_csv);
        if (file_exists($csv_file_path)) {
            $csv_file = new SplFileObject($csv_file_path);
            $csv_file->setFlags(SplFileObject::READ_CSV);
            foreach ($csv_file as $line) {
                //終端の空行を除く処理　空行の場合に取れる値は後述
                if(isset($line[0]) && isset($line[1])){
                    $name = trim($line[0]);
                    $value = trim($line[1]);
                    $_THEME_OPTIONS[$name] = $value;
                }
            }
        }
        /*----------------------------------------------------
         42
        ----------------------------------------------------*/
        //スキン用のoption.jsonがある場合
        $json_file_path = url_to_local($this->skin_base_json);
        if (file_exists($json_file_path)) {
            $json = wp_filesystem_get_contents($json_file_path);
            if ($json) {
                $json_options = json_decode($json, true);
                $_THEME_OPTIONS = array_merge($_THEME_OPTIONS, $json_options);
            }
        }
    }
    /*----------------------------------------------------
    lib\settings.php(134,136,138)
    ----------------------------------------------------*/
    public function cocoon_gutenberg_stylesheets($stylesheets) {
        if (is_visual_editor_style_enable()) {
            //スキンが設定されている場合
            if (//エディター除外スキンの場合
                !is_exclude_skin($this->skin_base, get_editor_exclude_skins())) {
                array_push($stylesheets,
                    add_file_ver_to_css_js($this->skin_base)
                );
            }
        }
        return $stylesheets;
    }
    /*----------------------------------------------------
    lib\settings.php(197,199,201)
    ----------------------------------------------------*/
    public function gutenberg_stylesheets_custom() {
        if ( is_visual_editor_style_enable() ) {
            //WordPressバージョンが5.8以上の時
            if (is_wp_5_8_or_over()) {
                //エディター除外スキンではない場合
                if (!is_exclude_skin($this->skin_base, get_editor_exclude_skins())) {
                    wp_enqueue_style( THEME_NAME . '-base-skin-style', $this->skin_base );
                }
            }
        }
    }
    /*----------------------------------------------------
    lib\utils.php(307,316,329,978)
    ----------------------------------------------------*/
    //スキンスタイルの読み込み
    public function wp_enqueue_style_theme_skin_style_keyframes(){
        /*----------------------------------------------------
         307
        ----------------------------------------------------*/
        // wp_enqueue_style( THEME_NAME.'-base-skin-style', $this->skin_base );
        wp_enqueue_style( THEME_NAME.'-base-skin-style', $this->skin_base, array() );
        /*----------------------------------------------------
         316
        ----------------------------------------------------*/
        $skin_keyframes_url = $this->get_theme_skin_keyframes_url();
        if ($skin_keyframes_url) {
            // wp_enqueue_style( THEME_NAME.'-base-skin-keyframes', $skin_keyframes_url );
            wp_enqueue_style( THEME_NAME.'-base-skin-keyframes', $skin_keyframes_url, array( THEME_NAME.'-keyframes' ) );
        }
        /*----------------------------------------------------
         978
         ※ハンドル名が異なるだけで中身は変わらないので、対応する必要はないと判断
           また、get_template_part('tmp/css-custom');が「require_once」によって1度目と2度目で内容が異なるやめておく）
        ----------------------------------------------------*/
        /*
        //設定変更CSSを読み込む
        ob_start();//バッファリング
        get_template_part('tmp/css-custom');
        $css_custom = ob_get_clean();
        //CSSの縮小化
        $css_custom = minify_css($css_custom);
        //HTMLにインラインでスタイルを書く
        //スキンがある場合
        $skin_keyframes_url = $this->get_theme_skin_keyframes_url();
        if ($skin_keyframes_url) {
            wp_add_inline_style( THEME_NAME.'-base-skin-keyframes', $css_custom );
        }
        */
    }

    //スキンのkeyframes.css URLを取得
    private function get_theme_skin_keyframes_url(){
        $keyframes_url = str_replace('style.css', 'keyframes.css', $this->skin_base);
        $keyframes_file = url_to_local($keyframes_url);
        if (file_exists($keyframes_file)) {
            return $keyframes_url;
        } else {
            return ;
        }
    }

    // フェイドインタイプのbodyクラスへの追加
    function add_body_class($classes){
        $classes[] = $this->fadein_type;
        return $classes;
    }
}

// スキン初期化関数（二重読み込み防止用）
if ( !function_exists( 'cocoon_skin_raku_add_fadein_init' ) ):
function cocoon_skin_raku_add_fadein_init(){
  // 既にインスタンスが存在する場合は何もしない
  if (isset($GLOBALS['skin_raku_add_fadein_instance']) && ($GLOBALS['skin_raku_add_fadein_instance'] instanceof SkinRaku)) {
    return;
  }
  $GLOBALS['skin_raku_add_fadein_instance'] = new SkinRaku();
}
endif;

// 管理画面ではなるべく早く読み込まれるフックを使用
// 公開ページではafter_setup_themeフックを使用
if (is_admin()) {
  // 管理画面の場合
  if (did_action('admin_init')) {
    // admin_initが既に実行済みの場合は即座に初期化
    cocoon_skin_raku_add_fadein_init();
  } else {
    // admin_initフックで初期化
    add_action('admin_init', 'cocoon_skin_raku_add_fadein_init');
  }
} else {
  // 公開ページの場合
  if (did_action('after_setup_theme')) {
    // after_setup_themeが既に実行済みの場合は即座に初期化
    // （保存後にcocoon_skin_settings()で読み込まれる場合に対応）
    cocoon_skin_raku_add_fadein_init();
  } else {
    // after_setup_themeフックで初期化
    add_action('after_setup_theme', 'cocoon_skin_raku_add_fadein_init');
  }
}
