<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DataSensitivity;
use App\Repository\AssistantRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use ITKDev\EntityBundle\Audit\Attribute\Auditable;

#[ORM\Entity(repositoryClass: AssistantRepository::class)]
#[ORM\Table(name: 'assistant')]
#[Auditable]
class Assistant extends AbstractEntity
{
    /**
     * Tags applied to this assistant, shared across the catalogue.
     *
     * Owning side of the relation: persisting an assistant cascades to
     * any new tags it carries, but de-duplication (one row per name) is
     * the caller's job — resolve existing tags through
     * {@see \App\Repository\TagRepository::findOneByName()} before
     * attaching them.
     *
     * @var Collection<int, Tag>
     */
    #[ORM\ManyToMany(targetEntity: Tag::class, cascade: ['persist'])]
    #[ORM\JoinTable(name: 'assistant_tag')]
    private Collection $tags;

    /**
     * The uploaded assistant config for this assistant, reduced to its
     * format's model and stripped of instance-specific data and PII
     * before storage (see {@see \App\Assistant\AssistantCreator}). The
     * format that produced it is recorded in {@see self::$framework}.
     * Null for catalogue entries that pre-date the upload flow.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'source_config', type: Types::JSON, nullable: true)]
    private ?array $sourceConfig = null;

    /**
     * Every uploaded config of this assistant, newest first.
     *
     * Added through {@see self::recordVersion()}; the newest one's config
     * is the same as {@see self::$sourceConfig}.
     *
     * @var Collection<int, AssistantVersion>
     */
    #[ORM\OneToMany(targetEntity: AssistantVersion::class, mappedBy: 'assistant', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['number' => 'DESC'])]
    private Collection $versions;

