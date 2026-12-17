<?php

declare(strict_types=1);

namespace App\Tests\Integration\Assistant;

use App\Assistant\AssistantCreator;
use App\Assistant\AssistantEditor;
use App\Entity\Assistant;
use App\Repository\AssistantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration coverage of the versions recorded when an assistant's
 * config is shared and replaced.
 *
 * Each test reloads the assistant from a cleared entity manager, so
 * the assertions see what was persisted rather than the in-memory
 * collection. The DAMA transaction rolls the mutations back at tearDown.
 */
final class AssistantVersioningTest extends KernelTestCase
{
    private AssistantCreator $creator;
    private AssistantEditor $editor;
    private AssistantRepository $repository;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $this->creator = $container->get(AssistantCreator::class);
        $this->editor = $container->get(AssistantEditor::class);
        $this->repository = $container->get(AssistantRepository::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
    }

    // Tests that sharing an assistant records its config as version 1.
    public function testCreateRecordsFirstVersion(): void
    {
        $assistant = $this->creator->create(
            'Versioned assistant',
            'A description',
            'gpt-4o',
            'openwebui',
            [],
            '{"name":"demo","base_model_id":"gpt-4o","params":{"system":"Første prompt"}}',
        );

        $reloaded = $this->reload($assistant);
        $version = $reloaded->getLatestVersion();
        self::assertNotNull($version);
        self::assertSame(1, $version->getNumber());
        self::assertSame('openwebui', $version->getFramework());
        self::assertSame($reloaded->getSourceConfig(), $version->getSourceConfig());
        self::assertNull($version->getChangeNote());
    }

    // Verifies that a new config on edit records the next version with the trimmed change note, and a blank note is stored as null.
    public function testEditWithNewConfigRecordsNextVersion(): void
    {
        $assistant = $this->baseline();
        $before = $assistant->getLatestVersion()?->getNumber() ?? 0;

        $this->update($assistant, '{"name":"demo","base_model_id":"gpt-4o","params":{"system":"Ny prompt"}}', '  Ny prompt  ');
        $this->update($this->reload($assistant), '{"name":"demo","base_model_id":"gpt-4o","params":{"system":"Nyere prompt"}}', '   ');

        $reloaded = $this->reload($assistant);
        $noted = $reloaded->getVersion($before + 1);
        $latest = $reloaded->getLatestVersion();
        self::assertNotNull($noted);
        self::assertNotNull($latest);
        self::assertSame('Ny prompt', $noted->getChangeNote());
        self::assertSame($before + 2, $latest->getNumber());
        self::assertNull($latest->getChangeNote());
        self::assertSame($reloaded->getSourceConfig(), $latest->getSourceConfig());
    }

    // Ensures that an edit which keeps the same config records no new version, even with a change note.
    public function testEditWithUnchangedConfigRecordsNoVersion(): void
    {
        $config = '{"name":"demo","base_model_id":"gpt-4o","params":{"system":"Samme prompt"}}';
        $assistant = $this->baseline();
        $this->update($assistant, $config, null);
        $count = $this->reload($assistant)->getVersions()->count();

        $this->update($this->reload($assistant), $config, 'Kun metadata');

        self::assertCount($count, $this->reload($assistant)->getVersions());
    }

    /**
     * Load the fixture assistant the edit tests mutate.
     *
     * @return Assistant the freshly-loaded baseline row
     */
    private function baseline(): Assistant
    {
        $assistant = $this->repository->findOneBy(['title' => 'Borgerservice-vejviser']);
        self::assertNotNull($assistant, 'fixture baseline must include Borgerservice-vejviser');

        return $assistant;
    }

    /**
     * Apply an edit that keeps the assistant's metadata and replaces its config.
     *
     * @param Assistant   $assistant  the assistant to edit
     * @param string      $rawConfig  the config to submit
     * @param string|null $changeNote the change note to submit
     */
    private function update(Assistant $assistant, string $rawConfig, ?string $changeNote): void
    {
        $this->editor->update(
            $assistant,
            $assistant->getTitle(),
            $assistant->getDescription(),
            $assistant->getLanguageModel(),
            'openwebui',
            [],
            $rawConfig,
            changeNote: $changeNote,
        );
    }

    /**
     * Reload `$assistant` from the database through a cleared entity manager.
     *
     * @param Assistant $assistant the assistant to reload
     *
     * @return Assistant the reloaded row
     */
    private function reload(Assistant $assistant): Assistant
    {
        $id = $assistant->getId();
        $this->entityManager->clear();
        $reloaded = $this->repository->find($id);
        self::assertNotNull($reloaded);

        return $reloaded;
    }
}
