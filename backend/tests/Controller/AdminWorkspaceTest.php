<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminWorkspaceTest extends WebTestCase
{
    public function testDashboardExposesAdminModulesAndAccessibleNavigation(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = (new User())->setEmail('workspace-'.bin2hex(random_bytes(6)).'@example.test')
            ->setPassword('unused')->setVerified(true)->setRoles(['ROLE_ADMIN']);
        $em->persist($admin);
        $em->flush();
        $client->loginUser($admin);
        $client->request('GET', '/admin?period=7d');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#admin-nav-search');
        self::assertSelectorExists('.admin-nav-link[aria-current="page"][href="/admin"]');
        self::assertSelectorTextContains('#admin-shortcuts-title', 'Accès rapide');
        self::assertSelectorExists('.admin-nav a[href="/admin/buvette/preparation"]');
    }
}
