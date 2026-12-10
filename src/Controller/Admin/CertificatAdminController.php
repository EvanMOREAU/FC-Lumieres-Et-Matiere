<?php

namespace App\Controller\Admin;

use App\Entity\Oeuvre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Certificat d'authenticité d'une œuvre : l'assistant, puis le document à imprimer. */
#[Route('/admin/oeuvres/{id<\d+>}/certificat')]
class CertificatAdminController extends AbstractController
{
    private const DETAILS_MAX = 5;
    /** Longueurs maximales : au-delà, le document ne tiendrait plus sur une page. */
    private const TEXTES = [
        'numero' => 30, 'artiste' => 80, 'description' => 480, 'pensee' => 180,
        'acquereur' => 80, 'date' => 10, 'lieu' => 80,
    ];

    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projet)
    {
    }

    #[Route('', name: 'admin_oeuvre_certificat', methods: ['GET', 'POST'])]
    public function assistant(Request $request, Oeuvre $o, EntityManagerInterface $em): Response
    {
        $ratio = $this->ratioPhoto($o);

        if ($request->isMethod('POST') && $ratio) {
            if (!$this->isCsrfTokenValid('certificat'.$o->getId(), $request->request->getString('_token'))) {
                $this->addFlash('erreur', 'La page avait expiré : veuillez recommencer.');

                return $this->redirectToRoute('admin_oeuvre_certificat', ['id' => $o->getId()]);
            }

            $certificat = [];
            foreach (self::TEXTES as $champ => $max) {
                $certificat[$champ] = mb_substr(trim($request->request->getString($champ)), 0, $max);
            }
            $certificat['details'] = $this->lireDetails($request->request->getString('details'));

            if (!$certificat['details']) {
                $this->addFlash('erreur', 'Choisissez au moins un détail dans la photo.');
            } else {
                $o->setCertificat($certificat);
                $em->flush();

                return $this->redirectToRoute('admin_oeuvre_certificat_document', ['id' => $o->getId()]);
            }
        }

        return $this->render('admin/oeuvres/certificat.html.twig', [
            'o' => $o,
            'ratio' => $ratio,
            'c' => $o->getCertificat() ?? [],
            'numero' => \sprintf('FC-%d-%04d', $o->getAnnee() ?? (int) date('Y'), $o->getId()),
        ]);
    }

    #[Route('/document', name: 'admin_oeuvre_certificat_document', methods: ['GET'])]
    public function document(Oeuvre $o): Response
    {
        $ratio = $this->ratioPhoto($o);
        if (!$ratio || !$o->getCertificat()) {
            return $this->redirectToRoute('admin_oeuvre_certificat', ['id' => $o->getId()]);
        }

        return $this->render('admin/oeuvres/certificat_document.html.twig', [
            'o' => $o,
            'ratio' => $ratio,
            'c' => $o->getCertificat(),
        ]);
    }

    /** Largeur / hauteur de la photo principale, ou null s'il n'y en a pas. */
    private function ratioPhoto(Oeuvre $o): ?float
    {
        $photo = $o->getPhoto('ensemble');
        $info = $photo ? @getimagesize($this->projet.'/public'.$photo) : false;

        return $info && $info[1] ? $info[0] / $info[1] : null;
    }

    /**
     * Cadres envoyés par l'assistant, en fractions de la photo (0 à 1).
     *
     * @return list<array{nom: string, x: float, y: float, l: float, h: float}>
     */
    private function lireDetails(string $json): array
    {
        $details = [];
        $liste = json_decode($json, true);
        foreach (\is_array($liste) ? $liste : [] as $d) {
            if (!\is_array($d) || \count($details) >= self::DETAILS_MAX) {
                continue;
            }
            $borner = static fn (string $cle): float => max(0.0, min(1.0, is_numeric($d[$cle] ?? null) ? (float) $d[$cle] : 0.0));
            [$x, $y, $l, $h] = [$borner('x'), $borner('y'), $borner('l'), $borner('h')];
            if ($l < 0.02 || $h < 0.02) {
                continue;
            }
            $details[] = [
                'nom' => mb_substr(trim(\is_string($d['nom'] ?? null) ? $d['nom'] : ''), 0, 32),
                'x' => min($x, 1 - $l), 'y' => min($y, 1 - $h), 'l' => $l, 'h' => $h,
            ];
        }

        return $details;
    }
}
