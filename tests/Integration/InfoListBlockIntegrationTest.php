<?php
namespace Cocoon\Tests\Integration;

final class InfoListBlockIntegrationTest extends IntegrationTestCase
{
    /**
     * カテゴリーの絞り込みと並び替えを反映した新着情報の読み飛ばし件数と表示順の確認
     */
    public function testOffsetAppliesAfterFilteringAndSorting(): void
    {
        $block = \WP_Block_Type_Registry::get_instance()->get_registered('cocoon-blocks/info-list');
        $this->assertSame(0, $block->attributes['offset']['default']);

        $category = $this->createCategory(['name' => '新着情報の読み飛ばし']);

        // 投稿IDの順序に依存しないように公開日を前後させたテスト用の記事
        $ids = [];
        foreach ([2, 4, 1, 3] as $day) {
            $ids[$day] = $this->createPost([
                'post_status' => 'publish',
                'post_title' => '新着情報' . $day,
                'post_date' => '2024-01-0' . $day . ' 12:00:00',
                'post_category' => [$category],
            ]);
        }
        // 対象外の記事が読み飛ばし件数に含まれないことを確かめるための、別カテゴリーの最新記事
        $this->createPost(['post_status' => 'publish', 'post_title' => '対象外', 'post_date' => '2024-01-05 12:00:00']);

        // 読み飛ばしの指定がない既存ブロックと明示的なゼロの比較
        $original = $this->renderList($category);
        $this->assertSame($original, $this->renderList($category, ['offset' => 0]));
        $this->assertSame([get_permalink($ids[4]), get_permalink($ids[3])], $this->itemLinks($original));
        $next = $this->renderList($category, ['offset' => 1]);
        $this->assertSame([get_permalink($ids[3]), get_permalink($ids[2])], $this->itemLinks($next));
        $last = $this->renderList($category, ['offset' => 3]);
        $this->assertSame([get_permalink($ids[1])], $this->itemLinks($last));
        $empty = $this->renderList($category, ['offset' => 4]);
        $this->assertSame([], $this->itemLinks($empty));
        $this->assertStringContainsString('info-list-empty-message', $empty);

        // 更新日順で先頭に移動した最古の記事を読み飛ばした場合の表示順
        $this->assertSame($ids[1], wp_update_post(['ID' => $ids[1], 'post_title' => '更新した新着情報']));
        $modified = $this->renderList($category, ['modified' => true, 'offset' => 1]);
        $this->assertSame([get_permalink($ids[4]), get_permalink($ids[3])], $this->itemLinks($modified));
    }

    /**
     * 公開日時と更新日時が同じ記事を読み飛ばしで分けた場合の重複と抜けの防止
     */
    public function testOffsetKeepsTiedDatesInIdOrder(): void
    {
        $category = $this->createCategory(['name' => '新着情報の同時投稿']);
        $links = [];
        for ($i = 1; $i <= 4; $i++) {
            $id = $this->createPost([
                'post_status' => 'publish',
                'post_title' => '同時投稿' . $i,
                'post_date' => '2024-01-01 12:00:00',
                'post_category' => [$category],
            ]);
            $links[] = get_permalink($id);
        }

        // 同じ日時の4件を2つのブロックに分けた場合の投稿ID降順との照合
        foreach ([false, true] as $modified) {
            $first = $this->renderList($category, ['modified' => $modified]);
            $second = $this->renderList($category, ['modified' => $modified, 'offset' => 2]);
            $this->assertSame(array_reverse($links), array_merge($this->itemLinks($first), $this->itemLinks($second)));
        }
    }

    private function renderList(int $category, array $options = []): string
    {
        $attributes = ['count' => 2, 'showAllCats' => false, 'cats' => (string) $category];
        return do_blocks('<!-- wp:cocoon-blocks/info-list ' . wp_json_encode($options + $attributes) . ' /-->');
    }

    private function itemLinks(string $html): array
    {
        $links = [];
        foreach ($this->getHtmlElementsByXPath($html, '//a[@class="info-list-item-content-link"]') as $item) {
            $links[] = $item->getAttribute('href');
        }
        return $links;
    }
}
