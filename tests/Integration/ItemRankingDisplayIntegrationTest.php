<?php
namespace Cocoon\Tests\Integration;

final class ItemRankingDisplayIntegrationTest extends IntegrationTestCase
{
    private int $id = 0;

    private function insertRanking(array $items, int $limit): void
    {
        global $wpdb;
        if (!is_item_rankings_table_exist()) {
            create_item_rankings_table();
        }
        $this->assertNotFalse(insert_item_ranking_record([
            'title' => '商品表示', 'visible' => 1, 'count' => $limit, 'item_ranking' => $items,
        ]));
        $this->id = (int) $wpdb->insert_id;
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            delete_item_ranking($this->id);
        }
        parent::tearDown();
    }

    private function firstOnly(): string
    {
        ob_start();
        try {
            generate_item_ranking_tag($this->id, true);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public static function invalidFields(): iterable
    {
        foreach (['name', 'description', 'image_tag', 'detail_url', 'link_url', 'link_tag', 'rating'] as $field) {
            yield $field . '配列' => [$field, ['不正値']];
            yield $field . 'オブジェクト' => [$field, (object) ['value' => '不正値']];
        }
    }

    /**
     * 壊れた項目だけの除外と欠番・表示上限・保存原本の維持
     *
     * @dataProvider invalidFields
     */
    public function testInvalidFieldDoesNotStopRendering(string $field, $value): void
    {
        $first = [$field => $value] + ['name' => '一位の名前', 'description' => '一位の説明', 'extra' => ['保持']];
        $this->insertRanking([1 => $first, 3 => ['name' => '三位'], 4 => ['name' => '範囲外']], 3);
        $source = cocoon_ranking_backport_source($this->id);
        $this->assertSame([3 => 3], $source['ranks']);
        $this->assertFalse($source['reorder']);
        $block = '<!-- wp:cocoon-blocks/ranking {"id":"' . $this->id . '"} /-->';
        foreach ([do_blocks($block), do_shortcode('[rank id="' . $this->id . '"]')] as $html) {
            $this->assertStringContainsString('ranking-item-1 ', $html);
            $this->assertStringContainsString($field === 'name' ? '一位の説明' : '一位の名前', $html);
            $this->assertStringNotContainsString('ranking-item-2 ', $html);
            $this->assertStringContainsString('ranking-item-3 ', $html);
            $this->assertStringContainsString('三位', $html);
            $this->assertStringNotContainsString('範囲外', $html);
            $this->assertStringNotContainsString('Array', $html);
            $this->assertStringNotContainsString('ranking-item-rating', $html);
            $this->assertStringNotContainsString('ranking-item-link-buttons', $html);
            $this->assertStringNotContainsString('ranking-item-image-tag', $html);
        }
        $firstOnly = $this->firstOnly();
        $this->assertStringContainsString('ranking-item-1 ', $firstOnly);
        $this->assertStringNotContainsString('三位', $firstOnly);
        $this->assertSame($source['hash'], cocoon_ranking_backport_source($this->id)['hash']);
    }

    /** 旧環境でしか復元できないオブジェクトがある場合の表示と別項目の保存 */
    public function testUnavailableObjectClassDoesNotBlockRenderingOrEditing(): void
    {
        global $wpdb;
        $legacy = (object) ['value' => '元の値'];
        $this->insertRanking([
            1 => ['name' => '一位', 'description' => $legacy],
            3 => ['name' => '三位', 'extra' => clone $legacy],
        ], 3);
        // 読み込み元で定義されていたクラスが現在は存在しない状態の再現
        $raw = get_db_table_record(ITEM_RANKINGS_TABLE_NAME, $this->id);
        $stored = str_replace('O:8:"stdClass"', 'O:9:"OldVendor"', $raw->item_ranking);
        $this->assertSame(1, $wpdb->update(ITEM_RANKINGS_TABLE_NAME, ['item_ranking' => $stored], ['id' => $this->id]));
        $source = cocoon_ranking_backport_source($this->id);
        $html = do_shortcode('[rank id="' . $this->id . '"]');
        $this->assertStringContainsString('一位', $html);
        $this->assertStringContainsString('三位', $html);
        $this->assertStringNotContainsString('元の値', $html);
        $this->assertSame(1, update_item_ranking_record($this->id, [
            'title' => '商品表示', 'visible' => '1', 'action' => 'edit',
            'ranking_source_hash' => $source['hash'], 'item_ranking' => [3 => ['name' => '変更']],
        ]));
        // 同じバイト数の商品名だけを置換した保存原本との照合
        $this->assertSame(str_replace('三位', '変更', $stored), get_db_table_record(ITEM_RANKINGS_TABLE_NAME, $this->id)->item_ranking);
    }

    /** 循環するショートコードだけの除外と、同じ記事内での再利用 */
    public function testCircularShortcodeDoesNotHideLaterItemsOrAnotherRanking(): void
    {
        global $wpdb;
        $this->insertRanking([1 => ['name' => '一位']], 3);
        $shortcode = '[rank id="' . $this->id . '"]';
        $items = [1 => ['name' => '一位', 'description' => $shortcode], 3 => ['name' => '三位']];
        $this->assertSame(1, $wpdb->update(ITEM_RANKINGS_TABLE_NAME, ['item_ranking' => serialize($items)], ['id' => $this->id]));
        // 再発時にもテスト自体が無限に続かないための上限
        $calls = 0;
        $guard = function ($record, $id) use (&$calls) {
            if ((int) $id === $this->id && ++$calls > 3) {
                $this->fail('ランキングが循環参照されています。');
            }
            return $record;
        };
        add_filter('cocoon_get_item_ranking', $guard, 10, 2);
        try {
            $html = do_shortcode($shortcode . $shortcode);
            $this->assertSame(2, substr_count($html, '一位'));
            $this->assertSame(2, substr_count($html, '三位'));
        } finally {
            remove_filter('cocoon_get_item_ranking', $guard);
        }
    }

    /** 旧データのリンクタグと有効な公式URLの優先順位 */
    public function testLinkFallbackAndWhitespace(): void
    {
        $this->insertRanking([
            1 => ['link_url' => '0', 'link_tag' => '<em>旧リンク</em>'],
            2 => ['link_url' => '　 ', 'detail_url' => ' ', 'link_tag' => '<b>購入</b>'],
            3 => ['link_url' => '/page?a=1&b=2', 'link_tag' => '優先度の低いタグ'],
        ], 3);
        $html = do_shortcode('[rank id="' . $this->id . '"]');
        $this->assertStringContainsString('<em>旧リンク</em>', $html);
        $this->assertStringContainsString('<b>購入</b>', $html);
        $this->assertStringNotContainsString('優先度の低いタグ', $html);
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//a'));
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//a[@href="/page?a=1&b=2"]'));
    }

    /** 編集対象外の値の保持と、古い画面からの上書き防止 */
    public function testEditingVisibleItemKeepsProtectedRows(): void
    {
        $rows = [
            1 => ['name' => '旧商品', 'description' => ['破損']],
            3 => ['name' => '元の名前', 'extra' => ['保持']],
            4 => ['link_url' => 'https://example.org/'],
        ];
        $this->insertRanking($rows, 3);
        $source = cocoon_ranking_backport_source($this->id);
        $this->assertSame(0, $source['append']);
        $this->assertFalse($source['reorder']);
        $edit = [
            'title' => '商品表示', 'visible' => '1', 'action' => 'edit',
            'ranking_source_hash' => $source['hash'], 'item_ranking' => [3 => ['name' => '変更後']],
        ];
        $this->assertSame(1, update_item_ranking_record($this->id, $edit));
        $rows[3]['name'] = '変更後';
        $edit['item_ranking'][3]['name'] = '競合';
        $this->assertFalse(update_item_ranking_record($this->id, $edit));
        $this->assertSame($rows, get_item_ranking($this->id)->item_ranking);
    }

    /** 必須入力を満たさない既存商品の表示と新規登録条件の区別 */
    public function testEmptyRowsDoNotHideLegacyItems(): void
    {
        $zero = ['name' => '0', 'description' => '0'];
        $blank = ['name' => '', 'image_tag' => '', 'description' => '', 'rating' => 'none',
            'link_url' => '', 'link_tag' => '', 'detail_url' => ''];
        $link = ['link_url' => 'https://example.org/'];
        $this->assertTrue(is_ranking_item_available($zero));
        $this->assertFalse(is_ranking_item_all_empty($zero));
        $this->assertFalse(is_ranking_item_all_empty($link));
        $this->assertFalse(is_ranking_item_available($link));
        $this->assertTrue(is_ranking_item_all_empty($blank));
        $this->assertTrue(is_ranking_item_all_empty([]));
        $this->insertRanking([
            1 => [], 2 => $blank, 3 => $zero, 4 => $link, 5 => ['name' => '<b>旧商品</b>'],
            6 => ['image_tag' => '<img src="a.png">'], 7 => ['link_tag' => '<em>購入</em>'],
            8 => ['rating' => 0], 9 => ['detail_url' => 'https://example.org/detail'],
            10 => ['description' => '[rank_test_text]'], 11 => ['extra' => '保持'],
        ], 11);
        $this->assertSame('', trim($this->firstOnly()));
        add_shortcode('rank_test_text', static fn() => '展開結果');
        try {
            $html = do_shortcode('[rank id="' . $this->id . '"]');
        } finally {
            remove_shortcode('rank_test_text');
        }
        preg_match_all('/ranking-item-(\d+) ranking-item /', $html, $ranks);
        $this->assertSame(range(3, 10), array_map('intval', $ranks[1]));
        $this->assertMatchesRegularExpression('/ranking-item-name-text">\s*0\s*<\/div>/', $html);
        foreach (['<p>0</p>', 'https://example.org/', '<b>旧商品</b>', 'a.png', '<em>購入</em>',
            'ranking-item-rating', 'https://example.org/detail', '展開結果'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertSame('保持', get_item_ranking($this->id)->item_ranking[11]['extra']);
    }
}
