<?php

namespace App\Tests;

use App\Entity\Exposition;
use App\Service\Televersement;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PhotosTest extends WebTestCase
{
    /** Une grande photo détaillée (bruit coloré, le pire cas) doit rester sous quelques centaines de Ko. */
    public function testPhotoDEvenementTresAllegee(): void
    {
        $image = imagecreatetruecolor(3000, 2000);
        mt_srand(1);
        for ($x = 0; $x < 3000; $x += 12) {
            for ($y = 0; $y < 2000; $y += 12) {
                imagefilledrectangle($image, $x, $y, $x + 11, $y + 11, mt_rand(0, 0xFFFFFF));
            }
        }
        $source = tempnam(sys_get_temp_dir(), 'fc');
        imagejpeg($image, $source, 92);

        $televersement = static::getContainer()->get(Televersement::class);
        $photo = $televersement->enregistrerAlbum(new UploadedFile($source, 'salon.jpg', 'image/jpeg', null, true));
        $fichier = static::getContainer()->getParameter('kernel.project_dir').'/public'.$photo['chemin'];

        self::assertFileExists($fichier);
        self::assertLessThanOrEqual(1280, max($photo['largeur'], $photo['hauteur']));
        self::assertSame(filesize($fichier), $photo['poids']);
        self::assertLessThan(filesize($source) / 5, $photo['poids']);
        $televersement->supprimer($photo['chemin']);
        self::assertFileDoesNotExist($fichier);
        unlink($source);
    }

    public function testAlbumSansPhotoIntrouvableEtAdministrationFermee(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $schema = new SchemaTool($em);
        $schema->dropDatabase();
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
        $salon = new Exposition('Salon', new \DateTimeImmutable('2026-10-03'));
        $em->persist($salon);
        $em->flush();

        $client->request('GET', '/expositions/'.$salon->getId().'/photos');
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', '/admin/evenements/'.$salon->getId().'/photos');
        self::assertResponseRedirects('/connexion');
    }
}
