<?php

declare(strict_types=1);

namespace MMInventory\Admin;

use MMInventory\Locations\LocationRegistry;
use MMInventory\Reconciliation\DailyReconciler;
use MMInventory\Reconciliation\Reporter;

final class ReconciliationPage
{
    private Reporter $reporter;

    public function __construct()
    {
        $this->reporter = new Reporter();
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu'], 60);
        add_action('admin_post_mm_inv_export_reconciliation', [$this, 'exportMarkdown']);
        add_action('admin_post_mm_inv_run_reconciliation', [$this, 'runNow']);
    }

    public function addMenu(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Inventory Sync', 'mm-inventory'),
            __('Inventory Sync', 'mm-inventory'),
            'manage_woocommerce',
            'mm-inventory-sync',
            [$this, 'render']
        );
    }

    public function render(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'mm-inventory'));
        }

        $locationId = isset($_GET['location_id']) ? sanitize_text_field(wp_unslash($_GET['location_id'])) : '';
        $sku = isset($_GET['sku']) ? sanitize_text_field(wp_unslash($_GET['sku'])) : '';
        $from = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
        $to = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';

        $rows = $this->reporter->fetch(
            $locationId !== '' ? $locationId : null,
            $sku !== '' ? $sku : null,
            $from !== '' ? $from : null,
            $to !== '' ? $to : null
        );

        $registry = new LocationRegistry();
        $locations = $registry->allActive();

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Inventory Sync Reconciliation', 'mm-inventory'); ?></h1>

            <form method="get" action="">
                <input type="hidden" name="page" value="mm-inventory-sync" />
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="location_id"><?php esc_html_e('Location', 'mm-inventory'); ?></label></th>
                        <td>
                            <select name="location_id" id="location_id">
                                <option value=""><?php esc_html_e('All locations', 'mm-inventory'); ?></option>
                                <?php foreach ($locations as $location) : ?>
                                    <option value="<?php echo esc_attr($location['code']); ?>" <?php selected($locationId, $location['code']); ?>>
                                        <?php echo esc_html($location['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="sku"><?php esc_html_e('SKU', 'mm-inventory'); ?></label></th>
                        <td><input type="text" name="sku" id="sku" value="<?php echo esc_attr($sku); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="from"><?php esc_html_e('From', 'mm-inventory'); ?></label></th>
                        <td><input type="date" name="from" id="from" value="<?php echo esc_attr($from); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="to"><?php esc_html_e('To', 'mm-inventory'); ?></label></th>
                        <td><input type="date" name="to" id="to" value="<?php echo esc_attr($to); ?>" /></td>
                    </tr>
                </table>
                <?php submit_button(__('Filter', 'mm-inventory')); ?>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:8px;">
                <?php wp_nonce_field('mm_inv_run_reconciliation'); ?>
                <input type="hidden" name="action" value="mm_inv_run_reconciliation" />
                <?php submit_button(__('Run Reconciliation Now', 'mm-inventory'), 'secondary', 'submit', false); ?>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                <?php wp_nonce_field('mm_inv_export_reconciliation'); ?>
                <input type="hidden" name="action" value="mm_inv_export_reconciliation" />
                <input type="hidden" name="location_id" value="<?php echo esc_attr($locationId); ?>" />
                <input type="hidden" name="sku" value="<?php echo esc_attr($sku); ?>" />
                <input type="hidden" name="from" value="<?php echo esc_attr($from); ?>" />
                <input type="hidden" name="to" value="<?php echo esc_attr($to); ?>" />
                <?php submit_button(__('Export Markdown', 'mm-inventory'), 'secondary', 'submit', false); ?>
            </form>

            <table class="widefat striped" style="margin-top:20px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('SKU', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Location', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Woo Qty', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('ERP Qty', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Delta', 'mm-inventory'); ?></th>
                        <th><?php esc_html_e('Reconciled At', 'mm-inventory'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($rows === []) : ?>
                    <tr><td colspan="6"><?php esc_html_e('No discrepancies found.', 'mm-inventory'); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo esc_html((string) $row['sku']); ?></td>
                            <td><?php echo esc_html((string) $row['location_id']); ?></td>
                            <td><?php echo esc_html((string) $row['woo_qty']); ?></td>
                            <td><?php echo esc_html((string) $row['erp_qty']); ?></td>
                            <td><?php echo esc_html((string) $row['delta']); ?></td>
                            <td><?php echo esc_html((string) $row['reconciled_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function runNow(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'mm-inventory'));
        }

        check_admin_referer('mm_inv_run_reconciliation');

        (new DailyReconciler())->run();

        wp_safe_redirect(admin_url('admin.php?page=mm-inventory-sync&reconciled=1'));
        exit;
    }

    public function exportMarkdown(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'mm-inventory'));
        }

        check_admin_referer('mm_inv_export_reconciliation');

        $locationId = isset($_POST['location_id']) ? sanitize_text_field(wp_unslash($_POST['location_id'])) : '';
        $sku = isset($_POST['sku']) ? sanitize_text_field(wp_unslash($_POST['sku'])) : '';
        $from = isset($_POST['from']) ? sanitize_text_field(wp_unslash($_POST['from'])) : '';
        $to = isset($_POST['to']) ? sanitize_text_field(wp_unslash($_POST['to'])) : '';

        $rows = $this->reporter->fetch(
            $locationId !== '' ? $locationId : null,
            $sku !== '' ? $sku : null,
            $from !== '' ? $from : null,
            $to !== '' ? $to : null
        );

        $markdown = $this->reporter->toMarkdown($rows);

        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="reconciliation-report.md"');
        echo $markdown;
        exit;
    }
}
