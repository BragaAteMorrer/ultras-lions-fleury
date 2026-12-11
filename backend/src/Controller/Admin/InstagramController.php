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
                $action = $request->request->getString('action', 'sync');
                if ($action === 'sync') {
                    $count = $feed->sync();
                    $this->addFlash('success', sprintf('%d publication(s) synchronisée(s).', $count));
                } else {
                    $feed->moderate($request->request->getString('id'), $action);
                    $this->addFlash('success', 'Visibilité de la publication mise à jour.');
                }
            } catch (\Throwable) {
                $this->addFlash('warning', 'Opération impossible. Vérifier la connexion, la publication ou une synchronisation en cours.');
            }
            return $this->redirectToRoute('admin_instagram', [], Response::HTTP_SEE_OTHER);
        }
        try { $moderation = $feed->moderation(); $moderationError = false; }
        catch (\RuntimeException) { $moderation = ['hidden' => [], 'pinned' => []]; $moderationError = true; }
        return $this->render('admin/instagram.html.twig', [
            'moderation' => $moderation, 'moderationError' => $moderationError,
            'configured' => $feed->configured(), 'snapshot' => $feed->snapshot(),
            'publicCount' => count($feed->publicItems()), 'adminNavigation' => $navigation->navigation(),
        ]);
    }
}
