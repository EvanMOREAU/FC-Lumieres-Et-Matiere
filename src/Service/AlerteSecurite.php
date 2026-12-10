<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Prévient par e-mail le titulaire d'un compte de ce qui touche à sa sécurité. */
class AlerteSecurite
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly RequestStack $requetes,
        private readonly UserRepository $comptes,
        private readonly RateLimiterFactoryInterface $alertesLimiter,
        #[Target('securite.logger')] private readonly LoggerInterface $journal,
        #[Autowire('%app.email_site%')] private readonly string $expediteur,
    ) {
    }

    /** @param string|null $adresse autre destinataire (ancienne adresse après un changement) */
    public function prevenir(User $compte, string $objet, string $detail = '', ?string $adresse = null): void
    {
        $adresse ??= $compte->getEmail();
        // quelques messages par heure et par sujet suffisent : une attaque ne doit pas noyer la boîte
        if (!$this->alertesLimiter->create(hash('sha256', $adresse.'|'.$objet))->consume()->isAccepted()) {
            return;
        }
        try {
            $this->mailer->send((new TemplatedEmail())
                ->from($this->expediteur)
                ->to($adresse)
                ->subject('Sécurité — '.$objet)
                ->htmlTemplate('emails/securite.html.twig')
                ->context([
                    'objet' => $objet,
                    'detail' => $detail,
                    'quand' => new \DateTimeImmutable(),
                    'ip' => $this->requetes->getMainRequest()?->getClientIp(),
                    'appareil' => mb_substr((string) $this->requetes->getMainRequest()?->headers->get('User-Agent'), 0, 200),
                ]));
        } catch (\Throwable $e) {
            // une panne d'envoi ne doit jamais bloquer la connexion
            $this->journal->error('Alerte non envoyée : '.$e->getMessage(), ['objet' => $objet]);
        }
    }

    public function prevenirDeveloppeurs(string $objet, string $detail = ''): int
    {
        $n = 0;
        foreach ($this->comptes->findAll() as $compte) {
            if (\in_array('ROLE_DEVELOPPEUR', $compte->getRoles(), true)) {
                $this->prevenir($compte, $objet, $detail);
                ++$n;
            }
        }

        return $n;
    }
}
