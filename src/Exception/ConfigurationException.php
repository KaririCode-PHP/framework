<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

// ── Exception: ConfigurationException ────────────────────────────────
// The application, its kernel or an edge set up wrong (codes 9300–9307, 9310, 9311, 9320–9323, 9370, 9372, 9374).
// ─────────────────────────────────────────────────────────────────────

/**
 * The application or its HTTP kernel set up wrong: the base path, the
 * providers, the environment, a path, the package manifest and its cache,
 * a second boot, a kernel service of the wrong type or that the container
 * cannot resolve, a middleware listed twice.
 *
 * A service resolved while registering (FW_9311) is one too, but
 * Application::boot() wraps every failure of a provider's register() in
 * RegistrationFailedException (FW_9312), which is no ConfigurationException:
 * around boot(), catch that one and read getPrevious().
 *
 * Implemented by the final failures AlreadyBootedException (FW_9310),
 * DuplicateMiddlewareException (FW_9323), DuplicateProviderException
 * (FW_9302), InvalidBasePathException (FW_9300),
 * InvalidEnvironmentException (FW_9303), InvalidPathException (FW_9304),
 * JobNotSettledException (FW_9374), ManifestUnreadableException (FW_9305),
 * ManifestUnwritableException (FW_9307), NotAGrpcResponseException (FW_9372),
 * NotAMiddlewareException (FW_9321), NotAnExitCodeException (FW_9370),
 * NotAProviderException (FW_9301), NotARequestHandlerException (FW_9320),
 * ResolvedWhileRegisteringException (FW_9311),
 * ServiceUnresolvableException (FW_9322), UndiscoverableProviderException
 * (FW_9306). Since 6.0.0 it is an interface: each failure is its own final
 * class (ADR-019), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\Framework\Core\Application\Application;
 * use KaririCode\Framework\Enum\Environment;
 * use KaririCode\Framework\Exception\ConfigurationException;
 * use KaririCode\Framework\Exception\FrameworkCode;
 *
 * try {
 *     Application::create('relative/path', Environment::Testing, new Container());
 * } catch (ConfigurationException $refused) {
 *     assert($refused->getCode() === FrameworkCode::InvalidBasePath->value);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-012, ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface ConfigurationException extends FrameworkException {}
