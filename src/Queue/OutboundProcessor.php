<?php

declare(strict_types=1);

namespace MMInventory\Queue;

use MMInventory\Locations\StockRepository;
use MMInventory\Outbound\ErpClient;
use MMInventory\Support\Logger;

final class OutboundProcessor
{
    public const HOOK = 'mm_inventory/process_outbound';

    private const MAX_RETRIES = 5;

    private ErpClient $erp;

    private DeadLetterStore $deadLetters;

    private StockRepository $stock;

    private Logger $logger;

    public function __construct()
    {
        $this->erp = new ErpClient();
        $this->deadLetters = new DeadLetterStore();
        $this->stock = new StockRepository();
        $this->logger = new Logger();
    }

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'process'], 10, 1);
    }

    /**
     * @param array{payload?: array<string, mixed>} $args
     */
    public function process(array $args): void
    {
        $payload = $args['payload'] ?? null;
        if (! is_array($payload)) {
            return;
        }

        $referenceId = (string) ($payload['correlation_id'] ?? uniqid('out-', true));
        $retryKey = 'mm_inv_out_retry_' . md5(wp_json_encode($payload) ?: '');
        $retryCount = (int) get_option($retryKey, 0);

        try {
            $this->erp->decrement([
                'sku' => (string) $payload['sku'],
                'location_id' => (string) $payload['location_id'],
                'quantity' => (int) $payload['quantity'],
                'correlation_id' => $referenceId,
                'source_timestamp' => (string) ($payload['source_timestamp'] ?? gmdate('c')),
            ]);

            $productId = $this->stock->findProductIdBySku((string) $payload['sku']);
            if ($productId !== null) {
                $this->stock->applyDelta(
                    $productId,
                    (string) $payload['location_id'],
                    -1 * (int) $payload['quantity'],
                    new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
                );
            }

            delete_option($retryKey);

            $this->logger->info('Outbound decrement sent', ['correlation_id' => $referenceId]);
        } catch (\Throwable $e) {
            $retryCount++;

            if ($retryCount >= self::MAX_RETRIES) {
                $this->deadLetters->store('outbound', $referenceId, $payload, $e->getMessage(), $retryCount);
                delete_option($retryKey);
                return;
            }

            update_option($retryKey, $retryCount);

            $delay = (int) pow(2, $retryCount) * 60;

            if (function_exists('as_schedule_single_action')) {
                as_schedule_single_action(
                    time() + $delay,
                    self::HOOK,
                    ['payload' => $payload],
                    'mm-inventory'
                );
            }

            $this->logger->warning('Outbound retry scheduled', [
                'correlation_id' => $referenceId,
                'retry' => $retryCount,
            ]);
        }
    }
}
