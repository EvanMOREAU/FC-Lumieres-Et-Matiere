<?php

namespace App\Controller;

use App\Entity\Exposition;
use App\Repository\ExpositionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Routing\Attribute\Route;

class ExpositionController extends AbstractController
{
    #[Route('/expositions', name: 'expositions')]
    public function index(ExpositionRepository $expositions): Response
    {
        return $this->render('exposition/index.html.twig', [
            'expositions' => $expositions->findAVenir(),
            'albums' => $expositions->findAvecPhotos(),
        ]);
    }

    #[Route('/expositions/{id<\d+>}/photos', name: 'exposition_album')]
    public function album(Exposition $e): Response
    {
        if ($e->getPhotos()->isEmpty()) {
            throw $this->createNotFoundException("Cet événement n'a pas encore de photos.");
        }

        return $this->render('exposition/album.html.twig', ['e' => $e]);
    }

    /** Fichier iCalendar, pour « Ajouter à mon agenda ». */
    #[Route('/expositions/{id<\d+>}/agenda.ics', name: 'exposition_ics')]
    public function ics(Exposition $e, SluggerInterface $slugger): Response
    {
        $echapper = static fn (string $s) => addcslashes(str_replace(["\r\n", "\n"], '\n', $s), ',;\\');
        $lignes = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//FC Lumiere et Matiere//FR',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:exposition-'.$e->getId().'@fclumiereetmatiere.fr',
            'DTSTAMP:'.gmdate('Ymd\THis\Z'),
            'DTSTART;VALUE=DATE:'.$e->getDebut()->format('Ymd'),
            'DTEND;VALUE=DATE:'.$e->getFin()->modify('+1 day')->format('Ymd'),
            'SUMMARY:'.$echapper($e->getTitre().' — FC Lumière & Matière'),
            'LOCATION:'.$echapper($e->getLieu()),
            'DESCRIPTION:'.$echapper($e->getNote()),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        $reponse = new Response(implode("\r\n", $lignes)."\r\n");
        $reponse->headers->set('Content-Type', 'text/calendar; charset=utf-8');
        $reponse->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $slugger->slug($e->getTitre())->lower().'.ics',
        ));

        return $reponse;
    }
}
