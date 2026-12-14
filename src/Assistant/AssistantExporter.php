<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Assistant\Format\FormatAdapterRegistry;
use App\Assistant\Format\OpenWebUiAdapter;
use App\Assistant\Model\ModelMap;
use App\Entity\Assistant;
use App\Entity\AssistantVersion;
use App\Entity\Organization;

/**
 * Builds a re-importable config download for an assistant.
 *
 * Reads the assistant's stored source (in its own format), lifts it
 * to the neutral {@see Format\CanonicalModel} with the
 * current catalogue edits applied, then renders it through the target
 * adapter. Target defaults to the assistant's own format (a faithful
 * round-trip); a different target produces a cross-format export,
 * which is lossy for fields the target can't represent.
 *
 * The rendered payload is validated against the target format before it
 * is returned, so a broken export never reaches the user. Non-blocking
 * notes — chiefly a base model that has no equivalent in the target —
 * are surfaced as warnings rather than failing the export.
 *
 * Exports and the system prompt read the assistant's current config by
 * default; given an {@see AssistantVersion}, they read that version's
 * config and format instead, with the same catalogue edits applied.
 *
 * {@see self::exportForOrganization()} is the download path: an
 * OpenWebUI export there carries the downloader's organisation base
 * model instead of the assistant's, since that is the model the
 * receiving system actually runs.
 */
