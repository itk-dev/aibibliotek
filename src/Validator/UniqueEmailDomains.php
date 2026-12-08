<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Assert that none of an organisation's email domains is already
 * claimed by another organisation.
 *
 * Users belong to an organisation through their email domain, so a
 * domain listed on two organisations would make membership — and the
 * rights a domain manager has over that organisation's users and
 * assistants — ambiguous. Applied at class level to
 * {@see \App\Entity\Organization} so every form that edits domains is
 * covered.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueEmailDomains extends Constraint
{
    /**
     * @var string translation key rendered once per domain that another organisation already claims
     */
    public string $message = 'admin.organization.form.email_domain_taken';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
