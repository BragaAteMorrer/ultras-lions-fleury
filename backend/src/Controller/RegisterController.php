<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegisterController extends AbstractController
{
    // Preserve old invitation links, but keep the token out of subsequent URLs.
    #[Route('/register/{code}', name: 'app_register_with_code', methods: ['GET', 'POST'])]
    public function register(string $code, Request $request): Response
    {
        if (strlen($code) > 100) {
            return $this->redirectToRoute('invitation_check');
        }
        $request->getSession()->set('member_invitation_code', $code);
        $response = $this->redirectToRoute('app_register', [], Response::HTTP_SEE_OTHER);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
