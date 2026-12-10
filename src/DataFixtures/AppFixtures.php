<?php

namespace App\DataFixtures;

use App\Entity\Exposition;
use App\Entity\Oeuvre;
use App\Entity\Salle;
use App\Entity\User;
use App\Enum\StatutOeuvre;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Contenus de la maquette. ⚠ Ce sont des EXEMPLES : tout ce qui est entre [crochets] est à compléter
 * avec les informations réelles de l'artiste ; les titres, dimensions, prix et dates sont des propositions.
 *
 * ⚠ Charger ces fixtures VIDE toute la base (y compris comptes et textes modifiés) : usage local uniquement.
 * Le compte administrateur de développement est créé à partir de ADMIN_EMAIL / ADMIN_PASSWORD (.env.local).
 * En production, créer le compte avec : php bin/console app:admin:creer
 */
class AppFixtures extends Fixture
{
    private const PARCOURS_LIEU = '[Ville ou région du collectionneur]';
    private const PARCOURS_MOT = '[Quelques mots du collectionneur — à recueillir]';

    /** slug, nom, accroche, couverture, intro */
    private const SALLES = [
        ['ocean', 'Océan', 'Entre écume et profondeur', 'ecume-blanche',
            "Le rivage, ses marées et ses lumières changeantes. Dans cette salle, la résine devient eau : elle s'étire, se retire, laisse sur le sable une dentelle d'écume."],
        ['mineral', 'Minéral', 'Les secrets de la matière', 'geode-nocturne',
            'Géodes, agates, veines de quartz. Ici, la matière est lente et dense : des pigments déposés couche après couche, des reliefs dorés comme des affleurements.'],
        ['ciels', 'Ciels & Horizons', 'Les émotions de la lumière', 'aube-sur-la-baie',
            "L'heure où le ciel bascule. Des aubes rosées, des crépuscules d'ambre, la ligne d'horizon comme seule certitude."],
        ['baleines', 'Baleines', 'Le souffle des grands fonds', 'chant-des-profondeurs',
            "Le bleu qui s'assombrit à mesure qu'on descend, et la présence lente des géants. Une salle plus silencieuse, presque nocturne."],
        ['celtes', 'Celtes', 'La mémoire des pierres', 'entrelacs',
            "Entrelacs, spirales, pierres levées. Des motifs anciens retrouvés dans la matière, entre le vert des landes et l'or des légendes."],
        ['huile', "Peinture à l'huile", 'Quand la matière prend vie', 'nuit-de-maree',
            'Le couteau, l\'empâtement, le geste. Une peinture plus vive, où la lumière accroche chaque relief de la touche.'],
    ];

