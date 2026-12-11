<?php

namespace App\Controller\Admin;

use App\Entity\Passkey;
use App\Entity\User;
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
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Création et retrait des comptes d'administration, réservés au développeur.
 * Le rôle développeur, lui, ne se donne toujours que sur le serveur (app:admin:developpeur).
 */
#[IsGranted('ROLE_DEVELOPPEUR')]
class ComptesController extends AbstractController
{
    #[Route('/admin/comptes', name: 'admin_comptes', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        RateLimiterFactoryInterface $codeConnexionLimiter,
        #[Target('securite.logger')] LoggerInterface $journal,
        AlerteSecurite $alertes,
    ): Response {
        /** @var User $moi */
        $moi = $this->getUser();
        $depot = $em->getRepository(User::class);
        $erreur = null;
        $nouveau = null;

        if ($request->isMethod('POST')) {
            $action = $request->request->getString('action');
            $email = mb_strtolower(trim($request->request->getString('email')));
            $nom = trim($request->request->getString('nom'));

            if (!$this->isCsrfTokenValid('comptes', $request->request->getString('_token'))) {
                $erreur = 'La page a expiré : réessayez.';
            } elseif (!$codeConnexionLimiter->create('comptes-'.$moi->getId())->consume()->isAccepted()) {
                $erreur = "Trop de demandes. Patientez un quart d'heure.";
            } elseif (!$hasher->isPasswordValid($moi, $request->request->getString('motdepasse'))) {
                $erreur = "Ce n'est pas votre mot de passe.";
            } elseif ('creer' === $action) {
                if (!filter_var($email, \FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
                    $erreur = 'Adresse e-mail invalide.';
                } elseif ('' === $nom || mb_strlen($nom) > 120) {
                    $erreur = 'Indiquez un prénom (120 caractères au plus).';
                } elseif ($depot->findOneBy(['email' => $email])) {
                    $erreur = 'Cette adresse est déjà utilisée.';
                } else {
                    // mot de passe provisoire, montré une seule fois, à changer dès la première connexion
                    $mdp = self::motDePasse();
                    $user = (new User())->setEmail($email)->setNom($nom)->setRoles(['ROLE_ADMIN']);
                    $user->setPassword($hasher->hashPassword($user, $mdp));
                    $em->persist($user);
                    $em->flush();
                    $journal->warning('Compte créé', ['compte' => $email, 'par' => $moi->getEmail(), 'ip' => $request->getClientIp()]);
                    $alertes->prevenirDeveloppeurs('Compte créé', $email.' par '.$moi->getEmail());
                    $nouveau = ['email' => $email, 'mdp' => $mdp];
                }
            } elseif ('retirer' === $action) {
                $cible = $depot->find($request->request->getInt('id'));
                if (!$cible) {
                    $erreur = 'Ce compte est introuvable.';
                } elseif ($cible === $moi) {
                    $erreur = 'Vous ne pouvez pas retirer votre propre compte.';
                } elseif (\in_array('ROLE_DEVELOPPEUR', $cible->getRoles(), true)) {
                    $erreur = "Un compte développeur ne se retire que sur le serveur.";
                } else {
                    foreach ($em->getRepository(Passkey::class)->findBy(['user' => $cible]) as $p) {
                        $em->remove($p);
                    }
                    $em->remove($cible);
                    $em->flush();
                    $journal->warning('Compte retiré', ['compte' => $cible->getEmail(), 'par' => $moi->getEmail(), 'ip' => $request->getClientIp()]);
                    $alertes->prevenirDeveloppeurs('Compte retiré', $cible->getEmail().' par '.$moi->getEmail());
                    $this->addFlash('succes', 'Compte retiré : '.$cible->getEmail().'.');

                    return $this->redirectToRoute('admin_comptes');
                }
            }
        }

        $nombres = [];
        foreach ($em->getRepository(Passkey::class)->findAll() as $p) {
            $nombres[$p->getUser()->getId()] = ($nombres[$p->getUser()->getId()] ?? 0) + 1;
        }

        return $this->render('admin/comptes.html.twig', [
            'comptes' => $depot->findBy([], ['nom' => 'ASC']),
            'passkeys' => $nombres,
            'erreur' => $erreur,
            'nouveau' => $nouveau,
            'saisie' => ['email' => $request->request->getString('email'), 'nom' => $request->request->getString('nom')],
        ], new Response(status: $erreur ? 422 : 200));
    }

    /** 20 caractères sans ambiguïté (ni 0/O ni 1/l/I). */
    private static function motDePasse(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $mdp = '';
        for ($i = 0; $i < 20; ++$i) {
            $mdp .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
        }

        return $mdp;
    }
}
