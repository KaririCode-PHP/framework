<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Http;

use KaririCode\Framework\Core\Http\MiddlewareSlot;
use KaririCode\Framework\Core\Http\MiddlewareStack;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\DuplicateMiddlewareException;
use KaririCode\Framework\Exception\FrameworkCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MiddlewareStack::class)]
#[CoversClass(MiddlewareSlot::class)]
#[CoversClass(DuplicateMiddlewareException::class)]
final class MiddlewareStackTest extends TestCase
{
    #[Test]
    public function theSlotsRunInTheirDocumentedOrder(): void
    {
        self::assertSame(
            ['Correlation', 'Tracing', 'Metrics', 'Cors', 'ErrorBoundary', 'Transport', 'Throttle', 'Authentication', 'Tenancy', 'Localization', 'Authorization', 'Application'],
            array_map(static fn(MiddlewareSlot $slot): string => $slot->name, MiddlewareSlot::cases()),
        );
    }

    #[Test]
    public function anEmptyStackHoldsNoMiddleware(): void
    {
        self::assertSame([], MiddlewareStack::empty()->ids());
    }

    #[Test]
    public function idsFollowTheSlotsAndTheOrderAddedInsideEachSlot(): void
    {
        $stack = MiddlewareStack::empty()
            ->with(MiddlewareSlot::Application, 'audit')
            ->with(MiddlewareSlot::Authentication, 'bearer')
            ->with(MiddlewareSlot::Correlation, 'request-id')
            ->with(MiddlewareSlot::Application, 'locale-cookie', 'feature-flags')
            ->with(MiddlewareSlot::Tracing, 'tracing');

        self::assertSame(['request-id', 'tracing', 'bearer', 'audit', 'locale-cookie', 'feature-flags'], $stack->ids());
    }

    #[Test]
    public function withLeavesTheOriginalStackUnchanged(): void
    {
        $empty = MiddlewareStack::empty();
        $one = $empty->with(MiddlewareSlot::Cors, 'cors');

        self::assertSame([], $empty->ids());
        self::assertSame(['cors'], $one->ids());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMiddlewareListedTwiceInOneSlotIsRefused(): void
    {
        $this->assertDuplicate(static fn(): MiddlewareStack => MiddlewareStack::empty()->with(MiddlewareSlot::Cors, 'cors', 'cors'), 'cors');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMiddlewareListedInTwoSlotsIsRefused(): void
    {
        $stack = MiddlewareStack::empty()->with(MiddlewareSlot::Throttle, 'limiter');

        $this->assertDuplicate(static fn(): MiddlewareStack => $stack->with(MiddlewareSlot::Application, 'limiter'), 'limiter');
    }

    /** @param \Closure(): MiddlewareStack $build */
    private function assertDuplicate(\Closure $build, string $id): void
    {
        try {
            $build();
            self::fail('The stack took the middleware twice.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::DuplicateMiddleware, $error->errorCode);
            self::assertSame('[FW_9323] The middleware "' . $id . '" is listed twice in the stack.', $error->getMessage());
        }
    }
}
