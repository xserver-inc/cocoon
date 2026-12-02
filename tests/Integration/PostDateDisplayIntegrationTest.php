<?php
/**
 * カードと記事の日付出力のWordPress統合テスト
 */

namespace Cocoon\Tests\Integration;

class PostDateDisplayIntegrationTest extends IntegrationTestCase
{
    private const POST_DATE = '2025-12-01 16:37:35';
    private const UPDATE_DATE = '2025-12-02 00:37:05';

    private string $dateFormat = 'Y-m-d';
    private string $seoDateType = 'both_date';
    private array $originalGlobals = [];
    private array $filters = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['wp_query', 'wp_the_query', 'post', 'id', 'authordata', 'currentday', 'currentmonth',
                  'page', 'pages', 'multipage', 'more', 'numpages', 'preview', '_THEME_OPTIONS'] as $name) {
            $this->originalGlobals[$name] = [
                'exists' => array_key_exists($name, $GLOBALS),
                'value' => $GLOBALS[$name] ?? null,
            ];
        }
        $GLOBALS['_THEME_OPTIONS'] = [];

        // テスト中だけ適用するタイムゾーンと日付表示の設定
        $this->filters = [
            'pre_option_timezone_string' => static fn() => 'Asia/Tokyo',
            'theme_mod_' . OP_SITE_DATE_FORMAT => fn() => $this->dateFormat,
            'theme_mod_' . OP_ENTRY_CARD_POST_DATE_VISIBLE => static fn() => 0,
            'theme_mod_' . OP_ENTRY_CARD_POST_UPDATE_VISIBLE => static fn() => 1,
            'theme_mod_' . OP_RELATED_ENTRY_CARD_POST_DATE_VISIBLE => static fn() => 0,
            'theme_mod_' . OP_RELATED_ENTRY_CARD_POST_UPDATE_VISIBLE => static fn() => 1,
            'theme_mod_' . OP_POST_DATE_VISIBLE => static fn() => 0,
            'theme_mod_' . OP_POST_UPDATE_VISIBLE => static fn() => 1,
            'theme_mod_' . OP_SEO_DATE_TYPE => fn() => $this->seoDateType,
        ];
        foreach ($this->filters as $hook => $callback) {
            add_filter($hook, $callback);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->filters as $hook => $callback) {
            remove_filter($hook, $callback);
        }
        try {
            parent::tearDown();
        } finally {
            foreach ($this->originalGlobals as $name => $original) {
                if ($original['exists']) {
                    $GLOBALS[$name] = $original['value'];
                } else {
                    unset($GLOBALS[$name]);
                }
            }
        }
    }

    public static function cardTemplates(): array
    {
        return [
            '一覧カード' => ['tmp/entry-card'],
            '関連記事カード' => ['tmp/related-entry-card'],
        ];
    }

    /**
     * 日本時間で日付をまたぐ9時間未満の更新がカードに表示されることの確認
     *
     * @dataProvider cardTemplates
     */
    public function test_日付をまたいだ更新日をカードに表示する(string $template): void
    {
        $this->showPostWithModifiedDate(self::UPDATE_DATE);

        $html = $this->renderTemplate($template);
        $this->assertCardDate($html, 'post-update', '2025-12-02');
        $this->assertStringNotContainsString('class="post-date"', $html);
    }

    /**
     * 日付をまたぐ更新の日時が記事HTMLとJSON-LD用の日付で一致することの確認
     */
    public function test_日付をまたいだ更新日時を記事に出力する(): void
    {
        $this->showPostWithModifiedDate(self::UPDATE_DATE);

        $html = $this->renderTemplate('tmp/date-tags');
        $published = $this->getHtmlElementsByXPath($html, '//meta[@itemprop="datePublished"]');
        $modified = $this->getHtmlElementsByXPath($html, '//time[@itemprop="dateModified"]');
        $this->assertCount(1, $modified);
        $this->assertCount(1, $published);
        $this->assertSame('2025-12-02T00:37:05+09:00', $modified->item(0)->getAttribute('datetime'));
        $this->assertSame('2025-12-01T16:37:35+09:00', $published->item(0)->getAttribute('content'));
        $this->assertSame(get_seo_update_time(), $modified->item(0)->getAttribute('datetime'));
        $this->assertSame(get_seo_post_time(), $published->item(0)->getAttribute('content'));
    }

    /**
     * 日曜の曜日番号を更新日だけ表示する両カードへの出力
     *
     * @dataProvider cardTemplates
     */
    public function test_曜日番号ゼロをカードの更新日に表示する(string $template): void
    {
        $this->showSundayUpdate();

        $html = $this->renderTemplate($template);
        $this->assertCardDate($html, 'post-update', '0');
        $this->assertStringNotContainsString('class="post-date"', $html);
    }

    public static function sundaySeoModes(): array
    {
        return [
            '投稿日と更新日' => ['both_date', 'dateModified'],
            '更新日のみ' => ['update_date_only', 'datePublished dateModified'],
        ];
    }

    /**
     * 日曜の更新日の表示とJSON-LD用の更新日時との一致
     *
     * @dataProvider sundaySeoModes
     */
    public function test_曜日番号ゼロの更新日時を記事に出力する(string $mode, string $itemprop): void
    {
        $this->seoDateType = $mode;
        $this->showSundayUpdate();

        $html = $this->renderTemplate('tmp/date-tags');
        $dates = $this->getHtmlElementsByXPath($html, '//span[@class="post-update"]/time[@itemprop="' . $itemprop . '"]');
        $this->assertCount(1, $dates);
        $this->assertSame('0', $dates->item(0)->textContent);
        $this->assertSame('2025-12-07T00:10:00+09:00', $dates->item(0)->getAttribute('datetime'));
        $this->assertSame(get_seo_update_time(), $dates->item(0)->getAttribute('datetime'));
    }

    /**
     * 日曜の更新日がある記事における投稿日非表示設定の適用
     */
    public function test_曜日番号ゼロの更新日があれば投稿日を非表示にする(): void
    {
        $this->showSundayUpdate();

        $this->assertContains('no-post-date', get_body_class());
    }

    /**
     * ウィジェットカードでの日曜の更新日の出力
     */
    public function test_曜日番号ゼロをウィジェットの更新日に表示する(): void
    {
        $this->showSundayUpdate();

        $html = $this->captureHtml(static fn() => generate_widget_entry_card_date('test', get_the_ID(), true));
        $this->assertCardDate($html, 'post-update', '0');
    }

    /**
     * 新着情報の更新日表示での日曜の曜日番号の出力
     */
    public function test_曜日番号ゼロを新着情報の更新日に表示する(): void
    {
        $this->showSundayUpdate();
        $postId = get_the_ID();
        // 新着情報の取得先を検証対象の投稿へ限定
        $selectPost = static fn(array $args) => array_merge($args, ['post__in' => [$postId]]);
        add_filter('get_info_list_args', $selectPost);
        try {
            $html = $this->captureHtml(static fn() => generate_info_list_tag(['count' => 1, 'modified' => 1]));
        } finally {
            remove_filter('get_info_list_args', $selectPost);
        }

        $dates = $this->getHtmlElementsByXPath($html, '//span[@class="info-list-item-date"]');
        $this->assertCount(1, $dates);
        $this->assertSame('0', $dates->item(0)->textContent);
    }

    /**
     * 更新日ショートコードと投稿日代替付き取得関数の日曜の出力
     */
    public function test_曜日番号ゼロを更新日として返す(): void
    {
        $this->showSundayUpdate();

        $this->assertSame('0', do_shortcode('[updated format="w"]'));
        $text = $this->captureHtml(static function () {
            echo get_the_update_time();
        });
        $this->assertSame('0', $text);
    }

    public static function updatesWithoutDisplayDate(): array
    {
        return [
            '同日の更新' => ['2025-12-01 23:00:00'],
            '投稿日時より前の更新' => ['2025-11-30 23:00:00'],
        ];
    }

    /**
     * 同日更新や日時の逆転時に投稿日で代替表示することの確認
     *
     * @dataProvider updatesWithoutDisplayDate
     */
    public function test_有効な別日の更新がなければ投稿日を使う(string $modifiedDate): void
    {
        $this->showPostWithModifiedDate($modifiedDate);

        foreach (['tmp/entry-card', 'tmp/related-entry-card'] as $template) {
            $html = $this->renderTemplate($template);
            $this->assertCardDate($html, 'post-date', '2025-12-01');
            $this->assertStringNotContainsString('class="post-update"', $html);
        }

        $html = $this->renderTemplate('tmp/date-tags');
        $dates = $this->getHtmlElementsByXPath($html, '//time[@itemprop="datePublished dateModified"]');
        $this->assertCount(1, $dates);
        $this->assertSame('2025-12-01T16:37:35+09:00', $dates->item(0)->getAttribute('datetime'));
        $this->assertStringNotContainsString('class="post-update"', $html);
    }

    private function showSundayUpdate(): void
    {
        $this->dateFormat = 'w';
        $this->showPostWithModifiedDate('2025-12-07 00:10:00', '2025-12-06 18:00:00');
    }

    private function showPostWithModifiedDate(string $modifiedDate, string $postDate = self::POST_DATE): void
    {
        // 投稿IDを指定して読み出す機能でも同じ値を検証するための更新日時の保存
        $setModifiedDate = static function (array $data) use ($modifiedDate): array {
            $data['post_modified'] = $modifiedDate;
            $data['post_modified_gmt'] = get_gmt_from_date($modifiedDate);
            return $data;
        };
        add_filter('wp_insert_post_data', $setModifiedDate);
        try {
            $postId = $this->createPost([
                'post_title' => '日付表示の確認用投稿',
                'post_content' => '日付表示の確認用本文',
                'post_status' => 'publish',
                'post_date' => $postDate,
                'post_date_gmt' => get_gmt_from_date($postDate),
            ]);
        } finally {
            remove_filter('wp_insert_post_data', $setModifiedDate);
        }

        // 他のテストの表示状態を持ち込まないための投稿ループの初期化
        $query = new \WP_Query(['p' => $postId]);
        $GLOBALS['wp_query'] = $query;
        $GLOBALS['wp_the_query'] = $query;
        $query->the_post();
    }

    private function renderTemplate(string $template): string
    {
        return $this->captureHtml(static fn() => cocoon_template_part($template));
    }

    private function captureHtml(callable $render): string
    {
        $bufferLevel = ob_get_level();
        ob_start();
        try {
            $render();
            return ob_get_contents();
        } finally {
            // テンプレート内のエラーで残った出力バッファーの後片付け
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
        }
    }

    private function assertCardDate(string $html, string $class, string $expected): void
    {
        $dates = $this->getHtmlElementsByXPath(
            $html,
            '//span[contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")]/span[@class="entry-date"]'
        );
        $this->assertCount(1, $dates);
        $this->assertSame($expected, $dates->item(0)->textContent);
    }
}
