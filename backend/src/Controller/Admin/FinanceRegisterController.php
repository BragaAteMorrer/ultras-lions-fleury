<?php

namespace App\Controller\Admin;

use App\Service\AdminNavigationBuilder;
use App\Service\FinanceReconciliationRegister;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class FinanceRegisterController extends AbstractController
{
    #[Route('/admin/finances/rapprochement', name: 'admin_finance_register', methods: ['GET'])]
    public function index(Request $request, FinanceReconciliationRegister $register, AdminNavigationBuilder $navigation): Response
    {
        $today = new \DateTimeImmutable('today');
        $from = $this->parseDate($request->query->getString('from', $today->modify('first day of this month')->format('Y-m-d')));
        $to = $this->parseDate($request->query->getString('to', $today->format('Y-m-d')));
        if ($from > $to || $from->diff($to)->days > 365) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Période invalide : sélectionner au maximum 366 jours.');
        }
        $data = $register->read($from, $to->modify('+1 day'));
        if ($request->query->getString('format') === 'csv') {
            if ($data['truncated']) {
                throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Trop de lignes : réduire la période avant export.');
            }
            return new StreamedResponse(static function () use ($register, $data): void {
                $stream = fopen('php://output', 'w');
                $register->writeCsv($stream, $data['rows']);
                fclose($stream);
            }, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="rapprochement-'.$from->format('Y-m-d').'-'.$to->format('Y-m-d').'.csv"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        $response = $this->render('admin/finance_register.html.twig', [
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
            'count' => count($data['rows']), 'rows' => array_slice($data['rows'], 0, 100),
            'truncated' => $data['truncated'], 'adminNavigation' => $navigation->navigation(),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    private function parseDate(string $value): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Date invalide.');
        }
        return $date;
    }
}
