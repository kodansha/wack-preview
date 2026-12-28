<?php

namespace WackPreviewTest;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Mockery;
use WP_Mock;
use WP_Post;
use WackPreview\Constants;
use WackPreview\TokenManager;

final class TokenManagerTest extends WP_Mock\Tools\TestCase
{
    // HMAC-SHA256 には 32 バイト以上の鍵が必要なため、十分な長さを確保する
    private const TEST_SECRET_KEY = 'test-secret-key-for-unit-tests-!!';
    private const TEST_EXPIRY_TIME = 3600;

    /**
     * TokenManager 用の PluginSettings をモックするヘルパー
     */
    private function mockPluginSettings(string $secret_key = self::TEST_SECRET_KEY): void
    {
        $mock = Mockery::mock('overload:' . Constants::class)->makePartial();
        $mock->shouldReceive('settingsConstant')
            ->andReturn([
                'preview_token' => [
                    'secret_key' => $secret_key,
                    'expiry_time' => self::TEST_EXPIRY_TIME,
                ],
            ]);

        WP_Mock::userFunction('get_option')
            ->with('wack_preview_settings')
            ->andReturn([]);
    }

    /**
     * WP_Post インスタンスを作成するヘルパー
     */
    private function createPost(int $id, string $post_name = ''): WP_Post
    {
        /** @var WP_Post&\Mockery\MockInterface $post */
        $post = Mockery::mock(WP_Post::class);
        $post->ID = $id;
        $post->post_name = $post_name;

        return $post;
    }

    //==========================================================================
    // generateToken
    //==========================================================================

    // phpcs:ignore
    public function test_generateToken_always_uses_post_id_as_sub(): void
    {
        $this->mockPluginSettings();
        $manager = new TokenManager();

        // スラッグの有無にかかわらず、sub には投稿 ID が設定される
        foreach (['my-slug', ''] as $post_name) {
            $token = $manager->generateToken($this->createPost(123, $post_name));
            $decoded = JWT::decode($token, new Key(self::TEST_SECRET_KEY, 'HS256'));

            $this->assertSame(123, $decoded->sub);
            $this->assertSame('wack-preview', $decoded->iss);
        }
    }

    // phpcs:ignore
    public function test_generateToken_contains_expiry_time(): void
    {
        $this->mockPluginSettings();
        $post = $this->createPost(123);

        $before = time();
        $manager = new TokenManager();
        $token = $manager->generateToken($post);
        $after = time();

        $decoded = JWT::decode($token, new Key(self::TEST_SECRET_KEY, 'HS256'));

        // exp には現在時刻 + 有効期限が設定される
        $this->assertGreaterThanOrEqual($before + self::TEST_EXPIRY_TIME, $decoded->exp);
        $this->assertLessThanOrEqual($after + self::TEST_EXPIRY_TIME, $decoded->exp);
    }

    //==========================================================================
    // hasValidKey
    //==========================================================================

    // phpcs:ignore
    public function test_hasValidKey(): void
    {
        $expected = ['' => false, str_repeat('k', 31) => false, str_repeat('k', 32) => true];

        foreach ($expected as $key => $is_valid) {
            $this->mockPluginSettings($key);
            $this->assertSame($is_valid, (new TokenManager())->hasValidKey());
            Mockery::close();
        }
    }

    //==========================================================================
    // verifyToken
    //==========================================================================

    /**
     * 任意のペイロードで署名済みトークンを作成するヘルパー（null を指定したクレームは除外する）
     */
    private function createToken(array $claims = [], string $key = self::TEST_SECRET_KEY): string
    {
        $payload = array_merge([
            'sub' => 123,
            'iss' => 'wack-preview',
            'iat' => time(),
            'exp' => time() + 3600,
        ], $claims);

        // JWT::encode() は不正なクレームを拒否する場合があるため、直接署名する
        $claims_json = (string) json_encode(array_filter($payload, fn($value) => !is_null($value)));
        $signing_input = JWT::urlsafeB64Encode('{"typ":"JWT","alg":"HS256"}') . '.' . JWT::urlsafeB64Encode($claims_json);

        return $signing_input . '.' . JWT::urlsafeB64Encode(hash_hmac('sha256', $signing_input, $key, true));
    }

    // phpcs:ignore
    public function test_verifyToken_accepts_generated_token_only_for_the_same_post(): void
    {
        $this->mockPluginSettings();
        $manager = new TokenManager();
        $token = $manager->generateToken($this->createPost(123, 'same-slug'));

        $this->assertTrue($manager->verifyToken($token, $this->createPost(123, 'same-slug')));
        // スラッグが同じでも、別の投稿では無効
        $this->assertFalse($manager->verifyToken($token, $this->createPost(456, 'same-slug')));
    }

