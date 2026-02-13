<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (! defined('ABSPATH')) {
    define('ABSPATH', '/tmp/wordpress/');
}

if (! function_exists('get_option')) {
    function get_option(string $key, mixed $default = false): mixed
    {
        return $GLOBALS['mm_test_options'][$key] ?? $default;
    }
}

if (! function_exists('update_option')) {
    function update_option(string $key, mixed $value): bool
    {
        $GLOBALS['mm_test_options'][$key] = $value;
        return true;
    }
}

if (! function_exists('get_post_meta')) {
    function get_post_meta(int $postId, string $key, bool $single = false): mixed
    {
        return $GLOBALS['mm_test_meta'][$postId][$key] ?? '';
    }
}

if (! function_exists('update_post_meta')) {
    function update_post_meta(int $postId, string $key, mixed $value): bool
    {
        $GLOBALS['mm_test_meta'][$postId][$key] = $value;
        return true;
    }
}

if (! function_exists('get_transient')) {
    function get_transient(string $key): mixed
    {
        return $GLOBALS['mm_test_transients'][$key] ?? false;
    }
}

if (! function_exists('set_transient')) {
    function set_transient(string $key, mixed $value, int $expiration): bool
    {
        $GLOBALS['mm_test_transients'][$key] = $value;
        return true;
    }
}

if (! function_exists('delete_transient')) {
    function delete_transient(string $key): bool
    {
        unset($GLOBALS['mm_test_transients'][$key]);
        return true;
    }
}

$GLOBALS['mm_test_options'] = [];
$GLOBALS['mm_test_meta'] = [];
$GLOBALS['mm_test_transients'] = [];
