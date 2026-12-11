<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\AlerteSecurite;
use App\Service\Sauvegardes;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Sauvegardes de la base et du site : réglages, sauvegarde immédiate, téléchargement. Réservé au développeur. */
#[IsGranted('ROLE_DEVELOPPEUR')]
class SauvegardeController extends AbstractController
{
    #[Route('/admin/sauvegardes', name: 'admin_sauvegardes', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        Sauvegardes $sauvegardes,
        UserPasswordHasherInterface $hasher,
        RateLimiterFactoryInterface $codeConnexionLimiter,
        #[Target('securite.logger')] LoggerInterface $journal,
        AlerteSecurite $alertes,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            $action = $request->request->has('telecharger') ? 'telecharger' : $request->request->getString('action');
            if (!$this->isCsrfTokenValid('sauvegardes', $request->request->getString('_token'))) {
                $this->addFlash('erreur', 'La page a expiré : réessayez.');
            } elseif (!$codeConnexionLimiter->create('sauvegardes-'.$user->getId())->consume()->isAccepted()) {
                $this->addFlash('erreur', "Trop de demandes. Patientez un quart d'heure.");
            } elseif (!$hasher->isPasswordValid($user, $request->request->getString('motdepasse'))) {
                $this->addFlash('erreur', "Ce n'est pas votre mot de passe.");
            } else {
                try {
                    switch ($action) {
                        case 'reglages':
                            $sauvegardes->enregistrer($request->request->all());
                            $this->addFlash('succes', 'Réglages enregistrés : ils sont pris en compte dans la minute.');
                            $trace = 'réglages modifiés';
                            break;
                        case 'base':
                        case 'site':
                            $sauvegardes->demander($action);
                            $this->addFlash('succes', 'Sauvegarde demandée : elle démarre dans la minute.');
                            $trace = 'sauvegarde '.$action.' demandée';
                            break;
                        case 'telecharger':
                            $chemin = $sauvegardes->chemin($request->request->getString('telecharger'));
                            if (null === $chemin) {
                                $this->addFlash('erreur', 'Cette sauvegarde est introuvable.');
                                break;
                            }
                            $journal->warning('Sauvegarde téléchargée', ['fichier' => basename($chemin), 'compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);
                            $alertes->prevenirDeveloppeurs('Sauvegarde téléchargée', basename($chemin).' par '.$user->getEmail());
                            $reponse = new BinaryFileResponse($chemin);
                            $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($chemin));
                            $reponse->headers->set('Cache-Control', 'no-store, private');

                            return $reponse;
                        default:
                            $this->addFlash('erreur', 'Action inconnue.');
                    }
                    if (isset($trace)) {
                        $journal->warning('Sauvegardes : '.$trace, ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);
                    }
                } catch (\RuntimeException $e) {
                    $this->addFlash('erreur', $e->getMessage());
                }
            }

            return $this->redirectToRoute('admin_sauvegardes');
        }

        return $this->render('admin/sauvegardes.html.twig', [
            's' => $sauvegardes,
            'reglages' => $sauvegardes->reglages(),
            'frequences' => Sauvegardes::FREQUENCES,
            'garde_max' => Sauvegardes::GARDE_MAX,
        ]);
    }
}
