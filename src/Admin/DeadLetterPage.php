<?php

declare(strict_types=1);

namespace MMInventory\Admin;

use MMInventory\Queue\DeadLetterStore;
use MMInventory\Queue\InboundProcessor;
use MMInventory\Queue\OutboundProcessor;

final class DeadLetterPage
{
    private DeadLetterStore $store;

    public function __construct()
    {
        $this->store = new DeadLetterStore();
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu'], 61);
        add_action('admin_post_mm_inv_replay_dead_letter', [$this, 'replay']);
    }

    public function addMenu(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Inventory Dead Letters', 'mm-inventory'),
            __('Inventory Dead Letters', 'mm-inventory'),
            'manage_woocommerce',
            'mm-inventory-dead-letters',
            [$this, 'render']
        );
    }

    public function render(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'mm-inventory'));
        }

        $rows = $this->store->recent(100);

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Inventory Dead Letter Queue', 'mm-inventory'); ?></h1>
            <p><?php esc_html_e('Events that exceeded max retries are listed here for manual replay or investigation.', 'mm-inventory'); ?></p>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('ID', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Direction', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Reference', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Retries', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Error', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Created', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Actions', 'mm-inventory'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($rows === []) : ?>
                    <tr><td colspan="7"><?php esc_html_e('No dead letter events.', 'mm-inventory'); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo esc_html((string) $row['id']); ?></td>
                            <td><?php echo esc_html((string) $row['direction']); ?></td>
                            <td><?php echo esc_html((string) $row['reference_id']); ?></td>
                            <td><?php echo esc_html((string) $row['retry_count']); ?></td>
                            <td><?php echo esc_html((string) $row['error_message']); ?></td>
                            <td><?php echo esc_html((string) $row['created_at']); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php wp_nonce_field('mm_inv_replay_' . $row['id']); ?>
                                    <input type="hidden" name="action" value="mm_inv_replay_dead_letter" />
                                    <input type="hidden" name="dead_letter_id" value="<?php echo esc_attr((string) $row['id']); ?>" />
                                    <?php submit_button(__('Replay', 'mm-inventory'), 'small', 'submit', false); ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function replay(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'mm-inventory'));
        }

        $id = isset($_POST['dead_letter_id']) ? (int) $_POST['dead_letter_id'] : 0;
        check_admin_referer('mm_inv_replay_' . $id);

        global $wpdb;
        $table = $wpdb->prefix . 'mm_inv_dead_letters';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);

        if (! is_array($row)) {
            wp_safe_redirect(admin_url('admin.php?page=mm-inventory-dead-letters'));
            exit;
        }

        $payload = json_decode($row['payload'], true);
        if (! is_array($payload)) {
            wp_safe_redirect(admin_url('admin.php?page=mm-inventory-dead-letters&replay=invalid'));
            exit;
        }

        if ($row['direction'] === 'inbound') {
            global $wpdb;
            $events = $wpdb->prefix . 'mm_inv_inbound_events';
            $wpdb->insert(
                $events,
                [
                    'event_id' => 'replay-' . uniqid(),
                    'payload' => wp_json_encode($payload),
                    'status' => 'pending',
                    'created_at' => current_time('mysql', true),
                ],
                ['%s', '%s', '%s', '%s']
            );

            if (function_exists('as_enqueue_async_action')) {
                as_enqueue_async_action(
                    InboundProcessor::HOOK,
                    ['event_db_id' => (int) $wpdb->insert_id],
                    'mm-inventory'
                );
            }
        } else {
            if (function_exists('as_enqueue_async_action')) {
                as_enqueue_async_action(
                    OutboundProcessor::HOOK,
                    ['payload' => $payload],
                    'mm-inventory'
                );
            }
        }

        wp_safe_redirect(admin_url('admin.php?page=mm-inventory-dead-letters&replayed=1'));
        exit;
    }
}
