<?php

namespace WackPreview;

/**
 * Class AdminMenu
 *
 * @package WackPreview
 */
final class AdminMenu
{
    /**
     * Initialize the settings page
     */
    public function init(): void
    {
        add_action('admin_menu', [$this, 'addAdminMenuPage']);
        add_action('admin_menu', [$this, 'addAdminSubMenuPage']);
    }

    /**
     * Add the settings page to the WordPress admin menu
     */
    public function addAdminMenuPage(): void
    {
        global $menu;

        // Check if the menu already exists
        $menu_slug = 'wack-stack-settings';
        $menu_exists = false;

        foreach ($menu as $item) {
            if ($item[2] == $menu_slug) {
                $menu_exists = true;
                break;
            }
        }

        // Add the menu if it doesn't exist
        if (!$menu_exists) {
            add_menu_page(
                'WACK Stack Settings',
                'WACK Stack',
                'manage_options',
                $menu_slug,
                function () {
                    ?>
                    <div class="wrap">
                        <h1>WACK Stack Settings</h1>
                        <p>The settings pages for plugins belonging to the WACK Stack ecosystem.</p>
                    </div>
                    <?php
                },
                'dashicons-superhero-alt',
            );
        }
    }

    public function addAdminSubMenuPage(): void
    {
        add_submenu_page(
            'wack-stack-settings',
            'WACK Preview Settings',
            'WACK Preview',
            'manage_options',
            'wack-preview-settings',
            function () {
                ?>
                <div class="wrap">
                    <?php settings_errors(); ?>
                    <form action='options.php' method='post'>
                        <h1>WACK Preview Settings</h1>
                        <?php
                        settings_fields('wack-preview-settings');
                do_settings_sections('wack-preview-settings-page');
                submit_button();
                ?>
                    </form>
                </div>
                <?php
            },
        );

        register_setting(
            'wack-preview-settings',
            'wack_preview_settings',
            ['sanitize_callback' => [$this, 'optionsSanitizeCallback']],
        );

        //----------------------------------------------------------------------
        // Frontend Base URL Section
        //----------------------------------------------------------------------
        add_settings_section(
            'wack-preview-settings-frontend-url-section',
            'Frontend URL',
            '__return_null',
            'wack-preview-settings-page',
        );

        // Frontend Base URL Field
        add_settings_field(
            'frontend_base_url',
            'Frontend Base URL',
            function () {
                $settings_option = get_option('wack_preview_settings');
                $frontend_base_url = $settings_option['frontend_base_url'] ?? '';
                ?>
                <input type="text" name="wack_preview_settings[frontend_base_url]" value="<?php echo esc_attr($frontend_base_url); ?>">
                <p>Enter the base URL of your frontend to preview posts (e.g. <code>https://frontend.example.com</code>).</p>
                <?php
            },
            'wack-preview-settings-page',
            'wack-preview-settings-frontend-url-section',
        );

        //----------------------------------------------------------------------
        // Preview Token Section
        //----------------------------------------------------------------------
        add_settings_section(
            'wack-preview-settings-token-section',
            'Preview Token',
            '__return_null',
            'wack-preview-settings-page',
        );

        // Secret Key Field
        add_settings_field(
            'secret_key',
            'Secret Key',
            function () {
                // TODO: Currently, only the secret_key field has special display when defined in the WACK_PREVIEW_SETTINGS constant.
                // However, in reality, other fields should also prioritize the constant definition when they're defined there,
                // and their display should be switched accordingly.
                // We plan to address this in a future update.
                $settings_option = get_option('wack_preview_settings');
                $secret_key = $settings_option['preview_token']['secret_key'] ?? '';
                $constant_settings = Constants::settingsConstant();
                $is_secret_key_defined = isset($constant_settings['preview_token']['secret_key']);

                if ($is_secret_key_defined) {
                    ?>
                    <input type="text" disabled value="********">
                    <p>The secret key used to sign the preview token. Please keep this key secret.</p>
                    <p class="description">The secret key is defined in the WACK_PREVIEW_SETTINGS constant. To change it, modify your configuration file.</p>
                    <?php
                } else {
                    ?>
                    <input type="text" name="wack_preview_settings[preview_token][secret_key]" value="<?php echo esc_attr($secret_key); ?>">
                    <p>The secret key used to sign the preview token. Please keep this key secret.</p>
                    <p class="description">At least <?php echo (int) TokenManager::MIN_KEY_LENGTH; ?> bytes are required. Preview links are not rewritten until a valid key is set.</p>
                    <?php
                }
            },
            'wack-preview-settings-page',
            'wack-preview-settings-token-section',
        );

        // Expiry Time Field
        add_settings_field(
            'expiry_time',
            'Expiry Time (seconds)',
            function () {
                $settings_option = get_option('wack_preview_settings');
                $expiry_time = $settings_option['preview_token']['expiry_time'] ?? '';
                ?>
                <input type="text" id="expiry_time" name="wack_preview_settings[preview_token][expiry_time]" value="<?php echo esc_attr($expiry_time); ?>">
                <p>The expiry time of the preview token in seconds (e.g. <code>3600</code>). Changing this expiry time will not affect preview tokens that have already been issued.</p>
                <?php
            },
            'wack-preview-settings-page',
            'wack-preview-settings-token-section',
        );

        //----------------------------------------------------------------------
        // Path Mappings Section
        //----------------------------------------------------------------------
        add_settings_section(
            'wack-preview-settings-mappings-section',
            'Path Mappings',
            function () {
                echo '<p>Enter the page paths for published content and preview content on the frontend. You can use two template strings in the paths:</p>';
                echo '<ul>';
                echo '<li><code>%id%</code> - Will be replaced with the actual post ID</li>';
                echo '<li><code>%slug%</code> - Will be replaced with the actual post slug</li>';
                echo '</ul>';
                echo '<p>"Published" and "Preview" paths can be configured independently for each post type. If "Preview" is left blank but "Published" is set, preview links will be rewritten using the "Published" path (with the preview token appended as a query parameter) instead of falling back to WordPress\'s default preview link.</p>';
            },
            'wack-preview-settings-page',
        );

        // Generate Path Mappings Field
        $post_types = Utility::getPostTypes();

        foreach ($post_types as $post_type) {
            add_settings_field(
                'path_mappings_publish_' . $post_type->name,
                esc_html($post_type->label) . ' (Published)',
                function () use ($post_type) {
                    $settings_option = get_option('wack_preview_settings');
                    $path_mappings = $settings_option['path_mappings'] ?? [];
                    $path_mapping = $path_mappings[$post_type->name] ?? [];
                    $path_mapping_publish = $path_mapping['publish'] ?? '';
                    ?>
                    <input type="text" name="wack_preview_settings[path_mappings][<?php echo esc_attr($post_type->name); ?>][publish]" value="<?php echo esc_attr($path_mapping_publish); ?>">
                    <?php
                },
                'wack-preview-settings-page',
                'wack-preview-settings-mappings-section',
            );

            add_settings_field(
                'path_mappings_preview_' . $post_type->name,
                esc_html($post_type->label) . ' (Preview)',
                function () use ($post_type) {
                    $settings_option = get_option('wack_preview_settings');
                    $path_mappings = $settings_option['path_mappings'] ?? [];
                    $path_mapping = $path_mappings[$post_type->name] ?? [];
                    $path_mapping_preview = $path_mapping['preview'] ?? '';
                    ?>
                    <input type="text" name="wack_preview_settings[path_mappings][<?php echo esc_attr($post_type->name); ?>][preview]" value="<?php echo esc_attr($path_mapping_preview); ?>">
                    <?php
                },
                'wack-preview-settings-page',
                'wack-preview-settings-mappings-section',
            );
        }

        //----------------------------------------------------------------------
        // Advanced Settings Section
        //----------------------------------------------------------------------
        add_settings_section(
            'wack-preview-settings-advanced-section',
            'Advanced Settings',
            '__return_null',
            'wack-preview-settings-page',
        );

        // Disable Permalink Rewrite Field
        add_settings_field(
            'disable_permalink_rewrite',
            'Disable Permalink Rewrite',
            function () {
                $settings_option = get_option('wack_preview_settings');
                $disable_permalink_rewrite = $settings_option['advanced_settings']['disable_permalink_rewrite'] ?? false;
                ?>
                <input type="checkbox" name="wack_preview_settings[advanced_settings][disable_permalink_rewrite]" <?php echo $disable_permalink_rewrite ? 'checked' : ''; ?>>
                <p>If you do not want the post permalinks to be rewritten by the plugin, turn on this option.</p>
                <?php
            },
            'wack-preview-settings-page',
            'wack-preview-settings-advanced-section',
        );

        // Remove the default WACK Stack settings page
        remove_submenu_page('wack-stack-settings', 'wack-stack-settings');
    }

    /**
     * Sanitize the options passed in
     *
     * - Validate the frontend base URL and the secret key
     * - Strip tags from the path mappings
     * - Convert string value in $options[preview_token][expiry_time] to integer
     */
    public function optionsSanitizeCallback($options): ?array
    {
        $errors = [];

        // Check if the frontend base URL is a valid URL starting with http:// or https://
        if (isset($options['frontend_base_url'])) {
            $frontend_base_url = $options['frontend_base_url'];
            if (filter_var($frontend_base_url, FILTER_VALIDATE_URL) === false || (!str_starts_with($frontend_base_url, 'http://')
                && strpos($frontend_base_url, 'https://') !== 0)) {
                $errors[] = 'Frontend URL: Frontend Base URL must be a valid URL starting with http:// or https://.';
            } else {
                $options['frontend_base_url'] = esc_url_raw($frontend_base_url);
            }
        }

        // Check if the secret key is long enough to sign tokens (an empty value means that it is not set)
        if (isset($options['preview_token']['secret_key'])) {
            $secret_key = $options['preview_token']['secret_key'];
            if (!is_string($secret_key) || ($secret_key !== '' && strlen($secret_key) < TokenManager::MIN_KEY_LENGTH)) {
                $errors[] = sprintf('Preview Token: Secret Key must be at least %d bytes.', TokenManager::MIN_KEY_LENGTH);
            }
        }

        // Check if the expiry time is an positive numeric string
        // If it is, convert it to an integer
        if (isset($options['preview_token']['expiry_time'])) {
            $expiry_time_str = (string) $options['preview_token']['expiry_time'];
            if (is_numeric($expiry_time_str) && (int) $expiry_time_str > 0) {
                $options['preview_token']['expiry_time'] = (int) $expiry_time_str;
            } else {
                $errors[] = 'Preview Token: Expiry Time must be a positive integer.';
            }
        }

        // Strip tags from the paths
        // Note that sanitize_text_field() cannot be used, because it removes percent-encoded characters
        if (isset($options['path_mappings'])) {
            $path_mappings = is_array($options['path_mappings']) ? $options['path_mappings'] : [];
            foreach ($path_mappings as $post_type => $paths) {
                $paths = array_filter(is_array($paths) ? $paths : [], 'is_string');
                $path_mappings[$post_type] = array_map(fn($path) => trim(wp_strip_all_tags($path)), $paths);
            }
            $options['path_mappings'] = $path_mappings;
        }

        // Advanced settings - disable permalink rewrite option
        // Set the option value to boolean
        if (isset($options['advanced_settings']['disable_permalink_rewrite'])) {
            $options['advanced_settings']['disable_permalink_rewrite'] = true;
        } else {
            $options['advanced_settings']['disable_permalink_rewrite'] = false;
        }

        if (!empty($errors)) {
            $error_messages = '<ul><li>' . implode('</li><li>', $errors) . '</li></ul>';
            add_settings_error(
                'wack_preview_settings',
                'wack_preview_settings_validation_errors',
                $error_messages,
            );

            // Restore the current option value
            $current_option_value = get_option('wack_preview_settings');
            if (empty($current_option_value)) {
                return null;
            }
            return $current_option_value;
        }

        return $options;
    }
}
