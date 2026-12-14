<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use ITKDev\EntityBundle\Audit\Attribute\Auditable;

/**
 * One uploaded config of an assistant.
 *
 * Every time a new config is uploaded for an assistant, a version is
 * recorded with the next number, so earlier configs stay readable and
 * downloadable. The newest version's config is also kept on
 * {@see Assistant::$sourceConfig}, which the catalogue and exports read.
 * Metadata edits do not create versions. When and by whom a version was
 * uploaded come from the timestamp and blame fields every entity carries.
 */
#[ORM\Entity]
#[ORM\Table(name: 'assistant_version')]
#[ORM\UniqueConstraint(name: 'UNIQ_ASSISTANT_VERSION_NUMBER', fields: ['assistant', 'number'])]
#[Auditable]
class AssistantVersion extends AbstractEntity
{
    /**
     * @param Assistant            $assistant    the assistant this version belongs to
     * @param int                  $number       the version number, starting at 1 for each assistant
     * @param string               $framework    the format id of this version's config; editing can switch an assistant's format
     * @param array<string, mixed> $sourceConfig the sanitised config uploaded for this version
     * @param string|null          $changeNote   what changed compared to the previous version, if the uploader said
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: Assistant::class, inversedBy: 'versions')]
        #[ORM\JoinColumn(name: 'assistant_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private Assistant $assistant,
        #[ORM\Column]
        private int $number,
        #[ORM\Column(length: 255)]
        private string $framework,
        #[ORM\Column(name: 'source_config', type: Types::JSON)]
        private array $sourceConfig,
        #[ORM\Column(name: 'change_note', type: Types::TEXT, nullable: true)]
        private ?string $changeNote = null,
    ) {
        parent::__construct();
    }

    public function getAssistant(): Assistant
    {
        return $this->assistant;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getFramework(): string
    {
        return $this->framework;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSourceConfig(): array
    {
        return $this->sourceConfig;
    }

    public function getChangeNote(): ?string
    {
        return $this->changeNote;
    }

    /**
     * Whether this is the assistant's newest version.
     *
     * @return bool true when no version has a higher number
     */
    public function isLatest(): bool
    {
        return $this->assistant->getLatestVersion() === $this;
    }
}
