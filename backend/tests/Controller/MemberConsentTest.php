<?php
namespace App\Tests\Controller;

use App\Entity\InviteCode;
use App\Entity\User;
use App\Entity\UserAccountLink;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MemberConsentTest extends WebTestCase
{
    public function testInvitationMovesToRegistrationWithoutCodeInUrl(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $invite = new InviteCode();
        $em->persist($invite);
        $em->flush();
        $code = $invite->getCode();
        $crawler = $client->request('GET', '/invitation');
        $client->submit($crawler->filter('form[method="POST"]')->form(['inviteCode' => $code]));
        self::assertResponseRedirects('/register', 303);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="registration_form[inviteCode]"]');
        self::assertSame($code, $client->getCrawler()->filter('input[name="registration_form[inviteCode]"]')->attr('value'));
        self::assertSame('no-referrer', $client->getResponse()->headers->get('Referrer-Policy'));
    }

    public function testOnlyIntendedAccountCanExplicitlyAcceptAssociation(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = static fn () => (new User())->setEmail(bin2hex(random_bytes(8)).'@example.test')->setPassword('unused');
        $guardian = $user();
        $managed = $user();
        $outsider = $user();
        foreach ([$guardian, $managed, $outsider] as $u) { $em->persist($u); }
        $link = (new UserAccountLink())->setGuardian($guardian)->setManagedUser($managed)->setToken(bin2hex(random_bytes(32)));
        $em->persist($link);
        $em->flush();
        $id = $link->getId();
        $path = '/profil/tutelle/accepter/'.$link->getToken();
        $client->loginUser($outsider);
        $client->request('GET', $path);
        self::assertResponseStatusCodeSame(404);
        $client->loginUser($managed);
        $crawler = $client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertFalse(static::getContainer()->get(EntityManagerInterface::class)->find(UserAccountLink::class, $id)->isAccepted());
        $client->submit($crawler->selectButton("Accepter l'association")->form());
        self::assertResponseRedirects('/profil/'.$managed->getId(), 303);
        self::assertTrue(static::getContainer()->get(EntityManagerInterface::class)->find(UserAccountLink::class, $id)->isAccepted());
    }
}
