<?php

declare(strict_types=1);

namespace App\Form;

use App\Assistant\AssistantDraft;
use App\Assistant\Format\FormatAdapterRegistry;
use App\Assistant\InvalidAssistantInputException;
use App\Repository\OrganizationRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Step 3 of the assistant-create wizard — "Bekræft".
 *
 * Shows a summary of what is about to be shared and with whom, and
 * asks the curator to confirm that the configuration holds no personal
 * or confidential data. Nothing is persisted until this step is
 * submitted; the edit wizard skips it.
 *
 * @extends AbstractType<AssistantDraft>
 */
final class AssistantConfirmStepType extends AbstractType
{
    /**
     * @param OrganizationRepository $organizations resolves the chosen organisation's name for the summary
     * @param FormatAdapterRegistry  $formats       reads the system prompt out of the uploaded config for the summary
     */
    public function __construct(
        private readonly OrganizationRepository $organizations,
        private readonly FormatAdapterRegistry $formats,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('sharingConfirmed', CheckboxType::class, [
            'label' => 'assistant.new.step_confirm.confirm_label',
            'required' => true,
            'constraints' => [
                new Assert\IsTrue(
                    message: 'assistant.new.step_confirm.confirm_required',
                    groups: ['confirm'],
                ),
            ],
        ]);
    }

    /**
     * Expose the summary values the step template renders.
     *
     * Adds `organization_name` and `system_prompt` to the view, both
     * derived from the draft: the organisation id is resolved to its
     * name, and the raw config is parsed through its format's adapter to
     * read the system prompt. Either is null when it can't be resolved.
     *
     * @param FormView                      $view    the step's view
     * @param FormInterface<AssistantDraft> $form    the step form, whose parent carries the draft
     * @param array<string, mixed>          $options the step's resolved options
     */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $draft = $form->getParent()?->getData();
        $view->vars['organization_name'] = $draft instanceof AssistantDraft ? $this->organizationName($draft->organizationId) : null;
        $view->vars['system_prompt'] = $draft instanceof AssistantDraft ? $this->systemPrompt($draft) : null;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'inherit_data' => true,
            'validation_groups' => ['Default', 'confirm'],
        ]);
    }

    /**
     * The name of the organisation with `$organizationId`.
     *
     * @param string|null $organizationId the draft's organisation ULID, if any
     *
     * @return string|null the name, or null when the id is blank, malformed or unknown
     */
    private function organizationName(?string $organizationId): ?string
    {
        if (null === $organizationId || !Ulid::isValid($organizationId, Ulid::FORMAT_BASE_32)) {
            return null;
        }

        return $this->organizations->find(Ulid::fromString($organizationId))?->getName();
    }

    /**
     * The system prompt in the draft's uploaded config.
     *
     * @param AssistantDraft $draft the draft whose raw config and format are read
     *
     * @return string|null the prompt, or null when the format is unknown, the config is invalid or carries no prompt
     */
    private function systemPrompt(AssistantDraft $draft): ?string
    {
        if (!$this->formats->has($draft->framework)) {
            return null;
        }

        $adapter = $this->formats->get($draft->framework);
        try {
            $prompt = $adapter->sourceToCanonical($adapter->parseToSource($draft->sourceConfig))->systemPrompt;
        } catch (InvalidAssistantInputException) {
            return null;
        }

        return null === $prompt || '' === trim($prompt) ? null : $prompt;
    }
}
