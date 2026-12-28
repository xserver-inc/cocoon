<?php
namespace Cocoon\Tests\Unit;

use Brain\Monkey\Functions;
use Cocoon\Tests\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

// 稼働中のJetpackを使わずに統計機能の有効・無効を切り替えるための代役
final class JetpackPvStub
{
    public static bool $active = false;

    public static function is_module_active($module): bool
    {
        return $module === 'stats' && self::$active;
    }
}

// Jetpackのクラスと関数を他のテストに残さないための別プロセス実行
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class JetpackPvTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('DEBUG_MODE')) define('DEBUG_MODE', false);
        $GLOBALS['wpdb'] = (object) ['prefix' => 'wp_'];
        $GLOBALS['test_theme_mods'] = [];
        Functions\when('set_theme_mod')->alias(static function ($key, $value) {
            $GLOBALS['test_theme_mods'][$key] = $value;
        });
        require_once dirname(__DIR__, 2) . '/lib/page-settings/admin-funcs.php';
        require_once dirname(__DIR__, 2) . '/lib/page-access/access-func.php';
    }

    private function save(array $fields): void
    {
        $_POST = $fields;
        require dirname(__DIR__, 2) . '/lib/page-settings/admin-posts.php';
    }

    /** 統計停止中の設定維持と、利用可能な取得元だけへの切り替えの確認 */
    public function test保存済みのJetpackを未送信時に保持し無効な新規選択を拒否する(): void
    {
        set_theme_mod(OP_ADMIN_PANEL_PV_TYPE, 'jetpack');
        $this->save([]);
        $this->assertSame('jetpack', get_admin_panel_pv_type());
        $this->assertSame('―', cocoon_format_pv(get_all_pv(42)));

        $this->save([OP_ADMIN_PANEL_PV_TYPE => THEME_NAME]);
        $this->assertSame(THEME_NAME, get_admin_panel_pv_type());
        foreach (['jetpack', 'unknown', ['jetpack']] as $invalid) {
            $this->save([OP_ADMIN_PANEL_PV_TYPE => $invalid]);
            $this->assertSame(THEME_NAME, get_theme_mod(OP_ADMIN_PANEL_PV_TYPE));
        }
    }

    /** Jetpackの稼働状態に応じた保存と各期間のPV取得の確認 */
    public function test統計機能と取得関数が揃った場合だけJetpackを選択できる(): void
    {
        class_alias(JetpackPvStub::class, 'Jetpack');
        JetpackPvStub::$active = true;
        $this->assertFalse(cocoon_can_get_jetpack_pv());
        Functions\when('stats_get_csv')->alias(static function ($report, $args) {
            return [['views' => [1 => '0', 7 => '5', 30 => 18, -1 => 54][$args['days']]]];
        });
        $this->save([OP_ADMIN_PANEL_PV_TYPE => 'jetpack']);
        $this->assertSame('jetpack', get_admin_panel_pv_type());
        $this->assertSame('0', cocoon_format_pv(get_todays_pv(42)));
        $this->assertSame(5, get_last_7days_pv(42));
        $this->assertSame(18, get_last_30days_pv(42));
        $this->assertSame(54, get_all_pv(42));
        JetpackPvStub::$active = false;
        $this->assertFalse(cocoon_can_get_jetpack_pv());
        $this->assertSame('―', cocoon_format_pv(get_all_pv(42)));
    }

    /** 不正な集計値や別の記事のPVを表示しないための応答の確認 */
    public function test統計の応答に有効なPVがない場合は取得不可になる(): void
    {
        class_alias(JetpackPvStub::class, 'Jetpack');
        JetpackPvStub::$active = true;
        $response = null;
        Functions\when('stats_get_csv')->alias(static function () use (&$response) {
            return $response;
        });
        $invalid = [false, new \WP_Error('error'), [], [null], [[]], [['post_id' => 43, 'views' => '81']]];
        foreach ([-1, 'error', null, true, [], '0.4', '1e2', '1e999', "0\0", (string) PHP_INT_MAX . '0', INF, NAN] as $views) {
            $invalid[] = [['views' => $views]];
        }
        foreach ($invalid as $response) {
            $this->assertFalse(get_all_jetpack_access_count(42), var_export($response, true));
        }
        foreach (['0', 0, '000', '012', "15\r", PHP_INT_MAX, (string) PHP_INT_MAX] as $views) {
            $response = [['post_id' => '42', 'views' => $views]];
            $this->assertSame((int) $views, get_all_jetpack_access_count(42));
        }
    }

    /** 表示中の記事への誤った読み替えと、不要な統計リクエストの防止 */
    public function test不正な投稿IDではPVを取得しない(): void
    {
        class_alias(JetpackPvStub::class, 'Jetpack');
        JetpackPvStub::$active = true;
        $GLOBALS['post'] = (object) ['ID' => 42, 'post_type' => 'post'];
        $requested = [];
        Functions\when('stats_get_csv')->alias(static function ($report, $args) use (&$requested) {
            $requested[] = $args['post_id'];
            return [['views' => 8]];
        });
        foreach ([0, '0', '', false, true, -1, '12x', '1e2', 1.5, [2], new \stdClass()] as $id) {
            $this->assertFalse(get_all_jetpack_access_count($id));
            $this->assertFalse(get_all_access_count($id));
        }
        $this->assertSame(8, get_all_jetpack_access_count());
        $this->assertSame(8, get_all_jetpack_access_count('15'));
        $this->assertSame([42, 15], $requested);
    }

    /** PVの表記での整数以外の値と0件との区別 */
    public function testPVの表示で異常な数値をゼロに変換しない(): void
    {
        foreach ([false, null, -1, '0.01', '0e2', INF, '92233720368547758080'] as $value) {
            $this->assertSame('―', cocoon_format_pv($value));
        }
        $this->assertSame('0', cocoon_format_pv('0'));
        $this->assertSame('7', cocoon_format_pv(7));
    }

    /** 集計に失敗したサイトと正常な別サイトで同じ投稿IDを使った場合の区別 */
    public function test取得失敗を再照会せずサイトを切り替えても別のPVを表示できる(): void
    {
        Functions\when('get_post_type')->justReturn('post');
        $GLOBALS['wpdb'] = $db = new class {
            public string $prefix = 'wp_';
            public string $last_error = 'query failed';
            public array $queries = [];
            public array $tableChecks = [];

            public function prepare($query, $args)
            {
                return $query;
            }

            public function get_results($query, $output)
            {
                $this->queries[] = $query;
                if ($this->last_error !== '') return [];
                return [['post_id' => '42', 'pv0' => '0', 'pv1' => '2', 'pv2' => '5', 'pv3' => '9']];
            }

            public function get_var($query)
            {
                // 表の存在確認と、失敗させる集計クエリの分離
                if (str_starts_with($query, 'SELECT 1 FROM information_schema.TABLES')) {
                    $this->tableChecks[] = $this->prefix;
                    return '1';
                }
                $this->queries[] = $query;
                return null;
            }
        };
        $this->assertFalse(get_all_pv(42));
        prime_several_access_count_cache([42], 'post');
        $this->assertFalse(get_todays_pv(42));
        $this->assertFalse(get_all_pv(42));
        prime_several_access_count_cache([42], 'post');
        $this->assertCount(2, $db->queries);

        // 別サイトに切り替えた場合の集計テーブルとキャッシュの分離
        $db->prefix = 'wp_2_';
        $db->last_error = '';
        prime_several_access_count_cache([42, 43], 'post');
        $this->assertSame(0, get_todays_pv(42));
        $this->assertSame(9, get_all_pv(42));
        $this->assertSame(0, get_all_pv(43));
        $this->assertCount(3, $db->queries);
        $this->assertStringContainsString('wp_2_' . THEME_NAME . '_accesses', $db->queries[2]);
        $db->prefix = 'wp_';
        $this->assertFalse(get_all_pv(42));
        $this->assertSame(['wp_', 'wp_2_'], $db->tableChecks);
    }
}
