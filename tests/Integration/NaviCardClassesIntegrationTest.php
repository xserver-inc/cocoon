<?php
/**
 * メニューのCSSクラスとナビカード出力のWordPress統合テスト
 */

namespace Cocoon\Tests\Integration;

class NaviCardClassesIntegrationTest extends IntegrationTestCase
{
    private array $createdMenuIds = [];
    private array $originalScreen = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalScreen = [
            'exists' => array_key_exists('current_screen', $GLOBALS),
            'value' => $GLOBALS['current_screen'] ?? null,
        ];
        unset($GLOBALS['current_screen']);
    }

    protected function tearDown(): void
    {
        try {
            // テスト用メニューと所属項目の削除
            foreach ($this->createdMenuIds as $menuId) {
                wp_delete_nav_menu($menuId);
            }
            if ($this->originalScreen) {
                if ($this->originalScreen['exists']) {
                    $GLOBALS['current_screen'] = $this->originalScreen['value'];
                } else {
                    unset($GLOBALS['current_screen']);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * 前後と途中に空白を含むCSSクラスで両ショートコードのリボン1〜5を表示することをテスト
     */
    public function test_空白を含むCSSクラスでも両ショートコードで全リボンを表示する(): void
    {
        foreach (range(1, 5) as $ribbonNo) {
            $menuId = $this->createMenu(' ' . $ribbonNo . '  extra second ');
            $menuItems = wp_get_nav_menu_items($menuId);
            $this->assertSame(['', (string) $ribbonNo, '', 'extra', 'second', ''], $menuItems[0]->classes);

            foreach (['navi', 'navi_list'] as $shortcode) {
                $html = do_shortcode('[' . $shortcode . ' name="' . $menuId . '"]');
                $link = $this->getCardLink($html);
                $this->assertSame($this->baseLinkClass() . ' ' . $ribbonNo . ' extra second', $link->getAttribute('class'));
                $this->assertSame('_blank', $link->getAttribute('target'));
                $this->assertStringContainsString('ribbon-color-' . $ribbonNo, $html);
            }
        }
    }

    /**
     * 空白のない既存指定でもリボンと追加クラスの出力を維持することをテスト
     */
    public function test_空白のない既存指定の出力を維持する(): void
    {
        $menuId = $this->createMenu('3 extra');
        $html = do_shortcode('[navi name="' . $menuId . '"]');

        $this->assertSame($this->baseLinkClass() . ' 3 extra', $this->getCardLink($html)->getAttribute('class'));
        $this->assertStringContainsString('ribbon-color-3', $html);
    }

    public function test_フィルターで未定義番号のリボンを追加できる(): void
    {
        $menuId = $this->createMenu('6');
        $this->assertStringNotContainsString('ribbon-color-6', do_shortcode('[navi name="' . $menuId . '"]'));

        $captions = [];
        $filter = static function ($caption, $ribbonNo) use (&$captions) {
            $captions[] = [$caption, $ribbonNo];
            return $ribbonNo === '6' ? 'カスタム' : $caption;
        };
        add_filter('get_navi_card_ribbon_caption', $filter, 10, 2);

        try {
            foreach (['navi', 'navi_list'] as $shortcode) {
                $html = do_shortcode('[' . $shortcode . ' name="' . $menuId . '"]');
                $this->assertStringContainsString('ribbon-color-6"><span>カスタム</span>', $html);
            }
            $this->assertSame([[null, '6'], [null, '6']], $captions);
        } finally {
            remove_filter('get_navi_card_ribbon_caption', $filter, 10);
        }
    }

    public function test_フィルターの結果で既存リボンの名称と表示を変更できる(): void
    {
        $filter = static function ($caption, $ribbonNo) {
            if ($ribbonNo === '1') {
                return '変更後';
            }
            return $ribbonNo === '2' ? '' : $caption;
        };
        add_filter('get_navi_card_ribbon_caption', $filter, 10, 2);

        try {
            $this->assertStringContainsString('ribbon-color-1"><span>変更後</span>', get_navi_card_ribbon_tag('1'));
            $this->assertSame('', get_navi_card_ribbon_tag('2'));
            $this->assertSame('', get_navi_card_ribbon_tag(null));
        } finally {
            remove_filter('get_navi_card_ribbon_caption', $filter, 10);
        }
    }

    /**
     * 空文字または空白だけのCSSクラスでもカード本体を出力することをテスト
     */
    public function test_クラスが空でも余分な空白やリボンを出力しない(): void
    {
        foreach (['', '   '] as $classes) {
            $menuId = $this->createMenu($classes);
            $html = do_shortcode('[navi_list name="' . $menuId . '"]');

            $this->assertSame($this->baseLinkClass(), $this->getCardLink($html)->getAttribute('class'));
            $this->assertStringNotContainsString('ribbon-color-', $html);
        }
    }

    /**
     * 最初の有効クラスが対象番号以外なら後続の数字をリボン番号に採用しないことをテスト
     */
    public function test_先頭のクラスが番号以外なら後続の数字でリボンを付けない(): void
    {
        foreach (['extra 3', '0 3'] as $classes) {
            $menuId = $this->createMenu(' ' . $classes . ' ');
            $html = do_shortcode('[navi name="' . $menuId . '"]');

            $this->assertSame($this->baseLinkClass() . ' ' . $classes, $this->getCardLink($html)->getAttribute('class'));
            $this->assertStringNotContainsString('ribbon-color-', $html);
        }
    }

    /**
     * ショートコードを通さない共通カード出力でも空要素の後にあるCSSクラスを保持することをテスト
     */
    public function test_共通カード出力でも空要素だけを除去する(): void
    {
        $atts = $this->cardAttributes();
        $atts['classes'] = ['', 'extra', '', '0', 'second', ''];
        $html = get_widget_entry_card_link_tag($atts);

        $this->assertSame($this->baseLinkClass() . ' extra 0 second', $this->getCardLink($html)->getAttribute('class'));
    }

    /**
     * 共通カードのCSSクラス省略時とnull指定時の出力を維持することをテスト
     */
    public function test_共通カードのクラス省略時とnull指定時も出力できる(): void
    {
        $atts = $this->cardAttributes();
        $html = get_widget_entry_card_link_tag($atts);
        $this->assertSame($this->baseLinkClass(), $this->getCardLink($html)->getAttribute('class'));

        $atts['classes'] = null;
        $this->assertSame($html, get_widget_entry_card_link_tag($atts));
    }

    /**
     * フィルターでメニュー項目のCSSクラスがnullまたは未設定になっても両ショートコードを出力することをテスト
     */
    public function test_フィルターでクラスがnullまたは未設定でもカードを表示する(): void
    {
        $menuId = $this->createMenu('3 extra');

        foreach ([false, true] as $unsetClasses) {
            $filter = static function ($items, $menu) use ($menuId, $unsetClasses) {
                if ((int) $menu->term_id !== $menuId) {
                    return $items;
                }

                // キャッシュ内の元オブジェクトを変更しないメニュー項目の複製
                return array_map(static function ($item) use ($unsetClasses) {
                    $item = clone $item;
                    if ($unsetClasses) {
                        unset($item->classes);
                    } else {
                        $item->classes = null;
                    }
                    return $item;
                }, $items);
            };
            add_filter('wp_get_nav_menu_items', $filter, 10, 2);

            try {
                foreach (['navi', 'navi_list'] as $shortcode) {
                    $html = do_shortcode('[' . $shortcode . ' name="' . $menuId . '"]');
                    $link = $this->getCardLink($html);
                    $this->assertSame($this->baseLinkClass(), $link->getAttribute('class'));
                    $this->assertSame('_blank', $link->getAttribute('target'));
                    $this->assertStringNotContainsString('ribbon-color-', $html);
                }
            } finally {
                remove_filter('wp_get_nav_menu_items', $filter, 10);
            }
        }
    }

    /**
     * 番号なしの各表示経路で文字列型フィルターを呼ばず、標準番号でだけ見出しを渡すことの確認
     */
    public function test_文字列型フィルターで通常カードと新着記事を表示できる(): void {
        $this->createPost(
            array(
                'post_title'  => '新着リボン確認',
                'post_status' => 'publish',
            )
        );
        $calls  = array();
        $filter = static function ( string $caption ) use ( &$calls ): string {
            $calls[] = $caption;
            return $caption . '！';
        };
        add_filter( 'get_navi_card_ribbon_caption', $filter );
        try {
            $html = do_shortcode( '[new_list count="1"]' );
            $this->assertStringContainsString( 'widget-entry-card-link', $html );
            $this->assertStringNotContainsString( 'ribbon-color-', $html );
            foreach ( array( '', 'extra', 'primary 3' ) as $classes ) {
                foreach ( $this->renderCards( $this->createMenu( $classes ) ) as $card ) {
                    $this->assertStringNotContainsString( 'ribbon-color-', $card );
                }
            }
            $this->assertSame( array(), $calls );
            foreach ( range( 1, 5 ) as $number ) {
                foreach ( $this->renderCards( $this->createMenu( $number . ' extra' ) ) as $card ) {
                    $this->assertStringContainsString( 'ribbon-color-' . $number . '"><span>', $card );
                    $this->assertStringContainsString( '！</span>', $card );
                }
            }
            $this->assertCount( 15, $calls );
        } finally {
            remove_filter( 'get_navi_card_ribbon_caption', $filter );
        }
    }

    /**
     * 固定見出しでも番号のないカードへのリボン追加や不正なクラス属性の出力を防ぐことの確認
     */
    public function test_正の整数の番号だけでリボンを出力する(): void {
        $filter = static fn() => '限定';
        add_filter( 'get_navi_card_ribbon_caption', $filter );
        try {
            $invalid = array( null, '', 0, '0', false, true, 'extra', '1a', '-1', '1.2', '1e2', '1" title="x' );
            foreach ( $invalid as $number ) {
                $this->assertSame( '', get_navi_card_ribbon_tag( $number ) );
            }
            $this->createPost(
                array(
                    'post_title'  => '新着カード確認',
                    'post_status' => 'publish',
                )
            );
            $this->assertStringNotContainsString( 'ribbon-color-', do_shortcode( '[new_list]' ) );
            foreach ( array( '', '  ', 'extra', '0 3', 'extra 3' ) as $classes ) {
                foreach ( $this->renderCards( $this->createMenu( $classes ) ) as $card ) {
                    $this->assertStringNotContainsString( 'ribbon-color-', $card );
                }
            }
            foreach ( array( 1, '6', '12' ) as $number ) {
                $this->assertStringContainsString(
                    'ribbon-color-' . $number . '"><span>限定</span>',
                    get_navi_card_ribbon_tag( $number )
                );
            }
            $atts            = $this->cardAttributes();
            $atts['classes'] = array( 'extra" data-test="x' );
            $link            = $this->getCardLink( get_widget_entry_card_link_tag( $atts ) );
            $this->assertFalse( $link->hasAttribute( 'data-test' ) );
        } finally {
            remove_filter( 'get_navi_card_ribbon_caption', $filter );
        }
    }

    /**
     * ゼロの見出しの表示と空の見出しの非表示、許可された装飾の保持の確認
     */
    public function test_ゼロと空の見出しを区別し許可されたHTMLだけを残す(): void {
        $menu   = $this->createMenu( '1' );
        $values = array( '0', 0, '', null, false, '  ', '<strong onclick="bad()">注目</strong>', '<script></script>' );
        foreach ( $values as $value ) {
            $filter = static fn() => $value;
            add_filter( 'get_navi_card_ribbon_caption', $filter );
            try {
                foreach ( $this->renderCards( $menu ) as $card ) {
                    if ( '0' === $value || 0 === $value ) {
                        $this->assertStringContainsString( 'ribbon-color-1"><span>0</span>', $card );
                    } elseif ( is_string( $value ) && str_contains( $value, '<strong' ) ) {
                        $this->assertStringContainsString( '<span><strong>注目</strong></span>', $card );
                    } else {
                        $this->assertStringNotContainsString( 'ribbon-color-', $card );
                    }
                }
            } finally {
                remove_filter( 'get_navi_card_ribbon_caption', $filter );
            }
        }
    }

    /**
     * 文字のない空要素と、画像やCSSアイコンを含むリボン見出しの区別
     */
    public function test_空の装飾と空白は非表示にし画像とアイコンは維持する(): void {
        $empty   = array( '　', '&nbsp;', '&#x3000;', '&#8203;', '<strong></strong>', '<em>　</em>', '<!--empty-->', '<!-- <img src="hidden.png"> -->' );
        $visible = array( '<strong>0</strong>', '<!-- <img src="hidden.png"> -->0', '<img src="icon.png" alt="">', '<i class="fa fa-star"></i>', '<span class="dashicons dashicons-star-filled"></span>' );
        foreach ( array_merge( $empty, $visible ) as $value ) {
            $filter = static fn() => $value;
            add_filter( 'get_navi_card_ribbon_caption', $filter );
            try {
                $html = get_navi_card_ribbon_tag( '1' );
                if ( in_array( $value, $empty, true ) ) {
                    $this->assertSame( '', $html, $value );
                } elseif ( str_starts_with( $value, '<!--' ) ) {
                    $this->assertStringContainsString( '<span>0</span>', $html );
                    $this->assertStringNotContainsString( 'hidden.png', $html );
                } elseif ( str_starts_with( $value, '<img ' ) ) {
                    // WordPressのバージョンによる属性順の違いに左右されない画像と代替テキストの確認
                    $images = $this->getHtmlElementsByXPath( $html, '//span/img[@src="icon.png" and @alt=""]' );
                    $this->assertSame( 1, $images->length );
                } else {
                    $this->assertStringContainsString( '<span>' . $value . '</span>', $html );
                }
            } finally {
                remove_filter( 'get_navi_card_ribbon_caption', $filter );
            }
        }
    }

    /**
     * 同一メニューのショートコード2種と動的ブロックの実出力
     *
     * @param int $menu_id 検証対象メニューのID
     * @return string[] 各経路のHTML
     */
    private function renderCards( int $menu_id ): array {
        $cards = array(
            do_shortcode( '[navi name="' . $menu_id . '"]' ),
            do_shortcode( '[navi_list name="' . $menu_id . '"]' ),
            do_blocks( '<!-- wp:cocoon-blocks/navicard {"menuName":"' . $menu_id . '"} /-->' ),
        );
        foreach ( $cards as $card ) {
            $this->getCardLink( $card );
        }
        return $cards;
    }

    private function createMenu(string $classes): int
    {
        $menuId = wp_create_nav_menu('ナビカードクラス確認-' . wp_generate_uuid4());
        $this->assertNotInstanceOf(\WP_Error::class, $menuId);
        $this->createdMenuIds[] = $menuId;
        $postId = $this->createPost([
            'post_title' => 'ナビカードのリンク先',
            'post_type' => 'page',
            'post_status' => 'publish',
        ]);

        // 管理画面と同じWordPress APIによるクラス文字列の保存
        $itemId = wp_update_nav_menu_item($menuId, 0, [
            'menu-item-title' => 'ナビカードのテスト',
            'menu-item-type' => 'post_type',
            'menu-item-object' => 'page',
            'menu-item-object-id' => $postId,
            'menu-item-status' => 'publish',
            'menu-item-classes' => $classes,
            'menu-item-target' => '_blank',
        ]);
        $this->assertNotInstanceOf(\WP_Error::class, $itemId);
        $this->assertGreaterThan(0, $itemId);
        return $menuId;
    }

    private function cardAttributes(): array
    {
        return [
            'prefix' => WIDGET_NAVI_ENTRY_CARD_PREFIX,
            'url' => 'https://example.org/navi-card-test/',
            'title' => '共通カードのテスト',
            'object' => 'custom',
            'image_attributes' => ['https://example.org/navi-card-test.png', 120, 68],
        ];
    }

    private function getCardLink(string $html): \DOMElement
    {
        // HTML属性の文字列比較に必要なカードリンク要素の抽出
        $element = $this->getHtmlElementsByXPath($html,
            '//a[contains(concat(" ", normalize-space(@class), " "), " ' . WIDGET_NAVI_ENTRY_CARD_PREFIX . '-entry-card-link ")]'
        )->item(0);
        $this->assertInstanceOf(\DOMElement::class, $element);
        return $element;
    }

    private function baseLinkClass(): string
    {
        return WIDGET_NAVI_ENTRY_CARD_PREFIX . '-entry-card-link widget-entry-card-link a-wrap';
    }
}
