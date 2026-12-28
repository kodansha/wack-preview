<?php

namespace WackPreviewTest;

use ArgumentCountError;
use Mockery;
use WP_Mock;
use WP_Post;
use WackPreview\Constants;
use WackPreview\TokenManager;

/**
 * wack-preview.php で定義される公開関数のテスト
 */
final class PluginFunctionsTest extends WP_Mock\Tools\TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // プラグインファイルは、直接アクセス防止のためこれらの定数がないと終了する
        defined('ABSPATH') || define('ABSPATH', __DIR__);
        defined('WPINC') || define('WPINC', 'wp-includes');
        require_once dirname(__DIR__) . '/wack-preview.php';

        $mock = Mockery::mock('overload:' . Constants::class)->makePartial();
        $mock->shouldReceive('settingsConstant')
            ->andReturn(['preview_token' => ['secret_key' => 'test-secret-key-for-unit-tests-!!']]);
        WP_Mock::userFunction('get_option')->with('wack_preview_settings')->andReturn(false);
    }

    private function createPost(int $id): WP_Post
    {
        /** @var WP_Post&\Mockery\MockInterface $post */
        $post = Mockery::mock(WP_Post::class);
        $post->ID = $id;
        $post->post_name = 'same-slug';

        return $post;
    }

    // phpcs:ignore
    public function test_wack_preview_verify_token(): void
    {
        $post = $this->createPost(123);
        $token = (new TokenManager())->generateToken($post);

        $this->assertTrue(wack_preview_verify_token($token, $post));
        $this->assertFalse(wack_preview_verify_token($token, $this->createPost(456)));
        $this->assertFalse(wack_preview_verify_token('invalid', $post));
        $this->assertFalse(wack_preview_verify_token('', $post));
    }

    // phpcs:ignore
    public function test_wack_preview_verify_token_requires_post(): void
    {
        // 0.3.x 以前の 1 引数の呼び出しは、投稿を照合しないまま成功してはならない
        $this->expectException(ArgumentCountError::class);

        wack_preview_verify_token((new TokenManager())->generateToken($this->createPost(123)));
    }
}
