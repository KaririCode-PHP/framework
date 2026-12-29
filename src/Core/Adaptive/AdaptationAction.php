<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Adaptive;

// ── Adaptive: AdaptationAction ───────────────────────────────────────
// What a matched threshold rule asks for: skip a stage or raise an
// alert.
// ─────────────────────────────────────────────────────────────────────

/**
 * Carries the action of a ThresholdRule, the AdaptationAction of ARFA 1.3
 * §9.3: skipStage() names the stage the next runs leave out,
 * alert() carries a message for the application to log or page.
 * `$target` is the stage name or the alert message, by kind. Actions
 * change later runs only, never the run that matched (§3.4.2, §9.5).
 *
 * Preconditions: built through skipStage() or alert().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Adaptive\AdaptationAction;
 * use KaririCode\Framework\Core\Adaptive\AdaptationKind;
 *
 * $skip = AdaptationAction::skipStage('analytics');
 * $page = AdaptationAction::alert('Checkout is slow.');
 *
 * assert($skip->kind === AdaptationKind::SkipStage && $skip->target === 'analytics');
 * assert($page->kind === AdaptationKind::Alert && $page->target === 'Checkout is slow.');
 * ```
 *
 * References: ADR-015; ARFA 1.3 §3.4.2, §9.3, §9.5.
 *
 * @api
 */
final readonly class AdaptationAction
{
    private function __construct(
        public AdaptationKind $kind,
        public string $target,
    ) {}

    public static function skipStage(string $stage): self
    {
        return new self(kind: AdaptationKind::SkipStage, target: $stage);
    }

    public static function alert(string $message): self
    {
        return new self(kind: AdaptationKind::Alert, target: $message);
    }
}
