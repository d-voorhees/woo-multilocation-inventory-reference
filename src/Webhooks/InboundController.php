<?php

declare(strict_types=1);

namespace MMInventory\Webhooks;

use MMInventory\Exceptions\ConflictException;
use MMInventory\Exceptions\SignatureException;
use MMInventory\Exceptions\ValidationException;
use MMInventory\Queue\InboundProcessor;
use MMInventory\Support\Logger;
use WP_REST_Request;
use WP_REST_Response;

final class InboundController
{
    private PayloadValidator $validator;

    private SignatureVerifier $signatureVerifier;

    private Logger $logger;

    public function __construct()
    {
        $this->validator = new PayloadValidator();
        $this->signatureVerifier = new SignatureVerifier();
        $this->logger = new Logger();
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route('mm-inventory/v1', '/webhook/stock-update', [
            'methods' => 'POST',
            'callback' => [$this, 'handle'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Accept inbound stock update webhook.
     *
     * @throws ValidationException
     * @throws SignatureException
     * @throws ConflictException
     */
    public function handle(WP_REST_Request $request): WP_REST_Response
    {
        $rawBody = $request->get_body();
        $signature = (string) $request->get_header('x-mm-signature');

        try {
            $this->signatureVerifier->verify($rawBody, $signature);
        } catch (SignatureException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return new WP_REST_Response(['error' => 'Invalid JSON payload.'], 400);
        }

        try {
            $validated = $this->validator->validate($payload);
        } catch (ValidationException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'mm_inv_inbound_events';

        $existing = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE event_id = %s", $validated['event_id'])
        );

        if ($existing !== null) {
            return new WP_REST_Response([
                'status' => 'duplicate',
                'event_id' => $validated['event_id'],
                'message' => 'Event already accepted.',
            ], 202);
        }

        $inserted = $wpdb->insert(
            $table,
            [
                'event_id' => $validated['event_id'],
                'payload' => wp_json_encode($validated),
                'status' => 'pending',
                'created_at' => current_time('mysql', true),
            ],
            ['%s', '%s', '%s', '%s']
        );

        if ($inserted === false) {
            return new WP_REST_Response(['error' => 'Failed to persist event.'], 500);
        }

        $eventDbId = (int) $wpdb->insert_id;

        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(
                InboundProcessor::HOOK,
                ['event_db_id' => $eventDbId],
                'mm-inventory'
            );
        } else {
            do_action(InboundProcessor::HOOK, ['event_db_id' => $eventDbId]);
        }

        $this->logger->info('Inbound webhook accepted', ['event_id' => $validated['event_id']]);

        return new WP_REST_Response([
            'status' => 'accepted',
            'event_id' => $validated['event_id'],
        ], 202);
    }
}
