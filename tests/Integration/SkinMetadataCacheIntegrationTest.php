<?php
/**
 * スキン一覧用の解析キャッシュとファイル変更の反映の検証
 */
namespace Cocoon\Tests\Integration;

class SkinMetadataCacheIntegrationTest extends IntegrationTestCase
{
    private const CACHE_KEY = 'cocoon_skin_metadata_v1';

    /**
     * 追加・削除・置き換えの反映と未変更スキンのキャッシュ再利用の検証
     */
    public function testReusesMetadataAndRefreshesChangedSkins(): void
    {
        $root = ABSPATH . 'cocoon-test-skins-' . uniqid();
        $paths = [];
        foreach (['first', 'retained', 'retired', 'added'] as $name) {
            $paths[$name] = $root . '/skins/' . $name . '/style.css';
        }
        $replacement = dirname($paths['first']) . '/replacement.css';
        $parentDirectory = static fn() => $root;
        $childDirectory = static fn() => $root . '/child';
        $translateLabel = static function ($translated, $text) {
            return $text === 'Fixture label' ? 'Localized fixture label' : $translated;
        };
        add_filter('get_cocoon_template_directory', $parentDirectory);
        add_filter('get_cocoon_stylesheet_directory', $childDirectory);
        delete_transient(self::CACHE_KEY);

        try {
            $this->writeStylesheet($paths['first'], 'First skin', 'Before edit');
            $this->writeStylesheet($paths['retained'], 'Retained skin', 'Real description');
            $this->writeStylesheet($paths['retired'], 'Retired skin', 'Old skin');
            // 直近の更新を除外する秒単位の判定に合わせた待機
            sleep(1);

            $firstUrl = local_to_url($paths['first']);
            $retainedUrl = local_to_url($paths['retained']);
            $retiredUrl = local_to_url($paths['retired']);
            $initial = array_column(get_skin_infos(), null, 'file_url');
            $this->assertCount(3, $initial);
            $this->assertSame('Before edit', $initial[$firstUrl]['description']);
            $this->assertSame('Fixture label', $initial[$retainedUrl]['skin_label']);

            // CSSの説明文と異なるテスト値によるキャッシュ再利用の確認
            $cache = get_transient(self::CACHE_KEY);
            $this->assertSame('Before edit', $cache[$paths['first']]['metadata']['description']);
            $cache[$paths['retained']]['metadata']['description'] = 'Cached description';
            set_transient(self::CACHE_KEY, $cache, DAY_IN_SECONDS);
            add_filter('gettext_' . THEME_NAME, $translateLabel, 10, 2);
            $warm = array_column(get_skin_infos(), null, 'file_url');
            $this->assertSame('Cached description', $warm[$retainedUrl]['description']);
            $this->assertSame('Localized fixture label', $warm[$retainedUrl]['skin_label']);

            // ファイルサイズと更新時刻を維持したstyle.cssの置き換え
            $this->writeStylesheet($replacement, 'Newer skin', 'Latest edit');
            $this->assertSame(filesize($paths['first']), filesize($replacement));
            $mtime = filemtime($paths['first']);
            $this->assertNotFalse($mtime);
            $this->assertTrue(touch($replacement, $mtime));
            $this->assertTrue(rename($replacement, $paths['first']));
            $this->assertTrue(unlink($paths['retired']));
            $this->assertTrue(rmdir(dirname($paths['retired'])));
            $this->writeStylesheet($paths['added'], 'Added skin', 'New skin');

            $updated = array_column(get_skin_infos(), null, 'file_url');
            $this->assertCount(3, $updated);
            $this->assertSame('Newer skin', $updated[$firstUrl]['skin_name']);
            $this->assertSame('Latest edit', $updated[$firstUrl]['description']);
            $this->assertSame('Added skin', $updated[local_to_url($paths['added'])]['skin_name']);
            $this->assertSame('Cached description', $updated[$retainedUrl]['description']);
            $this->assertArrayNotHasKey($retiredUrl, $updated);
            $this->assertArrayNotHasKey($paths['retired'], get_transient(self::CACHE_KEY));
        } finally {
            remove_filter('get_cocoon_template_directory', $parentDirectory);
            remove_filter('get_cocoon_stylesheet_directory', $childDirectory);
            remove_filter('gettext_' . THEME_NAME, $translateLabel, 10);
            delete_transient(self::CACHE_KEY);
            if (is_file($replacement)) {
                unlink($replacement);
            }
            foreach ($paths as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
                if (is_dir(dirname($path))) {
                    rmdir(dirname($path));
                }
            }
            if (is_dir($root . '/skins')) {
                rmdir($root . '/skins');
            }
            if (is_dir($root)) {
                rmdir($root);
            }
        }
    }

    /**
     * 未来の更新時刻を持つファイルでも解析結果を再利用することの検証
     */
    public function testCachesStylesheetWithFutureModificationTime(): void
    {
        $this->withCacheFixture(function (string $path): void {
            $this->assertTrue(touch($path, time() + HOUR_IN_SECONDS));
            sleep(1);
            $this->assertCount(1, get_skin_infos());
            $cache = get_transient(self::CACHE_KEY);
            $this->assertIsArray($cache);
            $this->assertSame('Real description', $cache[$path]['metadata']['description']);
        });
    }

