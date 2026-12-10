<?php

namespace App\Controller;

use App\Repository\MerchRepository;
use App\Repository\PostRepository;
use App\Repository\TicketRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SeoController extends AbstractController
{
    private const ORIGIN = 'https://ultraslions-fleury.fr';

    #[Route('/robots.txt', name: 'seo_robots', methods: ['GET'])]
    public function robots(): Response
    {
        return new Response("User-agent: *\nDisallow: /admin\nDisallow: /profil\nDisallow: /profile\nDisallow: /panier\nDisallow: /commande\nDisallow: /cartage\nDisallow: /merci\nDisallow: /register\nDisallow: /login\nDisallow: /invitation\nDisallow: /reset-password\nSitemap: ".self::ORIGIN."/sitemap.xml\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    #[Route('/sitemap.xml', name: 'seo_sitemap', methods: ['GET'])]
    public function sitemap(PostRepository $posts, MerchRepository $merch, TicketRepository $tickets): Response
    {
        $urls = [];
        $add = function (string $route, array $parameters = []) use (&$urls): void {
            $urls[] = self::ORIGIN.$this->generateUrl($route, $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
        };
        foreach (['home', 'post_index', 'merch_index', 'ticket_index', 'gallery_index', 'group_index', 'gadget_index', 'chant_index', 'gamephoto_index', 'donation_index'] as $route) {
            $add($route);
        }
        foreach ($posts->findPublicPosts(1000) as $post) {
            if ($post->getSlug() && $post->getCreatedAt() && $post->getCreatedAt() <= new \DateTimeImmutable()) {
                $add('post_show', ['slug' => $post->getSlug()]);
            }
        }
        foreach ($merch->findCatalogForUser(null, false) as $item) {
            $add('merch_show', ['id' => $item->getId()]);
        }
        foreach ($tickets->findPublicTickets(null) as $ticket) {
            $add('ticket_show', ['id' => $ticket->getId()]);
        }
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach (array_slice(array_unique($urls), 0, 10000) as $url) {
            $xml .= '<url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8')."</loc></url>\n";
        }
        $xml .= "</urlset>\n";
        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
