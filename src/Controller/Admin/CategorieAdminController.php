<?php

namespace App\Controller\Admin;

use App\Entity\Salle;
use App\Form\SalleType;
use App\Repository\SalleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/admin/categories')]
class CategorieAdminController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly SalleRepository $repo)
    {
    }

    #[Route('', name: 'admin_categories')]
    public function liste(): Response
    {
        return $this->render('admin/categories/liste.html.twig', ['categories' => $this->repo->findOrdonnees()]);
    }

    #[Route('/nouvelle', name: 'admin_categorie_new')]
    public function nouvelle(Request $request, SluggerInterface $slugger): Response
    {
        $s = new Salle();
        if ($id = $request->query->getInt('parent')) {
            $s->setParent($this->repo->find($id));
        }

        return $this->traiter($request, $s, true, $slugger);
    }

    #[Route('/{id<\d+>}/modifier', name: 'admin_categorie_edit')]
    public function modifier(Request $request, Salle $s, SluggerInterface $slugger): Response
    {
        return $this->traiter($request, $s, false, $slugger);
    }

    #[Route('/ordre', name: 'admin_categories_ordre', methods: ['POST'])]
    public function ordre(Request $request): JsonResponse
    {
        $donnees = json_decode($request->getContent(), true);
        if (!\is_array($donnees) || !$this->isCsrfTokenValid('categories_ordre', (string) ($donnees['token'] ?? ''))) {
            return new JsonResponse(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        // reçu : toutes les catégories, dans l'ordre d'affichage, avec leur catégorie principale (ou null)
        $salles = [];
        foreach ($this->repo->findAll() as $s) {
            $salles[$s->getId()] = $s;
        }
        $parents = [];
        foreach ((array) ($donnees['arbre'] ?? []) as $ligne) {
            $id = $ligne['id'] ?? null;
            if (\is_int($id) && isset($salles[$id])) {
                $parents[$id] = $ligne['parent'] ?? null;
            }
        }
        // un seul niveau : une catégorie parente ne peut pas être elle-même une sous-catégorie
        $invalide = \count($parents) !== \count($salles);
        foreach ($parents as $parent) {
            if (null !== $parent && (!\is_int($parent) || !\array_key_exists($parent, $parents) || null !== $parents[$parent])) {
                $invalide = true;
            }
        }
        if ($invalide) {
            return new JsonResponse(['ok' => false, 'message' => 'La liste a changé : rechargez la page.'], 400);
        }

        $positions = [];
        $deplacees = [];
        foreach ($parents as $id => $parent) {
            $s = $salles[$id];
            if ($s->getParent()?->getId() !== $parent) {
                $s->setParent(null === $parent ? null : $salles[$parent]);
                $deplacees[] = null === $parent
                    ? "« {$s->getNom()} » est maintenant une catégorie principale."
                    : "« {$s->getNom()} » est maintenant rangée dans « {$salles[$parent]->getNom()} ».";
            }
            $positions[$parent ?? 0] ??= 0;
            $s->setPosition($positions[$parent ?? 0]++);
        }
        $this->em->flush();
        foreach ($deplacees as $message) {
            $this->addFlash('succes', $message);
        }

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_categorie_delete', methods: ['POST'])]
    public function supprimer(Request $request, Salle $s): Response
    {
        if (!$this->isCsrfTokenValid('categorie'.$s->getId(), $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_categories');
        }
        if ($s->compterOeuvres() > 0 || $s->aDesEnfants()) {
            $this->addFlash('erreur', 'Cette catégorie contient encore des œuvres ou des sous-catégories. Déplacez-les d\'abord, puis supprimez-la.');
        } else {
            $nom = $s->getNom();
            $this->em->remove($s);
            $this->em->flush();
            $this->addFlash('succes', "La catégorie « $nom » a été supprimée.");
        }

        return $this->redirectToRoute('admin_categories');
    }

    private function traiter(Request $request, Salle $s, bool $nouvelle, SluggerInterface $slugger): Response
    {
        $form = $this->createForm(SalleType::class, $s);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // une sous-catégorie ne peut pas avoir elle-même de sous-catégories
            if ($s->getParent() && $s->aDesEnfants()) {
                $s->setParent(null);
                $this->addFlash('erreur', 'Cette catégorie a des sous-catégories : elle reste une catégorie principale.');
            }
            if ($nouvelle) {
                $s->setSlug($this->slugUnique($slugger, $s->getNom()))->setPosition($this->repo->prochainePosition($s->getParent()));
                $this->em->persist($s);
            }
            $this->em->flush();
            $this->addFlash('succes', $nouvelle ? "La catégorie « {$s->getNom()} » est créée." : 'Les modifications sont enregistrées.');

            return $this->redirectToRoute('admin_categories');
        }

        return $this->render('admin/categories/formulaire.html.twig', ['form' => $form, 's' => $s, 'nouvelle' => $nouvelle]);
    }

    private function slugUnique(SluggerInterface $slugger, string $nom): string
    {
        $base = (string) $slugger->slug($nom)->lower() ?: 'categorie';
        $slug = $base;
        for ($i = 2; $this->repo->findOneBy(['slug' => $slug]); ++$i) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
