<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant;

use App\Assistant\AssistantExporter;
use App\Assistant\Format\FormatAdapterRegistry;
use App\Assistant\Format\OpenAiAssistantAdapter;
use App\Assistant\Format\OpenWebUiAdapter;
use App\Assistant\Model\ModelMap;
use App\Assistant\OpenWebUiConfigSanitizer;
use App\Assistant\OpenWebUiModelNormalizer;
use App\Entity\Assistant;
use App\Entity\Organization;
use App\Validator\OpenAiConfigValidator;
use App\Validator\OpenWebUiConfigValidator;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for exporting an earlier version of an assistant.
 *
 * The assistant is shared as OpenWebUI and edited to an OpenAI config,
 * so version 1 can only be read correctly with its own format.
 */
final class AssistantExporterVersionTest extends TestCase
{
    // Verifies systemPrompt() reads a version's config through that version's format.
    public function testSystemPromptReadsVersionInItsOwnFormat(): void
    {
        $assistant = $this->assistantWithTwoVersions();
        $first = $assistant->getVersion(1);
        self::assertNotNull($first);

        self::assertSame('Gammel prompt', $this->exporter()->systemPrompt($assistant, $first));
        self::assertSame('Ny prompt', $this->exporter()->systemPrompt($assistant));
    }

    // Tests that an export of an earlier version renders its config with the current catalogue edits and the organisation base model.
    public function testExportForOrganizationRendersVersion(): void
    {
        $assistant = $this->assistantWithTwoVersions();
        $first = $assistant->getVersion(1);
        self::assertNotNull($first);
        $organization = new Organization('Eksempel Kommune', ['example.test'], 'openwebui');
        $organization->setBaseModel('org-model');

        $exported = $this->exporter()->exportForOrganization($assistant, 'openwebui', $organization, $first);

        $payload = json_decode($exported->payload, associative: true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        $model = $payload[0];
        self::assertIsArray($model);
        self::assertSame('Titel', $model['name']);
        self::assertSame('org-model', $model['base_model_id']);
        self::assertIsArray($model['params']);
        self::assertSame('Gammel prompt', $model['params']['system']);
    }

    // Ensures an export of a version with no target format renders it in that version's own format.
    public function testExportVersionDefaultsToItsOwnFormat(): void
    {
        $assistant = $this->assistantWithTwoVersions();
        $first = $assistant->getVersion(1);
        self::assertNotNull($first);
        $organization = new Organization('Eksempel Kommune', ['example.test'], 'openwebui');
        $organization->setBaseModel('org-model');

        $exported = $this->exporter()->exportForOrganization($assistant, null, $organization, $first);

        self::assertStringContainsString('"system": "Gammel prompt"', $exported->payload);
    }

    /**
     * An assistant shared as OpenWebUI and edited to OpenAI.
     *
     * @return Assistant the assistant with versions 1 (OpenWebUI) and 2 (OpenAI)
     */
    private function assistantWithTwoVersions(): Assistant
    {
        $assistant = new Assistant('Titel', 'Beskrivelse', 'gpt-4o', 'openwebui');
        $assistant->setSourceConfig(['name' => 'Titel', 'base_model_id' => 'gpt-4o', 'params' => ['system' => 'Gammel prompt']]);
        $assistant->recordVersion();

        $assistant->setFramework('openai');
        $assistant->setSourceConfig(['name' => 'Titel', 'model' => 'gpt-4o', 'instructions' => 'Ny prompt']);
        $assistant->recordVersion();

        return $assistant;
    }

    private function exporter(): AssistantExporter
    {
        $modelMap = new ModelMap(\dirname(__DIR__, 3).'/config/model_map.yaml');
        $schema = static fn (string $name): string => \dirname(__DIR__, 3).'/config/schema/'.$name;

        return new AssistantExporter(new FormatAdapterRegistry([
            new OpenWebUiAdapter(
                new OpenWebUiConfigValidator($schema('openwebui-model.json')),
                new OpenWebUiModelNormalizer(),
                new OpenWebUiConfigSanitizer(),
                $modelMap,
            ),
            new OpenAiAssistantAdapter(new OpenAiConfigValidator($schema('openai-assistant.json')), $modelMap),
        ]), $modelMap);
    }
}
