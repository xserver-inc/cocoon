<?php
/**
 * 長文の自動抜粋と文字数の互換性の検証
 */

namespace Cocoon\Tests\Integration;

class AutomaticExcerptIntegrationTest extends IntegrationTestCase
{
    private $originalLocale;
    private $originalPost;

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('wp_get_word_count_type')) {
            $this->markTestSkipped('文字単位の抜粋に対応するWordPressが必要です。');
        }

        $this->originalLocale = $GLOBALS['wp_locale'];
        $this->originalPost = $GLOBALS['post'] ?? null;
        $GLOBALS['wp_locale'] = new class extends \WP_Locale {
            public function get_word_count_type()
            {
                return 'characters_excluding_spaces';
            }
        };
    }

    protected function tearDown(): void
    {
        if (isset($this->originalLocale)) {
            $GLOBALS['wp_locale'] = $this->originalLocale;
            $GLOBALS['post'] = $this->originalPost;
        }
        parent::tearDown();
    }

    private function createLargeExcerptPost(string $manual = ''): int
    {
        $length = (int) _x('55', 'excerpt_length');
        return $this->createPost([
            'post_status' => 'publish',
            'post_content' => '<p><strong>抜粋</strong>' . str_repeat('文', $length - 2) . ' ' . str_repeat('本文', 16000) . '</p>',
            'post_excerpt' => $manual,
        ]);
    }

    private function compareExcerpt(callable $render): array
    {
        remove_filter('the_content', 'cocoon_limit_automatic_excerpt_source', PHP_INT_MAX);
        try {
            $expected = $render();
        } finally {
            add_filter('the_content', 'cocoon_limit_automatic_excerpt_source', PHP_INT_MAX);
        }

        $sourceBytes = 0;
        $recordSource = static function ($content) use (&$sourceBytes) {
            if (cocoon_is_filtering_automatic_excerpt()) {
                $sourceBytes = strlen($content);
            }
            return $content;
        };
        add_filter('the_content', $recordSource, PHP_INT_MAX);
        try {
            return [$expected, $render(), $sourceBytes];
        } finally {
            remove_filter('the_content', $recordSource, PHP_INT_MAX);
        }
    }

    public function test_長い日本語本文から標準と同じ省略記号付きの抜粋を生成する(): void
    {
        $postId = $this->createLargeExcerptPost();
        [$expected, $actual, $sourceBytes] = $this->compareExcerpt(static fn() => get_the_excerpt($postId));

        $this->assertSame($expected, $actual);
        $this->assertStringContainsString('&hellip;', $actual);
        $this->assertGreaterThan(0, $sourceBytes);
        $this->assertLessThan(512, $sourceBytes);
    }

    public function test_投稿の抜粋ブロックの表示を保ちながら渡す本文を短くする(): void
    {
        if (!function_exists('block_core_post_excerpt_excerpt_length')) {
            $this->markTestSkipped('投稿の抜粋ブロックの固定文字数を使うWordPressが必要です。');
        }
        $GLOBALS['post'] = get_post($this->createLargeExcerptPost());
        [$expected, $actual, $sourceBytes] = $this->compareExcerpt(static fn() => render_block([
            'blockName' => 'core/post-excerpt',
            'attrs' => ['excerptLength' => 80, 'moreText' => '続きを読む'],
            'innerBlocks' => [],
            'innerHTML' => '',
            'innerContent' => [],
        ]));

        $this->assertSame($expected, $actual);
        $this->assertStringContainsString('続きを読む', $actual);
        $this->assertGreaterThan(0, $sourceBytes);
        $this->assertLessThan(512, $sourceBytes);
    }

    public function test_手動抜粋と外部の抜粋文字数を維持する(): void
    {
        $manual = '手動で入力した抜粋';
        $this->assertSame($manual, get_the_excerpt($this->createLargeExcerptPost($manual)));

        $postId = $this->createLargeExcerptPost();
        $customLength = static fn() => 200;
        add_filter('excerpt_length', $customLength);
        try {
            [$expected, $actual, $sourceBytes] = $this->compareExcerpt(static fn() => get_the_excerpt($postId));
        } finally {
            remove_filter('excerpt_length', $customLength);
        }

        $this->assertSame($expected, $actual);
        $this->assertGreaterThan(65536, $sourceBytes);
    }
}
