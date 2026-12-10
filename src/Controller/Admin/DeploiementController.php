<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\AlerteSecurite;
use App\Service\Deploiement;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Mise à jour du site depuis GitHub, réservée au développeur. */
#[IsGranted('ROLE_DEVELOPPEUR')]
class DeploiementController extends AbstractController
{
    #[Route('/admin/deploiement', name: 'admin_deploiement', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        Deploiement $deploiement,
        UserPasswordHasherInterface $hasher,
        RateLimiterFactoryInterface $codeConnexionLimiter,
        #[Target('securite.logger')] LoggerInterface $journal,
        AlerteSecurite $alertes,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            $action = $request->request->getString('action');
            if (!$this->isCsrfTokenValid('deploiement', $request->request->getString('_token'))) {
                $this->addFlash('erreur', 'La page a expiré : réessayez.');
            } elseif (!$codeConnexionLimiter->create('deploiement-'.$user->getId())->consume()->isAccepted()) {
                $this->addFlash('erreur', "Trop de demandes. Patientez un quart d'heure.");
            } elseif (!$hasher->isPasswordValid($user, $request->request->getString('motdepasse'))) {
                $this->addFlash('erreur', "Ce n'est pas votre mot de passe.");
            } elseif (\in_array($action, ['maintenant', 'auto_oui', 'auto_non'], true)) {
                try {
                    if ('maintenant' === $action) {
                        $deploiement->demander();
                        $this->addFlash('succes', 'Mise à jour demandée : elle démarre dans la minute.');
                    } else {
                        $deploiement->reglerAutomatique('auto_oui' === $action);
                        $this->addFlash('succes', 'auto_oui' === $action ? 'Mise à jour automatique activée.' : 'Mise à jour automatique désactivée.');
                    }
                    $alertes->prevenirDeveloppeurs('Déploiement : '.['maintenant' => 'mise à jour demandée', 'auto_oui' => 'automatique activé', 'auto_non' => 'automatique désactivé'][$action], 'Par '.$user->getEmail());
                    $journal->warning('Déploiement : '.$action, ['compte' => $user->getEmail(), 'ip' => $request->getClientIp()]);
                } catch (\RuntimeException $e) {
                    $this->addFlash('erreur', $e->getMessage());
                }
            }

            return $this->redirectToRoute('admin_deploiement');
        }

        return $this->render('admin/deploiement.html.twig', ['d' => $deploiement]);
    }
}
