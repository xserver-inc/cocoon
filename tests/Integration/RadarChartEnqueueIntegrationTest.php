<?php
/**
 * レーダーチャートの依存スクリプト読み込みのWordPress統合テスト
 */

namespace Cocoon\Tests\Integration;

class RadarChartEnqueueIntegrationTest extends IntegrationTestCase
{
    public static function radarContents(): array
    {
        $radar = '<!-- wp:cocoon-blocks/radar --><div></div><!-- /wp:cocoon-blocks/radar -->';
        $group = static fn(string $content) => '<!-- wp:group --><div class="wp-block-group">'
            . $content . '</div><!-- /wp:group -->';

        return [
            '最上位のレーダー' => [$radar, true],
            'グループ1段のレーダー' => [$group($radar), true],
            'グループ2段のレーダー' => [$group($group($radar)), true],
            'グループ3段のレーダー' => [$group($group($group($radar))), true],
            '自己終了形式のレーダー' => ['<!-- wp:cocoon-blocks/radar /-->', true],
            'レーダーの閉じ区切りのみ' => ['<!-- /wp:cocoon-blocks/radar -->', false],
            'レーダーに似た名前のブロック' => ['<!-- wp:cocoon-blocks/radar-other /-->', false],
            'レーダーのショートコード' => ['[radar_chart id="test"]', true],
            'レーダーを含まないグループ' => [$group($group('<!-- wp:paragraph --><p>通常の段落</p><!-- /wp:paragraph -->')), false],
            'レーダーを含まない投稿の編集画面' => [$group('<!-- wp:paragraph --><p>通常の段落</p><!-- /wp:paragraph -->'), true, true],
        ];
    }

    /**
     * 公開ページと投稿編集画面でのChart.jsの読み込み
     *
     * @dataProvider radarContents
     */
    public function test_レーダーチャートに必要なスクリプトを読み込む(string $content, bool $expected, bool $isAdmin = false): void
    {
        $postId = $this->createPost([
            'post_title' => 'レーダーチャートの確認用投稿',
            'post_content' => $content,
            'post_status' => 'publish',
        ]);

        $originalGlobals = [];
        foreach (['post', 'wp_scripts', 'current_screen'] as $name) {
            $originalGlobals[$name] = [
                'exists' => array_key_exists($name, $GLOBALS),
                'value' => $GLOBALS[$name] ?? null,
            ];
        }

        // ブロック解析の回数を記録するフィルター
        $parseCount = 0;
        $countParses = static function ($parserClass) use (&$parseCount) {
            ++$parseCount;
            return $parserClass;
        };

        try {
            // 検証対象の投稿と読み込み状態の設定
            $GLOBALS['post'] = get_post($postId);
            $GLOBALS['wp_scripts'] = new \WP_Scripts();
            unset($GLOBALS['current_screen']);
            if ($isAdmin) {
                $GLOBALS['current_screen'] = \WP_Screen::get('post');
            }
            $this->assertSame($isAdmin, is_admin());

            add_filter('block_parser_class', $countParses);
            enqueue_block_editor_assets_radar();

            $this->assertSame($expected, wp_script_is('chart-js', 'enqueued'));
            if (class_exists(\WP_Block_Processor::class) || $isAdmin) {
                $this->assertSame(0, $parseCount);
            }
        } finally {
            remove_filter('block_parser_class', $countParses);
            foreach ($originalGlobals as $name => $original) {
                if ($original['exists']) {
                    $GLOBALS[$name] = $original['value'];
                } else {
                    unset($GLOBALS[$name]);
                }
            }
        }
    }
}
