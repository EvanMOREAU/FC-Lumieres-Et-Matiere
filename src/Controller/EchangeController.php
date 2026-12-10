<?php

namespace App\Controller;

use App\Entity\AbonneLettre;
use App\Entity\Message;
use App\Entity\Oeuvre;
use App\Enum\StatutOeuvre;
use App\Form\CommandeType;
use App\Form\ContactType;
use App\Repository\OeuvreRepository;
use App\Repository\SalleRepository;
use App\Service\Lettre;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** « Échanger » : contact, créations sur commande, lettre de l'atelier. */
class EchangeController extends AbstractController
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $em,
        private readonly RateLimiterFactoryInterface $formulairesPublicsLimiter,
        private readonly Lettre $lettres,
        #[Autowire('%app.email_atelier%')] private readonly string $emailAtelier,
        #[Autowire('%app.email_site%')] private readonly string $emailSite,
    ) {
    }

    #[Route('/contact', name: 'contact')]
    public function contact(Request $request, OeuvreRepository $oeuvres): Response
    {
        $objet = $request->query->getString('objet');
        $oeuvre = $this->trouverOeuvre($oeuvres, $request->query->getString('oeuvre') ?: ($request->request->all('contact')['oeuvre'] ?? ''));

        $donnees = ['objet' => \in_array($objet, ContactType::OBJETS, true) ? $objet : 'question'];
        if ($oeuvre) {
            $donnees['oeuvre'] = $oeuvre->getSlug();
            $corps = 'acquisition' === $objet && $oeuvre->estDisponible()
                ? "L'œuvre « {$oeuvre->getTitre()} » m'intéresse. Pourriez-vous me donner les modalités d'acquisition et de livraison ?"
                : "J'ai une question au sujet de l'œuvre « {$oeuvre->getTitre()} » : ";
            $donnees['message'] = "Bonjour,\n\n{$corps}\n\n";
        }

        $form = $this->createForm(ContactType::class, $donnees);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->estUnRobot($form)) {
                $this->limiter($request);
                $d = $form->getData();
                $this->classer(new Message($d['objet'], $d['nom'], $d['email'], $d['message'], $oeuvre));
                $this->envoyer(
                    'Contact — '.array_search($d['objet'], ContactType::OBJETS, true),
                    'emails/contact.html.twig',
                    $d['email'], $d['nom'],
                    ['d' => $d, 'oeuvre' => $oeuvre],
                );
            }
            $this->addFlash('confirmation', 'contact');

            return $this->redirectToRoute('contact', ['_fragment' => 'formulaire']);
        }

        return $this->render('echange/contact.html.twig', ['form' => $form, 'oeuvre' => $oeuvre]);
    }

    #[Route('/commandes', name: 'commandes')]
    public function commandes(Request $request, OeuvreRepository $oeuvres, SalleRepository $salles): Response
    {
        $inspiration = $this->trouverOeuvre($oeuvres, $request->query->getString('inspiration') ?: ($request->request->all('commande')['inspiration'] ?? ''));
        $donnees = [];
        if ($inspiration) {
            $donnees = [
                'inspiration' => $inspiration->getSlug(),
                'univers' => $inspiration->getSalle()?->getSlug(),
                'message' => "J'ai été touché(e) par l'œuvre « {$inspiration->getTitre()} » et j'aimerais une création dans le même esprit.\n\n",
            ];
        }

        $form = $this->createForm(CommandeType::class, $donnees);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->estUnRobot($form)) {
                $this->limiter($request);
                $d = $form->getData();
                $univers = $d['univers'] ? $salles->findOneBy(['slug' => $d['univers']]) : null;
                $this->classer(new Message('commande', $d['nom'], $d['email'], $d['message'], $inspiration, [
                    'Pièce' => $d['piece'],
                    'Dimensions' => $d['dimensions'],
                    'Univers' => $univers?->getNom() ?? ('autre' === $d['univers'] ? 'Ne sait pas encore' : null),
                    'Budget envisagé' => $d['budget'],
                ]));
                $this->envoyer(
                    'Projet de création sur commande — '.$d['nom'],
                    'emails/commande.html.twig',
                    $d['email'], $d['nom'],
                    ['d' => $d, 'inspiration' => $inspiration, 'univers' => $univers],
                );
            }
            $this->addFlash('confirmation', 'commande');

            return $this->redirectToRoute('commandes', ['_fragment' => 'demande']);
        }

        $commandes = $oeuvres->findParStatut(StatutOeuvre::Commande);
        $vendues = $oeuvres->findParStatut(StatutOeuvre::Vendue);

        return $this->render('echange/commandes.html.twig', [
            'form' => $form,
            'phare' => $commandes[0] ?? $vendues[0] ?? null,
            'realisees' => array_merge($commandes, \array_slice($vendues, 0, 1)),
        ]);
    }

    /** Inscription à la lettre de l'atelier, depuis le pied de page. */
    #[Route('/lettre', name: 'lettre', methods: ['POST'])]
    public function lettre(Request $request, EntityManagerInterface $em, ValidatorInterface $validator): Response
    {
        $retour = $request->headers->get('referer') ?: $this->generateUrl('accueil');
        if (!str_starts_with($retour, $request->getSchemeAndHttpHost())) {
            $retour = $this->generateUrl('accueil');
        }
        $retour = strtok($retour, '#').'#lettre';

        if (!$this->isCsrfTokenValid('lettre', $request->request->getString('_token')) || '' !== $request->request->getString('site_web')) {
            return $this->redirect($retour);
        }

        $this->limiter($request);
        $abonne = new AbonneLettre($request->request->getString('email'));
        $erreurs = $validator->validate($abonne);
        if (\count($erreurs) > 0) {
            $this->addFlash('lettre_erreur', $erreurs[0]->getMessage());
        } else {
            $existant = $em->getRepository(AbonneLettre::class)->findOneBy(['email' => $abonne->getEmail()]);
            if (!$existant) {
                $em->persist($abonne);
                $em->flush();
            }
            $cible = $existant ?? $abonne;
            if (!$cible->estConfirme()) {
                try {
                    $this->lettres->demanderConfirmation($cible);
                } catch (\Throwable $e) {
                    $this->logger->error('Confirmation non envoyée : '.$e->getMessage());
                }
            }
            // même réponse que l'adresse soit nouvelle ou non : on ne révèle pas qui est inscrit
            $this->addFlash('lettre_ok', 'Merci ! Un e-mail vous demande de confirmer votre inscription.');
        }

        return $this->redirect($retour);
    }

    /** Pas plus de quelques envois par adresse IP : protège la base et la boîte mail. */
    private function limiter(Request $request): void
    {
        if (!$this->formulairesPublicsLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException(600, "Trop d'envois : réessayez dans quelques minutes.");
        }
    }

    /** Garde le message dans les « Lettres de l'atelier », même si l'e-mail ne part pas. */
    private function classer(Message $message): void
    {
        $this->em->persist($message);
        $this->em->flush();
    }

    private function trouverOeuvre(OeuvreRepository $oeuvres, string $slug): ?Oeuvre
    {
        return '' === $slug ? null : $oeuvres->findOneBy(['slug' => $slug]);
    }

    private function estUnRobot(FormInterface $form): bool
    {
        return '' !== (string) $form->get('site_web')->getData();
    }

    /**
     * @param array<string, mixed> $contexte
     */
    private function envoyer(string $sujet, string $gabarit, string $email, string $nom, array $contexte): void
    {
        $message = (new TemplatedEmail())
            ->from(new Address($this->emailSite, 'Site FC Lumière & Matière'))
            ->to($this->emailAtelier)
            ->replyTo(new Address($email, $nom))
            ->subject($sujet)
            ->htmlTemplate($gabarit)
            ->context($contexte);

        try {
            $this->mailer->send($message);
        } catch (TransportExceptionInterface|HandlerFailedException $e) {
            // Le visiteur ne doit pas voir d'erreur technique ; l'atelier la retrouvera dans les journaux.
            $this->logger->error('Envoi du message impossible : '.$e->getMessage(), ['sujet' => $sujet, 'de' => $email]);
        }
    }
}
