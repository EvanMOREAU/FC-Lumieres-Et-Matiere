<?php

namespace App\Tests;

use App\Entity\User;
use App\Security\Totp;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Pages réservées au développeur : sauvegardes, comptes, clés d'accès. */
class DeveloppeurTest extends WebTestCase
{
    private const MDP = 'une phrase de test assez longue';
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $dossier;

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
        $hasher = $c->get(UserPasswordHasherInterface::class);
        foreach ([['dev@fclumiere.test', ['ROLE_ADMIN', 'ROLE_DEVELOPPEUR']], ['simple@fclumiere.test', ['ROLE_ADMIN']]] as [$email, $roles]) {
            $u = (new User())->setEmail($email)->setNom('Test')->setRoles($roles);
            $u->setPassword($hasher->hashPassword($u, self::MDP));
            $this->em->persist($u);
        }
        $this->em->flush();

        $this->dossier = $c->getParameter('kernel.project_dir').'/var/deploiement-test';
        $fs = new Filesystem();
        $fs->remove($this->dossier);
        $fs->mkdir([$this->dossier.'/demandes', $this->dossier.'/sauvegardes', $this->dossier.'/etat']);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
        parent::tearDown();
    }

    /** Mot de passe puis code à 6 chiffres, comme en production. */
    private function entrer(string $email): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Me connecter', ['email' => $email, 'motdepasse' => self::MDP]);
        $page = $this->client->request('GET', '/admin/securite/activer');
        $cle = str_replace(' ', '', $page->filter('.cle-2fa')->text());
        $this->client->submitForm('Activer la protection', ['code' => static::getContainer()->get(Totp::class)->code($cle, intdiv(time(), 30))]);
    }

    public function testUnAdministrateurSimpleNeVoitNiSauvegardesNiComptes(): void
    {
        $this->entrer('simple@fclumiere.test');
        foreach (['/admin/sauvegardes', '/admin/comptes'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testReglagesDemandesEtTelechargement(): void
    {
        $this->entrer('dev@fclumiere.test');
        $page = $this->client->request('GET', '/admin/sauvegardes');
        self::assertResponseIsSuccessful();
        $jeton = $page->filter('input[name=_token]')->attr('value');

        // mauvais mot de passe : rien n'est écrit
        $this->client->request('POST', '/admin/sauvegardes', ['_token' => $jeton, 'motdepasse' => 'faux', 'action' => 'reglages', 'base_frequence_h' => 12, 'base_garde' => 5]);
        self::assertFileDoesNotExist($this->dossier.'/demandes/sauvegardes.conf');

        $this->client->request('POST', '/admin/sauvegardes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'action' => 'reglages',
            'base_frequence_h' => 12, 'base_garde' => 5, 'site_frequence_h' => 999, 'site_garde' => 500]);
        $conf = (string) file_get_contents($this->dossier.'/demandes/sauvegardes.conf');
        self::assertStringContainsString("base_frequence_h=12\n", $conf);
        self::assertStringContainsString("base_garde=5\n", $conf);
        self::assertStringContainsString("site_frequence_h=168\n", $conf, 'une fréquence inconnue revient à la valeur par défaut');
        self::assertStringContainsString("site_garde=60\n", $conf, 'le nombre à garder est plafonné');

        $this->client->request('POST', '/admin/sauvegardes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'action' => 'site']);
        self::assertFileExists($this->dossier.'/demandes/sauvegarde-site');

        // téléchargement : seulement les vraies sauvegardes
        file_put_contents($this->dossier.'/sauvegardes/base-auto-20261211-120000.db.gz', 'contenu');
        $this->client->request('POST', '/admin/sauvegardes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'telecharger' => '../../.env.local']);
        self::assertStringNotContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $this->client->request('POST', '/admin/sauvegardes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'telecharger' => 'base-auto-20261211-120000.db.gz']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('base-auto-20261211-120000.db.gz', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testCreationEtRetraitDUnCompte(): void
    {
        $this->entrer('dev@fclumiere.test');
        $page = $this->client->request('GET', '/admin/comptes');
        $jeton = $page->filter('input[name=_token]')->attr('value');

        $this->client->request('POST', '/admin/comptes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'action' => 'creer', 'nom' => 'Camille', 'email' => 'Camille@Exemple.fr']);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('code.cle-2fa');
        $nouveau = $this->em->getRepository(User::class)->findOneBy(['email' => 'camille@exemple.fr']);
        self::assertNotNull($nouveau);
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $nouveau->getRoles(), 'un compte créé par la page n\'est jamais développeur');

        $this->client->request('POST', '/admin/comptes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'action' => 'creer', 'nom' => 'Autre', 'email' => 'camille@exemple.fr']);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', '/admin/comptes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'action' => 'retirer', 'id' => $nouveau->getId()]);
        self::assertNull($this->em->getRepository(User::class)->findOneBy(['email' => 'camille@exemple.fr']));
        $dev = $this->em->getRepository(User::class)->findOneBy(['email' => 'dev@fclumiere.test']);
        $this->client->request('POST', '/admin/comptes', ['_token' => $jeton, 'motdepasse' => self::MDP, 'action' => 'retirer', 'id' => $dev->getId()]);
        self::assertNotNull($this->em->getRepository(User::class)->findOneBy(['email' => 'dev@fclumiere.test']), 'on ne retire pas son propre compte');
    }

    public function testPagesCleDAcces(): void
    {
        $this->client->request('GET', '/connexion');
        self::assertSelectorExists('[data-passkey-connexion]');
        $this->client->request('POST', '/connexion/passkey/options');
        self::assertResponseIsSuccessful();
        $options = json_decode($this->client->getResponse()->getContent(), true)['publicKey'];
        self::assertSame('required', $options['userVerification']);
        self::assertSame([], $options['allowCredentials']);

        // une clé inconnue est refusée proprement
        $this->client->request('POST', '/connexion/passkey/verifier', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['id' => 'inconnue']));
        self::assertResponseStatusCodeSame(422);

        $this->entrer('dev@fclumiere.test');
        $page = $this->client->request('GET', '/admin/securite');
        self::assertSelectorExists('[data-passkey-ajout]');
        $jeton = $page->filter('[data-passkey-ajout]')->attr('data-jeton');
        $this->client->request('POST', '/admin/securite/passkey/options', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['_token' => $jeton, 'motdepasse' => 'faux']));
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/admin/securite/passkey/options', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['_token' => $jeton, 'motdepasse' => self::MDP]));
        self::assertResponseIsSuccessful();
        $options = json_decode($this->client->getResponse()->getContent(), true)['publicKey'];
        self::assertSame('none', $options['attestation']);
        self::assertSame('localhost', $options['rp']['id']);
    }

    public function testApercuDeLaLettre(): void
    {
        $this->entrer('simple@fclumiere.test');
        $page = $this->client->request('GET', '/admin/nouvelles/nouvelle');
        self::assertSelectorExists('[data-apercu]');
        $jeton = $page->filter('[data-apercu]')->attr('data-jeton');

        $this->client->request('POST', '/admin/nouvelles/apercu', ['_token' => 'faux', 'sujet' => 'x', 'texte' => 'y']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/admin/nouvelles/apercu', ['_token' => $jeton, 'sujet' => 'Du <b>nouveau</b>', 'texte' => "## Titre\n\nBonjour **vous** <script>alert(1)</script>\nvoir https://exemple.fr/a?x=1&y=2."]);
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Lettre de l\'atelier', $html);
        self::assertStringContainsString('<strong>vous</strong>', $html);
        self::assertStringContainsString('<h2', $html);
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringNotContainsString('<b>nouveau</b>', $html);
        self::assertStringContainsString('href="https://exemple.fr/a?x=1&amp;y=2"', $html);
    }
}
