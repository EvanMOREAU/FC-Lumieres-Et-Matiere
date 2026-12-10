<?php

namespace App\EventSubscriber;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AlerteSecurite;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/** Journal des connexions (var/log/securite.log en production). */
class JournalSecuriteSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Target('securite.logger')] private readonly LoggerInterface $journal,
        private readonly AlerteSecurite $alertes,
        private readonly UserRepository $comptes,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'reussie', LoginFailureEvent::class => 'echec', LogoutEvent::class => 'sortie'];
    }

    public function reussie(LoginSuccessEvent $e): void
    {
        $e->getRequest()->getSession()->remove(DoubleAuthentificationSubscriber::SESSION);
        $e->getRequest()->getSession()->remove('fc_debut');
        $e->getRequest()->getSession()->remove('fc_vu');
        $user = $e->getUser();
        if ($user instanceof User && $user->noterIp((string) $e->getRequest()->getClientIp())) {
            $this->alertes->prevenir($user, 'Connexion depuis une nouvelle adresse', 'Votre mot de passe vient d\'être saisi depuis une adresse jamais vue.');
            $this->em->flush();
        }
        $this->journal->info('Mot de passe accepté', ['compte' => $e->getUser()->getUserIdentifier(), 'ip' => $e->getRequest()->getClientIp()]);
    }

    public function echec(LoginFailureEvent $e): void
    {
        $this->journal->warning('Connexion refusée', [
            'compte' => mb_substr($e->getRequest()->request->getString('email'), 0, 180),
            'ip' => $e->getRequest()->getClientIp(),
        ]);
        $this->signalerBlocage($e);
    }

    private function signalerBlocage(LoginFailureEvent $e): void
    {
        if (!$e->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
            return;
        }
        $compte = $this->comptes->findOneBy(['email' => mb_strtolower(trim($e->getRequest()->request->getString('email')))]);
        if ($compte) {
            $this->alertes->prevenir($compte, 'Trop de mots de passe refusés', 'Quelqu\'un a essayé plusieurs fois d\'entrer dans votre compte. La connexion est bloquée pour un moment.');
        }
    }

    public function sortie(LogoutEvent $e): void
    {
        $this->journal->info('Déconnexion', ['compte' => $e->getToken()?->getUserIdentifier(), 'ip' => $e->getRequest()->getClientIp()]);
    }
}
