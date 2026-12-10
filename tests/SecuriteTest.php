<?php

namespace App\Tests;

use App\Entity\User;
use App\Security\QrCode;
use App\Security\Totp;
use App\Service\ContenuManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class SecuriteTest extends WebTestCase
{
    private const MDP = 'une phrase de test assez longue';
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $c = static::getContainer();
        $c->get('cache.rate_limiter')->clear();
        $this->em = $c->get(EntityManagerInterface::class);
        $schema = new SchemaTool($this->em);
        $schema->dropDatabase();
        $schema->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        $u = (new User())->setEmail('admin@fclumiere.test')->setNom('Test');
        $u->setPassword($c->get(UserPasswordHasherInterface::class)->hashPassword($u, self::MDP));
        $this->em->persist($u);
        $this->em->flush();
    }

    private function connecter(string $mdp = self::MDP): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Me connecter', ['email' => 'admin@fclumiere.test', 'motdepasse' => $mdp]);
    }

    private function totp(): Totp
    {
        return static::getContainer()->get(Totp::class);
    }

    private function activer(): array
    {
        $this->connecter();
        $page = $this->client->request('GET', '/admin/securite/activer');
        $cle = str_replace(' ', '', $page->filter('.cle-2fa')->text());
        $this->client->submitForm('Activer la protection', ['code' => $this->totp()->code($cle, intdiv(time(), 30))]);
        $codes = $this->client->getCrawler()->filter('.codes-2fa code')->each(fn ($c) => $c->text());

        return [$cle, $codes];
    }

    public function testVecteurRfc6238(): void
    {
        // « 12345678901234567890 » en base32, à t = 59 s
        self::assertSame('287082', $this->totp()->code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
    }

    public function testVisiteurRenvoyeALaConnexion(): void
    {
        $this->client->request('GET', '/admin/oeuvres');
        self::assertResponseRedirects('/connexion');
    }

    public function testMotDePasseSeulNeSuffitPas(): void
    {
        $this->connecter();
        $this->client->request('GET', '/admin/oeuvres');
        self::assertResponseRedirects('/admin/securite/activer');
    }

    public function testActivationPuisSecondeConnexion(): void
    {
        [$cle, $codes] = $this->activer();
        self::assertCount(10, $codes);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        $this->client->getCookieJar()->clear();
        $this->connecter();
        foreach (['/admin', '/admin/oeuvres', '/admin/securite', '/admin/abonnes/export.csv'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/admin/verification', null, $url);
        }
        // le code qui a servi à l'activation ne peut pas être rejoué
        $this->client->request('GET', '/admin/verification');
        $this->client->submitForm('Valider', ['code' => $this->totp()->code($cle, intdiv(time(), 30))]);
        self::assertResponseStatusCodeSame(422);

        $this->client->submitForm('Valider', ['code' => $codes[0]]);
        self::assertResponseRedirects('/admin');
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        // un code de secours ne sert qu'une fois
        $this->client->getCookieJar()->clear();
        $this->connecter();
        $this->client->request('GET', '/admin/verification');
        $this->client->submitForm('Valider', ['code' => $codes[0]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testLesCodesSontLimites(): void
    {
        [, $codes] = $this->activer();
        $this->client->getCookieJar()->clear();
        $this->connecter();
        $this->client->request('GET', '/admin/verification');
        for ($i = 0; $i < 5; ++$i) {
            $this->client->submitForm('Valider', ['code' => '000000x']);
        }
        $this->client->submitForm('Valider', ['code' => $codes[0]]);
        self::assertSelectorTextContains('.form-erreur-globale', "Trop d'essais");
    }

    public function testLesMotsDePasseSontLimites(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->connecter('mauvais mot de passe');
        }
        $this->connecter();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-erreur-globale', "Trop d'essais");
    }

    public function testEnTetesDeSecurite(): void
    {
        $this->client->request('GET', '/connexion', server: ['HTTPS' => true]);
        $h = $this->client->getResponse()->headers;
        self::assertStringContainsString("script-src 'self';", $h->get('Content-Security-Policy'));
        self::assertSame('SAMEORIGIN', $h->get('X-Frame-Options'));
        self::assertTrue($h->has('Strict-Transport-Security'));
        self::assertStringContainsString('no-store', $h->get('Cache-Control'));
    }

    public function testLesFormulairesFonctionnentToujoursMaisSontLimites(): void
    {
        for ($i = 0; $i < 9; ++$i) {
            $this->client->request('GET', '/contact');
            self::assertResponseIsSuccessful();
            $form = $this->client->getCrawler()->filter('form[name=contact]')->form([
                'contact[nom]' => 'Visiteur', 'contact[email]' => 'v@example.com', 'contact[message]' => 'Bonjour',
            ]);
            $this->client->submit($form);
            self::assertResponseStatusCodeSame($i < 8 ? 302 : 429);
            if ($i < 8) {
                $this->client->followRedirect(); // la page de remerciement remplace le formulaire une fois
            }
        }
    }

    public function testChangerDAdresseDemandeLeMotDePasse(): void
    {
        $this->activer();
        $this->client->request('GET', '/admin/compte');
        $this->client->submitForm('Enregistrer', ['profil[email]' => 'pirate@example.com', 'profil[confirmation]' => 'faux']);
        self::assertSelectorTextContains('body', "Ce n'est pas votre mot de passe actuel");
        $this->client->request('GET', '/admin/compte');
        $this->client->submitForm('Enregistrer', ['profil[email]' => 'nouvelle@example.com', 'profil[confirmation]' => self::MDP]);
        self::assertResponseRedirects('/admin/compte');
    }

    public function testLeDeploiementEstReserveAuDeveloppeur(): void
    {
        $this->activer();
        $this->client->request('GET', '/admin/deploiement');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLeDeveloppeurDemandeUneMiseAJourAvecSonMotDePasse(): void
    {
        $dossier = static::getContainer()->getParameter('kernel.project_dir').'/var/deploiement-test';
        @mkdir($dossier.'/demandes', 0777, true);
        @unlink($dossier.'/demandes/maintenant');
        $u = $this->em->getRepository(User::class)->findOneBy(['email' => 'admin@fclumiere.test']);
        $u->setRoles(['ROLE_ADMIN', 'ROLE_DEVELOPPEUR']);
        $this->em->flush();
        $this->activer();

        $this->client->request('GET', '/admin/deploiement');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Mettre à jour maintenant', ['motdepasse' => 'faux']);
        self::assertFileDoesNotExist($dossier.'/demandes/maintenant');
        $this->client->request('GET', '/admin/deploiement');
        $this->client->submitForm('Mettre à jour maintenant', ['motdepasse' => self::MDP]);
        self::assertFileExists($dossier.'/demandes/maintenant');
        @unlink($dossier.'/demandes/maintenant');
    }

    public function testQrCodeVecteursDeReference(): void
    {
        // « HELLO WORLD », version 1-M : exemple de référence de la norme
        self::assertSame(
            [196, 35, 39, 119, 235, 215, 231, 226, 93, 23],
            QrCode::reedSolomon([32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17], 10),
        );
        self::assertCount(21, QrCode::matrice('bonjour'));
        self::assertCount(49, QrCode::matrice(str_repeat('a', 150)));
    }

    public function testAucunScriptNeSurvitAuNettoyage(): void
    {
        foreach ([
            '<strong/onmouseover=alert(1)>a</strong>',
            '<br/onclick=alert(1)>',
            '<b title=">" onclick=alert(1)>a</b>',
            '<img src=x onerror=alert(1)>',
            '<<script>script>alert(1)<</script>/script>',
        ] as $attaque) {
            $propre = ContenuManager::nettoyerHtml($attaque);
            self::assertDoesNotMatchRegularExpression('#<(?!/?(strong|em)>|br>)#', $propre, $attaque.' → '.$propre);
        }
        self::assertSame('Sable &amp; <strong>galets</strong><br><em>ici</em>', ContenuManager::nettoyerHtml('Sable &amp; <b class="x">galets</b><br/><i>ici</i>'));
    }
}
