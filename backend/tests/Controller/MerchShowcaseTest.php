<?php

namespace App\Tests\Controller;

use App\Entity\Merch;
use App\Entity\MerchStock;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MerchShowcaseTest extends WebTestCase
{
    private function item(string $audience, ?\DateTimeInterface $until = null): Merch
    {
        $item = (new Merch())->setTitle('Collection '.bin2hex(random_bytes(6)))
            ->setPrice(20)->setMemberPrice(15)->setAudience($audience)->setPublicUntil($until);
        $item->addStock((new MerchStock())->setSize('TU')->setQuantity(5));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($item);
        $em->flush();
        return $item;
    }

    public function testGuestCanDiscoverButCannotBuyExclusiveProduct(): void
    {
        $client = static::createClient();
        $item = $this->item('members');
        $id = $item->getId();
        $client->request('GET', '/table-de-vente/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.merch-grid-wrap', $item->getTitle());
        $client->request('GET', '/table-de-vente/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.merch-buy-card', 'Réservé aux membres');
        self::assertSelectorNotExists('form.merch-show-form');
        $client->request('POST', '/table-de-vente/panier/ajouter/'.$id, ['size' => 'TU', 'quantity' => 1]);
        self::assertResponseRedirects('/login');
        $client->request('GET', '/table-de-vente/'.$id.'/acheter');
        self::assertResponseRedirects('/login');
    }

    public function testPublicProductAndMemberAccessAndExpiredVisibility(): void
    {
        $client = static::createClient();
        $public = $this->item('public');
        $exclusive = $this->item('members');
        $expired = $this->item('public', new \DateTimeImmutable('-1 day'));
        $publicId = $public->getId();
        $exclusiveId = $exclusive->getId();
        $expiredId = $expired->getId();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail('showcase-'.bin2hex(random_bytes(6)).'@example.test')->setPassword('unused');
        $em->persist($user);
        $em->flush();
        $client->request('GET', '/table-de-vente/'.$publicId);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.merch-show-form');
        $client->request('GET', '/table-de-vente/'.$expiredId);
        self::assertResponseStatusCodeSame(404);
        $client->loginUser($user);
        $client->request('GET', '/table-de-vente/'.$exclusiveId);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.merch-show-form');
        $client->request('POST', '/table-de-vente/panier/ajouter/'.$exclusiveId, ['size' => 'TU', 'quantity' => 1]);
        self::assertResponseRedirects('/panier');
    }
}
