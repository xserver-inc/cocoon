<?php
namespace Cocoon\Tests\Integration;

final class BlockCategoryPositionTest extends IntegrationTestCase
{
    private array $mods;

    protected function setUp(): void
    {
        parent::setUp();
        // 設定保存で更新される他のエディター設定も含めた退避
        $this->mods = get_theme_mods();
        remove_theme_mod(OP_COCOON_BLOCK_CATEGORY_POSITION);
    }

    protected function tearDown(): void
    {
        if (isset($this->mods)) {
            update_option('theme_mods_' . get_stylesheet(), $this->mods);
        }
        parent::tearDown();
    }

    /** 画面の初期選択、保存後の再表示、不正な値の送信時の既存設定の維持 */
    public function testEditorSetting(): void
    {
        $this->assertSame('media', get_cocoon_block_category_position());
        $this->assertSelectedPosition('media');

        $originalPost = $_POST;
        try {
            $_POST = [OP_COCOON_BLOCK_CATEGORY_POSITION => 'first'];
            require get_cocoon_template_directory() . '/lib/page-settings/editor-posts.php';
            $this->assertSame('first', get_theme_mod(OP_COCOON_BLOCK_CATEGORY_POSITION));
            $this->assertSelectedPosition('first');

            foreach (['unknown', ['media'], null] as $invalid) {
                $_POST = [OP_COCOON_BLOCK_CATEGORY_POSITION => $invalid];
                require get_cocoon_template_directory() . '/lib/page-settings/editor-posts.php';
                $this->assertSame('first', get_theme_mod(OP_COCOON_BLOCK_CATEGORY_POSITION));
            }
        } finally {
            $_POST = $originalPost;
        }
    }

    private function assertSelectedPosition(string $position): void
    {
        ob_start();
        try {
            require get_cocoon_template_directory() . '/lib/page-settings/editor-forms.php';
        } finally {
            $html = ob_get_clean();
        }
        // 項目名のクリックや読み上げに使うラベルと選択欄の関連付け
        $field = '//select[@name="' . OP_COCOON_BLOCK_CATEGORY_POSITION . '"]';
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, $field . '[@id = //label/@for]'));
        $selector = $field . '/option';
        $this->assertCount(8, $this->getHtmlElementsByXPath($html, $selector));
        $selected = $this->getHtmlElementsByXPath($html, $selector . '[@selected]');
        $this->assertCount(1, $selected);
        $this->assertSame($position, $selected->item(0)->getAttribute('value'));
    }

    /** 全選択肢での現行5カテゴリーの位置と、プラグインを含む既存カテゴリーの順序の確認 */
    public function testCategoryOrder(): void
    {
        $slugs = ['text', 'plugin-a', 'media', 'design', 'widgets', 'theme', 'embed', 'reusable', 'plugin-b'];
        $categories = array_map(static fn($slug) => ['slug' => $slug, 'title' => strtoupper($slug)], $slugs);
        $cocoon = array_map(static fn($suffix) => THEME_NAME . '-' . $suffix, [
            'block', 'universal-block', 'micro', 'layout', 'shortcode',
        ]);
        // 個々の表示位置と、その手前に残る既存カテゴリーの数
        $offsets = ['first' => 0, 'text' => 1, 'media' => 3, 'design' => 4, 'widgets' => 5, 'theme' => 6, 'embed' => 7, 'last' => 9];
        $this->assertSame(array_keys($offsets), array_keys(get_cocoon_block_category_position_options()));
        foreach ($offsets as $position => $offset) {
            set_theme_mod(OP_COCOON_BLOCK_CATEGORY_POSITION, $position);
            $actual = add_cocoon_theme_block_categories($categories, new \WP_Block_Editor_Context());
            $expected = array_merge(array_slice($slugs, 0, $offset), $cocoon, array_slice($slugs, $offset), [THEME_NAME . '-old']);
            $this->assertSame($expected, array_column($actual, 'slug'), $position);
        }
    }

    /** 未設定と無効な保存値の扱い、指定先の欠落時の末尾配置、既存フィルターへの受け渡しの確認 */
    public function testDefaultAndMissingCategory(): void
    {
        $categories = [['slug' => 'media'], ['slug' => 'design']];
        $context = new \WP_Block_Editor_Context();
        $default = add_cocoon_theme_block_categories($categories, $context);
        $this->assertSame(THEME_NAME . '-block', $default[1]['slug']);
        set_theme_mod(OP_COCOON_BLOCK_CATEGORY_POSITION, ['invalid']);
        $this->assertSame($default, add_cocoon_theme_block_categories($categories, $context));

        // 登録されていない「テキスト」と既存のスキンによるカテゴリー追加の組み合わせ
        set_theme_mod(OP_COCOON_BLOCK_CATEGORY_POSITION, 'text');
        $append = static function ($items) {
            $items[] = ['slug' => 'skin-block'];
            return $items;
        };
        add_filter('cocoon_theme_block_categories', $append);
        try {
            $actual = add_cocoon_theme_block_categories($categories, $context);
            $this->assertSame($categories, array_slice($actual, 0, 2));
            $this->assertSame(THEME_NAME . '-block', $actual[2]['slug']);
            $this->assertSame([THEME_NAME . '-old', 'skin-block'], array_column(array_slice($actual, -2), 'slug'));
        } finally {
            remove_filter('cocoon_theme_block_categories', $append);
        }
    }
}
