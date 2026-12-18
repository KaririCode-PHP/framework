<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use DateTimeImmutable;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;

/**
 * The sign-up flow the tests of the adapters serve: it trims and lowers
 * the input, rejects an email without "@" and an empty name, and runs one
 * stage that capitalises the name.
 */
final class SignUpFlow
{
    public static function build(): Flow
    {
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => is_array($raw) ? array_map(static fn(mixed $value): mixed => is_string($value) ? strtolower(trim($value)) : $value, $raw) : $raw,
            validate: static fn(mixed $clean): array => [
                ...(str_contains(self::field($clean, 'email'), '@') ? [] : [new PreparationError(field: 'email', code: 'email', message: 'The email must be a <valid> email address.')]),
                ...(self::field($clean, 'name') !== '' ? [] : [new PreparationError(field: 'name', code: 'required', message: 'The name is required.')]),
            ],
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): SignUp => new SignUp(email: self::field($ready, 'email'), name: self::field($ready, 'name')),
        );
        $pipeline = new StatePipeline(
            stages: [Stage::data('normalize', static fn(SignUp $signUp): SignUp => new SignUp(email: $signUp->email, name: ucfirst($signUp->name)))],
            strategy: ErrorStrategy::FailFast,
        );

        return new Flow(preparation: $preparation, pipeline: $pipeline, retention: RetentionPolicy::bounded(10), clock: new FrozenClock(new DateTimeImmutable('@1000000000')));
    }

    private static function field(mixed $ready, string $name): string
    {
        return is_array($ready) && is_string($ready[$name] ?? null) ? $ready[$name] : '';
    }
}
