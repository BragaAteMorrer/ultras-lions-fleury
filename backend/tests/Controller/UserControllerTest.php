<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $adminEmail;
    private function em(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }
    private function user(array $roles = ['ROLE_USER']): User
    {
        $user = (new User())->setEmail('crud-'.bin2hex(random_bytes(6)).'@example.test')->setRoles($roles)->setVerified(true);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'OriginalP@ss1'));
        $this->em()->persist($user);
        $this->em()->flush();
        return $user;
    }
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $admin = $this->user(['ROLE_ADMIN']);
        $this->adminEmail = $admin->getEmail();
        $this->client->loginUser($admin);
    }
    public function testIndex(): void
    {
        $this->client->request('GET', '/user');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $this->adminEmail);
    }
    public function testNew(): void
    {
        $email = 'new-'.bin2hex(random_bytes(6)).'@example.test';
        $this->client->request('GET', '/user/new');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Save', ['user[email]'=>$email, 'user[roles]'=>['ROLE_USER'], 'user[plainPassword]'=>'TestingP@ss1', 'user[verified]'=>true]);
        self::assertResponseRedirects('/user');
        $user = $this->em()->getRepository(User::class)->findOneBy(['email'=>$email]);
        self::assertInstanceOf(User::class, $user);
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'TestingP@ss1'));
        self::assertNotSame('TestingP@ss1', $user->getPassword());
    }
    public function testShow(): void
    {
        $fixture = $this->user();
        $this->client->request('GET', '/user/'.$fixture->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $fixture->getEmail());
    }
    public function testEdit(): void
    {
        $fixture = $this->user();
        $id = $fixture->getId();
        $email = 'edited-'.bin2hex(random_bytes(6)).'@example.test';
        $this->client->request('GET', '/user/'.$id.'/edit');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Update', ['user[email]'=>$email, 'user[roles]'=>['ROLE_USER'], 'user[plainPassword]'=>'ChangedP@ss1', 'user[verified]'=>true]);
        self::assertResponseRedirects('/user');
        $this->em()->clear();
        $updated = $this->em()->find(User::class, $id);
        self::assertSame($email, $updated->getEmail());
        self::assertTrue($updated->isVerified());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($updated, 'ChangedP@ss1'));
        self::assertNotSame('ChangedP@ss1', $updated->getPassword());
    }
    public function testRemove(): void
    {
        $fixture = $this->user();
        $id = $fixture->getId();
        $crawler = $this->client->request('GET', '/user/'.$id);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[action="/user/'.$id.'"]')->form();
        $this->client->submit($form);
        self::assertResponseRedirects('/user');
        $this->em()->clear();
        self::assertNull($this->em()->find(User::class, $id));
    }
    public function testNonAdminCannotAccessUserManagement(): void
    {
        $this->client->loginUser($this->user());
        $this->client->request('GET', '/user');
        self::assertResponseStatusCodeSame(403);
    }
}
