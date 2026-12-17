<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Application;

use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Framework\Enum\Environment;

// ── Application: BootReport ──────────────────────────────────────────
// What a boot did: the environment, the providers and the time taken.
// ─────────────────────────────────────────────────────────────────────

/**
 * Returned by Application::boot() and bound in the container under its
 * class, so a health check or a log line can say how the application
 * came up. `$providers` lists the provider classes in the order they
 * registered and booted; `$durationMs` is wall-clock time.
 *
 * Preconditions: built by Application::boot().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $report = $application->boot();
 *     $logger->info('Booted.', ['providers' => count($report->providers), 'ms' => $report->durationMs]);
 *
 * References: ADR-001; ARFA 1.3 P5 (continuous observability).
 *
 * @api
 */
final readonly class BootReport
{
    /** @param list<class-string<ServiceProvider>> $providers */
    public function __construct(
        public Environment $environment,
        public array $providers,
        public float $durationMs,
    ) {}
}
