<?php
namespace App\Tests\Controller;

use App\Entity\PaymentCheckout;
use App\Entity\Ticket;
use App\Service\SumupService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LegacyPaymentGuardTest extends WebTestCase
{
    public function testLegacyReservationCannotCreatePaidOrderOrConsumeStock(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $ticket = (new Ticket())->setTitle('Réservation test')->setOpponent('Test')
            ->setMatchDate(new \DateTime('+1 day'))->setPrice(12)->setStock(4);
        $em->persist($ticket);
        $em->flush();
        $id = $ticket->getId();
        $client->request('POST', '/billetterie/'.$id.'/reserver', ['quantity' => 3]);
        self::assertResponseRedirects('/billetterie/'.$id, 303);
        self::assertSame(4, static::getContainer()->get(EntityManagerInterface::class)->find(Ticket::class, $id)->getStock());
    }

    public function testUnrelatedGuestCannotProcessCheckoutThroughLegacyApm(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $checkout = (new PaymentCheckout())->setType('ticket')->setStatus('pending')
            ->setCheckoutReference(bin2hex(random_bytes(6)))->setSumupCheckoutId(bin2hex(random_bytes(8)))
            ->setAmount(15)->setCurrency('EUR')->setCreatedAt(new \DateTime())->setCart([]);
        $em->persist($checkout);
        $em->flush();
        $sumup = $this->createMock(SumupService::class);
        $sumup->expects(self::never())->method('processCheckout');
        static::getContainer()->set(SumupService::class, $sumup);
        $client->request('POST', '/billetterie/panier/apm', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['checkoutId' => $checkout->getSumupCheckoutId(), 'paymentType' => 'test'], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(404);
    }
}
