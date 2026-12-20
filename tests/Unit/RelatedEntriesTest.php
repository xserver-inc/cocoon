<?php
/**
 * 関連記事の検索引数の回帰テスト
 */

namespace Cocoon\Tests\Unit;

use Brain\Monkey\Functions;
use Cocoon\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RelatedEntriesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 2) . '/lib/related-entries.php';

        Functions\when('get_related_entry_count')->justReturn(4);
        Functions\when('get_related_entry_period')->justReturn('-1 week');
        Functions\when('get_archive_exclude_category_ids')->justReturn([50]);
        Functions\when('get_post_type')->alias(static fn ($id) => [100 => 'post', 200 => 'book'][$id] ?? false);
        Functions\when('get_post_type_object')->alias(static fn ($type) => (object) ['_builtin' => $type === 'post']);
        Functions\when('wp_list_pluck')->alias('array_column');
    }

    /** グローバル変数の投稿と引数の投稿が異なる場合の投稿タイプの確認 */
    public function test_共通引数は指定された投稿IDを使う(): void
    {
        $args = get_common_related_args(100);
        $this->assertSame('post', $args['post_type']);
        $this->assertSame([100], $args['post__not_in']);
        $this->assertSame(4, $args['posts_per_page']);
        $this->assertSame('rand', $args['orderby']);
        $this->assertTrue($args['ignore_sticky_posts']);
        $this->assertTrue($args['date_query'][0]['inclusive']);
    }

    /** 元記事の取得失敗時の通常投稿への切り替えと除外指定だけの検索の防止 */
    public function test_元記事がない場合は検索条件を空に保つ(): void
    {
        $this->assertSame([], get_common_related_args(0));
        $this->assertSame([], get_common_related_args(999));
        $this->assertSame([], get_additional_related_wp_query_args([]));
    }

    /** タームIDと投稿との紐付けに使うIDが異なる場合の検索条件の確認 */
    public function test_独自分類の検索に紐付け用のIDを直接使う(): void
    {
        Functions\when('get_object_taxonomies')->justReturn([
            'genre' => (object) ['name' => 'genre', '_builtin' => false, 'public' => true, 'hierarchical' => true],
        ]);
        Functions\when('get_the_terms')->justReturn([(object) ['term_id' => 7, 'term_taxonomy_id' => 81]]);

        $args = get_related_term_query_args(200, 'book', true);
        $clause = $args['tax_query'][0][0];
        $this->assertSame('genre', $clause['taxonomy']);
        $this->assertSame('term_taxonomy_id', $clause['field']);
        $this->assertSame([81], $clause['terms']);
        $this->assertFalse($clause['include_children']);
    }

    public static function fallbackCases(): array
    {
        return [
            'カテゴリーなし' => [true, 'category__in', 'tag__in', 8],
            'タグなし' => [false, 'tag__in', 'category__in', 7],
        ];
    }

    /** 標準分類の相互切り替え時の除外投稿、取得期間、件数の維持 */
    #[DataProvider('fallbackCases')]
    public function test_分類の切り替えでほかの検索条件を失わない(bool $category, string $empty, string $fallback, int $term): void
    {
        Functions\when('is_related_association_type_category')->justReturn($category);
        Functions\when('get_the_terms')->alias(static fn ($id, $taxonomy) => [
            (object) ['term_id' => $taxonomy === 'category' ? 7 : 8],
        ]);
        $args = get_common_related_args(100);
        $args['post__not_in'][] = 101;
        $args[$empty] = [];

        $hadPost = array_key_exists('post', $GLOBALS);
        $original = $GLOBALS['post'] ?? null;
        try {
            $GLOBALS['post'] = (object) ['ID' => 100];
            $result = get_additional_related_wp_query_args($args);
            $this->assertSame([$term], $result[$fallback]);
            $this->assertSame([50], $result['category__not_in']);
            $this->assertSame([100, 101], $result['post__not_in']);
            $this->assertSame($args['date_query'], $result['date_query']);
            $this->assertSame(4, $result['posts_per_page']);
        } finally {
            if ($hadPost) {
                $GLOBALS['post'] = $original;
            } else {
                unset($GLOBALS['post']);
            }
        }
    }
}