    /**
     * slug, titre, salle, année, statut, prix, [l, h, p], forme, technique, support, histoire, pensée, seed, année du parcours
     */
    private const OEUVRES = [
        ['maree-d-or', "Marée d'or", 'ocean', 2025, 'disponible', 1850, [120, 40, 2.5], 'rect',
            'Résine époxy, pigments nacrés, sable, feuille d\'or', 'Panneau de bois parqueté, chant peint à la main',
            "Un matin de grande marée, la mer s'est retirée plus loin que d'habitude. Sur le sable mouillé, le soleil bas dessinait des filets d'or entre chaque vague. J'ai voulu garder ce moment suspendu, juste avant que l'eau ne revienne.",
            "La mer ne revient jamais au même endroit,\nmais elle laisse toujours un peu de lumière.", 11, null],
        ['ecume-blanche', 'Écume blanche', 'ocean', 2025, 'disponible', 980, [60, 60, 2], 'rect',
            "Résine époxy, pigments blancs et turquoise, cellules d'écume", 'Panneau de bois',
            "Vue d'en haut, la vague devient un motif. Les cellules d'écume se forment seules dans la résine : je ne fais que les guider avec la chaleur.",
            "Il faut prendre de la hauteur\npour voir la mer dessiner.", 23, null],
        ['lagune', 'Lagune', 'ocean', 2024, 'vendue', null, [100, 50, 2], 'rect',
            'Résine époxy, pigments, sable, galets', 'Panneau de bois',
            'Une eau peu profonde, presque immobile, où le turquoise se mêle au sable.',
            'Le calme aussi a sa profondeur.', 37, 2024],
        ['geode-nocturne', 'Géode nocturne', 'mineral', 2025, 'disponible', 1450, [70, 70, 3], 'rond',
            'Résine époxy, pigments métalliques, cristaux de quartz, pâte texturée dorée', 'Disque de bois',
            "Ouvrir une pierre, c'est découvrir un monde resté dans le noir pendant des millions d'années. J'ai voulu peindre l'instant où la lumière touche l'intérieur pour la première fois.",
            "Au cœur du plus sombre,\nla matière garde ses éclats.", 41, null],
        ['veine-d-agate', "Veine d'agate", 'mineral', 2024, 'vendue', null, [80, 100, 2.5], 'rect',
            "Résine époxy, pigments, feuille d'or, paillettes minérales", 'Panneau de bois',
            "Les anneaux d'une agate racontent le temps, couche après couche. Ce tableau a demandé de nombreuses coulées successives.",
            'Le temps dépose, la lumière révèle.', 53, 2024],
        ['lapis', 'Lapis', 'mineral', 2026, 'commande', null, [90, 90, 3], 'rond',
            "Résine époxy, pigments outremer, feuille d'or", 'Disque de bois',
            "Créée pour une entrée aux murs clairs, à partir des couleurs d'un tapis ancien que la famille aimait.",
            "Une œuvre qui commence\npar l'histoire d'une maison.", 67, 2026],
        ['aube-sur-la-baie', 'Aube sur la baie', 'ciels', 2025, 'disponible', 1200, [100, 70, 2], 'rect',
            'Acrylique et glacis de résine sur toile', 'Toile sur châssis',
            "Juste avant le lever du jour. Le ciel hésite entre le rose et le gris, l'eau reflète déjà ce qu'il n'a pas encore décidé.",
            'Chaque aube est une première fois.', 71, null],
        ['derniere-lueur', 'Dernière lueur', 'ciels', 2024, 'vendue', null, [80, 60, 2], 'rect',
            'Acrylique et glacis de résine sur toile', 'Toile sur châssis',
            'Le soleil vient de disparaître ; il ne reste que sa trace sur les nuages.',
            "Ce qui s'en va éclaire encore.", 83, 2025],
        ['horizon-perle', 'Horizon perle', 'ciels', 2026, 'disponible', 890, [50, 50, 2], 'rect',
            'Acrylique, pigments nacrés, vernis résine', 'Toile sur châssis',
            'Un jour blanc, sans soleil apparent, où toute la lumière semble venir de la mer.',
            'La douceur aussi est une lumière.', 97, null],
        ['chant-des-profondeurs', 'Chant des profondeurs', 'baleines', 2026, 'disponible', 1650, [100, 60, 2.5], 'rect',
            "Résine époxy, pigments bleu nuit et nacrés, feuille d'argent", 'Panneau de bois',
            'On ne voit presque rien, et pourtant on sent leur présence : une ombre lente, un souffle, puis plus rien que le bleu.',
            "Certaines rencontres\nse font sans un bruit.", 131, null],
        ['passage', 'Passage', 'baleines', 2025, 'vendue', null, [120, 50, 2.5], 'rect',
            "Résine époxy, pigments, feuille d'or", 'Panneau de bois',
            "Le moment où le dos d'une baleine affleure, et où l'eau se fend en deux lignes claires.",
            'Tout ce qui passe laisse un sillage.', 139, 2025],
        ['entrelacs', 'Entrelacs', 'celtes', 2026, 'disponible', 1300, [70, 70, 3], 'rond',
            "Résine époxy, pigments verts et pierre, motif à la feuille d'or", 'Disque de bois',
            'Un motif sans début ni fin, comme ceux gravés sur les pierres anciennes. Les fils d\'or se croisent sans jamais se rompre.',
            "Ce qui est lié\nne se perd pas.", 149, null],
        ['pierre-levee', 'Pierre levée', 'celtes', 2025, 'vendue', null, [60, 90, 2.5], 'rect',
            "Résine époxy, pâtes minérales, feuille d'or", 'Panneau de bois',
            'Une silhouette de pierre dans la brume, debout depuis des siècles.',
            "Rester debout,\nc'est déjà raconter.", 157, 2025],
        ['nuit-de-maree', 'Nuit de marée', 'huile', 2025, 'disponible', 1600, [90, 70, 3], 'rect',
            'Huile au couteau, empâtements', 'Toile de lin sur châssis',
            'La pleine lune sur une mer agitée. Au couteau, chaque vague devient un relief où la lumière accroche.',
            'La nuit, la mer parle plus fort.', 101, null],
        ['vent-d-ouest', "Vent d'ouest", 'huile', 2024, 'vendue', null, [70, 50, 2], 'rect',
            'Huile au couteau', 'Toile de lin',
            "Peint d'un seul geste, en une après-midi de tempête.",
            'Il y a des jours où il faut peindre vite.', 113, 2024],
        ['rivage-d-albatre', 'Rivage', 'ocean', 2026, 'commande', null, [160, 50, 2.5], 'rect',
            "Résine époxy, sable, galets, feuille d'or", 'Panneau de bois',
            'Une pièce panoramique conçue pour un salon face à la mer, avec les galets ramassés par les propriétaires.',
            "Un fragment de plage,\nramené à la maison.", 127, 2026],
    ];

