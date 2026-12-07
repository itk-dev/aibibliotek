<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\Organization;
use App\Repository\OrganizationRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks {@see UniqueEmailDomains} against every other stored organisation.
 */
final class UniqueEmailDomainsValidator extends ConstraintValidator
{
    /**
     * @param OrganizationRepository $organizations repository the claimed domains are looked up in
     */
    public function __construct(private readonly OrganizationRepository $organizations)
    {
    }

    /**
     * Emit a violation on `emailDomains` for each domain another organisation already lists.
     *
     * The organisation under validation is skipped by id, so re-saving
     * an organisation with its own domains passes. Every other
     * organisation is checked rather than the first match for a domain:
     * during a form edit the organisation under validation already holds
     * the submitted domains, so a first-match lookup can return it and
     * hide the real owner.
     *
     * @param mixed      $value      the organisation under validation
     * @param Constraint $constraint the constraint instance driving the check
     *
     * @throws UnexpectedTypeException  when the constraint is not a {@see UniqueEmailDomains}
     * @throws UnexpectedValueException when the validated value isn't an {@see Organization}
     */
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueEmailDomains) {
            throw new UnexpectedTypeException($constraint, UniqueEmailDomains::class);
        }

        if (!$value instanceof Organization) {
            throw new UnexpectedValueException($value, Organization::class);
        }

        foreach ($this->organizations->findAll() as $other) {
            if ($other->getId()->equals($value->getId())) {
                continue;
            }

            foreach (array_intersect($value->getEmailDomains(), $other->getEmailDomains()) as $domain) {
                $this->context->buildViolation($constraint->message)
                    ->atPath('emailDomains')
                    ->setParameter('{{ domain }}', $domain)
                    ->setParameter('{{ organization }}', $other->getName())
                    ->addViolation();
            }
        }
    }
}
