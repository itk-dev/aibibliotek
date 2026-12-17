<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Assistant;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for recording and looking up an assistant's versions.
 */
final class AssistantVersionTest extends TestCase
{
    // Tests that an assistant without uploads has no versions.
    public function testNewAssistantHasNoVersions(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');

        self::assertCount(0, $assistant->getVersions());
        self::assertNull($assistant->getLatestVersion());
        self::assertNull($assistant->getVersion(1));
    }

    // Verifies recordVersion() numbers versions from 1 and copies the current config, format and change note.
    public function testRecordVersionCopiesCurrentConfig(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');
        $assistant->setSourceConfig(['name' => 'first']);
        $first = $assistant->recordVersion();

        $assistant->setSourceConfig(['instructions' => 'second']);
        $assistant->setFramework('openai');
        $second = $assistant->recordVersion('Skiftet til OpenAI');

        self::assertSame($assistant, $first->getAssistant());
        self::assertSame(1, $first->getNumber());
        self::assertSame('openwebui', $first->getFramework());
        self::assertSame(['name' => 'first'], $first->getSourceConfig());
        self::assertNull($first->getChangeNote());

        self::assertSame(2, $second->getNumber());
        self::assertSame('openai', $second->getFramework());
        self::assertSame(['instructions' => 'second'], $second->getSourceConfig());
        self::assertSame('Skiftet til OpenAI', $second->getChangeNote());

        self::assertCount(2, $assistant->getVersions());
    }

    // Ensures a version recorded without a config stores an empty one.
    public function testRecordVersionWithoutConfigStoresEmptyConfig(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');

        self::assertSame([], $assistant->recordVersion()->getSourceConfig());
    }

    // Verifies getVersion(), getLatestVersion() and isLatest() find versions by number.
    public function testLooksUpVersionsByNumber(): void
    {
        $assistant = new Assistant('Title', 'Desc', 'gpt-4o', 'openwebui');
        $first = $assistant->recordVersion();
        $second = $assistant->recordVersion();

        self::assertSame($first, $assistant->getVersion(1));
        self::assertSame($second, $assistant->getVersion(2));
        self::assertNull($assistant->getVersion(3));
        self::assertSame($second, $assistant->getLatestVersion());
        self::assertFalse($first->isLatest());
        self::assertTrue($second->isLatest());
    }
}
