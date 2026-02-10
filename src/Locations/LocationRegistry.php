<?php

declare(strict_types=1);

namespace MMInventory\Locations;

final class LocationRegistry
{
    public const POST_TYPE = 'mm_inv_location';

    public const META_IS_ACTIVE = '_mm_inv_is_active';

    public const META_ADDRESS = '_mm_inv_address';

    public const META_LOCATION_CODE = '_mm_inv_location_code';

    /**
     * Register the location custom post type.
     */
    public function register(): void
    {
        add_action('init', [$this, 'registerPostType']);
    }

    public function registerPostType(): void
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Inventory Locations', 'mm-inventory'),
                'singular_name' => __('Inventory Location', 'mm-inventory'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => 'woocommerce',
            'supports' => ['title'],
            'capability_type' => 'shop_order',
            'map_meta_cap' => true,
        ]);
    }

    /**
     * Seed seven demonstration locations on activation.
     */
    public function seedLocations(): void
    {
        $locations = [
            ['code' => 'LOC-001', 'name' => 'Downtown Flagship', 'address' => '100 Main St, Portland, OR 97201'],
            ['code' => 'LOC-002', 'name' => 'Pearl District', 'address' => '220 NW 11th Ave, Portland, OR 97209'],
            ['code' => 'LOC-003', 'name' => 'Alberta Arts', 'address' => '1500 NE Alberta St, Portland, OR 97211'],
            ['code' => 'LOC-004', 'name' => 'Sellwood', 'address' => '8000 SE 13th Ave, Portland, OR 97202'],
            ['code' => 'LOC-005', 'name' => 'Beaverton', 'address' => '4500 SW Hall Blvd, Beaverton, OR 97005'],
            ['code' => 'LOC-006', 'name' => 'Lake Oswego', 'address' => '300 A Ave, Lake Oswego, OR 97034'],
            ['code' => 'LOC-007', 'name' => 'Warehouse Central', 'address' => '9000 NE Columbia Blvd, Portland, OR 97220'],
        ];

        foreach ($locations as $location) {
            if ($this->findByCode($location['code']) !== null) {
                continue;
            }

            $postId = wp_insert_post([
                'post_type' => self::POST_TYPE,
                'post_title' => $location['name'],
                'post_status' => 'publish',
            ], true);

            if (is_wp_error($postId)) {
                continue;
            }

            update_post_meta($postId, self::META_LOCATION_CODE, $location['code']);
            update_post_meta($postId, self::META_ADDRESS, $location['address']);
            update_post_meta($postId, self::META_IS_ACTIVE, '1');
        }
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, address: string, is_active: bool}>
     */
    public function allActive(): array
    {
        $posts = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            'numberposts' => -1,
            'meta_query' => [
                [
                    'key' => self::META_IS_ACTIVE,
                    'value' => '1',
                ],
            ],
        ]);

        $locations = [];
        foreach ($posts as $post) {
            $locations[] = $this->mapPost($post);
        }

        return $locations;
    }

    /**
     * @return array{id: int, code: string, name: string, address: string, is_active: bool}|null
     */
    public function findByCode(string $code): ?array
    {
        $posts = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'any',
            'numberposts' => 1,
            'meta_key' => self::META_LOCATION_CODE,
            'meta_value' => $code,
        ]);

        if ($posts === []) {
            return null;
        }

        return $this->mapPost($posts[0]);
    }

    /**
     * @return array{id: int, code: string, name: string, address: string, is_active: bool}
     */
    private function mapPost(\WP_Post $post): array
    {
        return [
            'id' => $post->ID,
            'code' => (string) get_post_meta($post->ID, self::META_LOCATION_CODE, true),
            'name' => $post->post_title,
            'address' => (string) get_post_meta($post->ID, self::META_ADDRESS, true),
            'is_active' => get_post_meta($post->ID, self::META_IS_ACTIVE, true) === '1',
        ];
    }
}
