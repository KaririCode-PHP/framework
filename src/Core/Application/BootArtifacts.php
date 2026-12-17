<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Application;

/**
 * Bind a boot profile, route table, service definitions and public settings to one release.
 *
 * Preconditions: fingerprint all sources and runtime inputs, exclude secrets.
 * Thread-safety: immutable, with no process-wide cache.
 * Side effects: none. Callers verify before loading generated code.
 *
 * Example:
 *
 *     $artifacts = new BootArtifacts($fingerprint, $routes, $services, $settings);
 *     $id = $artifacts->id();
 *
 * References: KC-28B, application boot and rollback.
 *
 * @api
 */
final readonly class BootArtifacts
{
    public function __construct(
        private string $fingerprint,
        public string $routes,
        public string $services,
        public string $settings,
    ) {}

    public function id(): string
    {
        return hash('sha256', 'boot-v1'
            . hash('sha256', $this->fingerprint)
            . hash('sha256', $this->routes)
            . hash('sha256', $this->services)
            . hash('sha256', $this->settings));
    }

    public function matches(string $trustedId): bool
    {
        return hash_equals($trustedId, $this->id());
    }
}
