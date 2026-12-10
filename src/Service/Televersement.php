<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les photos envoyées depuis l'administration : redimensionnées, sans métadonnées. */
class Televersement
{
    private const MAX = 2400;

    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projet)
    {
    }

    /** @return string chemin public, ex. /uploads/oeuvres/ab12cd34.jpg */
    public function enregistrer(UploadedFile $fichier, string $dossier = 'divers'): string
    {
        $dossier = preg_replace('/[^a-z0-9-]/', '', $dossier) ?: 'divers';
        $cible = $this->projet.'/public/uploads/'.$dossier;
        if (!is_dir($cible) && !mkdir($cible, 0775, true) && !is_dir($cible)) {
            throw new \RuntimeException("Impossible de créer le dossier d'envoi.");
        }

        $chemin = $fichier->getPathname();
        $info = @getimagesize($chemin);
        $type = $info[2] ?? null;
        $ext = match ($type) {
            \IMAGETYPE_PNG => 'png',
            \IMAGETYPE_WEBP => 'webp',
            default => 'jpg',
        };
        $nom = bin2hex(random_bytes(8)).'.'.$ext;
        $destination = $cible.'/'.$nom;

        $image = match ($type) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($chemin),
            \IMAGETYPE_PNG => @imagecreatefrompng($chemin),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($chemin),
            default => false,
        };
        if (!$image) {
            throw new \RuntimeException("Ce fichier n'est pas une image valide (JPEG, PNG ou WebP).");
        }

        if (\IMAGETYPE_JPEG === $type && \function_exists('exif_read_data')) {
            $exif = @exif_read_data($chemin);
            $rotation = match ($exif['Orientation'] ?? 1) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };
            if ($rotation) {
                $image = imagerotate($image, $rotation, 0) ?: $image;
            }
        }

        $l = imagesx($image);
        $h = imagesy($image);
        if (max($l, $h) > self::MAX) {
            $k = self::MAX / max($l, $h);
            $image = imagescale($image, (int) round($l * $k), (int) round($h * $k)) ?: $image;
        }

        match ($ext) {
            'png' => imagepng($image, $destination, 6),
            'webp' => imagewebp($image, $destination, 86),
            default => imagejpeg($image, $destination, 86),
        };

        return '/uploads/'.$dossier.'/'.$nom;
    }

    /** Supprime un fichier envoyé (jamais un fichier du site lui-même). */
    public function supprimer(?string $chemin): void
    {
        if ($chemin && str_starts_with($chemin, '/uploads/') && !str_contains($chemin, '..')) {
            @unlink($this->projet.'/public'.$chemin);
        }
    }
}