final readonly class AssistantExporter
{
    /**
     * @param FormatAdapterRegistry $formats  resolves the source and target format adapters
     * @param ModelMap              $modelMap detects when a base model has no equivalent in a target
     */
    public function __construct(
        private FormatAdapterRegistry $formats,
        private ModelMap $modelMap,
    ) {
    }

    /**
     * Export `$assistant` to `$targetFormat` (or its own format).
     *
     * @param Assistant   $assistant    the assistant to export
     * @param string|null $targetFormat target format id, or null for the assistant's own format
     *
     * @return ExportedConfig the serialised payload plus response metadata and warnings
     *
     * @throws \InvalidArgumentException when the source or target format has no adapter
     * @throws \RuntimeException         when the rendered payload fails the target's own validation
     */
    public function export(Assistant $assistant, ?string $targetFormat = null): ExportedConfig
    {
        return $this->render($assistant, $targetFormat, null, null);
    }

    /**
     * Export `$assistant` for a member of `$organization`.
     *
     * An OpenWebUI export carries the organisation's base model verbatim
     * as `base_model_id`: the value is the receiving system's own model
     * id, so it is not translated through {@see ModelMap}. Every other
     * format exports exactly as {@see self::export()} does.
     *
     * @param Assistant             $assistant    the assistant to export
     * @param string|null           $targetFormat target format id, or null for the assistant's own format
     * @param Organization|null     $organization the downloader's organisation, or null when they have none
     * @param AssistantVersion|null $version      the version to export, or null for the current config
     *
     * @return ExportedConfig the serialised payload plus response metadata and warnings
     *
     * @throws \InvalidArgumentException when the source or target format has no adapter
     * @throws MissingBaseModelException when an OpenWebUI export has no organisation base model to use
     * @throws \RuntimeException         when the rendered payload fails the target's own validation
     */
    public function exportForOrganization(Assistant $assistant, ?string $targetFormat, ?Organization $organization, ?AssistantVersion $version = null): ExportedConfig
    {
        $sourceFormat = $version?->getFramework() ?? $assistant->getFramework();
        if (!$this->formats->get($targetFormat ?? $sourceFormat) instanceof OpenWebUiAdapter) {
            return $this->render($assistant, $targetFormat, null, $version);
        }

        $baseModel = $organization?->getBaseModel() ?? throw new MissingBaseModelException();

        return $this->render($assistant, $targetFormat, $baseModel, $version);
    }

    /**
     * Render `$assistant` into `$targetFormat`, optionally pinning the base model.
     *
     * @param Assistant             $assistant    the assistant to export
     * @param string|null           $targetFormat target format id, or null for the source's own format
     * @param string|null           $baseModelId  a target-native model id written verbatim as the OpenWebUI
     *                                            `base_model_id`, or null to keep the mapped assistant model
     * @param AssistantVersion|null $version      the version whose config to render, or null for the current config
     *
     * @return ExportedConfig the serialised payload plus response metadata and warnings
     *
     * @throws \InvalidArgumentException when the source or target format has no adapter
     * @throws \RuntimeException         when the rendered payload fails the target's own validation
     */
    private function render(Assistant $assistant, ?string $targetFormat, ?string $baseModelId, ?AssistantVersion $version): ExportedConfig
    {
        $sourceFormat = $version?->getFramework() ?? $assistant->getFramework();
        $targetId = $targetFormat ?? $sourceFormat;
        $targetAdapter = $this->formats->get($targetId);

        $canonical = $this->formats->get($sourceFormat)
            ->sourceToCanonical($version?->getSourceConfig() ?? $assistant->getSourceConfig() ?? [])
            ->withEdits(
                $assistant->getTitle(),
                $assistant->getDescription(),
                $assistant->getLanguageModel(),
                $this->tagNames($assistant),
            );

        $source = $targetAdapter->canonicalToSource($canonical);
        if (null !== $baseModelId) {
            $source['base_model_id'] = $baseModelId;
        }

        $payload = $targetAdapter->serialize($source);

        $result = $targetAdapter->validate($payload);
        if (!$result->isValid()) {
            throw new \RuntimeException(\sprintf('Export to "%s" produced an invalid payload: %s', $targetId, implode('; ', $result->getErrors())));
        }

        return new ExportedConfig(
            $payload,
            $targetAdapter->mediaType(),
            $targetAdapter->fileExtension(),
            null === $baseModelId ? $this->modelWarnings($canonical->baseModel, $targetId) : [],
        );
    }

    /**
     * The system prompt stored in `$assistant`'s config, if any.
     *
     * Reads the prompt through the assistant's own format adapter, so it
     * is found wherever that format keeps it (OpenWebUI `params.system`,
     * OpenAI `instructions`, an Ollama `SYSTEM` block, and so on). Lets
     * the detail page show and download the prompt on its own, without
     * the rest of the config.
     *
     * @param Assistant             $assistant the assistant to read the prompt from
     * @param AssistantVersion|null $version   the version to read the prompt from, or null for the current config
     *
     * @return string|null the prompt, or null when the config has none or it is blank
     *
     * @throws \InvalidArgumentException when the config's format has no adapter
     */
    public function systemPrompt(Assistant $assistant, ?AssistantVersion $version = null): ?string
    {
        $prompt = $this->formats
            ->get($version?->getFramework() ?? $assistant->getFramework())
            ->sourceToCanonical($version?->getSourceConfig() ?? $assistant->getSourceConfig() ?? [])
            ->systemPrompt;

        return null === $prompt || '' === trim($prompt) ? null : $prompt;
    }

    /**
     * The export warnings for `$assistant` against every registered format.
     *
     * Lets the detail page flag, next to each target's download link, that
     * a model would need reassigning after import. Formats with no warning
     * map to an empty list.
     *
     * @param Assistant $assistant the assistant to check
     *
     * @return array<string, list<string>> format id => warnings
     */
    public function warningsByFormat(Assistant $assistant): array
    {
        $byFormat = [];
        foreach (array_keys($this->formats->all()) as $formatId) {
            $byFormat[$formatId] = $this->modelWarnings($assistant->getLanguageModel(), $formatId);
        }

        return $byFormat;
    }

    /**
     * Warnings for rendering `$baseModel` into `$formatId`.
     *
     * A known model with no equivalent in the target is the one case worth
     * flagging: the canonical name is passed through so the file still
     * imports, but the importer must point it at a real model.
     *
     * @param string|null $baseModel the canonical base-model id, if any
     * @param string      $formatId  the target format id
     *
     * @return list<string> the warnings (empty when the model maps cleanly or is absent)
     */
    private function modelWarnings(?string $baseModel, string $formatId): array
    {
        if (null === $baseModel || '' === $baseModel) {
            return [];
        }

        if ($this->modelMap->isKnown($baseModel) && null === $this->modelMap->toTarget($baseModel, $formatId)) {
            return [\sprintf(
                'The model "%s" has no equivalent in %s — set a model after importing.',
                $this->modelMap->label($baseModel) ?? $baseModel,
                $this->formats->label($formatId),
            )];
        }

        return [];
    }

    /**
     * The assistant's tag names as a plain list.
     *
     * @param Assistant $assistant the assistant to read tags from
     *
     * @return list<string> the tag names in attachment order
     */
    private function tagNames(Assistant $assistant): array
    {
        return array_values($assistant->getTags()->map(static fn ($tag): string => $tag->getName())->toArray());
    }
}
