<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\Assistant;
use App\Repository\AssistantRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * End-to-end coverage of an assistant's versions: the Versioner tab,
 * the page for a single version and downloads of an earlier version.
 *
 * The fixture `Mødereferent` has three versions, each with its own
 * system prompt; the tagless placeholder has no config and so no versions.
 */
final class AssistantVersionControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $alice = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'alice@example.test']);
        self::assertNotNull($alice, 'UserFixtures must seed alice@example.test.');
        $this->client->loginUser($alice);
    }

    // Tests that the Versioner tab lists every version newest first, marks the newest and links to each version.
    public function testVersionerTabListsVersions(): void
    {
        $assistant = $this->assistant('Mødereferent');

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId().'?tab=versioner');

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('tbody tr');
        self::assertCount(3, $rows);
        self::assertStringContainsString('Version 3', $rows->eq(0)->text());
        self::assertStringContainsString('Nyeste', $rows->eq(0)->text());
        self::assertStringContainsString('Tilføjet afsnit om punkter til opfølgning', $rows->eq(0)->text());
        self::assertStringNotContainsString('Nyeste', $rows->eq(2)->text());
        self::assertStringContainsString('Ingen beskrivelse af ændringer', $rows->eq(2)->text());
        self::assertSelectorExists('a[href="/assistant/'.$assistant->getId().'/version/1"]');
    }

    // Verifies the Versioner tab shows an empty state for an assistant without an uploaded config.
    public function testVersionerTabEmptyState(): void
    {
        $assistant = $this->assistant('Uden kategorier');

        $this->client->request('GET', '/assistant/'.$assistant->getId().'?tab=versioner');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('table');
        self::assertAnySelectorTextContains('p', 'Der er endnu ikke uploadet en konfiguration');
    }

    // Tests that an earlier version's page shows its own prompt and a banner linking to the newest version.
    public function testEarlierVersionShowsBannerAndOwnPrompt(): void
    {
        $assistant = $this->assistant('Mødereferent');

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId().'/version/1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Version 1');
        self::assertSelectorTextContains('[role="status"]', 'Du ser version 1. Den nyeste er version 3.');
        self::assertSelectorExists('[role="status"] a[href="/assistant/'.$assistant->getId().'/version/3"]');
        self::assertStringContainsString('Skriv et kort referat af mødet', $crawler->filter('article')->text());
        self::assertSelectorExists('a[href="/assistant/'.$assistant->getId().'/export?format=openwebui&version=1"]');
    }

    // Ensures the newest version's page shows its change note and no "not newest" banner.
    public function testLatestVersionHasNoBanner(): void
    {
        $assistant = $this->assistant('Mødereferent');

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId().'/version/3');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[role="status"]');
        self::assertStringContainsString('Tilføjet afsnit om punkter til opfølgning', $crawler->filter('article')->text());
    }

    // Verifies a version page for a config without a system prompt shows the empty state.
    public function testVersionWithoutSystemPromptShowsEmptyState(): void
    {
        $assistant = $this->assistant('Mødereferent');
        $assistant->setSourceConfig(['name' => 'Mødereferent', 'base_model_id' => 'gpt-4o']);
        $assistant->recordVersion();
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/version/4');

        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextContains('p', 'Denne assistent har ingen systemprompt.');
    }

    // Tests that an unknown version number returns 404.
    public function testUnknownVersionReturns404(): void
    {
        $assistant = $this->assistant('Mødereferent');

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/version/99');

        self::assertResponseStatusCodeSame(404);
    }

    // Verifies the export and system-prompt downloads accept ?version= and serve that version's prompt.
    public function testDownloadsServeRequestedVersion(): void
    {
        $assistant = $this->assistant('Mødereferent');

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export?format=openwebui&version=1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Skriv et kort referat af mødet', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/system-prompt?version=1');
        self::assertResponseIsSuccessful();
        self::assertSame(
            'Du er mødereferent. Skriv et kort referat af mødet ud fra transskriptionen.',
            $this->client->getResponse()->getContent(),
        );
    }

    // Ensures downloads asking for an unknown version return 404.
    public function testDownloadsOfUnknownVersionReturn404(): void
    {
        $assistant = $this->assistant('Mødereferent');

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export?version=99');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/system-prompt?version=99');
        self::assertResponseStatusCodeSame(404);
    }

    // Tests that the edit wizard offers the change note field and the share wizard does not.
    public function testChangeNoteFieldOnlyOnEdit(): void
    {
        $assistant = $this->assistant('Mødereferent');
        $owner = $assistant->getCreatedBy();
        self::assertNotNull($owner, 'fixture assistants are blamed on a fixture user');
        $this->client->loginUser($owner);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/edit');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('textarea[name$="[changeNote]"]');

        $this->client->request('GET', '/assistant/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('textarea[name$="[changeNote]"]');
    }

    /**
     * Load a fixture assistant by title.
     *
     * @param string $title the fixture title
     *
     * @return Assistant the persisted row
     */
    private function assistant(string $title): Assistant
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => $title]);
        self::assertNotNull($assistant, \sprintf('fixture baseline must include %s', $title));

        return $assistant;
    }
}
