<?php

namespace App\Controller\Admin;

use App\Entity\Passkey;
use App\Entity\User;
use App\EventSubscriber\DoubleAuthentificationSubscriber;
use App\Security\QrCode;
use App\Security\Totp;
use App\Service\AlerteSecurite;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Double authentification : activation, saisie du code à la connexion, codes de secours. */
class SecuriteAdminController extends AbstractController
{
    public function __construct(
        private readonly Totp $totp,
        private readonly EntityManagerInterface $em,
        private readonly RateLimiterFactoryInterface $codeConnexionLimiter,
        #[Target('securite.logger')] private readonly LoggerInterface $journal,
        private readonly AlerteSecurite $alertes,
    ) {
    }

    #[Route('/admin/verification', name: 'admin_verification', methods: ['GET', 'POST'])]
    public function verification(Request $request): Response
    {
        $user = $this->utilisateur();
        $cle = $user->getTotpCle() ? $this->totp->dechiffrer($user->getTotpCle()) : null;
        if (!$user->getTotpCle() || $request->getSession()->get(DoubleAuthentificationSubscriber::SESSION) === $user->getId()) {
            return $this->redirectToRoute('admin');
        }

        $erreur = null;
        if ($request->isMethod('POST')) {
            $limite = $this->codeConnexionLimiter->create((string) $user->getId());
            if (!$this->isCsrfTokenValid('verification', $request->request->getString('_token'))) {
                $erreur = 'La page a expiré : saisissez à nouveau le code.';
            } elseif (!$limite->consume()->isAccepted()) {
                $erreur = "Trop d'essais. Patientez un quart d'heure avant de réessayer.";
                $this->alertes->prevenir($user, 'Trop de codes refusés', 'Votre mot de passe a été accepté, mais le code à 6 chiffres a été refusé plusieurs fois.');
                $this->journal->warning('Trop de codes refusés', ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);
            } else {
                $code = trim($request->request->getString('code'));
                $pas = null !== $cle ? $this->totp->verifier($cle, $code, $user->getTotpDernierPas()) : null;
                $secours = null === $pas && $user->utiliserCodeSecours($code);
                if (null !== $pas || $secours) {
                    if (null !== $pas) {
                        $user->setTotpDernierPas($pas);
                    }
                    $this->em->flush();
                    $limite->reset();
                    $this->valider($request, $user);
                    if ($secours) {
                        $this->alertes->prevenir($user, 'Un code de secours a été utilisé');
                        $this->addFlash('erreur', \sprintf('Vous avez utilisé un code de secours. Il vous en reste %d.', $user->nombreCodesSecours()));
                    }

                    return $this->redirectToRoute('admin');
                }
                $erreur = 'Ce code n\'est pas le bon.';
                $this->journal->warning('Code refusé', ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);
            }
        }

        return $this->render('admin/securite/verification.html.twig', ['erreur' => $erreur], new Response(status: $erreur ? 422 : 200));
    }

    #[Route('/admin/securite/activer', name: 'admin_securite_activer', methods: ['GET', 'POST'])]
    public function activer(Request $request): Response
    {
        $user = $this->utilisateur();
        $session = $request->getSession();
        // un compte déjà protégé ne se reconfigure pas ici sans avoir passé le second contrôle
        if ($user->getTotpCle()) {
            return $this->redirectToRoute('admin_securite');
        }
        $cle = $session->get('fc_totp_nouvelle') ?? $this->totp->nouvelleCle();
        $session->set('fc_totp_nouvelle', $cle);

        $erreur = null;
        if ($request->isMethod('POST')) {
            $pas = $this->totp->verifier($cle, $request->request->getString('code'));
            if (!$this->isCsrfTokenValid('activer', $request->request->getString('_token'))) {
                $erreur = 'La page a expiré : saisissez à nouveau le code.';
            } elseif (null === $pas) {
                $erreur = "Ce code n'est pas le bon. Vérifiez que l'heure de votre téléphone est automatique.";
            } else {
                $codes = [];
                for ($i = 0; $i < 10; ++$i) {
                    $codes[] = substr(chunk_split(bin2hex(random_bytes(6)), 4, '-'), 0, -1);
                }
                $empreintes = array_map(static fn (string $c) => hash('sha256', str_replace('-', '', $c)), $codes);
                $user->activerTotp($this->totp->chiffrer($cle), $empreintes, $pas);
                $this->em->flush();
                $session->remove('fc_totp_nouvelle');
                $this->valider($request, $user);
                $this->alertes->prevenir($user, 'Double authentification activée');
                $this->journal->info('Double authentification activée', ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);

                return $this->render('admin/securite/codes.html.twig', ['codes' => $codes]);
            }
        }

        return $this->render('admin/securite/activer.html.twig', [
            'cle' => trim(chunk_split($cle, 4, ' ')),
            'lien' => $lien = $this->totp->lien($cle, $user->getEmail(), 'FC Lumière & Matière'),
            'qr' => QrCode::svg($lien, 'QR code à scanner avec votre application d\'authentification'),
            'erreur' => $erreur,
        ], new Response(status: $erreur ? 422 : 200));
    }

    #[Route('/admin/securite', name: 'admin_securite', methods: ['GET', 'POST'])]
    public function etat(Request $request, UserPasswordHasherInterface $hasher): Response
    {
        $user = $this->utilisateur();
        $erreur = null;
        if ($request->isMethod('POST') && $this->isCsrfTokenValid('reconfigurer', $request->request->getString('_token'))) {
            if (!$this->codeConnexionLimiter->create('mdp-'.$user->getId())->consume()->isAccepted()) {
                $erreur = "Trop d'essais. Patientez un quart d'heure.";
            } elseif (!$hasher->isPasswordValid($user, $request->request->getString('motdepasse'))) {
                $erreur = "Ce n'est pas votre mot de passe.";
            } else {
                $user->desactiverTotp();
                $this->em->flush();
                $request->getSession()->remove(DoubleAuthentificationSubscriber::SESSION);
                $this->alertes->prevenir($user, 'Double authentification réinitialisée');
                $this->journal->warning('Double authentification réinitialisée', ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);

                return $this->redirectToRoute('admin_securite_activer');
            }
        }

        return $this->render('admin/securite/etat.html.twig', ['user' => $user, 'erreur' => $erreur, 'passkeys' => $this->em->getRepository(Passkey::class)->findBy(['user' => $user], ['creeLe' => 'ASC'])], new Response(status: $erreur ? 422 : 200));
    }

    private function valider(Request $request, User $user): void
    {
        $request->getSession()->migrate(true);
        $request->getSession()->set(DoubleAuthentificationSubscriber::SESSION, $user->getId());
    }

    private function utilisateur(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
