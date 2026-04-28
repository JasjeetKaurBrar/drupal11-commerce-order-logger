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
