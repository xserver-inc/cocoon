<?php
/**
 * 記事下の関連記事の候補をWordPressの検索結果で確認する統合テスト
 */

namespace Cocoon\Tests\Integration;

class RelatedEntriesIntegrationTest extends IntegrationTestCase
{
    private string $postType;
    private array $taxonomies = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->postType = 'related_' . substr(wp_generate_uuid4(), 0, 8);
        $this->assertNotInstanceOf(\WP_Error::class, register_post_type($this->postType, [
            'public' => true,
            'rewrite' => false,
        ]));
    }

    protected function tearDown(): void
    {
        try {
            // 投稿とタームの削除が終わるまでの分類登録の維持
            parent::tearDown();
        } finally {
            foreach ($this->taxonomies as $taxonomy) {
                unregister_taxonomy($taxonomy);
            }
            if (isset($this->postType)) {
                unregister_post_type($this->postType);
            }
        }
    }

    /** 選択した分類での直接一致と子タームだけが一致する記事の除外の確認 */
    public function test_関連性の切り替えで独自分類の候補が変わる(): void
    {
        $genre = $this->taxonomy(true);
        $keyword = $this->taxonomy(false);
        $parent = $this->createTerm($genre, ['name' => '親']);
        $child = $this->createTerm($genre, ['name' => '子', 'parent' => $parent]);
        $tag = $this->createTerm($keyword, ['name' => 'キーワード']);
        $current = $this->entry([$genre => $parent, $keyword => $tag]);
        $sameGenre = $this->entry([$genre => $parent]);
        $sameKeyword = $this->entry([$genre => $child, $keyword => $tag]);
        $this->entry();

        $this->assertRelated([$sameGenre], $current, 'category');
        $this->assertRelated([$sameKeyword], $current, 'tag');
        // 選択した側のタームがない場合だけ反対側に切り替わることの確認
        $this->assertRelated([$current], $sameGenre, 'tag');
        $this->assertRelated([], $sameKeyword, 'category');
    }

    /** 複数分類のいずれかに一致する候補からの指定記事・カテゴリー・期間外の投稿の除外 */
    public function test_複数の独自分類に対してもすべての除外条件が効く(): void
    {
        $this->assertTrue(register_taxonomy_for_object_type('category', $this->postType));
        $genre = $this->taxonomy(true);
        $series = $this->taxonomy(true);
        $a = $this->createTerm($genre, ['name' => 'ジャンルA']);
        $b = $this->createTerm($genre, ['name' => 'ジャンルB']);
        $c = $this->createTerm($series, ['name' => 'シリーズC']);
        $exclude = $this->createCategory(['name' => wp_generate_uuid4()]);
        $current = $this->entry([$genre => [$a, $b], $series => $c]);
        $first = $this->entry([$genre => $b]);
        $second = $this->entry([$series => $c]);
        $this->entry([$genre => $a, 'category' => $exclude]);
        $this->entry([$series => $c], ['post_date' => '2000-01-01 12:00:00']);
        $this->entry();
        update_post_meta($this->entry([$genre => $a]), 'the_page_no_archive', 1);

        $this->assertRelated([$first, $second], $current, 'category', [(string) $exclude], '-1 week');
    }

    /** 標準分類を使っているカスタム投稿での絞り込みの維持 */
    public function test_標準分類が付いていれば同種の独自分類より優先する(): void
    {
        $this->assertTrue(register_taxonomy_for_object_type('category', $this->postType));
        $this->assertTrue(register_taxonomy_for_object_type('post_tag', $this->postType));
        $category = $this->createCategory(['name' => wp_generate_uuid4()]);
        $tag = $this->createTag(['name' => wp_generate_uuid4()]);
        $genre = $this->taxonomy(true);
        $keyword = $this->taxonomy(false);
        $custom = [
            $genre => $this->createTerm($genre, ['name' => 'ジャンル']),
            $keyword => $this->createTerm($keyword, ['name' => 'キーワード']),
        ];
        $current = $this->entry(['category' => $category, 'post_tag' => $tag] + $custom);
        $sameCategory = $this->entry(['category' => $category]);
        $sameTag = $this->entry(['post_tag' => $tag]);
        $this->entry($custom);
        $this->entry(['category' => $category, 'post_tag' => $tag], ['post_type' => 'post']);

        $this->assertRelated([$sameCategory], $current, 'category');
        $this->assertRelated([$sameTag], $current, 'tag');
    }

    /** チェックリスト表示に切り替えた後もカスタム投稿で標準タグが優先されることの確認 */
    public function test_タグのチェックリスト表示で既存の投稿タイプが外れない(): void
    {
        $this->assertTrue(register_taxonomy_for_object_type('post_tag', $this->postType));
        $tag = $this->createTag(['name' => wp_generate_uuid4()]);
        $keyword = $this->taxonomy(false);
        $term = $this->createTerm($keyword, ['name' => 'キーワード']);
        $current = $this->entry(['post_tag' => $tag, $keyword => $term]);
        $matching = $this->entry(['post_tag' => $tag]);
        $this->entry([$keyword => $term]);

        // 後続のテストにチェックリストの設定を残さないための標準タグ定義の退避
        $original = get_taxonomy('post_tag');
        $GLOBALS['wp_taxonomies']['post_tag'] = clone $original;
        try {
            register_tag_check_list();
            $this->assertTrue(is_taxonomy_hierarchical('post_tag'));
            $this->assertTrue(is_object_in_taxonomy('post', 'post_tag'));
            $this->assertTrue(is_object_in_taxonomy($this->postType, 'post_tag'));
            $this->assertRelated([$matching], $current, 'tag');
        } finally {
            $GLOBALS['wp_taxonomies']['post_tag'] = $original;
        }
    }

    /** 管理画面に固有の下書き・レビュー待ち投稿の混入防止 */
    public function test_管理画面の関連記事も公開記事から選ぶ(): void
    {
        $current = $this->entry();
        $visible = $this->entry();
        $this->entry([], ['post_status' => 'draft']);
        $this->entry([], ['post_status' => 'pending']);

        // 画面遷移のフックを発火させず管理画面の検索条件だけを再現
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        $hadScreen = array_key_exists('current_screen', $GLOBALS);
        $original = $GLOBALS['current_screen'] ?? null;
        try {
            $GLOBALS['current_screen'] = \WP_Screen::get('settings_page_theme-settings');
            $this->assertTrue(is_admin());
            $this->assertRelated([$visible], $current, 'category');
        } finally {
            if ($hadScreen) {
                $GLOBALS['current_screen'] = $original;
            } else {
                unset($GLOBALS['current_screen']);
            }
        }
    }

    /** 公開分類のない場合の同じ投稿タイプへの限定と除外指定の維持 */
    public function test_非公開分類だけの場合も未分類の場合も除外後の候補から選ぶ(): void
    {
        $hidden = $this->taxonomy(false, false);
        $term = $this->createTerm($hidden, ['name' => '内部用']);
        $current = $this->entry([$hidden => $term]);
        $other = $this->entry();
        update_post_meta($this->entry([$hidden => $term]), 'the_page_no_archive', 1);

        $this->assertRelated([$other], $current, 'tag');
        $this->assertRelated([$current], $other, 'category');
    }

    /** 独自分類の読み込み失敗時に無関係な記事が表示されないことの確認 */
    public function test_ターム取得エラーを未分類と区別する(): void
    {
        $genre = $this->taxonomy(true);
        $current = $this->entry();
        $this->entry();
        $failure = static function ($terms, $postId, $taxonomy) use ($current, $genre) {
            if ($postId === $current && $taxonomy === $genre) {
                return new \WP_Error('related_terms_error', 'ターム取得失敗のテスト');
            }
            return $terms;
        };
        add_filter('get_the_terms', $failure, 10, 3);
        try {
            $this->assertRelated([], $current, 'category');
        } finally {
            remove_filter('get_the_terms', $failure, 10);
        }
    }

    /** 標準分類の読み込み失敗時に別の分類で候補を補わないことの確認 */
    public function test_標準分類の取得エラーを未設定と区別する(): void
    {
        $category = $this->createCategory(['name' => wp_generate_uuid4()]);
        $tag = $this->createTag(['name' => wp_generate_uuid4()]);
        $terms = ['category' => $category, 'post_tag' => $tag];
        $current = $this->entry($terms, ['post_type' => 'post']);
        $this->entry($terms, ['post_type' => 'post']);

        foreach (['category' => 'category', 'tag' => 'post_tag'] as $mode => $failedTaxonomy) {
            // 選択側の読み込みにだけ失敗し、反対側には一致する投稿がある状態
            $failure = static function ($terms, $postId, $taxonomy) use ($current, $failedTaxonomy) {
                return $postId === $current && $taxonomy === $failedTaxonomy
                    ? new \WP_Error('related_terms_error')
                    : $terms;
            };
            add_filter('get_the_terms', $failure, 10, 3);
            try {
                $this->assertRelated([], $current, $mode);
            } finally {
                remove_filter('get_the_terms', $failure, 10);
            }
        }
    }

    /** 分類のない投稿での期間外の先頭固定記事の再挿入防止 */
    public function test_分類がなくても先頭固定記事は取得期間に従う(): void
    {
        $current = $this->entry(['category' => []], ['post_type' => 'post']);
        $old = $this->entry([], ['post_type' => 'post', 'post_date' => '2000-01-01 12:00:00']);
        $sticky = static fn () => [$old];
        add_filter('pre_option_sticky_posts', $sticky);
        try {
            $this->assertRelated([], $current, 'category', [], '-1 week');
        } finally {
            remove_filter('pre_option_sticky_posts', $sticky);
        }
    }

    /** 除外IDの合計がデータベースの文字列連結上限を超えた場合の全件除外 */
    public function test_除外記事のIDが途中で切れない(): void
    {
        global $wpdb;
        $current = $this->entry();
        $visible = $this->entry();
        for ($i = 0; $i < 4; $i++) {
            update_post_meta($this->entry(), 'the_page_no_archive', 1);
        }

        // 少数の投稿で上限超過を再現するためのテスト接続だけの一時設定
        $limit = (int) $wpdb->get_var('SELECT @@SESSION.group_concat_max_len');
        try {
            $this->assertNotFalse($wpdb->query('SET SESSION group_concat_max_len = 4'));
            $this->assertRelated([$visible], $current, 'tag');
        } finally {
            $wpdb->query($wpdb->prepare('SET SESSION group_concat_max_len = %d', $limit));
        }
    }

    /** 通常投稿でのタグからカテゴリーへの切り替え時のアーカイブ除外の確認 */
    public function test_タグのない通常投稿で除外記事が復活しない(): void
    {
        $category = $this->createCategory(['name' => wp_generate_uuid4()]);
        $post = ['post_type' => 'post', 'post_category' => [$category]];
        $current = $this->entry([], $post);
        $other = $this->entry([], $post);
        update_post_meta($this->entry([], $post), 'the_page_no_archive', 1);

        $this->assertRelated([$other], $current, 'tag');
        $this->assertRelated([$other], $current, 'category');
    }

    private function taxonomy(bool $hierarchical, bool $public = true): string
    {
        $taxonomy = 'related_tax_' . substr(wp_generate_uuid4(), 0, 8);
        $this->assertNotInstanceOf(\WP_Error::class, register_taxonomy($taxonomy, $this->postType, [
            'hierarchical' => $hierarchical,
            'public' => $public,
            'rewrite' => false,
        ]));
        $this->taxonomies[] = $taxonomy;
        return $taxonomy;
    }

    private function entry(array $terms = [], array $data = []): int
    {
        $id = $this->createPost($data + [
            'post_type' => $this->postType,
            'post_title' => '関連記事の検証',
            'post_status' => 'publish',
        ]);
        foreach ($terms as $taxonomy => $ids) {
            $this->assertNotInstanceOf(\WP_Error::class, wp_set_object_terms($id, (array) $ids, $taxonomy));
        }
        return $id;
    }

    private function assertRelated(array $expected, int $current, string $mode, array $excluded = [], string $period = ''): void
    {
        $hadPost = array_key_exists('post', $GLOBALS);
        $original = $GLOBALS['post'] ?? null;
        // サイトに保存せず、この検索にだけ適用する関連記事の設定
        $settings = [
            OP_RELATED_ASSOCIATION_TYPE => $mode,
            OP_RELATED_ENTRY_COUNT => 30,
            OP_RELATED_ENTRY_PERIOD => $period,
            OP_ARCHIVE_EXCLUDE_CATEGORY_IDS => $excluded,
        ];
        $filters = [];
        try {
            $GLOBALS['post'] = get_post($current);
            foreach ($settings as $key => $value) {
                $filters[$key] = static fn () => $value;
                add_filter('theme_mod_' . $key, $filters[$key]);
            }
            $query = new \WP_Query(get_related_wp_query_args());
            // ランダムな並び順に左右されない候補IDの比較
            $this->assertEqualsCanonicalizing($expected, wp_list_pluck($query->posts, 'ID'));
        } finally {
            foreach ($filters as $key => $filter) {
                remove_filter('theme_mod_' . $key, $filter);
            }
            if ($hadPost) {
                $GLOBALS['post'] = $original;
            } else {
                unset($GLOBALS['post']);
            }
        }
    }
}
