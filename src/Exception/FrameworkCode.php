<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

// ── Exception: FrameworkCode ─────────────────────────────────────────
// Every code this package throws, inside block FW 9300–9399.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names each failure the package can throw, inside the block
 * kariricode/exception's CODE-BLOCKS.md records for kariricode/framework:
 * 9300–9309 the application's configuration, 9310–9319 the boot,
 * 9320–9329 the HTTP kernel, 9330–9339 the state, 9340–9349 the
 * pipeline, 9350–9359 the preparation, 9360–9369 the adaptive control,
 * 9370–9379 the adapters of the Integration namespace, 9380–9399 not
 * used.
 *
 * ARFA 1.3 E-003: backed because getCode() reads the integer through
 * kariricode/exception's ErrorCode, and every message starts with it.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Exception\FrameworkCode;
 *
 * $code = FrameworkCode::AlreadyBooted;
 *
 * assert($code->value === 9310);
 * assert(FrameworkCode::prefix() === 'FW');
 * ```
 *
 * References: ADR-012; ADR-015 (9330–9369); ADR-022, ADR-023, ADR-025
 * (9370–9379); kariricode/exception CODE-BLOCKS.md.
 *
 * @api
 */
enum FrameworkCode: int implements ErrorCode
{
    case InvalidBasePath = 9300;
    case NotAProvider = 9301;
    case DuplicateProvider = 9302;
    case InvalidEnvironment = 9303;
    case InvalidPath = 9304;
    case ManifestUnreadable = 9305;
    case UndiscoverableProvider = 9306;
    case ManifestUnwritable = 9307;
    case AlreadyBooted = 9310;
    case ResolvedWhileRegistering = 9311;
    case RegistrationFailed = 9312;
    case BootFailed = 9313;
    case NotARequestHandler = 9320;
    case NotAMiddleware = 9321;
    case ServiceUnresolvable = 9322;
    case DuplicateMiddleware = 9323;
    case InvalidMetadata = 9330;
    case InvalidRetention = 9331;
    case UnhashableData = 9332;
    case InvalidStageName = 9340;
    case DuplicateStage = 9341;
    case ErrorHandlerMismatch = 9342;
    case StageFailed = 9343;
    case NotAState = 9344;
    case UnknownStage = 9345;
    case NotAPreparationError = 9350;
    case InvalidRule = 9360;
    case TooManyRules = 9361;
    case NotAnExitCode = 9370;
    case JobRejected = 9371;
    case NotAGrpcResponse = 9372;
    case InputRejected = 9373;
    case JobNotSettled = 9374;

    #[\Override]
    public static function prefix(): string
    {
        return 'FW';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(9300, 9399);
    }
}
