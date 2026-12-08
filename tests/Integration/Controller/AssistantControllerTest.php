<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\Assistant;
use App\Repository\AssistantRepository;
use App\Repository\OrganizationRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * End-to-end coverage of the assistant detail page.
 *
 * Drives the controller through the real `MapEntity` param converter
 * and Twig render path so the controller + template + translation
 * keys are exercised together. Uses the baseline catalogue loaded by
 * `tests/bootstrap_integration.php` (see `AssistantFixtures`); each
 * test's mutations are rolled back by DAMA at tearDown.
 *
 * The detail page renders four tabs (Beskrivelse / Viden / Systemprompt / JSON)
 * driven by the `?tab=` query parameter. The tests below walk each
 * one so the tab-partial include paths are covered.
 */
final class AssistantControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // The detail page is gated, so log in a baseline fixture user
        // before each test so the assertions below see actual content
        // rather than an unauthorised response.
        $alice = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'alice@example.test']);
        self::assertNotNull($alice, 'UserFixtures must seed alice@example.test.');
        $this->client->loginUser($alice);
    }

    // Tests that GET /assistant/{id} renders the title, description flow, meta aside, and tab bar with real organization / tagline / data-sensitivity values from the persisted row.
    public function testRendersDefaultTab(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant, 'fixture baseline must include the Borgerservice-vejviser entry');

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Borgerservice-vejviser');

        // Header eyebrow now reads the real organisation name
        // (Aarhus Kommune for this fixture row) + the language model,
        // and the header's tagline paragraph renders the entity's
        // stored tagline.
        $article = $crawler->filter('article')->text();
        self::assertStringContainsString('Aarhus Kommune', $article, 'header + breadcrumb render the real organisation name');
        $tagline = $assistant->getTagline();
        self::assertNotNull($tagline, 'fixture row must carry a tagline');
        self::assertStringContainsString($tagline, $article, 'tagline paragraph renders');

        // The header's framework and data-sensitivity chips were removed:
        // the meta aside (asserted below) already carries both, so the
        // article must not repeat either.
        self::assertStringNotContainsString('Fortrolige data', $article, 'data-sensitivity is the aside\'s job, not the header\'s');
        self::assertStringNotContainsString('Open WebUI', $article, 'framework is the aside\'s job, not the header\'s');

        // Meta aside carries the same real values.
        $runtime = $crawler->filter('.layout-content-with-asides dl')->text();
        self::assertStringContainsString('Open WebUI', $runtime);
        self::assertStringContainsString('gpt-4o', $runtime);
        self::assertStringContainsString('Aarhus Kommune', $runtime, 'meta aside "Oprindelseskommune" renders the real organisation');
        self::assertStringContainsString('Fortrolige data', $runtime, 'meta aside "Datafølsomhed" renders the enum label');

        // "Godkendt til" is retired — the sidebar must no longer show it.
        self::assertStringNotContainsString('Godkendt til', $runtime);

        // Default tab (beskrivelse) shows the description + tag chips.
        self::assertStringContainsString('Hjælper sagsbehandlere', $article);
        self::assertStringContainsString('borgerservice', $article);
        self::assertStringContainsString('social', $article);

        // The old AI-tags-placeholder line is gone from the Beskrivelse tab.
        self::assertStringNotContainsString('AI-foreslåede tags', $article);

        // Tabs render as anchors with ?tab= query strings and mark the current one.
        self::assertSelectorExists('nav[aria-label="Assistentdetaljer"] a[aria-current="page"]');
        self::assertSelectorTextContains('nav[aria-label="Assistentdetaljer"] a[aria-current="page"]', 'Beskrivelse');
    }

    // Verifies the fallback copy renders on the header + sidebar when an assistant carries no organisation and no data-sensitivity classification.
    public function testFallbackCopyForUnattachedAssistant(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $tagless = $repository->findOneBy(['title' => 'Uden kategorier']);
        self::assertNotNull($tagless, 'fixture baseline must include the tagless edge-case entry');
        // Force the fallback branches: strip the fixture's default
        // organisation + data-sensitivity so both aside slots hit the
        // "no value" copy.
        $tagless->setOrganization(null);
        $tagless->setDataSensitivity(null);
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        $crawler = $this->client->request('GET', '/assistant/'.$tagless->getId());

        self::assertResponseIsSuccessful();
        $body = $crawler->filter('body')->text();
        self::assertStringContainsString('Ingen tilknyttet organisation', $body);
        self::assertStringContainsString('Ikke klassificeret', $body);
    }

    // Verifies each whitelisted ?tab= value renders the matching partial heading.
    public function testEachTabRendersItsPartial(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);
        $base = '/assistant/'.$assistant->getId();

        $cases = [
            'viden' => ['heading' => 'Vejledning', 'tabLabel' => 'Viden'],
            'systemprompt' => ['heading' => 'Systemprompt', 'tabLabel' => 'Systemprompt'],
            'json' => ['heading' => 'Download konfiguration', 'tabLabel' => 'JSON'],
        ];

        foreach ($cases as $tab => $expected) {
            $this->client->request('GET', $base.'?tab='.$tab);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('article h2', $expected['heading'], "tab={$tab} must render its own H2 heading");
            self::assertSelectorTextContains('nav[aria-label="Assistentdetaljer"] a[aria-current="page"]', $expected['tabLabel']);
        }
    }

    // Ensures an unknown ?tab= value falls back to the default (beskrivelse) tab silently, no 4xx.
    public function testUnknownTabFallsBackToDefault(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'?tab=no-such-tab');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav[aria-label="Assistentdetaljer"] a[aria-current="page"]', 'Beskrivelse');
    }

    // Ensures the tags <ul> is omitted entirely when the assistant has no tags.
    public function testOmitsTagsSectionWhenAssistantHasNone(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $tagless = $repository->findOneBy(['title' => 'Uden kategorier']);
        self::assertNotNull($tagless, 'fixture baseline must include the tagless edge-case entry');

        $crawler = $this->client->request('GET', '/assistant/'.$tagless->getId());

        self::assertResponseIsSuccessful();
        // The tab bar is a <nav>, so `article ul` catches only the
        // content <ul> — tags-heading + list are omitted when empty.
        self::assertCount(0, $crawler->filter('article ul'), 'tags <ul> must be absent when the list is empty');
    }

    // Verifies that a non-existent assistant id returns a 404 response.
    public function testUnknownAssistantReturns404(): void
    {
        $this->client->request('GET', '/assistant/999999');

        self::assertResponseStatusCodeSame(404);
    }

    // Tests that the detail page offers a download link to the OpenWebUI export route.
    public function testDetailPageLinksToExport(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        $this->client->request('GET', '/assistant/'.$assistant->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/assistant/'.$assistant->getId().'/export"][download]');
    }

    // Tests that GET /assistant/{id}/export returns a downloadable array-of-one OpenWebUI model reflecting the entity, with the downloader's organisation base model.
    public function testExportReturnsDownloadableArrayOfOneModel(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertStringContainsString(
            'attachment',
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );

        $payload = json_decode((string) $this->client->getResponse()->getContent(), associative: true);
        self::assertIsArray($payload);
        self::assertCount(1, $payload);
        $entry = $payload[0];
        self::assertIsArray($entry);
        self::assertSame('Borgerservice-vejviser', $entry['name']);
        // alice@example.test belongs to Eksempel Kommune, whose fixture base model replaces the assistant's.
        self::assertSame('eksempel-basismodel', $entry['base_model_id']);
        self::assertIsArray($entry['meta']);
        self::assertSame($assistant->getDescription(), $entry['meta']['description']);
    }

    // Verifies a non-existent assistant id returns 404 for the export route as well.
    public function testExportUnknownAssistantReturns404(): void
    {
        $this->client->request('GET', '/assistant/999999/export');

        self::assertResponseStatusCodeSame(404);
    }

    // Verifies an explicit ?format= for a registered format exports successfully.
    public function testExportAcceptsRegisteredFormatQueryParam(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export?format=openwebui');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
    }

    // Verifies a cross-format export whose model has no target equivalent sets a non-blocking warning header.
    public function testCrossFormatExportSetsWarningHeader(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        // The fixture runs on gpt-4o, which has no Ollama equivalent.
        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export?format=ollama');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/plain', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertNotNull($this->client->getResponse()->headers->get('X-Export-Warning'));
    }

    // Ensures an OpenWebUI download is blocked with a warning on the assistant page when the organisation has no base model.
    public function testExportRedirectsWithWarningWhenOrganizationHasNoBaseModel(): void
    {
        $this->updateExampleOrganization(static fn ($organization) => $organization->setBaseModel(null));
        $assistant = $this->fixtureAssistant();

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export');

        self::assertResponseRedirects('/assistant/'.$assistant->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'din organisation ikke har angivet en basismodel');
    }

    // Ensures a user whose email domain no organisation claims gets the same warning instead of a download.
    public function testExportRedirectsWithWarningWhenUserHasNoOrganization(): void
    {
        $this->updateExampleOrganization(static fn ($organization) => $organization->setEmailDomains(['eksempel.dk']));
        $assistant = $this->fixtureAssistant();

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export');

        self::assertResponseRedirects('/assistant/'.$assistant->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'din organisation ikke har angivet en basismodel');
    }

    // Verifies a non-OpenWebUI download still works when the organisation has no base model.
    public function testNonOpenWebUiExportIgnoresMissingBaseModel(): void
    {
        $this->updateExampleOrganization(static fn ($organization) => $organization->setBaseModel(null));
        $assistant = $this->fixtureAssistant();

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export?format=ollama');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/plain', (string) $this->client->getResponse()->headers->get('Content-Type'));
    }

    // Verifies an unknown ?format= returns 404.
    public function testExportUnknownFormatReturns404(): void
    {
        $repository = self::getContainer()->get(AssistantRepository::class);
        $assistant = $repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/export?format=bogus');

        self::assertResponseStatusCodeSame(404);
    }

    // Verifies the Beskrivelse tab shows the local adaptations under their own heading when filled in.
    public function testBeskrivelseShowsLocalAdaptations(): void
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);
        $assistant->setLocalAdaptations('Erstat kommunens navn i systemprompten.');
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId());

        self::assertResponseIsSuccessful();
        $article = $crawler->filter('article')->text();
        self::assertStringContainsString('Nødvendige lokale tilpasninger', $article);
        self::assertStringContainsString('Erstat kommunens navn i systemprompten.', $article);
    }

    // Verifies the Beskrivelse tab omits the local-adaptations section when the field is empty.
    public function testBeskrivelseOmitsEmptyLocalAdaptations(): void
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId());

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Nødvendige lokale tilpasninger', $crawler->filter('article')->text());
    }

    // Verifies the Systemprompt tab shows the stored prompt and links to its download.
    public function testSystemPromptTabShowsPrompt(): void
    {
        $assistant = $this->assistantWithSystemPrompt('Du er en hjælpsom borgerservice-assistent.');

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId().'?tab=systemprompt');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('article pre', 'Du er en hjælpsom borgerservice-assistent.');
        self::assertSelectorExists('a[href="/assistant/'.$assistant->getId().'/system-prompt"]');
        self::assertStringNotContainsString('ingen systemprompt', $crawler->filter('article')->text());
    }

    // Verifies the Systemprompt tab shows the empty state and no download link when the config has no prompt.
    public function testSystemPromptTabEmptyState(): void
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Uden kategorier']);
        self::assertNotNull($assistant);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'?tab=systemprompt');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('article', 'Denne assistent har ingen systemprompt.');
        self::assertSelectorNotExists('a[href="/assistant/'.$assistant->getId().'/system-prompt"]');
    }

    // Tests that GET /assistant/{id}/system-prompt downloads the prompt as a plain-text attachment.
    public function testSystemPromptDownload(): void
    {
        $assistant = $this->assistantWithSystemPrompt("Linje et.\nLinje to — æøå.");

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/system-prompt');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertSame(
            'attachment; filename=borgerservice-vejviser-systemprompt.txt',
            $this->client->getResponse()->headers->get('Content-Disposition'),
        );
        self::assertSame("Linje et.\nLinje to — æøå.", $this->client->getResponse()->getContent());
    }

    // Verifies the system-prompt download returns 404 when the assistant has no prompt.
    public function testSystemPromptDownloadWithoutPromptReturns404(): void
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Uden kategorier']);
        self::assertNotNull($assistant);

        $this->client->request('GET', '/assistant/'.$assistant->getId().'/system-prompt');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * Give the Borgerservice-vejviser fixture an OpenWebUI config carrying `$prompt`.
     *
     * @param string $prompt the system prompt to store
     *
     * @return Assistant the updated, flushed fixture row
     */
    private function assistantWithSystemPrompt(string $prompt): Assistant
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);
        $assistant->setSourceConfig([
            'name' => 'Borgerservice-vejviser',
            'base_model_id' => 'gpt-4o',
            'params' => ['system' => $prompt],
            'meta' => ['description' => 'Hjælper sagsbehandlere'],
        ]);
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        return $assistant;
    }

    /**
     * The baseline assistant the export tests download.
     */
    private function fixtureAssistant(): Assistant
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);

        return $assistant;
    }

    /**
     * Change alice's organisation (Eksempel Kommune) and persist it.
     *
     * @param callable(\App\Entity\Organization): mixed $change the mutation to apply
     */
    private function updateExampleOrganization(callable $change): void
    {
        $organization = self::getContainer()->get(OrganizationRepository::class)->findOneBy(['name' => 'Eksempel Kommune']);
        self::assertNotNull($organization);
        $change($organization);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    // Verifies the details panel links to the contact email with mailto: when one is set.
    public function testDetailsPanelLinksToContactEmail(): void
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant);
        $assistant->setContactEmail('borgerservice-ai@example.test');
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        $this->client->request('GET', '/assistant/'.$assistant->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.layout-content-with-asides dl a[href="mailto:borgerservice-ai@example.test"]', 'borgerservice-ai@example.test');
    }

    // Verifies the details panel omits the contact row when the assistant has no contact email.
    public function testDetailsPanelOmitsMissingContactEmail(): void
    {
        $assistant = self::getContainer()->get(AssistantRepository::class)->findOneBy(['title' => 'Uden kategorier']);
        self::assertNotNull($assistant);

        $crawler = $this->client->request('GET', '/assistant/'.$assistant->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href^="mailto:"]');
        self::assertStringNotContainsString('Kontakt', $crawler->filter('.layout-content-with-asides dl')->text());
    }
}
