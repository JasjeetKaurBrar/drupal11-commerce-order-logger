# Commerce Order Logger

`commerce_order_logger` is a Drupal 11 custom module for Drupal Commerce sites.
It logs key order details when a Commerce order is placed.

The module uses a Symfony event subscriber and Drupal's logger service. It does
not use hooks or direct database logging.

## File structure

```text
commerce_order_logger/
├── commerce_order_logger.info.yml
├── commerce_order_logger.services.yml
├── README.md
└── src/
    └── EventSubscriber/
        └── OrderSubscriber.php
```

## Purpose

When a customer places an order, the module logs:

- Order ID
- User ID
- Order total price
- Order email

The log entry is written to the `commerce_order_logger` logger channel. The
actual log destination depends on the site's configured Drupal logging backend,
such as database logging, syslog, or another PSR-3-compatible logger.

## Installation

1. Place this directory in the Drupal codebase, for example:

   ```bash
   web/modules/custom/commerce_order_logger
   ```

2. Enable the module:

   ```bash
   drush en commerce_order_logger
   ```

3. Rebuild caches:

   ```bash
   drush cr
   ```

## How the event works

Drupal Commerce orders use workflows from the State Machine module. Placing an
order triggers the Commerce order workflow transition named `place`.

This module subscribes to:

```text
commerce_order.place.post_transition
```

That event runs after the order has completed the `place` transition. The
subscriber receives a `WorkflowTransitionEvent`, retrieves the transitioned
entity, verifies that it is a Commerce order, and logs the selected order data.

## Example log output

```text
Commerce order placed: order_id=123 user_id=45 total=99.99 USD email=customer@example.com
```

## Generated files

### commerce_order_logger.info.yml

```yaml
name: Commerce Order Logger
type: module
description: Logs key Drupal Commerce order details when an order is placed.
package: Commerce
core_version_requirement: ^11
dependencies:
  - commerce:commerce_order
  - state_machine:state_machine
```

### commerce_order_logger.services.yml

```yaml
services:
  commerce_order_logger.order_subscriber:
    class: Drupal\commerce_order_logger\EventSubscriber\OrderSubscriber
    arguments:
      - '@logger.channel.commerce_order_logger'
    tags:
      - { name: event_subscriber }
```

### src/EventSubscriber/OrderSubscriber.php

```php
<?php

namespace Drupal\commerce_order_logger\EventSubscriber;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\state_machine\Event\WorkflowTransitionEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Logs Commerce order data after an order is placed.
 *
 * Drupal Commerce order placement is represented by the order workflow's
 * "place" transition. This subscriber listens after that transition completes
 * so the order has already moved out of the draft state.
 */
final class OrderSubscriber implements EventSubscriberInterface {

  /**
   * The module-specific logger channel.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * Constructs an OrderSubscriber object.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The commerce_order_logger logger channel.
   */
  public function __construct(LoggerInterface $logger) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      'commerce_order.place.post_transition' => 'onOrderPlaced',
    ];
  }

  /**
   * Logs key order data when a Commerce order is placed.
   *
   * @param \Drupal\state_machine\Event\WorkflowTransitionEvent $event
   *   The workflow transition event fired after the order is placed.
   */
  public function onOrderPlaced(WorkflowTransitionEvent $event): void {
    $order = $event->getEntity();

    // The event name is Commerce-specific, but keep the handler defensive so
    // custom workflow usage cannot make a non-order entity reach this code.
    if (!$order instanceof OrderInterface) {
      return;
    }

    $total_price = $order->getTotalPrice();
    $formatted_total = $total_price
      ? sprintf('%s %s', $total_price->getNumber(), $total_price->getCurrencyCode())
      : 'N/A';

    $this->logger->info(
      'Commerce order placed: order_id=@order_id user_id=@user_id total=@total email=@email',
      [
        '@order_id' => $order->id(),
        '@user_id' => $order->getCustomerId() ?: 0,
        '@total' => $formatted_total,
        '@email' => $order->getEmail() ?: 'N/A',
      ]
    );
  }

}
```
