<?php

namespace App\Service;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminNavigationBuilder
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function navigation(): array
    {
        return [
            ['label' => 'Pilotage', 'items' => [
                $this->route('Tableau de bord', 'bi bi-speedometer2', 'app_admin_dashboard_index'),
                $this->route('Retour au site', 'bi bi-arrow-left', 'home'),
            ]],
            ['label' => 'Table de vente', 'items' => [
                $this->crud('Commandes', 'bi bi-receipt', 'commandes-merch'),
                $this->crud('Articles', 'bi bi-bag', 'merch'),
                $this->crud('Stocks', 'bi bi-box-seam', 'stocks-merch'),
                $this->route('Vente physique', 'bi bi-cash-coin', 'app_admin_merch_physical_sale_new'),
                $this->route('Import SumUp', 'bi bi-filetype-csv', 'app_admin_merch_sumup_import'),
                $this->crud('Catégories', 'bi bi-list-ul', 'categories-merch'),
                $this->crud('Historique des gadgets', 'bi bi-stars', 'gadgets'),
            ]],
            ['label' => 'Billetterie', 'items' => [
                $this->crud('Matchs et billets', 'bi bi-ticket-perforated', 'billets'),
                $this->crud('Commandes billets', 'bi bi-receipt', 'commandes-billets'),
                $this->crud('Pré-inscriptions', 'bi bi-card-checklist', 'preinscriptions-billetweb'),
                $this->crud('Catégories billets', 'bi bi-list-ul', 'categories-billetterie'),
            ]],
            ['label' => 'Buvette', 'items' => [
                $this->route('Préparation et retrait', 'bi bi-cup-hot', 'admin_refreshment_fulfillment'),
                $this->crud('Précommandes', 'bi bi-cart-check', 'buvette-commandes'),
                $this->crud('Produits', 'bi bi-cup-straw', 'buvette-produits'),
                $this->crud('Catégories', 'bi bi-tags', 'buvette-categories'),
                $this->crud('Rapports et envois', 'bi bi-envelope-check', 'buvette-rapports'),
            ]],
            ['label' => 'Finances', 'items' => [
                $this->route('Registre de rapprochement', 'bi bi-journal-check', 'admin_finance_register'),
                $this->route('Paiements à régulariser', 'bi bi-exclamation-triangle', 'admin_payment_reviews'),
                $this->crud('Paiements SumUp', 'bi bi-credit-card', 'paiements'),
                $this->crud('Dons', 'bi bi-heart', 'dons'),
            ]],
            ['label' => 'Membres et adhésions', 'items' => [
                $this->crud('Utilisateurs', 'bi bi-people', 'utilisateurs'),
                $this->crud('Cartages', 'bi bi-person-vcard', 'cartages'),
                $this->crud('QR codes', 'bi bi-qr-code', 'qr-cartage'),
                $this->crud('Codes d’accès', 'bi bi-key', 'codes-acces'),
                $this->route($this->translator->trans('admin.navigation.mailing'), 'bi bi-envelope', 'app_admin_mailing'),
                $this->route('Suivi des envois', 'bi bi-envelope-check', 'admin_delivery_status'),
            ]],
            ['label' => 'Communication et contenu', 'items' => [
                $this->crud('Actualités', 'bi bi-newspaper', 'articles'),
                $this->route('Instagram', 'bi bi-instagram', 'admin_instagram'),
                $this->crud('Événements', 'bi bi-calendar-event', 'evenements'),
                $this->crud('Galeries', 'bi bi-images', 'galeries'),
                $this->crud('Médias', 'bi bi-collection-play', 'medias'),
                $this->crud('Pages', 'bi bi-file-earmark-text', 'pages'),
                $this->crud('Chants', 'bi bi-music-note-beamed', 'chants'),
                $this->crud('Le groupe', 'bi bi-people', 'groupe'),
                $this->crud('Linktree', 'bi bi-link-45deg', 'linktree'),
                $this->crud('Catégories contenu', 'bi bi-tags', 'categories-contenu'),
            ]],
            ['label' => 'Configuration', 'items' => [
                $this->crud('Configuration site', 'bi bi-gear', 'configuration'),
            ]],
        ];
    }

    public function quickActions(): array
    {
        return [
            $this->crud('Articles', 'bi bi-newspaper', 'articles', 'Publier et modifier les actualites.'),
            $this->crud('Medias', 'bi bi-images', 'medias', 'Photos, videos et fichiers partages.'),
            $this->crud('Merch', 'bi bi-bag', 'merch', 'Produits, gadgets et stocks.'),
            $this->crud('Dons', 'bi bi-heart', 'dons', 'Suivi des soutiens et paiements.' ),
            $this->route('Vente physique', 'bi bi-cash-coin', 'app_admin_merch_physical_sale_new', 'Encaisser une vente hors ligne et mettre le stock a jour.'),
            $this->route('Import SumUp', 'bi bi-filetype-csv', 'app_admin_merch_sumup_import', 'Rapprocher un export CSV SumUp avec les stocks locaux.'),
            $this->route('Paiements à régulariser', 'bi bi-exclamation-triangle', 'admin_payment_reviews', 'Traiter les paiements reçus nécessitant une intervention manuelle.'),
            $this->crud('Billetterie', 'bi bi-ticket-perforated', 'billets', 'Matchs, tarifs et disponibilites.'),
            $this->crud('Cartage', 'bi bi-person-vcard', 'cartages', 'Demandes, paiements et validations.'),
            $this->route($this->translator->trans('admin.navigation.mailing'), 'bi bi-envelope', 'app_admin_mailing', 'Communication aux utilisateurs.'),
        ];
    }

    private function route(string $label, string $icon, string $route, ?string $description = null): array
    {
        return [
            'label' => $label,
            'icon' => $icon,
            'url' => $this->urlGenerator->generate($route),
            'description' => $description,
        ];
    }

    private function crud(string $label, string $icon, string $resource, ?string $description = null): array
    {
        return [
            'label' => $label,
            'icon' => $icon,
            'url' => $this->urlGenerator->generate('custom_admin_crud_index', ['resource' => $resource]),
            'description' => $description,
        ];
    }
}
