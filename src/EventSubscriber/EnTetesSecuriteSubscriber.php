<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** En-têtes qui demandent au navigateur de bloquer scripts injectés, mise en cadre et fuites. */
class EnTetesSecuriteSubscriber implements EventSubscriberInterface
{
    private const CSP = "default-src 'self'; script-src 'self'; "
        ."style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
        ."img-src 'self' data: blob:; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; "
        ."object-src 'none'; base-uri 'self'; form-action 'self'";

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'ajouter'];
    }

    public function ajouter(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $requete = $event->getRequest();
        $h = $event->getResponse()->headers;
        $h->set('Content-Security-Policy', self::CSP);
        $h->set('X-Content-Type-Options', 'nosniff');
        // SAMEORIGIN et non DENY : l'éditeur visuel affiche le site dans un cadre
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if ($requete->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        // rien de l'administration ne doit rester dans un cache
        if (preg_match('#^/(admin|connexion)(/|$)#', $requete->getPathInfo())) {
            $h->set('Cache-Control', 'no-store, private');
            $h->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
