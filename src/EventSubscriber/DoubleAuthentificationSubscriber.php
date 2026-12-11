<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Garde l'administration : le mot de passe ne suffit pas, il faut aussi le code à 6 chiffres.
 * La session expire après une période d'inactivité et, dans tous les cas, au bout de 12 heures.
 */
class DoubleAuthentificationSubscriber implements EventSubscriberInterface
{
    public const SESSION = 'fc_2fa';
    private const INACTIVITE = 3600;
    private const DUREE_MAX = 43200;

    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%env(bool:ADMIN_2FA)%')] private readonly bool $active,
        #[Autowire('%kernel.environment%')] private readonly string $environnement,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // juste après le pare-feu (priorité 8)
        return [KernelEvents::REQUEST => ['surveiller', 5]];
    }

    public function surveiller(RequestEvent $event): void
    {
        $requete = $event->getRequest();
        $chemin = $requete->getPathInfo();
        if (!$event->isMainRequest() || !preg_match('#^/admin(/|$)#', $chemin)) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        $session = $requete->getSession();
        $maintenant = time();
        $debut = $session->get('fc_debut', $maintenant);
        $vu = $session->get('fc_vu', $maintenant);
        if ($maintenant - $vu > self::INACTIVITE || $maintenant - $debut > self::DUREE_MAX) {
            $this->security->logout(false);
            $session->invalidate();
            $event->setResponse($this->renvoyer($requete->getContentTypeFormat(), 'connexion'));

            return;
        }
        $session->set('fc_debut', $debut);
        $session->set('fc_vu', $maintenant);

        // les pages qui permettent justement de passer le second contrôle
        if (\in_array($chemin, ['/admin/verification', '/admin/securite/activer'], true)) {
            return;
        }
        // ADMIN_2FA=0 sert au développement ; en production, le réglage est ignoré
        if (!$this->active && 'prod' !== $this->environnement) {
            return;
        }
        // déjà passé : code à 6 chiffres, ou connexion par clé d'accès (vérifiée sur l'appareil)
        if ($session->get(self::SESSION) === $user->getId()) {
            return;
        }
        if (!$user->getTotpCle()) {
            $event->setResponse($this->renvoyer($requete->getContentTypeFormat(), 'admin_securite_activer'));
        } else {
            $event->setResponse($this->renvoyer($requete->getContentTypeFormat(), 'admin_verification'));
        }
    }

    private function renvoyer(?string $format, string $route): RedirectResponse|JsonResponse
    {
        return 'json' === $format
            ? new JsonResponse(['ok' => false, 'message' => 'Votre session a expiré : rechargez la page.'], 403)
            : new RedirectResponse($this->urls->generate($route));
    }
}
