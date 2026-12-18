<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Http;

use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\DuplicateMiddlewareException;

// ── Http: MiddlewareStack ────────────────────────────────────────────
// The middleware of the HTTP kernel, each in its slot.
// ─────────────────────────────────────────────────────────────────────

/**
 * Collects the container ids of the HTTP kernel's middleware by slot and
 * gives them back in the order of MiddlewareSlot, outermost first; inside
 * a slot, in the order they were added. The application and each package
 * add theirs without knowing the others, and the order stays the one the
 * slots set. A middleware listed twice is refused (9323): each request
 * would run it twice.
 *
 * Preconditions: each id names a PSR-15 middleware in the container the
 * kernel is built from.
 *
 * Thread-safety: immutable; with() returns a new stack.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $stack = MiddlewareStack::empty()
 *         ->with(MiddlewareSlot::ErrorBoundary, ProblemDetailsMiddleware::class)
 *         ->with(MiddlewareSlot::Correlation, RequestIdMiddleware::class)
 *         ->with(MiddlewareSlot::Tenancy, TenantMiddleware::class);
 *     $kernel = HttpKernel::fromContainer($application->container, RouterRequestHandler::class, $stack);
 *     // RequestIdMiddleware, ProblemDetailsMiddleware, TenantMiddleware, then the router
 *
 * References: ADR-006; ADR-021; PHP-FIG PSR-15.
 *
 * @api
 */
final readonly class MiddlewareStack
{
    /** @param array<string, list<string>> $slots slot name => container ids, in the order added */
    private function __construct(private array $slots) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * The stack with the middleware added to the slot, after the ones it holds.
     *
     * @throws ConfigurationException 9323 for an id the stack holds already
     */
    public function with(MiddlewareSlot $slot, string ...$ids): self
    {
        $slots = $this->slots;
        $listed = array_fill_keys($this->ids(), $slot);

        foreach ($ids as $id) {
            if (isset($listed[$id])) {
                throw DuplicateMiddlewareException::inStack($id);
            }

            $listed[$id] = $slot;
            $slots[$slot->name][] = $id;
        }

        return new self($slots);
    }

    /** @return list<string> the container ids, outermost first */
    public function ids(): array
    {
        $ids = [];

        foreach (MiddlewareSlot::cases() as $slot) {
            foreach ($this->slots[$slot->name] ?? [] as $id) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
