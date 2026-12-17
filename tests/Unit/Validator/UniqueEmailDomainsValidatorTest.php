<?php

declare(strict_types=1);

namespace App\Tests\Unit\Validator;

use App\Entity\Organization;
use App\Repository\OrganizationRepository;
use App\Validator\UniqueEmailDomains;
use App\Validator\UniqueEmailDomainsValidator;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * The domain comparison itself is covered end to end by the admin and
 * "Min organisation" controller tests; this class pins the guards.
 *
 * @extends ConstraintValidatorTestCase<UniqueEmailDomainsValidator>
 */
final class UniqueEmailDomainsValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): UniqueEmailDomainsValidator
    {
        $repository = $this->createStub(OrganizationRepository::class);
        $repository->method('findAll')->willReturn([]);

        return new UniqueEmailDomainsValidator($repository);
    }

    // Tests that an organisation with no conflicting domains passes without a violation.
    public function testOrganizationWithoutConflictPasses(): void
    {
        $this->validator->validate(new Organization('Aarhus Kommune', ['aarhus.dk'], 'openwebui'), new UniqueEmailDomains());

        $this->assertNoViolation();
    }

    // Ensures passing the wrong constraint class throws UnexpectedTypeException.
    public function testWrongConstraintTypeThrows(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate(new Organization('Aarhus Kommune', ['aarhus.dk'], 'openwebui'), new NotNull());
    }

    // Ensures a value that is not an Organization throws UnexpectedValueException.
    public function testNonOrganizationValueThrows(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate('aarhus.dk', new UniqueEmailDomains());
    }
}