    /**
     * 壊れたキャッシュを読み直し、一覧を復元することの検証
     */
    public function testRepairsInvalidMetadataEntry(): void
    {
        $this->withCacheFixture(function (string $path): void {
            sleep(1);
            get_skin_infos();
            $cache = get_transient(self::CACHE_KEY);
            $this->assertIsArray($cache);
            $entry = $cache[$path];
            foreach ([(object) $entry, ['signature' => $entry['signature'], 'metadata' => ['skin_name' => 'Incomplete']]] as $invalid) {
                set_transient(self::CACHE_KEY, [$path => $invalid], DAY_IN_SECONDS);
                $skins = get_skin_infos();
                $this->assertSame('Real skin', $skins[0]['skin_name']);
                $this->assertSame($entry, get_transient(self::CACHE_KEY)[$path]);
            }
        });
    }

    /**
     * 表示するテーマを切り替えても未変更のスキン情報を再利用することの検証
     */
    public function testPreservesMetadataForTemporarilyHiddenThemeSkins(): void
    {
        global $wp_stylesheet_path, $wp_template_path;
        $originalStylesheetPath = $wp_stylesheet_path;
        $originalTemplatePath = $wp_template_path;
        $this->withCacheFixture(function (string $parentPath, string $root) use (&$wp_stylesheet_path, &$wp_template_path, $originalStylesheetPath, $originalTemplatePath): void {
            $childRoot = $root . '/child';
            $childPath = $childRoot . '/skins/one/style.css';
            $childDirectory = static fn() => $childRoot;
            $childUrl = static fn() => local_to_url($childRoot);
            $scope = 'all';
            $scopeFilter = static function () use (&$scope) {
                return $scope;
            };
            $wp_template_path = $root;
            $wp_stylesheet_path = $childRoot;
            add_filter('get_cocoon_stylesheet_directory', $childDirectory, 20);
            add_filter('get_cocoon_stylesheet_directory_uri', $childUrl);
            add_filter('theme_mod_' . OP_INCLUDE_SKIN_TYPE, $scopeFilter);

            try {
                $this->writeStylesheet($childPath, 'Child skin', 'Child description');
                sleep(1);
                $this->assertCount(2, get_skin_infos());
                $cache = get_transient(self::CACHE_KEY);
                $cache[$parentPath]['metadata']['description'] = 'Cached parent';
                $cache[$childPath]['metadata']['description'] = 'Cached child';
                set_transient(self::CACHE_KEY, $cache, DAY_IN_SECONDS);

                $scope = 'parent_only';
                $parentSkins = get_skin_infos();
                $this->assertCount(1, $parentSkins);
                $this->assertSame('Cached parent', $parentSkins[0]['description']);
                $scope = 'child_only';
                $childSkins = get_skin_infos();
                $this->assertCount(1, $childSkins);
                $this->assertSame('[Child]Child skin', $childSkins[0]['skin_name']);
                $this->assertSame('Cached child', $childSkins[0]['description']);
                $scope = 'all';
                $all = array_column(get_skin_infos(), 'description', 'file_url');
                $this->assertSame('Cached parent', $all[local_to_url($parentPath)]);
                $this->assertSame('Cached child', $all[local_to_url($childPath)]);
            } finally {
                remove_filter('get_cocoon_stylesheet_directory', $childDirectory, 20);
                remove_filter('get_cocoon_stylesheet_directory_uri', $childUrl);
                remove_filter('theme_mod_' . OP_INCLUDE_SKIN_TYPE, $scopeFilter);
                $wp_stylesheet_path = $originalStylesheetPath;
                $wp_template_path = $originalTemplatePath;
                $this->removeFixtureStylesheet($childPath);
                if (is_dir($childRoot . '/skins')) {
                    rmdir($childRoot . '/skins');
                    rmdir($childRoot);
                }
            }
        });
    }

    private function withCacheFixture(callable $check): void
    {
        $root = ABSPATH . 'cocoon-test-skin-cache-' . uniqid();
        $path = $root . '/skins/one/style.css';
        $parentDirectory = static fn() => $root;
        $childDirectory = static fn() => $root . '/child';
        add_filter('get_cocoon_template_directory', $parentDirectory);
        add_filter('get_cocoon_stylesheet_directory', $childDirectory);
        delete_transient(self::CACHE_KEY);

        try {
            $this->writeStylesheet($path, 'Real skin', 'Real description');
            $check($path, $root);
        } finally {
            remove_filter('get_cocoon_template_directory', $parentDirectory);
            remove_filter('get_cocoon_stylesheet_directory', $childDirectory);
            delete_transient(self::CACHE_KEY);
            $this->removeFixtureStylesheet($path);
            if (is_dir($root . '/skins')) {
                rmdir($root . '/skins');
                rmdir($root);
            }
        }
    }

    private function removeFixtureStylesheet(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
        if (is_dir(dirname($path))) {
            rmdir(dirname($path));
        }
    }

    private function writeStylesheet(string $path, string $name, string $description): void
    {
        $this->assertTrue(wp_mkdir_p(dirname($path)));
        $css = "/*\n Skin Name: $name\n Description: $description\n Skin Label: Fixture label\n*/\n";
        $this->assertSame(strlen($css), file_put_contents($path, $css));
    }
}
