<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

// ── Exception: ConfigurationException ────────────────────────────────
// The application or its kernel set up wrong (codes 9300–9311, 9320–9322).
// ─────────────────────────────────────────────────────────────────────

/**
 * The application or its HTTP kernel set up wrong: the base path, the
 * providers, the environment, a path, a second boot, a service resolved
 * while registering, a kernel service of the wrong type or that the
 * container cannot resolve.
 *
 * Implemented by the final failures AlreadyBootedException (FW_9310),
 * DuplicateProviderException (FW_9302), InvalidBasePathException
 * (FW_9300), InvalidEnvironmentException (FW_9303), InvalidPathException
 * (FW_9304), NotAMiddlewareException (FW_9321), NotAProviderException
 * (FW_9301), NotARequestHandlerException (FW_9320),
 * ResolvedWhileRegisteringException (FW_9311),
 * ServiceUnresolvableException (FW_9322). Since 6.0.0 it is an interface:
 * each failure is its own final class (ADR-019), and a catch of this name
 * keeps working.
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
 *     try { $application = Application::boot(basePath: $base, providers: $providers); } catch (ConfigurationException $e) { exit(78); }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-012, ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface ConfigurationException extends FrameworkException {}
