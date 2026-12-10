<?php

namespace App\Controller\Admin;

use App\Entity\Oeuvre;
use App\Enum\StatutOeuvre;
use App\Form\OeuvreType;
use App\Repository\OeuvreRepository;
use App\Repository\SalleRepository;
use App\Service\Televersement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/admin/oeuvres')]
class OeuvreAdminController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OeuvreRepository $repo,
        private readonly Televersement $televersement,
        private readonly SalleRepository $salles,
    ) {
    }

    #[Route('', name: 'admin_oeuvres')]
    public function liste(SalleRepository $salles): Response
    {
        return $this->render('admin/oeuvres/liste.html.twig', [
            'oeuvres' => $this->repo->findPourGalerie(),
            'categories' => $salles->findTous(),
        ]);
    }

    #[Route('/nouvelle', name: 'admin_oeuvre_new')]
    public function nouvelle(Request $request, SalleRepository $salles, SluggerInterface $slugger): Response
    {
        $o = new Oeuvre();
        $o->setSeed(random_int(1, 9999))->setAnnee((int) date('Y'))->setPosition($this->repo->prochainePosition());
        if ($id = $request->query->getInt('categorie')) {
            $o->setSalle($salles->find($id));
        }

        return $this->traiter($request, $o, true, $slugger);
    }

    #[Route('/{id<\d+>}/modifier', name: 'admin_oeuvre_edit')]
    public function modifier(Request $request, Oeuvre $o, SluggerInterface $slugger): Response
    {
        return $this->traiter($request, $o, false, $slugger);
    }

    #[Route('/{id<\d+>}/statut', name: 'admin_oeuvre_statut', methods: ['POST'])]
    public function statut(Request $request, Oeuvre $o): Response
    {
        if ($this->isCsrfTokenValid('oeuvre'.$o->getId(), $request->request->getString('_token'))
            && $statut = StatutOeuvre::tryFrom($request->request->getString('statut'))) {
            $o->setStatut($statut);
            $this->em->flush();
            $this->addFlash('succes', \sprintf('« %s » est maintenant : %s.', $o->getTitre(), mb_strtolower($statut->label())));
        }

        return $this->redirectToRoute('admin_oeuvres');
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_oeuvre_delete', methods: ['POST'])]
    public function supprimer(Request $request, Oeuvre $o): Response
    {
        if ($this->isCsrfTokenValid('oeuvre'.$o->getId(), $request->request->getString('_token'))) {
            foreach ($o->getPhotos() as $chemin) {
                $this->televersement->supprimer($chemin);
            }
            $titre = $o->getTitre();
            $this->em->remove($o);
            $this->em->flush();
            $this->addFlash('succes', "« $titre » a été supprimée.");
        }

        return $this->redirectToRoute('admin_oeuvres');
    }

    private function traiter(Request $request, Oeuvre $o, bool $nouvelle, SluggerInterface $slugger): Response
    {
        $form = $this->createForm(OeuvreType::class, $o);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $nomNouvelle = trim((string) $form->get('nouvelle_categorie')->getData());
            if ('' !== $nomNouvelle) {
                $parent = $form->get('nouvelle_parent')->getData();
                $existante = $this->salles->findOneBy(['nom' => $nomNouvelle, 'parent' => $parent]);
                $o->setSalle($existante ?? $this->salles->creer($nomNouvelle, $parent));
            } elseif (!$o->getSalle()) {
                $form->get('salle')->addError(new FormError('Choisissez une catégorie, ou créez-en une.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->appliquerPhotos($form, $o);
            } catch (\RuntimeException $e) {
                $form->addError(new FormError($e->getMessage()));

                return $this->render('admin/oeuvres/formulaire.html.twig', ['form' => $form, 'o' => $o, 'nouvelle' => $nouvelle]);
            }
            if (!$o->getSalle()->getId()) {
                $this->em->persist($o->getSalle());
            }
            if ($nouvelle) {
                $o->setSlug($this->slugUnique($slugger, $o->getTitre()));
                $this->em->persist($o);
            }
            if (!$o->estDisponible()) {
                $o->setPrix(null);
            }
            if ($o->isPhare()) {
                $this->em->createQuery('UPDATE App\Entity\Oeuvre x SET x.phare = false WHERE x.id != :id')->setParameter('id', $o->getId() ?? 0)->execute();
            }
            $this->em->flush();
            $this->addFlash('succes', $nouvelle ? "« {$o->getTitre()} » est en ligne. Bravo !" : 'Les modifications sont enregistrées.');

            return $this->redirectToRoute('admin_oeuvres');
        }

        return $this->render('admin/oeuvres/formulaire.html.twig', ['form' => $form, 'o' => $o, 'nouvelle' => $nouvelle]);
    }

    private function appliquerPhotos(FormInterface $form, Oeuvre $o): void
    {
        $photos = $o->getPhotos();
        foreach (array_keys(OeuvreType::PHOTOS) as $vue) {
            $fichier = $form->get('photo_'.$vue)->getData();
            if ($fichier) {
                $this->televersement->supprimer($photos[$vue] ?? null);
                $photos[$vue] = $this->televersement->enregistrer($fichier, 'oeuvres');
            } elseif ($form->get('retirer_'.$vue)->getData() && isset($photos[$vue])) {
                $this->televersement->supprimer($photos[$vue]);
                unset($photos[$vue]);
            }
        }
        $o->setPhotos($photos);
    }

    private function slugUnique(SluggerInterface $slugger, string $titre): string
    {
        $base = (string) $slugger->slug($titre)->lower() ?: 'oeuvre';
        $slug = $base;
        for ($i = 2; $this->repo->findOneBy(['slug' => $slug]); ++$i) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
