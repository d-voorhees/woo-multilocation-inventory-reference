# Architecture Overview

This document describes the event-driven architecture for multi-location inventory synchronization between WooCommerce and an external inventory system (represented here by the mock ERP).

## System context

```mermaid
flowchart TB
    subgraph External
        ERP[Mock ERP Service]
    end

    subgraph WordPress
        WH[Inbound Webhook REST API]
        IE[(mm_inv_inbound_events)]
        AS[Action Scheduler Queue]
        IP[InboundProcessor]
        OP[OutboundProcessor]
        SR[StockRepository]
        DR[DailyReconciler]
        AD[Admin UI]
    end

    ERP -->|POST stock-update webhook| WH
    WH -->|persist + 202| IE
    WH -->|enqueue| AS
    AS --> IP
    IP --> SR
    IP -->|conflicts| CF[(mm_inv_conflicts)]
    IP -->|dead letters| DL[(mm_inv_dead_letters)]

    WC[Order Completed] --> OP
    OP -->|decrement| ERP
    OP --> SR

    DR -->|GET stock| ERP
    DR --> SR
    DR -->|discrepancies| DS[(mm_inv_discrepancies)]
    AD --> DS
    AD --> DL
```

## Inbound flow

```mermaid
sequenceDiagram
    participant ERP as Mock ERP
    participant API as InboundController
    participant DB as mm_inv_inbound_events
    participant Q as Action Scheduler
    participant W as InboundProcessor
    participant S as StockRepository

    ERP->>API: POST /webhook/stock-update
    API->>API: Verify HMAC signature
    API->>API: Validate payload
    API->>DB: Insert event (idempotent by event_id)
    API->>Q: Enqueue mm_inventory/process_inbound
    API-->>ERP: 202 Accepted

    Q->>W: Process event
    W->>W: Acquire per-product lock
    W->>S: Read existing qty + timestamp
    W->>W: Apply resolution strategy
    alt conflict
        W->>DB: Log to mm_inv_conflicts
    else success
        W->>S: Persist resolved quantity
        W->>DB: Mark event processed
    end
    W->>W: Release lock
```

## Outbound flow

```mermaid
sequenceDiagram
    participant WC as WooCommerce Order
    participant H as OrderCompletionHandler
    participant Q as Action Scheduler
    participant O as OutboundProcessor
    participant E as Mock ERP
    participant S as StockRepository

    WC->>H: order status completed
    H->>Q: Enqueue per line item
    Q->>O: Process outbound payload
    O->>E: POST /stock/decrement
    alt ERP success
        O->>S: Apply local delta
    else ERP failure
        O->>O: Exponential backoff retry
        O->>O: Dead letter after max retries
    end
```

## Reconciliation flow

```mermaid
sequenceDiagram
    participant CRON as WP Cron / Manual trigger
    participant R as DailyReconciler
    participant S as StockRepository
    participant E as Mock ERP
    participant D as mm_inv_discrepancies
    participant A as Admin UI

    CRON->>R: mm_inventory/reconcile_daily
    loop each product x location
        R->>S: Read Woo per-location qty
        R->>E: GET /stock/{sku}/{location}
        alt mismatch
            R->>D: Record discrepancy
        end
    end
    A->>D: Query with filters
    A->>A: Export Markdown report
```

## Data stores

| Table | Purpose |
| --- | --- |
| `mm_inv_inbound_events` | Idempotent webhook intake log |
| `mm_inv_conflicts` | Audit trail for resolution conflicts |
| `mm_inv_dead_letters` | Failed events after max retries |
| `mm_inv_discrepancies` | Reconciliation mismatches |

Per-location stock is stored as post meta on product variations:

- `_mm_inv_stock_{location_code}`: integer quantity
- `_mm_inv_stock_updated_{location_code}`: UTC datetime of last write

## Configuration options

| Option | Default | Description |
| --- | --- | --- |
| `mm_inventory_webhook_secret` | (set on install) | HMAC signing secret |
| `mm_inventory_erp_base_url` | `http://mock-erp:8080` | ERP adapter base URL |
| `mm_inventory_resolution_strategy` | `last_writer_wins` | `last_writer_wins` or `delta_merge` |
| `mm_inventory_default_fulfillment_location` | `LOC-001` | Fallback fulfillment location |

## Related docs

- [Webhook protocol](webhook-protocol.md)
- [Conflict resolution strategies](conflict-resolution-strategies.md)
- [Reconciliation](reconciliation.md)
- [Operational playbook](operational-playbook.md)
- [Deployment considerations](deployment-considerations.md)
