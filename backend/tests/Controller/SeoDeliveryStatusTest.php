<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SeoDeliveryStatusTest extends WebTestCase
{
    public function testSitemapUsesCanonicalDomainAndExcludesPrivateRoutes(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sitemap.xml');
        self::assertResponseIsSuccessful();
        $body = $client->getResponse()->getContent();
        self::assertStringContainsString('https://ultraslions-fleury.fr/', $body);
        self::assertStringNotContainsString('/admin', $body);
        self::assertStringNotContainsString('/profil', $body);
        self::assertNotFalse(simplexml_load_string($body));
        $client->request('GET', '/robots.txt');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Sitemap: https://ultraslions-fleury.fr/sitemap.xml', $client->getResponse()->getContent());
    }

    public function testDeliveryOverviewIsAdminOnly(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $member = (new User())->setEmail('member-'.bin2hex(random_bytes(6)).'@example.test')->setPassword('unused');
        $admin = (new User())->setEmail('admin-'.bin2hex(random_bytes(6)).'@example.test')->setPassword('unused')->setRoles(['ROLE_ADMIN']);
        $em->persist($member);
        $em->persist($admin);
        $em->flush();
        $client->loginUser($member);
        $client->request('GET', '/admin/communication/envois');
        self::assertResponseStatusCodeSame(403);
        $client->loginUser($admin);
        $client->request('GET', '/admin/communication/envois');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Suivi des envois');
    }
}