    // phpcs:ignore
    public function test_verifyToken_rejects_slug_subject(): void
    {
        $this->mockPluginSettings();
        $manager = new TokenManager();

        // 旧バージョンで発行された、sub がスラッグのトークンは無効（数字のみのスラッグも ID とはみなさない）
        foreach (['my-slug', '123'] as $slug) {
            $token = $this->createToken(['sub' => $slug]);
            $this->assertFalse($manager->verifyToken($token, $this->createPost(123, $slug)));
        }
    }

    // phpcs:ignore
    public function test_verifyToken_rejects_invalid_claims(): void
    {
        $this->mockPluginSettings();
        $manager = new TokenManager();
        $post = $this->createPost(123, '');

        $this->assertTrue($manager->verifyToken($this->createToken(), $post));

        $invalid_claims = [
            'expired' => ['iat' => time() - 7200, 'exp' => time() - 3600],
            'no exp' => ['exp' => null],
            'wrong iss' => ['iss' => 'someone-else'],
            'no iss' => ['iss' => null],
            'no sub' => ['sub' => null],
            'empty sub' => ['sub' => ''],
            'boolean sub' => ['sub' => true],
            'array sub' => ['sub' => [123]],
            'float sub' => ['sub' => 123.5],
            'other sub' => ['sub' => 456],
            'zero sub' => ['sub' => 0],
            'expires now' => ['iat' => time() - 3600, 'exp' => time()],
            'non-numeric exp' => ['exp' => 'never'],
            'issued in the future' => ['iat' => time() + 600],
            'not yet valid' => ['nbf' => time() + 600],
        ];

        foreach ($invalid_claims as $name => $claims) {
            $this->assertFalse($manager->verifyToken($this->createToken($claims), $post), $name);
        }
    }

    // phpcs:ignore
    public function test_verifyToken_rejects_wrong_key_and_malformed_tokens(): void
    {
        $this->mockPluginSettings();
        $manager = new TokenManager();
        $post = $this->createPost(123);
        // alg が文字列でない場合、JWT::decode() は Exception ではなく TypeError を投げる
        $invalid_alg = JWT::urlsafeB64Encode('{"alg":["HS256"]}') . '.' . JWT::urlsafeB64Encode('{"sub":123}') . '.x';

        $tokens = [
            $this->createToken([], 'wrong-secret-key-that-is-long-!!!'),
            '',
            '..',
            'this-is-not-a-valid-jwt',
            $invalid_alg,
        ];

        foreach ($tokens as $token) {
            $this->assertFalse($manager->verifyToken($token, $post));
        }
    }

    // phpcs:ignore
    public function test_verifyToken_rejects_tampered_payload(): void
    {
        $this->mockPluginSettings();
        [$header, , $signature] = explode('.', $this->createToken(['sub' => 456]));
        // 投稿 456 のトークンの署名を流用し、ペイロードだけ投稿 123 のものに差し替える
        $payload = explode('.', $this->createToken(['sub' => 123]))[1];

        $this->assertFalse((new TokenManager())->verifyToken("$header.$payload.$signature", $this->createPost(123)));
    }

    // phpcs:ignore
    public function test_verifyToken_rejects_other_algorithms(): void
    {
        // HS512 でも署名できるよう、64 バイトの鍵を使う
        $key = str_repeat('k', 64);
        $this->mockPluginSettings($key);
        $manager = new TokenManager();
        $post = $this->createPost(123);
        $payload = ['sub' => 123, 'iss' => 'wack-preview', 'iat' => time(), 'exp' => time() + 3600];

        $this->assertTrue($manager->verifyToken(JWT::encode($payload, $key, 'HS256'), $post));

        // 鍵が正しくても、HS256 以外で署名されたトークンは無効
        $this->assertFalse($manager->verifyToken(JWT::encode($payload, $key, 'HS512'), $post));

        // 署名なし (alg: none) のトークンは無効
        $header = JWT::urlsafeB64Encode('{"typ":"JWT","alg":"none"}');
        $body = JWT::urlsafeB64Encode((string) json_encode($payload));
        $this->assertFalse($manager->verifyToken("$header.$body.", $post));
    }

    // phpcs:ignore
    public function test_verifyToken_returns_false_without_valid_key(): void
    {
        foreach (['', str_repeat('k', 31)] as $key) {
            $this->mockPluginSettings($key);
            $this->assertFalse((new TokenManager())->verifyToken($this->createToken(), $this->createPost(123)));
            Mockery::close();
        }
    }
}
