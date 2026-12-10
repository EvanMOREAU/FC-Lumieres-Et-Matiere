<?php

namespace App\Service;

use App\Entity\AbonneLettre;
use App\Entity\Campagne;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Les e-mails aux inscrits : confirmation d'inscription et lettres d'information. */
class Lettre
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%app.email_site%')] private readonly string $expediteur,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {
    }

    /** Signature des liens personnels : on ne peut ni deviner ni fabriquer le lien d'une autre personne. */
    public function signature(AbonneLettre $a, string $usage): string
    {
        return substr(hash_hmac('sha256', $usage.'|'.$a->getId().'|'.$a->getEmail(), $this->secret), 0, 32);
    }

    public function demanderConfirmation(AbonneLettre $a): void
    {
        $this->mailer->send((new TemplatedEmail())
            ->from($this->expediteur)
            ->to($a->getEmail())
            ->subject('Confirmez votre inscription à la lettre de l\'atelier')
            ->htmlTemplate('emails/confirmation.html.twig')
            ->context(['lien' => $this->lien('lettre_confirmer', $a, 'confirmer')]));
    }

    /** Sans inscrit, c'est un essai : le lien de désinscription ne mène à personne. */
    public function envoyer(Campagne $c, string $adresse, ?AbonneLettre $a = null): void
    {
        $desinscription = $a ? $this->lien('lettre_desinscrire', $a, 'quitter') : null;
        $mail = (new TemplatedEmail())
            ->from($this->expediteur)
            ->to($adresse)
            ->subject($c->getSujet())
            ->htmlTemplate('emails/lettre.html.twig')
            ->context(['c' => $c, 'desinscription' => $desinscription]);
        if ($desinscription) {
            $mail->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$desinscription.'>');
            $mail->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }
        $this->mailer->send($mail);
    }

    private function lien(string $route, AbonneLettre $a, string $usage): string
    {
        return $this->urls->generate($route, ['id' => $a->getId(), 'signature' => $this->signature($a, $usage)], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
