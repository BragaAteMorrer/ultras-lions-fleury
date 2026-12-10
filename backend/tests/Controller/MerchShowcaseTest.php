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
        self::assertResponseRedirects();
        self::assertSame('/login', parse_url((string) $client->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $client->request('GET', '/table-de-vente/'.$id.'/acheter');
        self::assertResponseRedirects();
        self::assertSame('/login', parse_url((string) $client->getResponse()->headers->get('Location'), PHP_URL_PATH));
    }

    public function testPublicProductAndMemberAccessAndExpiredVisibility(): void
    {
        $client = static::createClient();
        $public = $this->item('public');
        $exclusive = $this->item('members');
        $expired = $this->item('public', new \DateTime('-1 day'));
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
        $client->request('POST', '/table-de-vente/'.$publicId.'/acheter');
        self::assertResponseRedirects('/table-de-vente/'.$publicId, 303);
        self::assertSame(5, static::getContainer()->get(EntityManagerInterface::class)->find(Merch::class, $publicId)->getTotalStock());
        $client->request('GET', '/table-de-vente/'.$expiredId);
        self::assertResponseStatusCodeSame(404);
        $client->loginUser($user);
        $client->request('GET', '/table-de-vente/'.$exclusiveId);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.merch-show-form');
        $client->request('POST', '/table-de-vente/panier/ajouter/'.$exclusiveId, ['size' => 'TU', 'quantity' => 1]);
        self::assertResponseRedirects('/panier');
    }
    public function testStaleGuestBasketCannotPayForNewlyRestrictedItem(): void
    {
        $client = static::createClient();
        $item = $this->item('public');
        $id = $item->getId();
        $client->request('POST', '/table-de-vente/panier/ajouter/'.$id, ['size' => 'TU', 'quantity' => 1]);
        self::assertResponseRedirects('/panier');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $stored = $em->find(Merch::class, $id);
        $stored->setAudience('members');
        $em->flush();

        $guest = ['email' => 'guest@example.test', 'first_name' => 'Test', 'last_name' => 'Visitor'];
        foreach (['/panier/checkout', '/panier/checkout-cash', '/table-de-vente/panier/checkout'] as $path) {
            $client->request('POST', $path, $guest);
            self::assertResponseRedirects('/panier');
        }
        $client->request('POST', '/table-de-vente/panier/checkout-widget', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($guest, JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(5, $em->find(Merch::class, $id)->getTotalStock());
        $client->request('GET', '/panier');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($item->getTitle(), $client->getResponse()->getContent() ?: '');
    }
}
