<?php

declare(strict_types=1);

namespace MMInventory\Queue;

final class DeadLetterStore
{
    /**
     * Store a failed event for manual review.
     *
     * @param array<string, mixed> $payload
     */
    public function store(string $direction, string $referenceId, array $payload, string $errorMessage, int $retryCount): int
    {
        global $wpdb;

        $table = $wpdb->prefix . 'mm_inv_dead_letters';

        $wpdb->insert(
            $table,
            [
                'direction' => $direction,
                'reference_id' => $referenceId,
                'payload' => wp_json_encode($payload),
                'error_message' => $errorMessage,
                'retry_count' => $retryCount,
                'created_at' => current_time('mysql', true),
            ],
            ['%s', '%s', '%s', '%s', '%d', '%s']
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 50): array
    {
        global $wpdb;

        $table = $wpdb->prefix . 'mm_inv_dead_letters';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d", $limit),
            ARRAY_A
        );

        return is_array($rows) ? $rows : [];
    }
}
