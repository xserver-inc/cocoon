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
            'レーダーのショートコード' => ['[radar_chart id="test"]', true],
            'レーダーを含まないグループ' => [$group($group('<!-- wp:paragraph --><p>通常の段落</p><!-- /wp:paragraph -->')), false],
        ];
    }

    /**
     * 公開ページのレーダーチャートやショートコードに応じたChart.jsの読み込み
     *
     * @dataProvider radarContents
     */
    public function test_公開ページでレーダーチャートに必要なスクリプトを読み込む(string $content, bool $expected): void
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

        try {
            // 既存のスクリプト登録や管理画面の影響を受けない公開ページの状態
            $GLOBALS['post'] = get_post($postId);
            $GLOBALS['wp_scripts'] = new \WP_Scripts();
            unset($GLOBALS['current_screen']);
            $this->assertFalse(is_admin());

            enqueue_block_editor_assets_radar();

            $this->assertSame($expected, wp_script_is('chart-js', 'enqueued'));
        } finally {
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
