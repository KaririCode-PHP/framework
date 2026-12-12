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
 * 9320–9329 the HTTP kernel, 9330–9399 not used.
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
 *     $error->errorCode === FrameworkCode::AlreadyBooted; // [FW_9310]
 *
 * References: ADR-012; kariricode/exception CODE-BLOCKS.md.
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
    case AlreadyBooted = 9310;
    case ResolvedWhileRegistering = 9311;
    case RegistrationFailed = 9312;
    case BootFailed = 9313;
    case NotARequestHandler = 9320;
    case NotAMiddleware = 9321;
    case ServiceUnresolvable = 9322;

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
