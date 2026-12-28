<?php
namespace Cocoon\Tests\Integration;

final class AdminPvIntegrationTest extends IntegrationTestCase
{
    private array $mods;
    private array $savedGlobals = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mods = get_theme_mods() ?: [];
        foreach (['post', 'cocoon_access_count_cache', 'cocoon_pv_table_exists', 'current_screen', 'wp_query'] as $key) {
            $this->savedGlobals[$key] = [array_key_exists($key, $GLOBALS), $GLOBALS[$key] ?? null];
        }
        unset($GLOBALS['cocoon_access_count_cache'], $GLOBALS['cocoon_pv_table_exists']);
        set_theme_mod(OP_ADMIN_LIST_PV_VISIBLE, 1);
        set_theme_mod(OP_ACCESS_COUNT_ENABLE, 1);
        set_theme_mod(OP_ADMIN_PANEL_PV_TYPE, THEME_NAME);
    }

    protected function tearDown(): void
    {
        if (isset($this->mods)) {
            update_option('theme_mods_' . get_stylesheet(), $this->mods);
            foreach ($this->savedGlobals as $key => [$existed, $value]) {
                if ($existed) {
                    $GLOBALS[$key] = $value;
                } else {
                    unset($GLOBALS[$key]);
                }
            }
        }
        parent::tearDown();
    }

    private function render(callable $callback): string
    {
        ob_start();
        try {
            $callback();
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** 統計停止時の選択状態と管理者向け警告の確認 */
    public function testUnavailableJetpackKeepsSelectionAndDisplaysWarning(): void
    {
        $settings = static function () {
            require dirname(__DIR__, 2) . '/lib/page-settings/admin-forms.php';
        };
        $radio = '//input[@name="admin_panel_pv_type" and @value="jetpack" and @disabled]';
        $html = $this->render($settings);
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, $radio . '[not(@checked)]'));
        $this->assertStringNotContainsString(cocoon_get_jetpack_pv_warning(), $html);

        set_theme_mod(OP_ADMIN_PANEL_PV_TYPE, 'jetpack');
        $html = $this->render($settings);
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, $radio . '[@checked]'));
        $this->assertStringContainsString(cocoon_get_jetpack_pv_warning(), $html);
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//input[@name="admin_panel_pv_type" and not(@disabled)]'));
        $this->assertStringNotContainsString('#access_count_enable_1', $html);
        set_theme_mod(OP_ACCESS_COUNT_ENABLE, 0);
        $html = $this->render($settings);
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//li[label[@for="admin_panel_pv_type_0"]]/a[contains(@href, "view=settings#access_count_enable_1")]'));

        // 一覧での警告と設定リンクは管理者だけに表示
        $previousUser = get_current_user_id();
        try {
            wp_set_current_user(1);
            foreach (['edit-post', 'edit-page'] as $screen) {
                // get_current_screen() が認識できるWordPress標準の画面オブジェクト
                $GLOBALS['current_screen'] = \WP_Screen::get($screen);
                $notice = $this->render('cocoon_jetpack_pv_admin_notice');
                $this->assertStringContainsString('cocoon-tab=admin#admin-index_', $notice);
                $this->assertStringContainsString('view=settings#access_count_enable_1', $notice);
            }
            wp_set_current_user(0);
            $this->assertSame('', $this->render('cocoon_jetpack_pv_admin_notice'));
        } finally {
            wp_set_current_user($previousUser);
        }
    }

    /** 集計表のないサイトでの個別取得と先読みの問い合わせ回数 */
    public function testMissingTableIsCheckedOnceWithoutReadingIt(): void
    {
        global $wpdb;
        $ids = [$this->createPost(['post_title' => '記事A']), $this->createPost(['post_title' => '記事B'])];
        $prefix = $wpdb->prefix;
        $queries = [];
        $record = static function ($sql) use (&$queries) {
            if (stripos($sql, 'accesses') !== false) {
                $queries[] = $sql;
            }
            return $sql;
        };
        // 既存の表を変更せず、集計表名だけが未使用になる接頭辞への切り替え
        $wpdb->prefix = $prefix . 'missing_';
        add_filter('query', $record);
        try {
            $this->assertFalse(get_all_pv($ids[0]));
            $this->assertSame('', $wpdb->last_error);
            prime_several_access_count_cache($ids, 'post');
            foreach ($ids as $id) {
                $this->assertTrue(cocoon_has_cached_pv_counts($id, 'post'));
                $this->assertFalse(get_todays_pv($id));
                $this->assertFalse(get_last_7days_pv($id));
                $this->assertFalse(get_last_30days_pv($id));
                $this->assertFalse(get_all_pv($id));
            }
            $this->assertSame('', $wpdb->last_error);
            $this->assertCount(1, $queries);
            $this->assertSame(
                "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . cocoon_get_accesses_table_name() . "' LIMIT 1",
                $queries[0]
            );
        } finally {
            remove_filter('query', $record);
            $wpdb->prefix = $prefix;
        }
        $this->assertTrue(create_accesses_table());
        $this->assertSame(0, get_all_pv($ids[0]));
    }

    /** 取得上限0の接続と、表の初期化後の同一サイトでの再取得 */
    public function testTableCheckWithZeroSessionLimitAndReinitialization(): void
    {
        global $wpdb;
        $id = $this->createPost(['post_title' => '集計表の再確認']);
        $table = cocoon_get_accesses_table_name();
        // 既存の表を削除せず、初期化前の先読み済み状態を再現
        $GLOBALS['cocoon_pv_table_exists'][$table] = false;
        prime_several_access_count_cache([$id], 'post');
        $this->assertFalse(get_all_pv($id));
        $this->assertTrue(cocoon_has_cached_pv_counts($id, 'post'));
        $this->assertTrue(create_accesses_table());
        $this->assertFalse(cocoon_has_cached_pv_counts($id, 'post'));
        $limit = $wpdb->get_var('SELECT @@SESSION.sql_select_limit LIMIT 1');
        get_post($id);
        try {
            $this->assertNotFalse($wpdb->query('SET SESSION sql_select_limit=0'));
            $this->assertSame(0, get_all_pv($id));
            prime_several_access_count_cache([$id], 'post');
            $this->assertSame(0, get_todays_pv($id));
            $this->assertSame('', $wpdb->last_error);
        } finally {
            $wpdb->query('SET SESSION sql_select_limit=' . $limit);
        }
    }

    /** 記録のない記事と取得できない記事の一覧・パネルでの区別 */
    public function testZeroAndUnavailableCountsInListsAndPanel(): void
    {
        $this->assertTrue(create_accesses_table());
        foreach (['post', 'page'] as $type) {
            $id = $this->createPost(['post_title' => 'PV表示テスト', 'post_type' => $type, 'post_status' => 'publish']);
            $GLOBALS['post'] = get_post($id);
            set_theme_mod(OP_ADMIN_PANEL_PV_TYPE, THEME_NAME);
            $this->assertSame(0, get_all_pv($id));
            prime_several_access_count_cache([$id], $type);
            foreach ([THEME_NAME => '0', 'jetpack' => '―'] as $source => $expected) {
                set_theme_mod(OP_ADMIN_PANEL_PV_TYPE, $source);
                $column = $this->render(static function () use ($id) {
                    customize_admin_add_column('pv', $id);
                });
                $panel = $this->render(static function () {
                    require dirname(__DIR__, 2) . '/tmp/admin-pv.php';
                });
                $this->assertSame(4, substr_count($column, 'class="pv-title-count">' . $expected . '</span>'));
                $this->assertSame(4, substr_count($panel, '-pv-count">' . $expected . '</span>'));
            }
            set_theme_mod(OP_ADMIN_PANEL_PV_TYPE, THEME_NAME);
            set_theme_mod(OP_ACCESS_COUNT_ENABLE, 0);
            $this->assertSame('―', cocoon_format_pv(get_all_pv($id)));
            set_theme_mod(OP_ACCESS_COUNT_ENABLE, 1);
        }
    }

    /** 表示中の投稿と異なる固定ページの集計と、先読み後の追加問い合わせの確認 */
    public function testExplicitIdUsesItsOwnPostTypeAndCachedCounts(): void
    {
        global $wpdb;
        $this->assertTrue(create_accesses_table());
        $post = $this->createPost(['post_title' => '表示中の投稿', 'post_type' => 'post']);
        $page = $this->createPost(['post_title' => 'PV取得先', 'post_type' => 'page']);
        $GLOBALS['post'] = get_post($post);
        try {
            $this->assertSame(1, $wpdb->insert(ACCESSES_TABLE_NAME, [
                'post_id' => $page, 'post_type' => 'page', 'date' => get_current_db_date(), 'count' => 17,
            ]));
            $this->assertSame(17, get_all_pv($page));
            unset($GLOBALS['post']);
            $this->assertSame(17, get_todays_pv((string) $page));
            $this->assertFalse(get_todays_pv());
            $this->assertFalse(get_all_pv(PHP_INT_MAX));
            // 本日分の先読みだけが済んだ一覧での、残り3期間の一括取得
            prime_several_access_count_cache([$page], 'page', [1]);
            $GLOBALS['post'] = get_post($post);
            $GLOBALS['wp_query'] = new \WP_Query();
            $GLOBALS['wp_query']->posts = [get_post($post), get_post($page)];
            $this->assertFalse(cocoon_has_cached_pv_counts($page, 'page'));
            $column = $this->render(static function () use ($page) {
                customize_admin_add_column('pv', $page);
            });
            $this->assertSame(4, substr_count($column, 'class="pv-title-count">17</span>'));
            $this->assertTrue(cocoon_has_cached_pv_counts($page, 'page'));
            $queries = $wpdb->num_queries;
            $this->assertSame(17, get_todays_pv($page));
            $this->assertSame(17, get_last_7days_pv($page));
            $this->assertSame(17, get_last_30days_pv($page));
            $this->assertSame(17, get_all_pv($page));
            $this->assertSame($queries, $wpdb->num_queries);
        } finally {
            $wpdb->delete(ACCESSES_TABLE_NAME, ['post_id' => $page]);
        }
    }

    /** PV列を表示するカスタム投稿一覧と、列を隠した画面での警告の出し分け */
    public function testNoticeMatchesVisiblePvColumns(): void
    {
        $previousUser = get_current_user_id();
        $type = 'cocoon_pv_test';
        register_post_type($type, ['public' => true]);
        $hidePv = static function ($columns) {
            $columns[] = 'pv';
            return $columns;
        };
        try {
            wp_set_current_user(1);
            set_theme_mod(OP_ADMIN_PANEL_PV_TYPE, 'jetpack');
            $GLOBALS['current_screen'] = \WP_Screen::get('edit-' . $type);
            $this->assertArrayHasKey('pv', customize_admin_manage_posts_columns([]));
            $this->assertStringContainsString(cocoon_get_jetpack_pv_warning(), $this->render('cocoon_jetpack_pv_admin_notice'));
            foreach (['dashboard', 'edit-wp_block', 'post'] as $screen) {
                $GLOBALS['current_screen'] = \WP_Screen::get($screen);
                $this->assertSame('', $this->render('cocoon_jetpack_pv_admin_notice'));
            }
            $GLOBALS['current_screen'] = \WP_Screen::get('edit-post');
            add_filter('hidden_columns', $hidePv);
            $this->assertSame('', $this->render('cocoon_jetpack_pv_admin_notice'));
            remove_filter('hidden_columns', $hidePv);
            set_theme_mod(OP_ADMIN_LIST_PV_VISIBLE, 0);
            $this->assertSame('', $this->render('cocoon_jetpack_pv_admin_notice'));
        } finally {
            remove_filter('hidden_columns', $hidePv);
            unregister_post_type($type);
            wp_set_current_user($previousUser);
        }
    }
}
