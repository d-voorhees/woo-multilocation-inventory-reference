<?php

declare(strict_types=1);

namespace MMInventory\Queue;

use MMInventory\Exceptions\ConflictException;
use MMInventory\Locations\LocationRegistry;
use MMInventory\Locations\StockRepository;
use MMInventory\Resolution\DeltaMergeResolver;
use MMInventory\Resolution\LastWriterWinsResolver;
use MMInventory\Resolution\ResolverInterface;
use MMInventory\Support\Logger;

final class InboundProcessor
{
    public const HOOK = 'mm_inventory/process_inbound';

    private const MAX_RETRIES = 5;

    private JobLocker $locker;

    private DeadLetterStore $deadLetters;

    private StockRepository $stock;

    private Logger $logger;

    public function __construct()
    {
        $this->locker = new JobLocker();
        $this->deadLetters = new DeadLetterStore();
        $this->stock = new StockRepository();
        $this->logger = new Logger();
    }

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'process'], 10, 1);
    }

    /**
     * @param array{event_db_id?: int} $args
     */
    public function process(array $args): void
    {
        $eventDbId = (int) ($args['event_db_id'] ?? 0);
        if ($eventDbId <= 0) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'mm_inv_inbound_events';

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $eventDbId),
            ARRAY_A
        );

        if (! is_array($row) || $row['status'] !== 'pending') {
            return;
        }

        $payload = json_decode($row['payload'], true);
        if (! is_array($payload)) {
            $this->markFailed($eventDbId, $row, 'Invalid stored payload.');
            return;
        }

        $retryCount = (int) get_option('mm_inv_retry_' . $eventDbId, 0);

        try {
            $this->applyUpdate($payload);
            $wpdb->update(
                $table,
                [
                    'status' => 'processed',
                    'processed_at' => current_time('mysql', true),
                ],
                ['id' => $eventDbId],
                ['%s', '%s'],
                ['%d']
            );
            delete_option('mm_inv_retry_' . $eventDbId);
        } catch (ConflictException $e) {
            $this->logConflict($payload, $e);
            $wpdb->update($table, ['status' => 'conflict'], ['id' => $eventDbId], ['%s'], ['%d']);
        } catch (\Throwable $e) {
            $this->handleFailure($eventDbId, $row, $payload, $retryCount, $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function applyUpdate(array $payload): void
    {
        $sku = (string) $payload['sku'];
        $locationCode = (string) $payload['location_id'];
        $quantity = (int) $payload['quantity'];
        $mode = (string) ($payload['mode'] ?? 'absolute');
        $sourceTimestamp = new \DateTimeImmutable((string) $payload['source_timestamp']);

        $registry = new LocationRegistry();
        if ($registry->findByCode($locationCode) === null) {
            throw new \RuntimeException('Unknown location: ' . $locationCode);
        }

        $productId = $this->stock->findProductIdBySku($sku);
        if ($productId === null) {
            throw new \RuntimeException('Product not found for SKU: ' . $sku);
        }

        $result = $this->locker->withLock($productId, function () use ($productId, $locationCode, $quantity, $mode, $sourceTimestamp) {
            $existing = $this->stock->get($productId, $locationCode);
            $resolver = $this->resolver();
            $resolved = $resolver->resolve($productId, $locationCode, $quantity, $existing, $sourceTimestamp, $mode);
            $this->stock->set($productId, $locationCode, $resolved, $sourceTimestamp);

            return $resolved;
        });

        if ($result === false) {
            throw new \RuntimeException('Could not acquire product lock for SKU processing.');
        }

        $this->logger->info('Inbound stock applied', [
            'sku' => $sku,
            'location' => $locationCode,
            'quantity' => $result,
        ]);
    }

    private function resolver(): ResolverInterface
    {
        $strategy = (string) get_option('mm_inventory_resolution_strategy', 'last_writer_wins');

        return $strategy === 'delta_merge'
            ? new DeltaMergeResolver()
            : new LastWriterWinsResolver();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function logConflict(array $payload, ConflictException $e): void
    {
        global $wpdb;

        $productId = $this->stock->findProductIdBySku((string) $payload['sku']) ?? 0;
        $existing = $productId > 0
            ? $this->stock->get($productId, (string) $payload['location_id'])
            : 0;

        $wpdb->insert(
            $wpdb->prefix . 'mm_inv_conflicts',
            [
                'product_id' => $productId,
                'location_id' => (string) $payload['location_id'],
                'strategy' => (string) get_option('mm_inventory_resolution_strategy', 'last_writer_wins'),
                'incoming_qty' => (int) $payload['quantity'],
                'existing_qty' => $existing,
                'resolved_qty' => $existing,
                'source_timestamp' => (string) $payload['source_timestamp'],
                'created_at' => current_time('mysql', true),
            ],
            ['%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s']
        );

        $this->logger->warning('Conflict recorded', ['message' => $e->getMessage()]);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $payload
     */
    private function handleFailure(int $eventDbId, array $row, array $payload, int $retryCount, string $message): void
    {
        $retryCount++;

        if ($retryCount >= self::MAX_RETRIES) {
            $this->deadLetters->store(
                'inbound',
                (string) ($payload['event_id'] ?? (string) $eventDbId),
                $payload,
                $message,
                $retryCount
            );

            global $wpdb;
            $wpdb->update(
                $wpdb->prefix . 'mm_inv_inbound_events',
                ['status' => 'dead_letter'],
                ['id' => $eventDbId],
                ['%s'],
                ['%d']
            );

            delete_option('mm_inv_retry_' . $eventDbId);
            return;
        }

        update_option('mm_inv_retry_' . $eventDbId, $retryCount);

        $delay = (int) pow(2, $retryCount) * 60;

        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(
                time() + $delay,
                self::HOOK,
                ['event_db_id' => $eventDbId],
                'mm-inventory'
            );
        }

        $this->logger->warning('Inbound retry scheduled', [
            'event_db_id' => $eventDbId,
            'retry' => $retryCount,
            'delay_seconds' => $delay,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function markFailed(int $eventDbId, array $row, string $message): void
    {
        $payload = json_decode($row['payload'], true);
        if (! is_array($payload)) {
            $payload = [];
        }

        $this->deadLetters->store('inbound', (string) $eventDbId, $payload, $message, self::MAX_RETRIES);

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'mm_inv_inbound_events',
            ['status' => 'dead_letter'],
            ['id' => $eventDbId],
            ['%s'],
            ['%d']
        );
    }
}
