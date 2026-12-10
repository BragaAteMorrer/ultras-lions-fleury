<?php

namespace App\Tests\Repository;

use App\Entity\PaymentCheckout;
use App\Repository\PaymentCheckoutRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PaymentCheckoutFinancialSummaryTest extends KernelTestCase
{
    public function testSeparatesPaidMixedOrdersReviewRefundsAndCash(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $at = new \DateTime('2041-03-19 12:00:00');
        $create = static function (string $type, string $status, float $amount, ?string $resolution = null, string $currency = 'EUR') use ($em, $at): void {
            $id = bin2hex(random_bytes(8));
            $checkout = (new PaymentCheckout())->setType($type)->setStatus($status)
                ->setCheckoutReference($id)->setAmount($amount)->setCurrency($currency)->setCreatedAt(clone $at);
            if ($type !== 'cash' && $type !== 'free') {
                $checkout->setSumupCheckoutId($id);
            }
            if (in_array($status, ['paid', 'paid_stock_review'], true)) {
                $checkout->setPaidAt(clone $at);
            }
            if ($resolution !== null) {
                $checkout->recordManualResolution($resolution, 'fixture');
            }
            $em->persist($checkout);
        };
        $create('mixed', 'paid', 20.50);
        $create('refreshment', 'paid', 3.50);
        $create('merch', 'paid_stock_review', 12.00);
        $create('merch', 'paid_stock_review', 9.00, 'refunded');
        $create('merch', 'paid_stock_review', 8.00, 'fulfilled');
        $create('cash', 'pending', 7.00);
        $create('cash', 'paid', 4.00);
        $create('mixed', 'failed', 99.00);
        $create('mixed', 'paid', 100.00, null, 'USD');
        $create('free', 'paid', 0.00);
        $em->flush();
        $summary = static::getContainer()->get(PaymentCheckoutRepository::class)->financialSummary(
            new \DateTimeImmutable('2041-03-19 00:00:00'),
            new \DateTimeImmutable('2041-03-19 23:59:59')
        );
        self::assertSame([
            'onlinePaid' => 24.0, 'onlineReview' => 12.0, 'onlineRefunded' => 9.0,
            'onlineFulfilled' => 8.0, 'cashPaid' => 4.0, 'cashPending' => 7.0,
        ], $summary);
    }
}
