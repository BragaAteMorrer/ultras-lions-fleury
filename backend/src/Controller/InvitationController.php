<?php

namespace App\Controller;

use App\Entity\InviteCode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class InvitationController extends AbstractController
{
    #[Route('/invitation', name: 'invitation_check')]
    public function invitation(Request $request, EntityManagerInterface $em): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('member_invitation', $request->request->getString('_token'))) {
                $this->addFlash('danger', 'Formulaire expiré. Réessaie.');
                return $this->redirectToRoute('invitation_check');
            }
            $codeValue = trim($request->request->getString('inviteCode'));

            $invite = $em->getRepository(InviteCode::class)->findOneBy(['code' => $codeValue]);

            if (!$invite) {
                $this->addFlash('error', '❌ Code invalide');
            } elseif ($invite->isUsed()) {
                $this->addFlash('error', '❌ Ce code a déjà été utilisé');
            } elseif ($invite->getExpiresAt() < new \DateTime()) {
                $this->addFlash('error', '❌ Ce code est expiré');
            } else {
                // ✔ Code valide → On redirige vers l'inscription
                $request->getSession()->set('member_invitation_code', $invite->getCode());
                return $this->redirectToRoute('app_register', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('security/invitation.html.twig');
    }
}
