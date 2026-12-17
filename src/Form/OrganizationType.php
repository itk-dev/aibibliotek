<?php

declare(strict_types=1);

namespace App\Form;

use App\Assistant\Format\FormatAdapterRegistry;
use App\Entity\Organization;
use App\Validator\SupportedFramework;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Form type backing the admin Organization CRUD.
 *
 * The {@see Organization} constructor requires every field, so this
 * form supplies an `empty_data` factory that builds a fresh entity
 * from the submitted values for the "create" path; the "edit" path
 * uses the existing entity's setters.
 *
 * `emailDomains` is presented as a textarea with one domain per line
 * and transformed to / from the entity's `list<string>` shape.
 *
 * With `self_service` set, the form is the domain manager's view of
 * their own organisation: only `emailDomains` and `baseModel` are
 * editable, and `required_domain` (the manager's own email domain)
 * must stay in the list so the manager cannot remove themselves from
 * the organisation.
 *
 * @extends AbstractType<\App\Entity\Organization>
 */
final class OrganizationType extends AbstractType
{
    private const string INPUT_CLASS = 'rounded-lg border border-line bg-surface px-3 py-2 text-base text-ink focus:outline-none focus:ring-2 focus:ring-primary/40';
    private const string LABEL_CLASS = 'block font-medium text-ink';
    private const string ROW_CLASS = 'grid gap-1 text-sm';

    /**
     * @param FormatAdapterRegistry $formats registry feeding the `defaultFramework` `<select>` choices + validator
     */
    public function __construct(private readonly FormatAdapterRegistry $formats)
    {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $selfService = true === $options['self_service'];
        $requiredDomain = \is_string($options['required_domain']) ? $options['required_domain'] : null;

        $domainConstraints = [new Count(min: 1, minMessage: 'admin.organization.form.email_domains_required')];
        if (null !== $requiredDomain) {
            $domainConstraints[] = new Callback(static function (mixed $domains, ExecutionContextInterface $context) use ($requiredDomain): void {
                if (!\is_array($domains) || !\in_array($requiredDomain, $domains, true)) {
                    $context->buildViolation('admin.organization.form.email_domains_keep_own')
                        ->setParameter('{{ domain }}', $requiredDomain)
                        ->addViolation();
                }
            });
        }

        if (!$selfService) {
            $this->addAdminFields($builder);
        }

        $builder
            ->add('emailDomains', TextareaType::class, [
                'label' => 'admin.organization.form.email_domains_label',
                'help' => 'admin.organization.form.email_domains_help',
                'required' => true,
                'empty_data' => '',
                'constraints' => $domainConstraints,
                'attr' => ['class' => self::INPUT_CLASS, 'rows' => 4],
                'label_attr' => ['class' => self::LABEL_CLASS],
                'row_attr' => ['class' => self::ROW_CLASS],
            ])
            ->add('baseModel', TextType::class, [
                'label' => 'admin.organization.form.base_model_label',
                'help' => 'admin.organization.form.base_model_help',
                'required' => false,
                'constraints' => [new Length(max: 255)],
                'attr' => ['class' => self::INPUT_CLASS],
                'label_attr' => ['class' => self::LABEL_CLASS],
                'row_attr' => ['class' => self::ROW_CLASS],
            ])
            ->get('emailDomains')->addModelTransformer(new CallbackTransformer(
                self::joinLines(...),
                static fn (?string $text): array => self::splitLines((string) $text),
            ))
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Organization::class,
            'self_service' => false,
            'required_domain' => null,
            'empty_data' => static fn (FormInterface $form): Organization => new Organization(
                self::text($form->get('name')->getData()),
                self::domains($form->get('emailDomains')->getData()),
                self::text($form->get('defaultFramework')->getData()),
            ),
        ]);
        $resolver->setAllowedTypes('self_service', 'bool');
        $resolver->setAllowedTypes('required_domain', ['null', 'string']);
    }

    /**
     * Add the fields only an admin may change: the name and the default framework.
     *
     * @param FormBuilderInterface<Organization|null> $builder the form builder to add the fields to
     */
    private function addAdminFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'admin.organization.form.name_label',
                'required' => true,
                'empty_data' => '',
                'constraints' => [new NotBlank()],
                'attr' => ['class' => self::INPUT_CLASS],
                'label_attr' => ['class' => self::LABEL_CLASS],
                'row_attr' => ['class' => self::ROW_CLASS],
            ])
            ->add('defaultFramework', ChoiceType::class, [
                'label' => 'admin.organization.form.default_framework_label',
                'help' => 'admin.organization.form.default_framework_help',
                'choices' => array_flip($this->formats->all()),
                'placeholder' => false,
                'required' => true,
                'empty_data' => $this->formats->default(),
                'constraints' => [new SupportedFramework()],
                'attr' => ['class' => self::INPUT_CLASS],
                'label_attr' => ['class' => self::LABEL_CLASS],
                'row_attr' => ['class' => self::ROW_CLASS],
            ])
        ;
    }

    /**
     * Render the stored domains back into textarea content.
     *
     * The model side of the `emailDomains` transformer; one domain per
     * line, matching what {@see self::splitLines()} reads back.
     *
     * @param list<string>|null $domains the entity's domains, null before the entity exists
     *
     * @return string one domain per line, empty when there are none
     */
    private static function joinLines(?array $domains): string
    {
        return null === $domains ? '' : implode("\n", $domains);
    }

    /**
     * Narrow the transformed `emailDomains` value to a list of strings.
     *
     * The field's model transformer returns {@see self::splitLines()}'s
     * output, so the value is already a `list<string>`; the filter states
     * that for the analyser without widening what the entity accepts.
     *
     * @param mixed $value the transformed value read off the `emailDomains` child
     *
     * @return list<string> the string entries, re-indexed
     */
    private static function domains(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, \is_string(...))) : [];
    }

    /**
     * Narrow a form value that the type system only knows as mixed.
     *
     * Every field this is used on declares `empty_data` as a string, so
     * the fallback stands in for a shape the form cannot produce rather
     * than for a value the caller should handle.
     *
     * @param mixed $value the raw value read off a form child
     *
     * @return string the value when it is a string, otherwise an empty string
     */
    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /**
     * Split textarea input into a list of trimmed, non-empty lines.
     *
     * @return list<string>
     */
    private static function splitLines(string $text): array
    {
        $lines = preg_split('/\r?\n/', $text) ?: [];

        return array_values(array_filter(
            array_map(trim(...), $lines),
            static fn (string $line): bool => '' !== $line,
        ));
    }
}
