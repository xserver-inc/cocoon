<?php
/**
 * タイトルから生成するアイキャッチとSNS画像の投稿者表示テスト
 */

namespace Cocoon\Tests\Integration;

class EyecatchIntegrationTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('imagettfbbox')) {
            $this->markTestSkipped('FreeType対応のGDが必要です。');
        }
    }

    /**
     * 同じ投稿での表示切り替えと、アイキャッチ・SNS画像のファイル名と描画内容の確認
     */
    public function test_投稿者の表示切り替えで両画像を区別(): void
    {
        $title = '画像テスト';
        $postId = $this->createPost(['post_title' => $title, 'post_status' => 'publish', 'post_author' => 1]);
        $author = cocoon_get_dynamic_image_author($postId);
        $this->assertNotEmpty($author);
        $oldHash = md5($title . $author['avatar_url'] . $author['name'] . '1280x' . get_thumbnail_height(1280));
        $calls = [];
        $hideAuthor = static function ($show, $id) use (&$calls, $postId) {
            $calls[] = [$show, $id];
            return $id === $postId ? false : $show;
        };
        $savedPost = $_POST;
        $attachments = [];
        $snsPaths = [];
        try {
            $_POST['generate_featured_image_from_title'] = '1';
            foreach ([true, false, true, false] as $step => $show) {
                delete_post_thumbnail($postId);
                if ($show) {
                    remove_filter('cocoon_dynamic_image_show_author', $hideAuthor);
                } else {
                    add_filter('cocoon_dynamic_image_show_author', $hideAuthor, 10, 2);
                }
                $calls = [];
                $this->assertTrue(generate_dynamic_featured_image($postId));
                $attachments[] = $id = get_post_thumbnail_id($postId);
                $this->assertGreaterThan(0, $id);
                $path = get_attached_file($id);
                $snsPaths[] = $snsPath = get_theme_sns_images_path() . basename($path);
                $this->assertFileExists($snsPath);
                $this->assertFileExists($path);
                if ($step >= 2) {
                    // 表示設定を元に戻した場合の同一メディアIDの再利用
                    $this->assertSame($attachments[$step - 2], $id);
                    $this->assertSame($snsPaths[$step - 2], $snsPath);
                }
                if ($show) {
                    $this->assertSame(get_dynamic_image_path($postId, get_theme_featured_images_path(), $oldHash), $path);
                } else {
                    $this->assertNotSame($snsPaths[0], $snsPath);
                    $this->assertSame([[true, $postId]], $calls);
                }

                // 短いタイトルの上下端と、下部の投稿者欄の有無の確認
                foreach ([$path, $snsPath] as $file) {
                    $image = imagecreatefrompng($file);
                    [$top, $bottom] = $this->getContentBounds($image);
                    if ($show) {
                        $this->assertLessThan(imagesy($image) / 3, $top);
                        $this->assertGreaterThan(imagesy($image) * 2 / 3, $bottom);
                    } else {
                        $this->assertLessThan(90, $bottom - $top);
                        $this->assertEqualsWithDelta(imagesy($image) / 2, ($top + $bottom) / 2, 4);
                    }
                }
            }

            // 非表示時の投稿者名変更とSNS画像だけの欠落からの復元
            $newName = static fn () => '変更後の投稿者';
            add_filter('get_the_author_display_name', $newName);
            try {
                wp_delete_file($snsPath);
                $this->assertFileDoesNotExist($snsPath);
                delete_post_thumbnail($postId);
                $this->assertTrue(generate_dynamic_featured_image($postId));
                $this->assertSame($id, get_post_thumbnail_id($postId));
                $this->assertFileExists($snsPath);
            } finally {
                remove_filter('get_the_author_display_name', $newName);
            }

            // 元画像の欠落時も同じメディアIDを使った復元
            wp_delete_file($path);
            $this->assertFileDoesNotExist($path);
            delete_post_thumbnail($postId);
            $this->assertTrue(generate_dynamic_featured_image($postId));
            $this->assertSame($id, get_post_thumbnail_id($postId));
            $this->assertFileExists($path);
            $this->assertCount(2, get_attached_media('image', $postId));
        } finally {
            $_POST = $savedPost;
            remove_filter('cocoon_dynamic_image_show_author', $hideAuthor);
            foreach (array_unique($attachments) as $id) {
                if ($id) {
                    wp_delete_attachment($id, true);
                }
            }
            foreach (array_unique($snsPaths) as $path) {
                wp_delete_file($path);
            }
        }
    }

    /**
     * 絵文字の除去後に空白だけが残る場合の画像生成とメディア登録の抑止
     */
    public function test_空白だけのタイトルは画像を生成しない(): void
    {
        $savedPost = $_POST;
        $path = wp_tempnam('eyecatch.png');
        add_filter('cocoon_dynamic_image_show_author', '__return_false');
        try {
            foreach (['😀 😁', '　', '😀　😁', '&nbsp;'] as $title) {
                $postId = $this->createPost(['post_title' => $title, 'post_content' => '本文', 'post_status' => 'publish']);
                $_POST['generate_featured_image_from_title'] = '1';
                $this->assertFalse(generate_dynamic_featured_image($postId));
                $this->assertFalse(generate_dynamic_image($postId, $path, 1280, 720));
                $this->assertEmpty(get_post_thumbnail_id($postId));
                $this->assertEmpty(get_attached_media('image', $postId));
            }
        } finally {
            $_POST = $savedPost;
            remove_filter('cocoon_dynamic_image_show_author', '__return_false');
            wp_delete_file($path);
        }
    }

    /**
     * タイトル全体または折り返し後の最終行が「0」の場合の描画確認
     */
    public function test_数字のゼロを空文字として扱わない(): void
    {
        $path = wp_tempnam('eyecatch.png');
        add_filter('cocoon_dynamic_image_show_author', '__return_false');
        try {
            foreach (['0', '😀 0 😀', str_repeat('日', 16) . '0'] as $index => $title) {
                $postId = $this->createPost(['post_title' => $title, 'post_content' => '本文', 'post_status' => 'publish']);
                $this->assertTrue(generate_dynamic_image($postId, $path, 1280, 720));
                [$top, $bottom] = $this->getContentBounds(imagecreatefrompng($path));
                if ($index === 2) {
                    // 1行目の全角16文字と2行目の「0」を合わせた高さの確認
                    $this->assertGreaterThan(90, $bottom - $top);
                } else {
                    $this->assertLessThan(90, $bottom - $top);
                }
            }
        } finally {
            remove_filter('cocoon_dynamic_image_show_author', '__return_false');
            wp_delete_file($path);
        }
    }

    /**
     * 長いタイトルの中央配置と投稿者欄まで広げた描画領域の確認
     */
    public function test_投稿者非表示で長いタイトルを上下中央に配置(): void
    {
        $postId = $this->createPost(['post_title' => str_repeat('日', 120), 'post_status' => 'publish']);
        $path = wp_tempnam('eyecatch.png');
        add_filter('cocoon_dynamic_image_show_author', '__return_false');
        try {
            foreach ([[1280, 720], [1200, 630]] as [$width, $height]) {
                $this->assertTrue(generate_dynamic_image($postId, $path, $width, $height));
                [$top, $bottom] = $this->getContentBounds(imagecreatefrompng($path));
                $this->assertGreaterThan(50, $top);
                $this->assertGreaterThan($height * 0.8, $bottom);
                $this->assertEqualsWithDelta($height / 2, ($top + $bottom) / 2, 4);
            }
        } finally {
            remove_filter('cocoon_dynamic_image_show_author', '__return_false');
            wp_delete_file($path);
        }
    }

    // 外枠を除いた画像内で白以外の画素がある最初と最後の行の取得
    private function getContentBounds(\GdImage $image): array
    {
        $rows = [];
        for ($y = 40; $y < imagesy($image) - 40; $y++) {
            for ($x = 100; $x < imagesx($image) - 100; $x += 3) {
                if (imagecolorat($image, $x, $y) !== 0xffffff) {
                    $rows[] = $y;
                    break;
                }
            }
        }
        $this->assertNotEmpty($rows);
        return [min($rows), max($rows)];
    }
}
