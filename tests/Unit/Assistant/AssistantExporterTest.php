<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant;

use App\Assistant\AssistantExporter;
use App\Assistant\Format\FormatAdapterRegistry;
use App\Assistant\Format\OllamaModelfileAdapter;
use App\Assistant\Format\OpenAiAssistantAdapter;
use App\Assistant\Format\OpenWebUiAdapter;
use App\Assistant\MissingBaseModelException;
use App\Assistant\Model\ModelMap;
use App\Assistant\OpenWebUiConfigSanitizer;
use App\Assistant\OpenWebUiModelNormalizer;
use App\Entity\Assistant;
use App\Entity\Organization;
use App\Entity\Tag;
use App\Validator\OpenAiConfigValidator;
use App\Validator\OpenWebUiConfigValidator;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the assistant export assembler.
 */
final class AssistantExporterTest extends TestCase
{
    private function modelMap(): ModelMap
    {
        return new ModelMap(\dirname(__DIR__, 3).'/config/model_map.yaml');
    }

    private function exporter(): AssistantExporter
    {
        $modelMap = $this->modelMap();
        $schema = static fn (string $name): string => \dirname(__DIR__, 3).'/config/schema/'.$name;

        $registry = new FormatAdapterRegistry([
            new OpenWebUiAdapter(
                new OpenWebUiConfigValidator($schema('openwebui-model.json')),
                new OpenWebUiModelNormalizer(),
                new OpenWebUiConfigSanitizer(),
                $modelMap,
            ),
            new OpenAiAssistantAdapter(new OpenAiConfigValidator($schema('openai-assistant.json')), $modelMap),
            new OllamaModelfileAdapter($modelMap),
        ]);

        return new AssistantExporter($registry, $modelMap);
    }

