<?php

namespace App\Controller\Admin;

use App\Entity\Passkey;
use App\Entity\User;
use App\EventSubscriber\DoubleAuthentificationSubscriber;
use App\Security\WebAuthn;
use App\Service\AlerteSecurite;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Clés d'accès (passkeys) : on les ajoute depuis la page Sécurité, et on s'en sert pour se connecter
 * sans mot de passe. Une clé d'accès utilisée avec l'empreinte, le visage ou le code de l'appareil vaut deux facteurs :
 * elle remplace le mot de passe et le code à 6 chiffres.
 */
class PasskeyController extends AbstractController
{
    private const DEFI = 'fc_passkey_defi';
    private const DUREE_DEFI = 300;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RateLimiterFactoryInterface $codeConnexionLimiter,
        #[Target('securite.logger')] private readonly LoggerInterface $journal,
        private readonly AlerteSecurite $alertes,
    ) {
    }

    // ---------- Ajouter une clé (compte connecté) ----------

    #[Route('/admin/securite/passkey/options', name: 'admin_passkey_options', methods: ['POST'])]
    public function optionsEnregistrement(Request $request, UserPasswordHasherInterface $hasher): JsonResponse
    {
        $user = $this->utilisateur();
        $donnees = $this->corps($request);
        if (!$this->isCsrfTokenValid('passkey', (string) ($donnees['_token'] ?? ''))) {
            return $this->erreur('La page a expiré : rechargez-la.', 403);
        }
        if (!$this->codeConnexionLimiter->create('passkey-mdp-'.$user->getId())->consume()->isAccepted()) {
            return $this->erreur("Trop d'essais. Patientez un quart d'heure.", 429);
        }
        if (!$hasher->isPasswordValid($user, (string) ($donnees['motdepasse'] ?? ''))) {
            return $this->erreur("Ce n'est pas votre mot de passe.", 422);
        }

        $defi = $this->nouveauDefi($request, 'creation');
        $exclues = array_map(
            static fn (Passkey $p) => ['type' => 'public-key', 'id' => $p->getIdentifiant()],
            $this->em->getRepository(Passkey::class)->findBy(['user' => $user]),
        );

        return new JsonResponse(['publicKey' => [
            'rp' => ['name' => 'FC Lumière & Matière', 'id' => $request->getHost()],
            'user' => ['id' => WebAuthn::b64u(self::identifiantUtilisateur($user)), 'name' => $user->getEmail(), 'displayName' => $user->getNom() ?: $user->getEmail()],
            'challenge' => $defi,
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => WebAuthn::ES256], ['type' => 'public-key', 'alg' => WebAuthn::RS256]],
            'timeout' => 120000,
            'attestation' => 'none',
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'excludeCredentials' => $exclues,
        ]]);
    }

    #[Route('/admin/securite/passkey/enregistrer', name: 'admin_passkey_enregistrer', methods: ['POST'])]
    public function enregistrer(Request $request): JsonResponse
    {
        $user = $this->utilisateur();
        $donnees = $this->corps($request);
        if (!$this->isCsrfTokenValid('passkey', (string) ($donnees['_token'] ?? ''))) {
            return $this->erreur('La page a expiré : rechargez-la.', 403);
        }
        $defi = $this->consommerDefi($request, 'creation');
        if (null === $defi) {
            return $this->erreur('La demande a expiré : recommencez.', 422);
        }
        try {
            $r = WebAuthn::verifierEnregistrement(
                WebAuthn::deB64u((string) ($donnees['clientDataJSON'] ?? '')),
                WebAuthn::deB64u((string) ($donnees['attestationObject'] ?? '')),
                $defi,
                $request->getSchemeAndHttpHost(),
                $request->getHost(),
            );
            if (!$r['verifie']) {
                throw new \InvalidArgumentException("L'appareil n'a pas vérifié votre identité (empreinte, visage ou code).");
            }
        } catch (\InvalidArgumentException $e) {
            return $this->erreur($e->getMessage(), 422);
        }
        if ($this->em->getRepository(Passkey::class)->findOneBy(['identifiant' => $r['identifiant']])) {
            return $this->erreur('Cette clé est déjà enregistrée.', 422);
        }
        $cle = new Passkey($user, $r['identifiant'], $r['clePublique'], (string) ($donnees['nom'] ?? ''));
        $cle->utiliser($r['compteur']);
        $this->em->persist($cle);
        $this->em->flush();
        $this->alertes->prevenir($user, "Clé d'accès ajoutée", 'Nom : '.$cle->getNom());
        $this->journal->warning("Clé d'accès ajoutée", ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/admin/securite/passkey/{id}/supprimer', name: 'admin_passkey_supprimer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function supprimer(int $id, Request $request, UserPasswordHasherInterface $hasher): Response
    {
        $user = $this->utilisateur();
        $cle = $this->em->getRepository(Passkey::class)->findOneBy(['id' => $id, 'user' => $user]);
        if (!$cle || !$this->isCsrfTokenValid('passkey'.$id, $request->request->getString('_token'))) {
            $this->addFlash('erreur', 'Cette clé est introuvable : rechargez la page.');
        } elseif (!$this->codeConnexionLimiter->create('passkey-mdp-'.$user->getId())->consume()->isAccepted()) {
            $this->addFlash('erreur', "Trop d'essais. Patientez un quart d'heure.");
        } elseif (!$hasher->isPasswordValid($user, $request->request->getString('motdepasse'))) {
            $this->addFlash('erreur', "Ce n'est pas votre mot de passe.");
        } else {
            $this->em->remove($cle);
            $this->em->flush();
            $this->alertes->prevenir($user, "Clé d'accès retirée", 'Nom : '.$cle->getNom());
            $this->addFlash('succes', 'Clé d\'accès retirée.');
        }

        return $this->redirectToRoute('admin_securite');
    }

    // ---------- Se connecter avec une clé (public) ----------

    #[Route('/connexion/passkey/options', name: 'connexion_passkey_options', methods: ['POST'])]
    public function optionsConnexion(Request $request): JsonResponse
    {
        return new JsonResponse(['publicKey' => [
            'challenge' => $this->nouveauDefi($request, 'connexion'),
            'rpId' => $request->getHost(),
            'timeout' => 120000,
            'userVerification' => 'required',
            'allowCredentials' => [],
        ]]);
    }

    #[Route('/connexion/passkey/verifier', name: 'connexion_passkey_verifier', methods: ['POST'])]
    public function connexion(Request $request, Security $security): JsonResponse
    {
        if (!$this->codeConnexionLimiter->create('passkey-ip-'.$request->getClientIp())->consume()->isAccepted()) {
            return $this->erreur("Trop d'essais. Patientez un quart d'heure.", 429);
        }
        $defi = $this->consommerDefi($request, 'connexion');
        if (null === $defi) {
            return $this->erreur('La demande a expiré : recommencez.', 422);
        }
        $donnees = $this->corps($request);
        $refus = 'Cette clé d\'accès n\'est pas reconnue sur ce site.';
        try {
            $identifiant = (string) ($donnees['id'] ?? '');
            $cle = '' !== $identifiant ? $this->em->getRepository(Passkey::class)->findOneBy(['identifiant' => $identifiant]) : null;
            if (!$cle) {
                $this->journal->warning("Clé d'accès inconnue", ['ip' => $request->getClientIp()]);

                return $this->erreur($refus, 422);
            }
            $user = $cle->getUser();
            $poignee = (string) ($donnees['userHandle'] ?? '');
            if ('' !== $poignee && !hash_equals(self::identifiantUtilisateur($user), WebAuthn::deB64u($poignee))) {
                return $this->erreur($refus, 422);
            }
            $r = WebAuthn::verifierAuthentification(
                WebAuthn::deB64u((string) ($donnees['clientDataJSON'] ?? '')),
                WebAuthn::deB64u((string) ($donnees['authenticatorData'] ?? '')),
                WebAuthn::deB64u((string) ($donnees['signature'] ?? '')),
                $defi,
                $request->getSchemeAndHttpHost(),
                $request->getHost(),
                $cle->getClePublique(),
                $cle->getCompteur(),
            );
        } catch (\InvalidArgumentException $e) {
            $this->journal->warning("Clé d'accès refusée", ['raison' => $e->getMessage(), 'ip' => $request->getClientIp()]);

            return $this->erreur($refus, 422);
        }
        if (!$r['verifie']) {
            return $this->erreur("L'appareil n'a pas vérifié votre identité (empreinte, visage ou code).", 422);
        }

        $cle->utiliser($r['compteur']);
        $this->em->flush();
        $security->login($user, 'form_login', 'main');
        // clé + vérification sur l'appareil = deux facteurs : pas de code à 6 chiffres en plus
        $request->getSession()->set(DoubleAuthentificationSubscriber::SESSION, $user->getId());
        $this->journal->info("Connexion par clé d'accès", ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);

        return new JsonResponse(['ok' => true, 'url' => $this->generateUrl('admin')]);
    }

    // ---------- Aides ----------

    /** Identifiant opaque de l'utilisateur dans la clé : il ne révèle ni l'adresse ni le nom. */
    private static function identifiantUtilisateur(User $user): string
    {
        return 'fc-utilisateur-'.$user->getId();
    }

    private function nouveauDefi(Request $request, string $usage): string
    {
        $defi = WebAuthn::defi();
        $request->getSession()->set(self::DEFI, [$usage, $defi, time()]);

        return $defi;
    }

    /** Un défi ne sert qu'une fois, pour l'usage prévu et pendant quelques minutes. */
    private function consommerDefi(Request $request, string $usage): ?string
    {
        $session = $request->getSession();
        $d = $session->get(self::DEFI);
        $session->remove(self::DEFI);
        if (!\is_array($d) || ($d[0] ?? null) !== $usage || time() - (int) ($d[2] ?? 0) > self::DUREE_DEFI) {
            return null;
        }

        return (string) $d[1];
    }

    /** @return array<string, mixed> */
    private function corps(Request $request): array
    {
        $d = json_decode($request->getContent(), true);

        return \is_array($d) ? $d : [];
    }

    private function erreur(string $message, int $statut): JsonResponse
    {
        return new JsonResponse(['ok' => false, 'message' => $message], $statut);
    }

    private function utilisateur(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
