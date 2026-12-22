<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les photos envoyées depuis l'administration : redimensionnées, converties en WebP, sans métadonnées. */
class Televersement
{
    private const MAX = 2400;
    private const QUALITE = 82;
    /** Au-delà, la photo demanderait trop de mémoire pour être traitée. */
    private const PIXELS_MAX = 50_000_000;
    /** Photos d'événements : [plus grand côté, qualité], du meilleur au plus léger, jusqu'à passer sous POIDS_ALBUM. */
    private const ESSAIS_AVIF = [[1280, 50], [1280, 40], [1280, 32], [1024, 34]];
    private const ESSAIS_WEBP = [[1280, 68], [1280, 52], [1024, 50]];
    private const POIDS_ALBUM = 80 * 1024;

    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projet)
    {
    }

    /** @return string chemin public, ex. /uploads/oeuvres/ab12cd34.webp */
    public function enregistrer(UploadedFile $fichier, string $dossier = 'divers'): string
    {
        $cible = $this->dossier($dossier);
        $image = $this->reduire($this->charger($fichier), self::MAX);
        $nom = bin2hex(random_bytes(8)).'.webp';
        if (!imagewebp($image, $cible.'/'.$nom, self::QUALITE)) {
            throw new \RuntimeException("La photo n'a pas pu être enregistrée.");
        }

        return '/uploads/'.basename($cible).'/'.$nom;
    }

    /**
     * Photo d'un événement : la plus légère possible (AVIF, ou WebP si le serveur ne sait pas l'écrire).
     *
     * @return array{chemin:string, largeur:int, hauteur:int, poids:int}
     */
    public function enregistrerAlbum(UploadedFile $fichier): array
    {
        $cible = $this->dossier('evenements');
        $source = $this->charger($fichier);
        $avif = \function_exists('imageavif');
        $nom = bin2hex(random_bytes(8)).($avif ? '.avif' : '.webp');
        $destination = $cible.'/'.$nom;

        foreach ($avif ? self::ESSAIS_AVIF : self::ESSAIS_WEBP as [$cote, $qualite]) {
            $image = $this->reduire($source, $cote);
            $ok = $avif ? imageavif($image, $destination, $qualite, 6) : imagewebp($image, $destination, $qualite);
            clearstatcache(true, $destination);
            $poids = $ok ? (int) filesize($destination) : 0;
            if (!$poids) {
                @unlink($destination);
                throw new \RuntimeException("La photo n'a pas pu être enregistrée.");
            }
            if ($poids <= self::POIDS_ALBUM) {
                break;
            }
        }

        return ['chemin' => '/uploads/evenements/'.$nom, 'largeur' => imagesx($image), 'hauteur' => imagesy($image), 'poids' => $poids];
    }

    private function dossier(string $dossier): string
    {
        $dossier = preg_replace('/[^a-z0-9-]/', '', $dossier) ?: 'divers';
        $cible = $this->projet.'/public/uploads/'.$dossier;
        if (!is_dir($cible) && !mkdir($cible, 0775, true) && !is_dir($cible)) {
            throw new \RuntimeException("Impossible de créer le dossier d'envoi.");
        }

        return $cible;
    }

    /** Lit l'image envoyée, redressée. Elle sera réécrite sans ses métadonnées (lieu, appareil…). */
    private function charger(UploadedFile $fichier): \GdImage
    {
        if (!$fichier->isValid()) {
            throw new \RuntimeException("La photo n'a pas pu être reçue (elle est peut-être trop lourde).");
        }

        $chemin = $fichier->getPathname();
        $info = @getimagesize($chemin);
        $type = $info[2] ?? null;
        if (($info[0] ?? 0) * ($info[1] ?? 0) > self::PIXELS_MAX) {
            throw new \RuntimeException('Cette photo est trop grande (50 millions de pixels maximum).');
        }
        // une grande photo décompressée dépasse vite la mémoire accordée par défaut
        @ini_set('memory_limit', '512M');
        $image = match ($type) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($chemin),
            \IMAGETYPE_PNG => @imagecreatefrompng($chemin),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($chemin),
            default => false,
        };
        if (!$image) {
            throw new \RuntimeException("Ce fichier n'est pas une image valide (JPEG, PNG ou WebP).");
        }

        // WebP n'accepte que les images en couleurs vraies ; on conserve la transparence
        imagepalettetotruecolor($image);

        if (\IMAGETYPE_JPEG === $type && \function_exists('exif_read_data')) {
            $exif = @exif_read_data($chemin);
            $rotation = match ($exif['Orientation'] ?? 1) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };
            if ($rotation) {
                $image = imagerotate($image, $rotation, 0) ?: $image;
            }
        }

        return $image;
    }

    private function reduire(\GdImage $image, int $max): \GdImage
    {
        $l = imagesx($image);
        $h = imagesy($image);
        if (max($l, $h) > $max) {
            $k = $max / max($l, $h);
            $image = imagescale($image, (int) round($l * $k), (int) round($h * $k)) ?: $image;
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /** Supprime un fichier envoyé (jamais un fichier du site lui-même). */
    public function supprimer(?string $chemin): void
    {
        if ($chemin && str_starts_with($chemin, '/uploads/') && !str_contains($chemin, '..')) {
            @unlink($this->projet.'/public'.$chemin);
        }
    }
}