    /** début, fin, titre, lieu, note */
    private const EXPOSITIONS = [
        ['2027-01-23', '2027-02-08', 'Exposition personnelle', '[Nom de la galerie] — [Ville]', '[Horaires et date du vernissage]'],
        ['2027-03-12', '2027-03-14', "Salon d'art contemporain", '[Nom du salon] — [Ville]', "[Numéro de stand, démonstrations éventuelles]"],
        ['2027-05-29', '2027-05-30', "Portes ouvertes de l'atelier", "Atelier FC — [Lieu de l'atelier]", 'Sur inscription, en petits groupes.'],
    ];

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $email = $_ENV['ADMIN_EMAIL'] ?? '';
        $mdp = $_ENV['ADMIN_PASSWORD'] ?? '';
        if ('' !== $email && '' !== $mdp) {
            $admin = (new User())->setEmail($email)->setNom('Administratrice')->setRoles(['ROLE_ADMIN']);
            $manager->persist($admin->setPassword($this->hasher->hashPassword($admin, $mdp)));
        }

        $salles = [];
        foreach (self::SALLES as $i => [$slug, $nom, $accroche, $couverture, $intro]) {
            $salles[$slug] = (new Salle($slug, $nom))->setAccroche($accroche)->setCouverture($couverture)->setIntro($intro)->setPosition($i);
            $manager->persist($salles[$slug]);
        }

        foreach (self::OEUVRES as $i => [$slug, $titre, $salle, $annee, $statut, $prix, [$l, $h, $p], $forme, $technique, $support, $histoire, $pensee, $seed, $parcours]) {
            $o = (new Oeuvre($slug, $titre))
                ->setSalle($salles[$salle])
                ->setAnnee($annee)
                ->setStatut(StatutOeuvre::from($statut))
                ->setPrix($prix)
                ->setDimensions($l, $h, $p)
                ->setForme($forme)
                ->setTechnique($technique)
                ->setSupport($support)
                ->setHistoire($histoire)
                ->setPensee($pensee)
                ->setSeed($seed)
                ->setPosition($i)
                ->setPhare('maree-d-or' === $slug)
                ->setAccueil(\in_array($slug, ['geode-nocturne', 'aube-sur-la-baie', 'chant-des-profondeurs', 'entrelacs'], true));
            if (null !== $parcours) {
                $o->setParcoursAnnee($parcours)->setParcoursLieu(self::PARCOURS_LIEU)->setParcoursMot(self::PARCOURS_MOT);
            }
            $salles[$salle]->getOeuvres()->add($o);
            $manager->persist($o);
        }

        foreach (self::EXPOSITIONS as [$debut, $fin, $titre, $lieu, $note]) {
            $manager->persist((new Exposition($titre, new \DateTimeImmutable($debut), new \DateTimeImmutable($fin)))->setLieu($lieu)->setNote($note));
        }

        $manager->flush();
    }
}
