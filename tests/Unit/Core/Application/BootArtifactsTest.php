<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Application;

use KaririCode\Framework\Core\Application\BootArtifacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BootArtifacts::class)]
final class BootArtifactsTest extends TestCase
{
    #[Test]
    public function allInputsAreBoundToTheRelease(): void
    {
        $release = new BootArtifacts('lock', 'routes', 'services', 'settings');
        $id = $release->id();
        self::assertSame('21e7944915b1702c42f68c3c9dab57d6bdd96501f01c95da67ac052a9fcc62d8', $id);
        self::assertTrue($release->matches($id));
        self::assertFalse($release->matches(''));
        self::assertFalse((new BootArtifacts('other', 'routes', 'services', 'settings'))->matches($id));
        self::assertFalse((new BootArtifacts('lock', 'route', 'sservices', 'settings'))->matches($id));
        self::assertFalse((new BootArtifacts('lock', 'routes', 'other', 'settings'))->matches($id));
        self::assertFalse((new BootArtifacts('lock', 'routes', 'services', 'other'))->matches($id));
    }
}
