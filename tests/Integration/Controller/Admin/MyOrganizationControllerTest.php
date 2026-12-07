<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\DataFixtures\UserFixtures;
use App\Entity\Organization;
use App\Repository\OrganizationRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Integration coverage of the domain manager's "Min organisation" page.
 *
 * The fixture domain manager is `manager@aarhus.dk`, so the page
 * resolves to Aarhus Kommune from the baseline fixtures.
 */
final class MyOrganizationControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    // Tests that a domain manager sees their own organisation with only the email-domain and base-model fields.
    public function testShowsOwnOrganizationWithSelfServiceFields(): void
    {
        $this->loginAs(UserFixtures::DOMAIN_MANAGER_EMAIL);

        $crawler = $this->client->request('GET', '/admin/my-organization');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Aarhus Kommune');
        self::assertStringContainsString('aarhus.dk', $crawler->filter('textarea[name="organization[emailDomains]"]')->text());
        self::assertSelectorExists('input[name="organization[baseModel]"]');
        self::assertSelectorNotExists('input[name="organization[name]"]');
        self::assertSelectorNotExists('select[name="organization[defaultFramework]"]');
    }

    // Verifies a domain manager can add an email domain and set the base model of their own organisation.
    public function testUpdatesDomainsAndBaseModel(): void
    {
        $this->loginAs(UserFixtures::DOMAIN_MANAGER_EMAIL);

        $crawler = $this->client->request('GET', '/admin/my-organization');
        $form = $crawler->filter('form')->form();
        $form['organization[emailDomains]'] = "aarhus.dk\nAAK.dk";
        $form['organization[baseModel]'] = 'aarhus-gpt-4o';
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/my-organization');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Ændringerne er gemt.');

        $organization = $this->organizationNamed('Aarhus Kommune');
        self::assertSame(['aarhus.dk', 'aak.dk'], $organization->getEmailDomains());
        self::assertSame('aarhus-gpt-4o', $organization->getBaseModel());
    }

    // Ensures a domain manager cannot remove their own email domain; the submit is rejected with 422 and nothing changes.
    public function testRejectsRemovingOwnDomain(): void
    {
        $this->loginAs(UserFixtures::DOMAIN_MANAGER_EMAIL);

        $crawler = $this->client->request('GET', '/admin/my-organization');
        $form = $crawler->filter('form')->form();
        $form['organization[emailDomains]'] = 'aak.dk';
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Dit eget domæne (aarhus.dk) skal blive på listen.', $crawler->filter('body')->text());
        self::assertSame(['aarhus.dk'], $this->organizationNamed('Aarhus Kommune')->getEmailDomains());
    }

    // Ensures a domain manager cannot claim a domain that belongs to another organisation.
    public function testRejectsDomainOwnedByAnotherOrganization(): void
    {
        $this->loginAs(UserFixtures::DOMAIN_MANAGER_EMAIL);

        $crawler = $this->client->request('GET', '/admin/my-organization');
        $form = $crawler->filter('form')->form();
        $form['organization[emailDomains]'] = "aarhus.dk\nodense.dk";
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Domænet odense.dk tilhører allerede Odense Kommune.', $crawler->filter('body')->text());
        self::assertSame(['aarhus.dk'], $this->organizationNamed('Aarhus Kommune')->getEmailDomains());
    }

    // Tests that a domain manager whose email domain no organisation claims gets a notice instead of a form.
    public function testShowsNoticeWhenUserHasNoOrganization(): void
    {
        $aarhus = $this->organizationNamed('Aarhus Kommune');
        $aarhus->setEmailDomains(['aarhuskommune.dk']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->loginAs(UserFixtures::DOMAIN_MANAGER_EMAIL);

        $crawler = $this->client->request('GET', '/admin/my-organization');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form');
        self::assertStringContainsString('Din e-mailadresse hører ikke til en organisation.', $crawler->filter('body')->text());
    }

    // Ensures a plain user without ROLE_DOMAIN_MANAGER is denied the page.
    public function testPlainUserIsDenied(): void
    {
        $this->loginAs(UserFixtures::COLLEAGUE_EMAIL);

        $this->client->request('GET', '/admin/my-organization');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Fetch a fixture organisation by name, failing the test when it is missing.
     */
    private function organizationNamed(string $name): Organization
    {
        $organization = self::getContainer()->get(OrganizationRepository::class)->findOneBy(['name' => $name]);
        self::assertNotNull($organization, "fixture organisation {$name} must exist");
        self::getContainer()->get(EntityManagerInterface::class)->refresh($organization);

        return $organization;
    }

    /**
     * Log the client in as the fixture user with the given email.
     */
    private function loginAs(string $email): void
    {
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertNotNull($user, "fixture user {$email} must exist");
        $this->client->loginUser($user);
    }
}
