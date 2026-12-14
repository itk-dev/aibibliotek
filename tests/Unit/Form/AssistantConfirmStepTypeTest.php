<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Assistant\AssistantDraft;
use App\Assistant\Format\FormatAdapterRegistry;
use App\Assistant\Format\OpenWebUiAdapter;
use App\Assistant\Model\ModelMap;
use App\Assistant\OpenWebUiConfigSanitizer;
use App\Assistant\OpenWebUiModelNormalizer;
use App\Entity\Organization;
use App\Form\AssistantConfirmStepType;
use App\Repository\OrganizationRepository;
use App\Validator\OpenWebUiConfigValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Uid\Ulid;

/**
 * Unit tests for the confirm step's summary values.
 *
 * buildView() resolves the draft's organisation name and reads the system
 * prompt out of its uploaded config. The happy path is covered end to end
 * by the create-wizard tests; the fallbacks to null are covered here.
 */
final class AssistantConfirmStepTypeTest extends TestCase
{
    // Verifies buildView() exposes the organisation name and system prompt for a complete draft.
    public function testBuildViewExposesOrganizationNameAndSystemPrompt(): void
    {
        $organization = new Organization('Odense Kommune', ['odense.dk'], 'openwebui');
        $draft = $this->draft('{"name":"Demo","base_model_id":"gpt-4o","params":{"system":"Vær kort."}}', (string) new Ulid());

        $vars = $this->viewVars($draft, $organization);

        self::assertSame('Odense Kommune', $vars['organization_name']);
        self::assertSame('Vær kort.', $vars['system_prompt']);
    }

    // Verifies a missing, malformed or unknown organisation id gives no organisation name.
    public function testBuildViewHasNoOrganizationNameForUnresolvableIds(): void
    {
        $config = '{"name":"Demo","base_model_id":"gpt-4o"}';

        self::assertNull($this->viewVars($this->draft($config, null))['organization_name']);
        self::assertNull($this->viewVars($this->draft($config, 'not-a-ulid'))['organization_name']);
        self::assertNull($this->viewVars($this->draft($config, (string) new Ulid()))['organization_name']);
    }

    // Verifies an unknown format, an invalid config or a blank prompt gives no system prompt.
    public function testBuildViewHasNoSystemPromptWhenItCannotBeRead(): void
    {
        $unknownFormat = $this->draft('{"name":"Demo"}', null);
        $unknownFormat->framework = 'no-such-format';

        self::assertNull($this->viewVars($unknownFormat)['system_prompt']);
        self::assertNull($this->viewVars($this->draft('not json', null))['system_prompt']);
        self::assertNull($this->viewVars($this->draft('{"name":"Demo","base_model_id":"gpt-4o","params":{"system":"  "}}', null))['system_prompt']);
    }

    // Verifies both summary values are null when the step has no draft to read from.
    public function testBuildViewWithoutDraft(): void
    {
        $form = $this->createStub(FormInterface::class);
        $form->method('getParent')->willReturn(null);
        $view = new FormView();

        $this->type(null)->buildView($view, $form, []);

        self::assertNull($view->vars['organization_name']);
        self::assertNull($view->vars['system_prompt']);
    }

    /**
     * An OpenWebUI draft with the given raw config and organisation id.
     *
     * @param string      $sourceConfig   the raw uploaded config
     * @param string|null $organizationId the chosen organisation's id, if any
     *
     * @return AssistantDraft the draft
     */
    private function draft(string $sourceConfig, ?string $organizationId): AssistantDraft
    {
        $draft = new AssistantDraft();
        $draft->framework = 'openwebui';
        $draft->sourceConfig = $sourceConfig;
        $draft->organizationId = $organizationId;

        return $draft;
    }

    /**
     * Run buildView() for `$draft` and return the view variables.
     *
     * @param AssistantDraft    $draft        the draft the step's parent form carries
     * @param Organization|null $organization what the repository finds for any id
     *
     * @return array<array-key, mixed> the view variables
     */
    private function viewVars(AssistantDraft $draft, ?Organization $organization = null): array
    {
        $parent = $this->createStub(FormInterface::class);
        $parent->method('getData')->willReturn($draft);
        $form = $this->createStub(FormInterface::class);
        $form->method('getParent')->willReturn($parent);
        $view = new FormView();

        $this->type($organization)->buildView($view, $form, []);

        return $view->vars;
    }

    /**
     * The step type with a stubbed repository and a real OpenWebUI adapter.
     *
     * @param Organization|null $organization what the repository finds for any id
     *
     * @return AssistantConfirmStepType the form type
     */
    private function type(?Organization $organization): AssistantConfirmStepType
    {
        $organizations = $this->createStub(OrganizationRepository::class);
        $organizations->method('find')->willReturn($organization);
        $modelMap = new ModelMap(\dirname(__DIR__, 3).'/config/model_map.yaml');

        return new AssistantConfirmStepType($organizations, new FormatAdapterRegistry([
            new OpenWebUiAdapter(
                new OpenWebUiConfigValidator(\dirname(__DIR__, 3).'/config/schema/openwebui-model.json'),
                new OpenWebUiModelNormalizer(),
                new OpenWebUiConfigSanitizer(),
                $modelMap,
            ),
        ]));
    }
}
