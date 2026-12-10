<?php

namespace App\Tests;

use App\Entity\AbonneLettre;
use App\Entity\Campagne;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class EmailsTest extends WebTestCase
{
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
    }

    private function lien(string $motif): string
    {
        preg_match('#https?://[^"]+('.$motif.'/\d+/[a-f0-9]{32})#', (string) $this->getMailerMessage()->getHtmlBody(), $m);

        return $m[1];
    }

    public function testNouvelleAdresseDeConnexionSignaleeUneSeuleFois(): void
    {
        $u = (new User())->setEmail('admin@fclumiere.test')->setNom('Test');
        $u->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($u, 'une phrase de test assez longue'));
        $this->em->persist($u);
        $this->em->flush();

        foreach ([1, 0] as $attendu) {
            $this->client->getCookieJar()->clear();
            $this->client->request('GET', '/connexion');
            $this->client->submitForm('Me connecter', ['email' => 'admin@fclumiere.test', 'motdepasse' => 'une phrase de test assez longue']);
            self::assertEmailCount($attendu);
        }
    }

    public function testInscriptionConfirmationEnvoiEtDesinscription(): void
    {
        $this->client->request('GET', '/contact');
        $this->client->submit($this->client->getCrawler()->filter('form.lettre')->form(['email' => 'lectrice@example.com']));
        self::assertEmailCount(1);
        $confirmer = $this->lien('/lettre/confirmer');
        $abonne = $this->em->getRepository(AbonneLettre::class)->findOneBy([]);
        self::assertFalse($abonne->estConfirme());

        $this->client->request('GET', $confirmer);
        self::assertFalse($abonne->estConfirme(), 'ouvrir le lien ne suffit pas');
        $this->client->submitForm('Confirmer mon inscription');
        $this->em->clear();
        self::assertTrue($this->em->getRepository(AbonneLettre::class)->findOneBy([])->estConfirme());
        $this->client->request('GET', substr($confirmer, 0, -1).('0' === substr($confirmer, -1) ? '1' : '0'));
        self::assertResponseStatusCodeSame(404);

        $c = (new Campagne())->setSujet('Nouvelle toile')->setTexte("Bonjour <script>\nÀ bientôt");
        $c->lancer();
        $this->em->persist($c);
        $this->em->persist(new AbonneLettre('jamais-confirmee@example.com'));
        $this->em->flush();

        $commande = new CommandTester((new Application(static::$kernel))->find('app:lettre:envoyer'));
        $commande->execute([]);
        $mail = $this->getMailerMessage();
        self::assertEmailCount(1);
        self::assertEmailAddressContains($mail, 'To', 'lectrice@example.com');
        self::assertStringNotContainsString('<script>', $mail->getHtmlBody());
        self::assertTrue($mail->getHeaders()->has('List-Unsubscribe'));
        $id = $c->getId();
        self::assertSame(Campagne::ENVOYEE, $this->em->find(Campagne::class, $id)->getStatut());
        $quitter = $this->lien('/lettre/desinscription');

        $commande->execute([]);
        self::assertSame(1, $this->em->find(Campagne::class, $id)->getEnvoyes(), 'pas de doublon');

        $this->client->request('POST', $quitter);
        self::assertResponseIsSuccessful();
        self::assertNull($this->em->getRepository(AbonneLettre::class)->findOneBy(['email' => 'lectrice@example.com']));
    }

    public function testEcrireEssayerPuisEnvoyerDepuisLAdministration(): void
    {
        $u = (new User())->setEmail('admin@fclumiere.test')->setNom('Test');
        $u->setPassword('inutile');
        $this->em->persist($u);
        $abonne = new AbonneLettre('lectrice@example.com');
        $abonne->confirmer();
        $this->em->persist($abonne);
        $this->em->flush();
        $this->client->loginUser($u);
        // la double authentification est testée ailleurs : ici le compte l'a déjà passée
        $u->activerTotp('x', [], 0);
        $this->em->flush();
        $session = static::getContainer()->get('session.factory')->createSession();
        $this->client->request('GET', '/connexion');
        $session = $this->client->getRequest()->getSession();
        $session->set('fc_2fa', $u->getId());
        $session->save();

        $this->client->request('GET', '/admin/nouvelles/nouvelle');
        $this->client->submitForm('Enregistrer le brouillon', ['form[sujet]' => 'Printemps', 'form[texte]' => 'Bonjour']);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        $this->client->submitForm("M'envoyer un essai");
        self::assertEmailCount(1);
        $this->client->followRedirect();
        $this->client->submitForm('Envoyer aux inscrits');
        self::assertResponseRedirects('/admin/nouvelles');
        $this->em->clear();
        self::assertSame(Campagne::EN_COURS, $this->em->getRepository(Campagne::class)->findOneBy([])->getStatut());
    }
}
