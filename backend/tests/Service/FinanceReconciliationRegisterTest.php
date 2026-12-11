<?php

namespace App\Tests\Service;

use App\Entity\PaymentCheckout;
use App\Entity\Donation;
use App\Service\FinanceReconciliationRegister;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FinanceReconciliationRegisterTest extends KernelTestCase
{
    public function testLinkedDonationIsNotCountedTwiceAndExportNeutralizesFormulas(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $date = new \DateTime('2043-05-10 12:00:00');
        $checkout = (new PaymentCheckout())->setType('donation')->setStatus('paid')->setAmount(15.50)
            ->setCurrency('EUR')->setCheckoutReference('=example')->setSumupCheckoutId(bin2hex(random_bytes(6)))
            ->setCreatedAt($date)->setPaidAt($date);
        $donation = (new Donation())->setAmount(15.50)->setPaymentCheckout($checkout)->setStatus('paid')
            ->setPaidAt(\DateTimeImmutable::createFromMutable($date));
        $em->persist($checkout);
        $em->persist($donation);
        $em->flush();
        $register = static::getContainer()->get(FinanceReconciliationRegister::class);
        $result = $register->read(new \DateTimeImmutable('2043-05-10'), new \DateTimeImmutable('2043-05-11'));
        self::assertFalse($result['truncated']);
        self::assertCount(1, $result['rows']);
        self::assertSame('15.50', $result['rows'][0]['amount']);
        self::assertSame('checkout', $result['rows'][0]['source']);
        $stream = fopen('php://temp', 'w+');
        $register->writeCsv($stream, $result['rows']);
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        self::assertStringContainsString("'=example", $csv);
        self::assertStringNotContainsString('donor_email', $csv);
    }
}
