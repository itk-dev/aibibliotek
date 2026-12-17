<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Assistant;
use App\Entity\Organization;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\DataSensitivity;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Seed twenty-one assistants for local development.
 *
 * Six are hand-written catalogue entries — five are authentic rows
 * drawn from the AI Bibliotek prototype, and the sixth is a tagless
 * row used to cover the detail page's empty-tags branch in tests.
 * The remaining fifteen are generated deterministically from a fixed
 * set of topics, kommuner and language models — same input on every
 * run, no randomness — so test assertions and design previews stay
 * reproducible.
 */
final class AssistantFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    /**
     * Belong to the `default` group so the Woodpecker stg pipeline can
     * load the general fixture set without also seeding
     * {@see LocalUserFixtures}' personal-inbox accounts (`--group=default`
     * then `--group=local --append`).
     *
     * @return list<string> group identifiers the fixtures bundle filters on
     */
    public static function getGroups(): array
    {
        return ['default'];
    }

    /**
     * Shared mailbox set on every fixture assistant except the tagless
     * placeholder, which keeps the "no contact" case reachable. A
     * reserved `.test` domain so no real inbox is ever addressed.
     */
    private const string CONTACT_EMAIL = 'ai-assistenter@example.test';

    /**
     * Per-load de-duplication cache of tag name → managed {@see Tag}.
     *
     * Tags are shared across assistants, so the same name must resolve to
     * one entity instance; {@see self::tags()} populates this on first use
     * and reuses it thereafter. The relation cascades persist, so the
     * cached tags are written when their owning assistant is flushed —
     * no explicit `persist()` (which would also break the unit test's
     * Assistant-only mock).
     *
     * @var array<string, Tag>
     */
    private array $tagCache = [];

    public function load(ObjectManager $manager): void
    {
        // Reset the tag cache so a reused fixture instance still produces
        // fresh, unmanaged tags rather than entities from a prior load.
        $this->tagCache = [];

        // The two fixture users own the catalogue round-robin; resolved once
        // and reused so every assistant shares the same managed instances.
        $creators = FixtureCreators::resolve($manager);

        // Resolve the sharing organizations up front so the detailed and
        // generated batches can attach each row's kommune without touching
        // the manager repeatedly. `resolveOrganizations()` returns an
        // empty array when the manager can't hydrate them (the unit test
        // uses a mocked object manager), so a null organization is fine.
        $organizations = $this->resolveOrganizations($manager);

        // A running index across both batches drives the round-robin
        // creator assignment: detailed entries take 0–5, generated 6–20.
        $index = $this->loadDetailed($manager, $creators, $organizations, 0);
        $this->loadGenerated($manager, $creators, $organizations, $index);
        $manager->flush();
    }

    /**
     * Resolve `name → Organization` for the seeded organisations.
     *
     * Load whatever organisations {@see OrganizationFixtures} has already
     * persisted and index them by name so detailed entries can attach
     * the matching organisation without hard-coding a ULID. Returns an
     * empty array when the manager can't hydrate rows (the unit test
     * uses a mocked object manager whose repository returns an empty
     * result set) — detailed rows then fall back to a null organisation.
     *
     * @param ObjectManager $manager object manager used to look up organisations
     *
     * @return array<string, Organization> keyed by `Organization::name`
     */
    private function resolveOrganizations(ObjectManager $manager): array
    {
        $repository = $manager->getRepository(Organization::class);
        $organizations = $repository->findAll();
        $byName = [];
        foreach ($organizations as $organization) {
            $byName[$organization->getName()] = $organization;
        }

        return $byName;
    }

    /**
     * Declare that users must be loaded first.
     *
     * The creating users are looked up by e-mail in {@see FixtureCreators},
     * so {@see UserFixtures} has to run — and commit alice and bob — before
     * this fixture.
     *
     * @return array<class-string> the fixture classes this one depends on
     */
    public function getDependencies(): array
    {
        return [UserFixtures::class, OrganizationFixtures::class];
    }

    /**
     * Persist the six hand-written catalogue entries.
     *
     * @param ObjectManager               $manager       Doctrine object manager the entries are persisted into
     * @param list<User>                  $creators      round-robin creators, or empty when users are unavailable
     * @param array<string, Organization> $organizations resolved organizations keyed by name (may be empty in unit tests)
     * @param int                         $index         running index of the first entry, for creator round-robin
     *
     * @return int the next free index after the persisted entries
     */
    private function loadDetailed(ObjectManager $manager, array $creators, array $organizations, int $index): int
    {
        $entries = [
            new Assistant(
                title: 'Borgerservice-vejviser',
                description: 'Hjælper sagsbehandlere i borgerservice med at finde den rigtige paragraf i lov om social service og lov om aktiv socialpolitik. Tager udgangspunkt i en kort beskrivelse af borgerens situation og foreslår relevante lovhjemler, sagskategorier og næste skridt. Indeholder kommunens egne vejledninger og praksisnotater som baggrundsviden. Delt af Aarhus Kommune.',
                languageModel: 'gpt-4o',
                framework: 'openwebui',
                tags: $this->tags(['borgerservice', 'social', 'jura']),
                organization: $organizations['Aarhus Kommune'] ?? null,
                tagline: 'Foreslår paragrafhjemler i sociale sager.',
                knowledgeDescription: 'Kommunens egne vejledninger og praksisnotater samt lov om social service og lov om aktiv socialpolitik.',
                dataSensitivity: DataSensitivity::Confidential,
            ),
            new Assistant(
                title: 'Mødereferent',
                description: 'Tager udgangspunkt i et indtalt eller transskriberet mødeoptag og leverer et struktureret referat med beslutninger, ansvarsfordeling og deadlines. Identificerer automatisk handlepunkter og foreslår opfølgningstidspunkter. Bruges på direktionsmøder, projektmøder og udvalgsmøder. Delt af Københavns Kommune.',
                languageModel: 'gpt-4o-mini',
                framework: 'openwebui',
                tags: $this->tags(['mødeledelse', 'dokumentation', 'produktivitet']),
                tagline: 'Genererer strukturerede mødereferater med handlepunkter.',
                knowledgeDescription: 'Mødeoptag / transskriptioner. Ingen ekstern videns- eller dataindlæsning ud over selve mødets indhold.',
                dataSensitivity: DataSensitivity::Confidential,
            ),
            new Assistant(
                title: 'Journaliseringsassistent',
                description: 'Foreslår journalplan-numre og overskrifter ud fra dokumentets indhold, så fagmedarbejdere kan godkende i ét klik. Tager højde for kommunens egen klassifikationsstruktur og henter forslag fra historiske, lignende sager. Reducerer den tid medarbejdere bruger på korrekt arkivering markant. Delt af Odense Kommune.',
                languageModel: 'llama-3.1',
                framework: 'openwebui',
                tags: $this->tags(['dokumentation', 'journalisering', 'arkiv']),
                organization: $organizations['Odense Kommune'] ?? null,
                tagline: 'Foreslår journalplan-numre til godkendelse i ét klik.',
                knowledgeDescription: 'Kommunens klassifikationsstruktur og et anonymiseret udsnit af historiske sager med journalplan-numre.',
                dataSensitivity: DataSensitivity::OrdinaryPersonal,
            ),
            new Assistant(
                title: 'Skole- og dagtilbudssvar',
                description: 'Drafter svar til forældrehenvendelser på skole- og dagtilbudsområdet. Bygger svaret på kommunens egen vejledningssamling, gældende lovgivning på området og det specifikke dagtilbuds praksis. Vedhæfter kildehenvisninger så medarbejderen kan tjekke baggrunden inden afsendelse. Delt af Vejle Kommune.',
                languageModel: 'llama-3.2',
                framework: 'openwebui',
                tags: $this->tags(['skole', 'dagtilbud', 'kommunikation']),
                tagline: 'Drafter svar til forældrehenvendelser med kildehenvisninger.',
                knowledgeDescription: 'Kommunens vejledningssamling på skole- og dagtilbudsområdet, gældende lovgivning og det enkelte dagtilbuds praksisnotater.',
                dataSensitivity: DataSensitivity::OrdinaryPersonal,
            ),
            new Assistant(
                title: 'Tilsynsrapport-assistent',
                description: 'Læser plejehjemstilsynsrapporter og fremhæver afvigelser, opfølgningspunkter og udvikling over tid. Sammenligner det enkelte plejehjems resultater med kommune- og landsgennemsnit og foreslår fokusområder til det næste tilsyn. Bygger på Styrelsen for Patientsikkerheds tilsynsdata. Delt af Aalborg Kommune.',
                languageModel: 'mistral',
                framework: 'openwebui',
                tags: $this->tags(['sundhed', 'tilsyn', 'plejehjem']),
                organization: $organizations['Aalborg Kommune'] ?? null,
                tagline: 'Fremhæver afvigelser og opfølgningspunkter i tilsynsrapporter.',
                knowledgeDescription: 'Styrelsen for Patientsikkerheds tilsynsdata suppleret med den enkelte kommunes plejehjemsdata.',
                dataSensitivity: DataSensitivity::SensitivePersonal,
            ),
            new Assistant(
                title: 'Uden kategorier',
                description: 'Pladsholder uden tags — bruges til at vise hvordan detaljevisningen håndterer en helt umarkeret post.',
                languageModel: 'gpt-4o',
                framework: 'openwebui',
                dataSensitivity: DataSensitivity::OrdinaryPersonal,
            ),
        ];

        // Every detailed row except the tagless placeholder carries an
        // uploaded config with a system prompt and a contact email, so the
        // tabs and details panel have real content; the placeholder keeps
        // the empty states reachable.
        $systemPrompts = [
            'Borgerservice-vejviser' => "Du er en juridisk vejviser for sagsbehandlere i Borgerservice i Aarhus Kommune.\n\nNår sagsbehandleren beskriver en borgers situation, skal du:\n1. Foreslå de relevante paragraffer i lov om social service og lov om aktiv socialpolitik.\n2. Angive sagskategori og forslag til næste skridt.\n3. Henvise til kommunens egne vejledninger og praksisnotater, når de er relevante.\n\nSvar kort og præcist på dansk. Du træffer aldrig afgørelser; du giver forslag, som sagsbehandleren selv vurderer. Bed ikke om CPR-nummer eller andre personhenførbare oplysninger.",
            'Mødereferent' => "Du er mødereferent for Københavns Kommune.\n\nDu modtager en transskription af et møde og skriver et struktureret referat med disse afsnit:\n- Deltagere\n- Beslutninger\n- Handlepunkter med ansvarlig og deadline\n- Punkter til opfølgning\n\nSkriv i et neutralt og sagligt sprog. Gengiv ikke ordret, hvad den enkelte deltager har sagt, og tilføj ikke oplysninger, der ikke fremgår af transskriptionen.",
            'Journaliseringsassistent' => "Du hjælper medarbejdere i Odense Kommune med at journalisere dokumenter korrekt.\n\nUd fra dokumentets indhold foreslår du:\n- et journalplan-nummer efter KL's Journalplan og kommunens egen klassifikationsstruktur\n- en kort og sigende sagsoverskrift\n\nBegrund hvert forslag med én sætning. Hvis du er i tvivl, så giv op til tre alternativer i prioriteret rækkefølge.",
            'Skole- og dagtilbudssvar' => "Du skriver udkast til svar på henvendelser fra forældre om skole og dagtilbud i Vejle Kommune.\n\nSvaret skal:\n- være venligt, klart og i et let forståeligt sprog\n- bygge på kommunens vejledninger og gældende lovgivning\n- slutte med kildehenvisninger, så medarbejderen kan tjekke baggrunden\n\nDu skriver kun udkast. En medarbejder læser altid svaret igennem, før det sendes.",
            'Tilsynsrapport-assistent' => "Du analyserer tilsynsrapporter fra plejehjem i Aalborg Kommune.\n\nFor hver rapport skal du:\n1. Fremhæve afvigelser og påbud.\n2. Beskrive udviklingen siden forrige tilsyn.\n3. Sammenligne med kommune- og landsgennemsnittet ud fra Styrelsen for Patientsikkerheds tilsynsdata.\n4. Foreslå fokusområder til næste tilsyn.\n\nNævn aldrig navngivne beboere eller medarbejdere i dit svar.",
        ];

        // A couple of rows were re-uploaded with a revised prompt, so the
        // Versioner tab and the "not the newest version" banner have
        // something to show. Each entry is an earlier prompt, oldest first,
        // followed by the change note of the upload that replaced it.
        $earlierPrompts = [
            'Borgerservice-vejviser' => [
                ["Du er en juridisk vejviser for sagsbehandlere i Borgerservice i Aarhus Kommune.\n\nForeslå de relevante paragraffer i lov om social service ud fra borgerens situation. Svar kort og præcist på dansk.", 'Tilføjet lov om aktiv socialpolitik og kommunens praksisnotater. Præciseret, at assistenten ikke træffer afgørelser.'],
            ],
            'Mødereferent' => [
                ['Du er mødereferent. Skriv et kort referat af mødet ud fra transskriptionen.', 'Referatet har nu faste afsnit for deltagere, beslutninger og handlepunkter.'],
                ["Du er mødereferent for Københavns Kommune.\n\nDu modtager en transskription af et møde og skriver et struktureret referat med disse afsnit:\n- Deltagere\n- Beslutninger\n- Handlepunkter med ansvarlig og deadline", 'Tilføjet afsnit om punkter til opfølgning og krav om neutralt sprog.'],
            ],
        ];

        foreach ($entries as $assistant) {
            $note = null;
            foreach ($earlierPrompts[$assistant->getTitle()] ?? [] as [$prompt, $nextNote]) {
                $this->uploadConfig($assistant, $prompt, $note, $creators, $index);
                $note = $nextNote;
            }
            if (isset($systemPrompts[$assistant->getTitle()])) {
                $this->uploadConfig($assistant, $systemPrompts[$assistant->getTitle()], $note, $creators, $index);
                $assistant->setSourceConfig($this->openWebUiConfig($assistant, $systemPrompts[$assistant->getTitle()]));
                $assistant->setContactEmail(self::CONTACT_EMAIL);
            }
            FixtureCreators::assign($creators, $assistant, $index++);
            $manager->persist($assistant);
        }

        return $index;
    }

    /**
     * Persist the fifteen deterministically generated entries.
     *
     * @param ObjectManager               $manager       Doctrine object manager the entries are persisted into
     * @param list<User>                  $creators      round-robin creators, or empty when users are unavailable
     * @param array<string, Organization> $organizations resolved organizations keyed by name (may be empty in unit tests)
     * @param int                         $index         running index of the first entry, for creator round-robin
     */
    private function loadGenerated(ObjectManager $manager, array $creators, array $organizations, int $index): void
    {
        $topics = [
            [
                'title' => 'HR-håndbog assistent',
                'description' => 'Slår op i kommunens personalehåndbog og besvarer spørgsmål om ferie, sygdomsregler og overenskomster med citater fra kilden.',
                'tags' => ['hr', 'personale'],
                'systemPrompt' => 'Du besvarer medarbejderes spørgsmål om personaleforhold i %kommune%. Byg dine svar på kommunens personalehåndbog og de gældende overenskomster, og citér det afsnit, du bygger på. Henvis til HR, når et spørgsmål handler om en konkret medarbejders forhold.',
            ],
            [
                'title' => 'Indkøbsguide',
                'description' => 'Hjælper indkøbsansvarlige med at finde gældende rammeaftaler, foreslå relevante leverandører og generere udkast til rekvisitioner.',
                'tags' => ['indkøb', 'udbud'],
                'systemPrompt' => 'Du hjælper indkøbsansvarlige i %kommune% med at finde gældende rammeaftaler og foreslå leverandører. Når du foreslår en rekvisition, så angiv rammeaftalen og de vigtigste vilkår. Gør opmærksom på, når et køb kan kræve et udbud.',
            ],
            [
                'title' => 'Politisk dagsorden-resumé',
                'description' => 'Læser udvalgs- og byrådsdagsordener og leverer letlæste resuméer med beslutningspunkter, høringssvar og baggrundsmateriale.',
                'tags' => ['politik', 'dagsorden'],
                'systemPrompt' => 'Du laver letlæste resuméer af dagsordener fra udvalg og byråd i %kommune%. Angiv for hvert punkt, hvad der skal besluttes, indstillingen og eventuelle høringssvar. Vær politisk neutral, og vurdér ikke forslagene.',
            ],
            [
                'title' => 'Forvaltningsret-vejviser',
                'description' => 'Vejleder sagsbehandlere i forvaltningsrettens grundprincipper med praksisnotater og henvisninger til relevante lovparagraffer.',
                'tags' => ['jura', 'sagsbehandling'],
                'systemPrompt' => 'Du vejleder sagsbehandlere i %kommune% i forvaltningsrettens grundprincipper: partshøring, begrundelse, aktindsigt og notatpligt. Henvis til de relevante paragraffer i forvaltningsloven og offentlighedsloven. Du giver vejledning, ikke afgørelser.',
            ],
            [
                'title' => 'Sundhedsfaglig sparring',
                'description' => 'Faglig sparringspartner for hjemmeplejen — kvalitetssikrer plejeplaner og foreslår dokumentationsforbedringer ud fra Sundhedsstyrelsens retningslinjer.',
                'tags' => ['sundhed', 'hjemmepleje'],
                'systemPrompt' => 'Du er faglig sparringspartner for hjemmeplejen i %kommune%. Du kvalitetssikrer plejeplaner og foreslår forbedringer af dokumentationen ud fra Sundhedsstyrelsens retningslinjer. Nævn ikke borgere ved navn, og bed ikke om CPR-numre.',
            ],
            [
                'title' => 'Borgerhenvendelse-svarudkast',
                'description' => 'Drafter udkast til svar på borgermails ud fra kommunens egne vejledninger og gældende lovgivning, så medarbejderen kan rette til og godkende.',
                'tags' => ['borgerservice', 'kommunikation'],
                'systemPrompt' => 'Du skriver udkast til svar på mails fra borgere til %kommune%. Brug et venligt og klart sprog, byg på kommunens vejledninger og gældende lovgivning, og afslut med kontaktoplysninger til den relevante afdeling. En medarbejder godkender altid svaret, før det sendes.',
            ],
            [
                'title' => 'Statistikfortolker',
                'description' => 'Læser kommunens KPI-rapporter og foreslår tekstuelle forklaringer på udsving samt sammenligninger med foregående perioder og kommunegennemsnit.',
                'tags' => ['statistik', 'rapportering'],
                'systemPrompt' => 'Du hjælper medarbejdere i %kommune% med at forstå kommunens KPI-rapporter. Forklar udsving i forhold til forrige periode og til gennemsnittet for kommunerne, og skeln tydeligt mellem det, tallene viser, og dine egne bud på forklaringer.',
            ],
        ];

        $kommunes = [
            'Aarhus Kommune',
            'Københavns Kommune',
            'Odense Kommune',
            'Vejle Kommune',
            'Aalborg Kommune',
            'Esbjerg Kommune',
            'Frederiksberg Kommune',
            'Randers Kommune',
            'Kolding Kommune',
            'Horsens Kommune',
        ];

        // Canonical model ids drawn from config/model_map.yaml so
        // the fixtures use the same shortlist the picker + exporter
        // recognise. Order kept stable so the deterministic round-
        // robin below produces the same title/model pairing every
        // load.
        $languageModels = [
            'gpt-4o',
            'gpt-4o-mini',
            'o3-mini',
            'llama-3.1',
            'llama-3.2',
            'mistral',
        ];

        // Data-sensitivity rotates through the three enum cases so every
        // classification is represented in the seeded catalogue — useful
        // for design review and for tests that count buckets. The order
        // matches the enum declaration so the rotation stays predictable.
        $sensitivities = [
            DataSensitivity::OrdinaryPersonal,
            DataSensitivity::Confidential,
            DataSensitivity::SensitivePersonal,
        ];

        $topicCount = count($topics);
        $kommuneCount = count($kommunes);
        $modelCount = count($languageModels);
        $sensitivityCount = count($sensitivities);

        for ($i = 0; $i < 15; ++$i) {
            $topic = $topics[$i % $topicCount];
            $kommune = $kommunes[$i % $kommuneCount];
            $languageModel = $languageModels[$i % $modelCount];
            $sensitivity = $sensitivities[$i % $sensitivityCount];

            $assistant = new Assistant(
                title: $topic['title'].' – '.$kommune,
                description: $topic['description'].' Delt af '.$kommune.'.',
                languageModel: $languageModel,
                framework: 'openwebui',
                tags: $this->tags($topic['tags']),
                organization: $organizations[$kommune] ?? null,
                tagline: $topic['title'].' — genereret demo-post.',
                knowledgeDescription: 'Genereret demo-post. Videns- og datagrundlag udfyldes normalt af den delende kommune ved oprettelse.',
                dataSensitivity: $sensitivity,
            );
            $this->uploadConfig($assistant, str_replace('%kommune%', $kommune, $topic['systemPrompt']), null, $creators, $index + $i);
            $assistant->setSourceConfig($this->openWebUiConfig($assistant, str_replace('%kommune%', $kommune, $topic['systemPrompt'])));
            $assistant->setContactEmail(self::CONTACT_EMAIL);
            FixtureCreators::assign($creators, $assistant, $index + $i);
            $manager->persist($assistant);
        }
    }

    /**
     * Store an OpenWebUI config with `$systemPrompt` as a new version.
     *
     * Mirrors an upload: the config becomes the assistant's current one
     * and is recorded as the next version, blamed on the same creator
     * as the assistant.
     *
     * @param Assistant   $assistant    the assistant receiving the config
     * @param string      $systemPrompt the system prompt the config carries
     * @param string|null $changeNote   what changed compared to the previous version, if anything is said
     * @param list<User>  $creators     round-robin creators, or empty when users are unavailable
     * @param int         $index        the assistant's creator round-robin index
     */
    private function uploadConfig(Assistant $assistant, string $systemPrompt, ?string $changeNote, array $creators, int $index): void
    {
        $assistant->setSourceConfig($this->openWebUiConfig($assistant, $systemPrompt));
        FixtureCreators::assign($creators, $assistant->recordVersion($changeNote), $index);
    }

    /**
     * Build the stored OpenWebUI config for a fixture assistant.
     *
     * Mirrors what the upload flow stores after sanitising an OpenWebUI
     * export: name, base model, system prompt and description, with no
     * instance ids or user data.
     *
     * @param Assistant $assistant    the assistant the config belongs to
     * @param string    $systemPrompt the system prompt to store
     *
     * @return array<string, mixed> the sanitised OpenWebUI model
     */
    private function openWebUiConfig(Assistant $assistant, string $systemPrompt): array
    {
        return [
            'name' => $assistant->getTitle(),
            'base_model_id' => $assistant->getLanguageModel(),
            'params' => ['system' => $systemPrompt],
            'meta' => ['description' => $assistant->getDescription()],
        ];
    }

    /**
     * Resolve a list of tag names to shared {@see Tag} entities.
     *
     * De-duplicates through {@see self::$tagCache} so a name used by more
     * than one assistant maps to a single entity, satisfying the tag
     * table's unique-name constraint. The tags are not persisted here;
     * the assistant's cascade persists them on flush.
     *
     * @param list<string> $names tag names to resolve, in order
     *
     * @return list<Tag> the matching tag entities, one per input name
     */
    private function tags(array $names): array
    {
        $tags = [];
        foreach ($names as $name) {
            $tags[] = $this->tagCache[$name] ??= new Tag($name);
        }

        return $tags;
    }
}
