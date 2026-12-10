<?php
namespace App\Tests\Controller;

use App\Entity\Merch;
use App\Entity\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeShowcaseTest extends WebTestCase
{
    public function testHomePromotesUpcomingMatchAndMemberCollectionWithoutTracking(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $title = 'Vitrine '.bin2hex(random_bytes(6));
        $merch = (new Merch())->setTitle($title)->setPrice(20)->setMemberPrice(15)->setAudience('members');
        $match = (new Ticket())->setTitle('Match de recette')->setOpponent('Équipe recette')
            ->setMatchDate(new \DateTime('+1 hour'))->setPrice(10)->setStock(0)->setOpenToGuests(false);
        $em->persist($merch);
        $em->persist($match);
        $em->flush();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#se-carter a[href="/invitation"]');
        self::assertSelectorTextContains('#collection', $title);
        self::assertSelectorTextContains('#collection', 'Exclusivité membres');
        self::assertSelectorExists('meta[name="description"]');
        self::assertSelectorNotExists('script[src*="googletagmanager.com"]');
    }
}
