<?php

namespace App\Controller\Admin;

use App\Entity\CheckoutEmailDelivery;
use App\Entity\RefreshmentReport;
use App\Service\AdminNavigationBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DeliveryStatusController extends AbstractController
{
    #[Route('/admin/communication/envois', name: 'admin_delivery_status', methods: ['GET'])]
    public function index(EntityManagerInterface $em, AdminNavigationBuilder $navigation): Response
    {
        $repo = $em->getRepository(CheckoutEmailDelivery::class);
        $reports = $em->getRepository(RefreshmentReport::class);
        $checkoutCounts = [];
        $reportCounts = [];
        foreach (['pending', 'sending', 'sent', 'uncertain'] as $status) {
            $checkoutCounts[$status] = $repo->count(['status' => $status]);
            $reportCounts[$status] = $reports->count(['deliveryStatus' => $status]);
        }
        return $this->render('admin/delivery_status.html.twig', [
            'checkoutCounts' => $checkoutCounts,
            'reportCounts' => $reportCounts,
            'jobs' => $repo->findBy(['status' => ['sending', 'uncertain']], ['id' => 'DESC'], 50),
            'adminNavigation' => $navigation->navigation(),
        ]);
    }
}
