<?php
declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\PaymentCheckout;
use App\Entity\RefreshmentOrder;
use App\Entity\RefreshmentProduct;
use App\Service\PaidRefreshmentReportBuilder;
use PHPUnit\Framework\TestCase;

final class PaidRefreshmentReportBuilderTest extends TestCase
{
    public function testOnlyPaidConfirmedOrdersAreIncludedAndGrouped(): void
    {
        $product = (new RefreshmentProduct())->setName('Cola');
        $paid = (new PaymentCheckout())->setStatus('paid')->setCheckoutReference('PAID-1')->setCustomerFirstName('Jean')->setCustomerLastName('Test');
        $unpaid = (new PaymentCheckout())->setStatus('pending')->setCheckoutReference('PENDING-1');
        $refunded = (new PaymentCheckout())->setStatus('refunded')->setCheckoutReference('REFUND-1');
        $make = static fn (?PaymentCheckout $checkout, string $status, int $quantity) => (new RefreshmentOrder())->setProduct($product)->setPaymentCheckout($checkout)->setStatus($status)->setQuantity($quantity);
        $report = (new PaidRefreshmentReportBuilder())->build([
            $make($paid, 'confirmed', 2),
            $make($paid, 'confirmed', 3),
            $make($paid, 'cancelled', 99),
            $make($unpaid, 'confirmed', 99),
            $make($refunded, 'confirmed', 99),
            $make(null, 'confirmed', 99),
        ]);
        self::assertSame([['name'=>'Cola','quantity'=>5]], $report['refreshments']);
        self::assertSame([['reference'=>'PAID-1','name'=>'Jean Test','lines'=>[['product'=>'Cola','quantity'=>2],['product'=>'Cola','quantity'=>3]]]], $report['customerOrders']);
        self::assertSame(['refreshments'=>[], 'customerOrders'=>[]], (new PaidRefreshmentReportBuilder())->build([$make($unpaid, 'confirmed', 1)]));
    }
}
