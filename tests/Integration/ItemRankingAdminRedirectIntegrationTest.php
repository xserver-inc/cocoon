<?php
/**
 * ランキング商品操作後の編集画面への転送
 */
namespace Cocoon\Tests\Integration;

final class ItemRankingAdminRedirectIntegrationTest extends IntegrationTestCase
{
    private const FIRST = ['name' => '商品A', 'description' => '説明A'];
    private const SECOND = ['name' => '商品B', 'description' => '説明B'];
    private int $id = 0;
    private int $originalUser;

    protected function setUp(): void
    {
        parent::setUp();
        global $wpdb;
        $this->originalUser = get_current_user_id();
        $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        $this->assertNotEmpty($admins);
        wp_set_current_user((int) $admins[0]);
        if (!is_item_rankings_table_exist()) {
            create_item_rankings_table();
        }
        $this->assertNotFalse(insert_item_ranking_record(wp_slash([
            'title' => '転送確認', 'count' => 2, 'visible' => '1',
            'item_ranking' => [1 => self::FIRST, 2 => self::SECOND],
        ])));
        $this->id = (int) $wpdb->insert_id;
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            delete_item_ranking($this->id);
        }
        if (isset($this->originalUser)) {
            wp_set_current_user($this->originalUser);
        }
        parent::tearDown();
    }

    private function itemLink(?int $to): array
    {
        $source = cocoon_ranking_backport_source($this->id);
        return [
            'page' => 'theme-ranking',
            'id' => (string) $this->id,
            '_wpnonce' => wp_create_nonce(cocoon_ranking_backport_action($source, 1, $to)),
        ] + ($to === null
            ? ['action' => 'item_delete', 'del_no' => '1', 'conf_no' => '1']
            : ['action' => 'move', 'from' => '1', 'to' => (string) $to]);
    }

    private function request(array $query, string $method = 'GET'): array
    {
        $originalGet = $_GET;
        $originalServer = $_SERVER;
        $_GET = $query;
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?' . http_build_query($query);

        // テストの途中終了を防ぐ転送先と応答コードの記録用フィルター
        $redirects = [];
        $capture = static function ($url, $status) use (&$redirects) {
            $redirects[] = [$url, $status];
            return false;
        };
        add_filter('wp_redirect', $capture, 10, 2);
        try {
            cocoon_ranking_handle_item_action();
            return $redirects;
        } finally {
            remove_filter('wp_redirect', $capture);
            $_GET = $originalGet;
            $_SERVER = $originalServer;
        }
    }

    /** 商品の移動・削除後に操作情報を残さない編集画面への一度だけの転送 */
    public function test_移動と削除の成功後に同じランキングの編集画面へ戻る(): void
    {
        $edit = admin_url('admin.php?page=theme-ranking&action=edit&id=' . $this->id);
        $move = $this->itemLink(2);
        $staleDelete = $this->itemLink(null);
        $this->assertSame([[$edit, 302]], $this->request($move));
        $this->assertSame([1 => self::SECOND, 2 => self::FIRST], get_item_ranking($this->id)->item_ranking);

        // 並べ替え前のリンクの再送による別商品の削除防止
        $this->assertSame([], $this->request($staleDelete));
        $this->assertSame([], $this->request($move));
        $this->assertSame([[$edit, 302]], $this->request($this->itemLink(null)));
        $this->assertSame([1 => self::FIRST], get_item_ranking($this->id)->item_ranking);
    }

    /** 不正なリンクや通常の保存時の誤操作と転送の防止 */
    public function test_確認情報が不一致の操作とフォーム送信では商品を変更しない(): void
    {
        $delete = $this->itemLink(null);
        $move = $this->itemLink(2);
        $this->assertSame([], $this->request($delete, 'POST'));
        $this->assertSame([], $this->request(['conf_no' => '2'] + $delete));
        $this->assertSame([], $this->request(['_wpnonce' => ''] + $delete));
        $this->assertSame([], $this->request(['id' => $this->id . 'x'] + $move));
        $this->assertSame([], $this->request(['to' => ['2']] + $move));
        $this->assertSame([], $this->request(['action' => 'edit'] + $move));
        wp_set_current_user(0);
        $this->assertSame([], $this->request($move));
        $this->assertSame([1 => self::FIRST, 2 => self::SECOND], get_item_ranking($this->id)->item_ranking);
    }
}