    /**
     * @param iterable<Tag> $tags tags to attach on creation
     */
    public function __construct(
        #[ORM\Column(length: 255)]
        private string $title,
        #[ORM\Column(type: Types::TEXT)]
        private string $description,
        #[ORM\Column(length: 255)]
        private string $languageModel,
        /**
         * @see self::$languageModel for the snapshot rationale
         */
        #[ORM\Column(length: 255)]
        private string $framework,
        iterable $tags = [],
        /**
         * Organization that shared the assistant.
         *
         * Nullable so catalogue rows imported before the metadata-fields
         * release don't need a synthetic organization. Curators pick one on
         * the create wizard's metadata step, defaulted from the logged-in
         * user's e-mail domain via
         * {@see \App\Repository\OrganizationRepository::findOneByEmailDomain()}.
         */
        #[ORM\ManyToOne(targetEntity: Organization::class)]
        #[ORM\JoinColumn(name: 'organization_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
        private ?Organization $organization = null,
        /**
         * Short one-line tagline surfaced in list views. Nullable so
         * pre-metadata-release rows aren't forced to synthesise one.
         */
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $tagline = null,
        /**
         * Free-form description of the knowledge base and data the assistant
         * relies on. Nullable for the same pre-release reason as
         * {@see self::$tagline}.
         */
        #[ORM\Column(name: 'knowledge_description', type: Types::TEXT, nullable: true)]
        private ?string $knowledgeDescription = null,
        /**
         * Data-sensitivity classification for the assistant's knowledge base
         * and prompt content. Persisted as the enum's backing string on the
         * `data_sensitivity` column so pre-metadata-release rows keep their
         * `null` value until a curator classifies them.
         */
        #[ORM\Column(name: 'data_sensitivity', type: Types::STRING, length: 32, nullable: true, enumType: DataSensitivity::class)]
        private ?DataSensitivity $dataSensitivity = null,
        /**
         * What a receiving organisation has to replace in the system prompt
         * before the assistant can be used there, e.g. the municipality's
         * name or contact details. Free text; null when the curator left it
         * blank.
         */
        #[ORM\Column(name: 'local_adaptations', type: Types::TEXT, nullable: true)]
        private ?string $localAdaptations = null,
        /**
         * Shared mailbox other organisations can write to about the
         * assistant. Required when sharing; null on rows shared before
         * the field existed.
         */
        #[ORM\Column(name: 'contact_email', length: 255, nullable: true)]
        private ?string $contactEmail = null,
    ) {
        parent::__construct();
        $this->tags = new ArrayCollection();
        $this->versions = new ArrayCollection();
        foreach ($tags as $tag) {
            $this->addTag($tag);
        }
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getLanguageModel(): string
    {
        return $this->languageModel;
    }

    public function setLanguageModel(string $languageModel): static
    {
        $this->languageModel = $languageModel;

        return $this;
    }

    public function getFramework(): string
    {
        return $this->framework;
    }

    public function setFramework(string $framework): static
    {
        $this->framework = $framework;

        return $this;
    }

    /**
     * @return Collection<int, Tag> the tags attached to this assistant
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /**
     * Attach a tag, ignoring duplicates.
     *
     * Idempotent: attaching a tag already present is a no-op, so callers
     * can add freely without checking membership first.
     *
     * @param Tag $tag the tag to attach
     *
     * @return $this for chaining
     */
    public function addTag(Tag $tag): static
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    /**
     * Detach a tag.
     *
     * No-op when the tag is not attached.
     *
     * @param Tag $tag the tag to detach
     *
     * @return $this for chaining
     */
    public function removeTag(Tag $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSourceConfig(): ?array
    {
        return $this->sourceConfig;
    }

    /**
     * @param array<string, mixed>|null $sourceConfig
     */
    public function setSourceConfig(?array $sourceConfig): static
    {
        $this->sourceConfig = $sourceConfig;

        return $this;
    }

    /**
     * @return Collection<int, AssistantVersion> the versions, newest first
     */
    public function getVersions(): Collection
    {
        return $this->versions;
    }

    /**
     * The newest version, if any config has been uploaded.
     *
     * Looks for the highest number rather than trusting collection order,
     * since a version recorded in this request is appended at the end.
     *
     * @return AssistantVersion|null the version with the highest number, or null when there is none
     */
    public function getLatestVersion(): ?AssistantVersion
    {
        $latest = null;
        foreach ($this->versions as $version) {
            if (null === $latest || $version->getNumber() > $latest->getNumber()) {
                $latest = $version;
            }
        }

        return $latest;
    }

    /**
     * The version with `$number`, if it exists.
     *
     * @param int $number the version number to look up
     *
     * @return AssistantVersion|null the version, or null when the assistant has no such version
     */
    public function getVersion(int $number): ?AssistantVersion
    {
        foreach ($this->versions as $version) {
            if ($version->getNumber() === $number) {
                return $version;
            }
        }

        return null;
    }

    /**
     * Record the current config as a new version.
     *
     * Call after setting a newly uploaded config with
     * {@see self::setSourceConfig()}. The version gets the next number
     * (1 for the first) and a copy of the config and its format, and is
     * persisted with the assistant.
     *
     * @param string|null $changeNote what changed compared to the previous version, if the uploader said
     *
     * @return AssistantVersion the recorded version
     */
    public function recordVersion(?string $changeNote = null): AssistantVersion
    {
        $version = new AssistantVersion(
            $this,
            ($this->getLatestVersion()?->getNumber() ?? 0) + 1,
            $this->framework,
            $this->sourceConfig ?? [],
            $changeNote,
        );
        $this->versions->add($version);

        return $version;
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function setOrganization(?Organization $organization): static
    {
        $this->organization = $organization;

        return $this;
    }

    public function getTagline(): ?string
    {
        return $this->tagline;
    }

    public function setTagline(?string $tagline): static
    {
        $this->tagline = $tagline;

        return $this;
    }

    public function getKnowledgeDescription(): ?string
    {
        return $this->knowledgeDescription;
    }

    public function setKnowledgeDescription(?string $knowledgeDescription): static
    {
        $this->knowledgeDescription = $knowledgeDescription;

        return $this;
    }

    public function getLocalAdaptations(): ?string
    {
        return $this->localAdaptations;
    }

    public function setLocalAdaptations(?string $localAdaptations): static
    {
        $this->localAdaptations = $localAdaptations;

        return $this;
    }

    public function getContactEmail(): ?string
    {
        return $this->contactEmail;
    }

    public function setContactEmail(?string $contactEmail): static
    {
        $this->contactEmail = $contactEmail;

        return $this;
    }

    public function getDataSensitivity(): ?DataSensitivity
    {
        return $this->dataSensitivity;
    }

    public function setDataSensitivity(?DataSensitivity $dataSensitivity): static
    {
        $this->dataSensitivity = $dataSensitivity;

        return $this;
    }
}