    // Verifies export() renders the stored source with the entity's edits applied, replaces the instance id with the export id, plus response metadata.
    public function testExportAppliesEntityEditsToStoredSource(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o-mini', 'openwebui', [new Tag('a'), new Tag('b')]);
        $assistant->setSourceConfig([
            'id' => 'demo',
            'name' => 'Original',
            'base_model_id' => 'gpt-4o',
            'params' => ['system' => 'System prompt'],
            'meta' => ['description' => 'Original', 'capabilities' => ['vision' => false], 'tags' => [['name' => 'stale']]],
        ]);

        $exported = $this->exporter()->export($assistant);

        self::assertSame('application/json', $exported->mediaType);
        self::assertSame('json', $exported->extension);

        $payload = json_decode($exported->payload, associative: true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([[
            'id' => 'aibibliotek-title',
            'name' => 'Title',
            'base_model_id' => 'gpt-4o-mini',
            'params' => ['system' => 'System prompt'],
            'meta' => [
                'description' => 'Desc',
                'capabilities' => ['vision' => false],
                'tags' => [['name' => 'a'], ['name' => 'b']],
            ],
        ]], $payload);
    }

    // Verifies a config-less assistant still exports a valid minimal model built from its columns.
    public function testExportConfiglessAssistant(): void
    {
        $assistant = new Assistant('Only columns', 'A description', 'gpt-4o', 'openwebui');

        $exported = $this->exporter()->export($assistant, 'openwebui');

        $payload = json_decode($exported->payload, associative: true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([[
            'id' => 'aibibliotek-only-columns',
            'name' => 'Only columns',
            'base_model_id' => 'gpt-4o',
            'meta' => ['description' => 'A description', 'tags' => []],
        ]], $payload);
        self::assertSame([], $exported->warnings);
    }

    // Verifies a cross-format export warns (non-blocking) when the model has no equivalent in the target.
    public function testCrossFormatExportWarnsOnMissingModelEquivalent(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');

        $exported = $this->exporter()->export($assistant, 'ollama');

        self::assertSame('text/plain', $exported->mediaType);
        self::assertStringContainsString('FROM gpt-4o', $exported->payload);
        self::assertCount(1, $exported->warnings);
        self::assertStringContainsString('no equivalent in Ollama Modelfile', $exported->warnings[0]);
    }

    // Verifies export() throws when the rendered payload fails the target's own validation.
    public function testExportThrowsWhenTargetPayloadInvalid(): void
    {
        // OpenAI requires a non-empty model; an assistant with no language model yields an invalid payload.
        $assistant = new Assistant('Title', 'Desc', '', 'openwebui');

        $this->expectException(\RuntimeException::class);

        $this->exporter()->export($assistant, 'openai');
    }

    // Verifies warningsByFormat() flags only the targets with no equivalent for the assistant's model.
    public function testWarningsByFormatFlagsMissingEquivalents(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');

        $byFormat = $this->exporter()->warningsByFormat($assistant);

        self::assertSame([], $byFormat['openwebui']);
        self::assertSame([], $byFormat['openai']);
        self::assertCount(1, $byFormat['ollama']);
    }

    // Verifies an OpenWebUI export for an organisation writes its base model verbatim and raises no model warning.
    public function testExportForOrganizationUsesOrganizationBaseModel(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');
        $organization = new Organization('Aarhus Kommune', ['aarhus.dk'], 'openwebui')->setBaseModel('aarhus-llama');

        $exported = $this->exporter()->exportForOrganization($assistant, null, $organization);

        $payload = json_decode($exported->payload, associative: true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertIsArray($payload[0]);
        self::assertSame('aarhus-llama', $payload[0]['base_model_id']);
        self::assertSame([], $exported->warnings);
    }

    // Ensures an OpenWebUI export throws when the organisation has not set a base model.
    public function testExportForOrganizationThrowsWhenOrganizationHasNoBaseModel(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');

        $this->expectException(MissingBaseModelException::class);

        $this->exporter()->exportForOrganization($assistant, 'openwebui', new Organization('Aarhus Kommune', ['aarhus.dk'], 'openwebui'));
    }

    // Ensures an OpenWebUI export throws when the downloader has no organisation.
    public function testExportForOrganizationThrowsWithoutOrganization(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');

        $this->expectException(MissingBaseModelException::class);

        $this->exporter()->exportForOrganization($assistant, 'openwebui', null);
    }

    // Verifies a non-OpenWebUI export ignores the organisation and needs no base model.
    public function testExportForOrganizationLeavesOtherFormatsUntouched(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');

        $exported = $this->exporter()->exportForOrganization($assistant, 'ollama', null);

        self::assertStringContainsString('FROM gpt-4o', $exported->payload);
    }

    // Verifies an assistant with no language model produces no model warnings anywhere.
    public function testWarningsByFormatIsEmptyWithoutModel(): void
    {
        $assistant = new Assistant('Title', 'Desc', '', 'openwebui');

        foreach ($this->exporter()->warningsByFormat($assistant) as $warnings) {
            self::assertSame([], $warnings);
        }
    }

    // Verifies systemPrompt() reads the prompt from the stored config through the assistant's own format.
    public function testSystemPromptReadsStoredPrompt(): void
    {
        $openWebUi = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');
        $openWebUi->setSourceConfig(['name' => 'Title', 'base_model_id' => 'gpt-4o', 'params' => ['system' => 'Be brief.'], 'meta' => []]);

        $openAi = new Assistant('Title', 'Desc', 'gpt-4o', 'openai');
        $openAi->setSourceConfig(['name' => 'Title', 'model' => 'gpt-4o', 'instructions' => 'Answer in Danish.']);

        self::assertSame('Be brief.', $this->exporter()->systemPrompt($openWebUi));
        self::assertSame('Answer in Danish.', $this->exporter()->systemPrompt($openAi));
    }

    // Verifies systemPrompt() returns null when the config has no prompt, a blank one, or no config at all.
    public function testSystemPromptIsNullWithoutPrompt(): void
    {
        $blank = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');
        $blank->setSourceConfig(['name' => 'Title', 'base_model_id' => 'gpt-4o', 'params' => ['system' => '   '], 'meta' => []]);

        self::assertNull($this->exporter()->systemPrompt($blank));
        self::assertNull($this->exporter()->systemPrompt(new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui')));
    }
}
