<?php

namespace WackPreviewTest;

use Mockery;
use WP_Mock;
use WackPreview\AdminMenu;
use WackPreview\Constants;

final class AdminMenuTest extends WP_Mock\Tools\TestCase
{
    private const XSS = '"><script>alert(1)</script>';

    /** @var string[] */
    private array $errors = [];

    private function mockWordPress(mixed $option): void
    {
        $mock = Mockery::mock('overload:' . Constants::class)->makePartial();
        $mock->shouldReceive('settingsConstant')->andReturn([]);

        WP_Mock::userFunction('get_option')->with('wack_preview_settings')->andReturn($option);
        WP_Mock::userFunction('esc_url_raw')->andReturnArg(0);
        WP_Mock::userFunction('wp_strip_all_tags')->andReturnUsing('strip_tags');
        WP_Mock::userFunction('add_settings_error')->andReturnUsing(function ($setting, $code, $message) {
            $this->errors[] = $message;
        });
    }

    // phpcs:ignore
    public function test_fields_are_escaped(): void
    {
        $this->mockWordPress([
            'frontend_base_url' => self::XSS,
            'preview_token' => ['secret_key' => self::XSS, 'expiry_time' => self::XSS],
            'path_mappings' => ['post' => ['publish' => self::XSS, 'preview' => self::XSS]],
        ]);

        $escape = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES);
        WP_Mock::userFunction('esc_attr')->andReturnUsing($escape);
        WP_Mock::userFunction('esc_html')->andReturnUsing($escape);
        WP_Mock::userFunction('get_post_types')->andReturn([(object) ['name' => 'post', 'label' => self::XSS]]);
        foreach (['add_submenu_page', 'remove_submenu_page', 'register_setting', 'add_settings_section'] as $function) {
            WP_Mock::userFunction($function);
        }

        $output = '';
        $count = 0;
        WP_Mock::userFunction('add_settings_field')->andReturnUsing(
            function ($id, $title, $callback) use (&$output, &$count) {
                ob_start();
                $callback();
                $output .= $title . ob_get_clean();
                $count++;
            },
        );

        (new AdminMenu())->addAdminSubMenuPage();

        $this->assertSame(6, $count);
        $this->assertStringNotContainsString('<script>', $output);
        // 5 values and 2 labels
        $this->assertSame(7, substr_count($output, '&quot;&gt;&lt;script&gt;'));
    }

    // phpcs:ignore
    public function test_optionsSanitizeCallback_valid(): void
    {
        $this->mockWordPress(false);

        $result = (new AdminMenu())->optionsSanitizeCallback([
            'frontend_base_url' => 'https://frontend.example.com',
            'preview_token' => ['secret_key' => '', 'expiry_time' => '3600'],
            'path_mappings' => [
                'post' => ['publish' => ' /%E8%A8%98/%id%<script> ', 'preview' => '/p?slug=%slug%&a=1'],
                'broken' => 'not-an-array',
            ],
        ]);

        $this->assertSame([], $this->errors);
        $this->assertSame(3600, $result['preview_token']['expiry_time']);
        $this->assertSame([
            'post' => ['publish' => '/%E8%A8%98/%id%', 'preview' => '/p?slug=%slug%&a=1'],
            'broken' => [],
        ], $result['path_mappings']);
    }

    // phpcs:ignore
    public function test_optionsSanitizeCallback_rejects_short_secret_key(): void
    {
        $current = ['frontend_base_url' => 'https://current.example.com'];
        $this->mockWordPress($current);

        $result = (new AdminMenu())->optionsSanitizeCallback(['preview_token' => ['secret_key' => str_repeat('k', 31)]]);

        $this->assertSame($current, $result);
        $this->assertStringContainsString('at least 32 bytes', $this->errors[0]);
    }
}
