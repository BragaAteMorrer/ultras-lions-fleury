<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\RefreshmentOrder;

final class PaidRefreshmentReportBuilder
{
    /** @param iterable<RefreshmentOrder> $orders */
    public function build(iterable $orders): array
    {
        $summary = [];
        $customers = [];
        foreach ($orders as $order) {
            $checkout = $order->getPaymentCheckout();
            $product = $order->getProduct();
            if ($order->getStatus() !== 'confirmed' || !$checkout || $checkout->getStatus() !== 'paid' || !$product) {
                continue;
            }
            $reference = $checkout->getCheckoutReference() ?: ($checkout->getId() !== null ? 'CHECKOUT-'.$checkout->getId() : null);
            if ($reference === null) {
                continue;
            }
            $productKey = $product->getId() ?? spl_object_id($product);
            $summary[$productKey] ??= ['name' => $product->getName(), 'quantity' => 0];
            $summary[$productKey]['quantity'] += $order->getQuantity();
            $customers[$reference] ??= [
                'reference' => $reference,
                'name' => trim((string) $checkout->getCustomerFirstName().' '.(string) $checkout->getCustomerLastName()),
                'lines' => [],
            ];
            $customers[$reference]['lines'][] = ['product' => $product->getName(), 'quantity' => $order->getQuantity()];
        }
        return ['refreshments' => array_values($summary), 'customerOrders' => array_values($customers)];
    }
}
