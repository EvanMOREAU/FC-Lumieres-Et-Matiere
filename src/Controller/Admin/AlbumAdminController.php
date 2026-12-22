<?php

namespace App\Controller\Admin;

use App\Entity\Exposition;
use App\Entity\PhotoEvenement;
use App\Service\Televersement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Les photos d'un événement : ajout (une ou plusieurs) et suppression. */
#[Route('/admin/evenements/{id<\d+>}/photos')]
class AlbumAdminController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Televersement $televersement)
    {
    }

    #[Route('', name: 'admin_evenement_photos', methods: ['GET'])]
    public function voir(Exposition $e): Response
    {
        return $this->render('admin/evenements/photos.html.twig', ['e' => $e]);
    }

    /** Le script de la page envoie les photos une par une ; sans script, le formulaire les envoie ensemble. */
    #[Route('', name: 'admin_evenement_photos_ajouter', methods: ['POST'])]
    public function ajouter(Request $request, Exposition $e): Response
    {
        $erreurs = [];
        $ajoutees = 0;
        $fichiers = array_filter((array) $request->files->get('photos'), static fn ($f) => $f instanceof UploadedFile);

        if (!$this->isCsrfTokenValid('album'.$e->getId(), $request->request->getString('_token')) || !$fichiers) {
            // un envoi plus lourd que post_max_size arrive vide
            $erreurs[] = "L'envoi n'a pas pu être reçu. Rechargez la page et réessayez avec moins de photos.";
        } else {
            foreach ($fichiers as $fichier) {
                try {
                    set_time_limit(60);
                    $p = $this->televersement->enregistrerAlbum($fichier);
                    $photo = new PhotoEvenement($e, $p['chemin'], $p['largeur'], $p['hauteur'], $p['poids']);
                    $this->em->persist($photo);
                    $this->em->flush();
                    ++$ajoutees;
                } catch (\RuntimeException $ex) {
                    $erreurs[] = $fichier->getClientOriginalName().' : '.$ex->getMessage();
                }
            }
        }

        if (\in_array('application/json', $request->getAcceptableContentTypes(), true)) {
            return $this->json(['ajoutees' => $ajoutees, 'erreurs' => $erreurs], $erreurs ? 422 : 200);
        }

        if ($ajoutees) {
            $this->addFlash('succes', 1 === $ajoutees ? 'La photo est ajoutée.' : "$ajoutees photos sont ajoutées.");
        }
        foreach ($erreurs as $erreur) {
            $this->addFlash('erreur', $erreur);
        }

        return $this->redirectToRoute('admin_evenement_photos', ['id' => $e->getId()]);
    }

    #[Route('/{photo<\d+>}/supprimer', name: 'admin_evenement_photo_supprimer', methods: ['POST'])]
    public function supprimer(Request $request, Exposition $e, #[MapEntity(id: 'photo')] PhotoEvenement $photo): Response
    {
        if ($photo->getExposition() === $e && $this->isCsrfTokenValid('photo'.$photo->getId(), $request->request->getString('_token'))) {
            $chemin = $photo->getChemin();
            $e->getPhotos()->removeElement($photo);
            $this->em->remove($photo);
            $this->em->flush();
            $this->televersement->supprimer($chemin);
            $this->addFlash('succes', 'La photo a été supprimée.');
        }

        return $this->redirectToRoute('admin_evenement_photos', ['id' => $e->getId()]);
    }
}
