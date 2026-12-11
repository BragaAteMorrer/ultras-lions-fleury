<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\InviteCode;
use App\Form\RegistrationFormType;
use App\Repository\InviteCodeRepository;
use App\Service\MailService;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, UserPasswordHasherInterface $passwordHasher, InviteCodeRepository $inviteRepo, EntityManagerInterface $em, MailService $mailService): Response
    {
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('profile_show', ['id' => $this->getUser()->getId()]);
        }
        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->get('inviteCode')->setData((string) $request->getSession()->get('member_invitation_code', ''));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $code = trim((string) $form->get('inviteCode')->getData());
            $invite = $inviteRepo->findOneBy(['code' => $code]);
            if (!$invite || !$invite->isValid()) {
                $form->get('inviteCode')->addError(new FormError('Code d’invitation invalide, déjà utilisé ou expiré.'));
            } else {
                $user->setPassword($passwordHasher->hashPassword($user, $form->get('plainPassword')->getData()));
                $user->setRoles(['ROLE_USER']);
                $file = $form->get('photoProfil')->getData();
                $savedPath = null;
                $connection = $em->getConnection();
                $connection->beginTransaction();
                try {
                    // Both legacy and current registration paths share this lock.
                    $em->lock($invite, LockMode::PESSIMISTIC_WRITE);
                    $em->refresh($invite);
                    if (!$invite->isValid()) {
                        $connection->rollBack();
                        $form->get('inviteCode')->addError(new FormError('Ce code n’est plus disponible.'));
                    } else {
                        if ($file !== null) {
                            $dir = $this->getParameter('kernel.project_dir').'/public/uploads/profils';
                            (new Filesystem())->mkdir($dir);
                            $extension = match ($file->getMimeType()) {
                                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                                default => throw new \LogicException('Format de photo non autorisé.'),
                            };
                            $filename = bin2hex(random_bytes(16)).'.'.$extension;
                            $file->move($dir, $filename);
                            $savedPath = $dir.'/'.$filename;
                            $user->setPhotoProfil($filename);
                        }
                        $invite->setUsed(true);
                        $em->persist($user);
                        $em->flush();
                        $connection->commit();
                        $request->getSession()->remove('member_invitation_code');
                        try {
                            $mailService->send(to: $user->getEmail(), subject: 'Bienvenue chez les Ultras Lions', template: 'email/welcome.html.twig', context: ['user' => $user]);
                        } catch (\Throwable) {
                            $this->addFlash('warning', 'Compte créé. Le mail de bienvenue n’a pas pu être envoyé.');
                        }
                        $this->addFlash('success', 'Bienvenue dans les Ultras Lions ! Connecte-toi pour accéder à ton espace.');
                        return $this->redirectToRoute('app_login', [], Response::HTTP_SEE_OTHER);
                    }
                } catch (\Throwable $e) {
                    if ($connection->isTransactionActive()) { $connection->rollBack(); }
                    if ($savedPath !== null) { (new Filesystem())->remove($savedPath); }
                    if (!$e instanceof UniqueConstraintViolationException) { throw $e; }
                    $this->addFlash('danger', 'Cette adresse est déjà utilisée. Connecte-toi ou récupère ton mot de passe.');
                    return $this->redirectToRoute('app_register', [], Response::HTTP_SEE_OTHER);
                }
            }
        }
        $response = $this->render('security/register.html.twig', ['form' => $form]);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
