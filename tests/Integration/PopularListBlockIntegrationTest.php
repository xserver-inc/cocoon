<?php
namespace Cocoon\Tests\Integration;

final class PopularListBlockIntegrationTest extends IntegrationTestCase
{
    /**
     * 人気記事の読み飛ばし前後での表示件数、記事の順番、ランキング番号の確認
     */
    public function testOffsetPreservesCountAndRanking(): void
    {
        global $wpdb;
        $block = \WP_Block_Type_Registry::get_instance()->get_registered('cocoon-blocks/popular-list');
        $this->assertSame(0, $block->attributes['offset']['default']);

        // 他の投稿が順位に影響しないようにするテスト専用カテゴリー
        $category = $this->createCategory(['name' => '人気記事の読み飛ばし']);
        $attributes = ['count' => 2, 'showAllCats' => false, 'cats' => (string) $category];
        $render = static function (array $options) use ($attributes): string {
            return do_blocks('<!-- wp:cocoon-blocks/popular-list ' . wp_json_encode($options + $attributes) . ' /-->');
        };

        $ids = [];
        $mods = get_theme_mods() ?: [];
        try {
            $this->assertTrue(create_accesses_table());
            set_theme_mod(OP_ACCESS_COUNT_CACHE_ENABLE, 0);
            // 投稿順とは異なる順位を作るための、順位ごとのPV数の設定
            foreach ([2, 4, 1, 3] as $rank) {
                $ids[$rank] = $this->createPost([
                    'post_status' => 'publish',
                    'post_title' => '人気記事' . $rank,
                    'post_category' => [$category],
                ]);
                $this->assertSame(1, $wpdb->insert(ACCESSES_TABLE_NAME, [
                    'post_id' => $ids[$rank],
                    'date' => get_current_db_date(),
                    'count' => 100 - $rank,
                ]));
            }

            // 読み飛ばしの指定がない既存ブロックと明示的なゼロの比較
            $original = $render([]);
            $this->assertSame($original, $render(['offset' => 0]));
            $this->assertSame([get_permalink($ids[1]), get_permalink($ids[2])], $this->cardLinks($original));

            $ranked = $render(['offset' => 1, 'rank' => true]);
            $this->assertSame([get_permalink($ids[2]), get_permalink($ids[3])], $this->cardLinks($ranked));
            $this->assertStringContainsString('counter-reset: p-rank 1;', $ranked);
            $this->assertStringContainsString('no-2', $ranked);
            $this->assertStringContainsString('no-3', $ranked);

            // 順位番号が非表示の場合と、残り件数が表示件数を下回る場合の確認
            $last = $render(['offset' => 3]);
            $this->assertSame([get_permalink($ids[4])], $this->cardLinks($last));
            $this->assertStringNotContainsString('counter-reset: p-rank', $last);
            $this->assertSame([], $this->cardLinks($render(['offset' => 5])));
        } finally {
            foreach ($ids as $id) {
                $wpdb->delete(ACCESSES_TABLE_NAME, ['post_id' => $id], ['%d']);
            }
            update_option('theme_mods_' . get_stylesheet(), $mods);
        }
    }

    private function cardLinks(string $html): array
    {
        $links = [];
        foreach ($this->getHtmlElementsByXPath($html, '//a[contains(@class, "popular-entry-card-link")]') as $card) {
            $links[] = $card->getAttribute('href');
        }
        return $links;
    }
}
