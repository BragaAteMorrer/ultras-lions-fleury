<?php
namespace App\Tests\Service;

use App\Entity\Merch;
use App\Entity\MerchStock;
use App\Service\MerchPhysicalSaleManager;
use App\Repository\MerchOrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MerchPhysicalSaleManagerTest extends KernelTestCase
{
    public function testImportDoesNotDecrementStockTwiceAndFreeSaleCostsNothing(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $merch = (new Merch())->setTitle('Stock test '.bin2hex(random_bytes(6)))->setPrice(20);
        $stock = (new MerchStock())->setSize('TU')->setQuantity(5);
        $merch->addStock($stock);
        $em->persist($merch);
        $em->flush();
        $manager = static::getContainer()->get(MerchPhysicalSaleManager::class);
        $ref = bin2hex(random_bytes(12));
        $order = $manager->recordSale($merch, 'TU', 2, 'sumup_import', sumupReference: $ref, createdAt: new \DateTimeImmutable('2042-06-11 12:00:00'), unitPrice: 15.0);
        self::assertSame(30.0, $order->getTotalPrice());
        self::assertSame(3, $stock->getQuantity());
        try {
            $manager->recordSale($merch, 'TU', 2, 'sumup_import', sumupReference: $ref, unitPrice: 15.0);
            self::fail('Duplicate transaction was accepted.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('déjà enregistrées', $e->getMessage());
        }
        self::assertSame(3, $stock->getQuantity());
        $free = $manager->recordSale($merch, 'TU', 1, 'free');
        self::assertSame(0.0, $free->getTotalPrice());
        self::assertSame(2, $stock->getQuantity());
        self::assertSame(['sumupPos' => 0.0, 'sumupImport' => 30.0], static::getContainer()->get(MerchOrderRepository::class)->physicalSalesSummary(new \DateTimeImmutable('2042-06-11 00:00:00'), new \DateTimeImmutable('2042-06-11 23:59:59')));
    }
}
