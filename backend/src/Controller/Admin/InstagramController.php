<?php

namespace App\Controller\Admin;

use App\Service\AdminNavigationBuilder;
use App\Service\InstagramFeed;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class InstagramController extends AbstractController
{
    #[Route('/admin/communication/instagram', name: 'admin_instagram', methods: ['GET', 'POST'])]
    public function index(Request $request, InstagramFeed $feed, AdminNavigationBuilder $navigation): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('instagram_sync', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Formulaire invalide.');
            }
            try {
                $count = $feed->sync();
                $this->addFlash('success', sprintf('%d publication(s) synchronisée(s).', $count));
            } catch (\Throwable) {
                $this->addFlash('warning', 'Synchronisation impossible. Vérifier la connexion Meta. Dernier cache conservé.');
            }
            return $this->redirectToRoute('admin_instagram', [], Response::HTTP_SEE_OTHER);
        }
        return $this->render('admin/instagram.html.twig', [
            'configured' => $feed->configured(), 'snapshot' => $feed->snapshot(),
            'publicCount' => count($feed->publicItems()), 'adminNavigation' => $navigation->navigation(),
        ]);
    }
}
