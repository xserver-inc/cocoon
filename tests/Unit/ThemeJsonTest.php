<?php
/**
 * theme.jsonの構文と寸法サポート設定のテスト
 */

namespace Cocoon\Tests\Unit;

use Cocoon\Tests\TestCase;

class ThemeJsonTest extends TestCase
{
    /**
     * theme.jsonのdimensions設定における最小の高さと最小幅の有効化検証
     */
    public function testDimensionsSettingsEnableMinHeightAndMinWidth(): void
    {
        // テーマ直下のtheme.jsonの読み込みとデコード
        $themeJsonPath = dirname(__DIR__, 2) . '/theme.json';
        $this->assertFileExists($themeJsonPath);

        $rawJson = file_get_contents($themeJsonPath);
        $this->assertIsString($rawJson);

        $decoded = json_decode($rawJson, true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error(), json_last_error_msg());
        $this->assertIsArray($decoded);

        // 寸法パネルの最小高さと最小幅サポートの有効化確認
        $dimensions = $decoded['settings']['dimensions'] ?? null;
        $this->assertIsArray($dimensions);
        $this->assertTrue($dimensions['minHeight'] ?? null);
        $this->assertTrue($dimensions['minWidth'] ?? null);
    }
}
