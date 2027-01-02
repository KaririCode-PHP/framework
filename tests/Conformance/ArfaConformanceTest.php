<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Conformance;

use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\FrameworkException;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Executable checks of the ARFA 1.3 and Spec V4.3.3 rules the package
 * claims, so conformance is measured rather than asserted in prose.
 */
#[CoversNothing]
final class ArfaConformanceTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    private const string SOURCE_NAMESPACE = 'KaririCode\\Framework\\';

    private const int ERROR_CODE_MIN = 9300;

    private const int ERROR_CODE_MAX = 9399;

    private const array FAMILIES = [Validation::class, NotFound::class, Configuration::class, Protocol::class, ContainerFailure::class, Runtime::class];

    /** The concrete exceptions of the package, each built by named constructors only. */
    /** One final class per code (§8.4, ADR-019). */
    private const array EXCEPTIONS = [
        'AlreadyBootedException',
        'BootFailedException',
        'DuplicateMiddlewareException',
        'DuplicateProviderException',
        'DuplicateStageException',
        'ErrorHandlerMismatchException',
        'InvalidBasePathException',
        'InvalidEnvironmentException',
        'InvalidMetadataException',
        'InvalidPathException',
        'InvalidRetentionException',
        'InvalidRuleException',
        'InputRejectedException',
        'InvalidStageNameException',
        'JobNotSettledException',
        'JobRejectedException',
        'ManifestUnreadableException',
        'ManifestUnwritableException',
        'NotAGrpcResponseException',
        'NotAMiddlewareException',
        'NotAPreparationErrorException',
        'NotAProviderException',
        'NotARequestHandlerException',
        'NotAStateException',
        'NotAnExitCodeException',
        'RegistrationFailedException',
        'ResolvedWhileRegisteringException',
        'ServiceUnresolvableException',
        'StageFailedException',
        'TooManyRulesException',
        'UndiscoverableProviderException',
        'UnhashableDataException',
        'UnknownStageException',
    ];

    /** The marker and the interfaces of the blocks, which keep the names of the 5.x classes (ADR-019). */
    private const array EXCEPTION_INTERFACES = ['ConfigurationException', 'FlowConfigurationException', 'FlowException', 'FrameworkException', 'ProviderException'];

    /**
     * Spec V4.3.3 §12: no mutable service state, except the flag that
     * closes the registration window during boot (ADR-001). The
     * application, the kernel and every value are immutable.
     */
    private const array MUTABLE_STATE = [
        'KaririCode\Framework\Core\Application\RegistrationContainer::$open',
    ];

    /** ARFA 1.3 E-003: each backed enum and the external contract that needs its values. */
    private const array BACKED_ENUMS = ['Enum/Environment.php', 'Exception/FrameworkCode.php'];

    /** The pure enums of the ARFA core (ADR-015): cases with no value of their own. */
    private const array PURE_ENUMS = [
        'Core/Adaptive/AdaptationKind.php',
        'Core/Adaptive/Comparison.php',
        'Core/Http/MiddlewareSlot.php',
        'Core/Pipeline/ErrorAction.php',
        'Core/Pipeline/ErrorStrategy.php',
        'Core/Pipeline/StageOutcome.php',
        'Core/State/RetentionMode.php',
    ];

    private const int MARKER_WIDTH = 72;

    private const array ADR_SECTIONS = [
        '## Status',
        '## Date',
        '## Context',
        '## Decision',
        '## Consequences',
        '## Alternatives Considered',
        '## References',
    ];

    /** Records written before Spec V4.3.3: the changelog's history of the earlier lines. */
    private const array HISTORICAL_RECORDS = ['CHANGELOG.md'];

    /** Comment criteria C2–C5 of Spec V4.3.3 §17; C1 is the summary sentence that opens the docblock. */
    private const array COMMENT_MARKERS = ['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example', 'References:'];

    /** The eight gates of Spec V4.3.3 §29.1. */
    private const array QUALITY_GATES = ['test', 'test-conformance', 'phpstan', 'psalm', 'cs-check', 'complexity', 'mutation', 'security'];

    /**
     * Values and the services every request of a worker shares: none
     * holds state of its own. The ARFA core (ADR-015) is values and
     * immutable services throughout.
     */
    private const array IMMUTABLE_TYPES = [
        'Core/Application/Application.php',
        'Core/Application/BootReport.php',
        'Core/Http/FlowHandler.php',
        'Core/Http/HttpKernel.php',
        'Core/Http/MiddlewareHandler.php',
        'Core/Adaptive/AdaptationAction.php',
        'Core/Adaptive/AdaptiveControl.php',
        'Core/Adaptive/ThresholdRule.php',
        'Core/Flow/Flow.php',
        'Core/Flow/FlowResult.php',
        'Core/Pipeline/AsyncPipeline.php',
        'Core/Pipeline/PipelineRun.php',
        'Core/Pipeline/Stage.php',
        'Core/Pipeline/StageRun.php',
        'Core/Pipeline/StatePipeline.php',
        'Core/Preparation/Preparation.php',
        'Core/Preparation/PreparationError.php',
        'Core/Preparation/PreparationResult.php',
        'Core/State/HistoryProtection.php',
        'Core/State/PayloadState.php',
        'Core/State/ProcessingError.php',
        'Core/State/RetentionPolicy.php',
        'Core/State/StateTransition.php',
        'Core/State/SystemClock.php',
        'Core/State/TransitionMeta.php',
    ];

    /**
     * Where each namespace from outside the package may be imported (§31):
     * the DI contracts where providers boot and the kernel resolves its
     * services, the environment contract in Environment, the promise port
     * where the ARFA core runs on promises (ADR-018), kariricode/exception
     * in the exceptions, PSR-7 and PSR-15 in the HTTP kernel, and PSR-20
     * where the ARFA core reads time.
     */
    private const array IMPORTS = [
        'KaririCode\\Contract\\Async' => ['Core/Pipeline/AsyncPipeline.php', 'Core/Flow/Flow.php', 'Core/Flow/FlowEdge.php'],
        'KaririCode\\Contract\\DI' => ['Core/Application/', 'Core/Discovery/PackageManifest.php', 'Core/Http/HttpKernel.php'],
        'KaririCode\\Contract\\Environment' => ['Enum/Environment.php'],
        'KaririCode\\Contract\\Exception' => ['Exception/InputRejectedException.php'],
        'KaririCode\\Contract\\Result' => ['Core/Preparation/Preparation.php', 'Core/Preparation/PreparationError.php', 'Core/Flow/FlowResult.php'],
        'KaririCode\\Contract\\Sanitizer' => ['Core/Preparation/Preparation.php'],
        'KaririCode\\Contract\\Transformer' => ['Core/Preparation/Preparation.php'],
        'KaririCode\\Contract\\Validator' => ['Core/Preparation/Preparation.php'],
        // Failure, the error model every protocol package encodes (ADR-023).
        'KaririCode\\Exception' => ['Exception/', 'Integration/Console/FlowCommand.php', 'Integration/Grpc/FlowService.php', 'Integration/WebSocket/FlowMessageHandler.php'],
        'Psr\\Clock' => ['Core/Application/Application.php', 'Core/State/PayloadState.php', 'Core/State/SystemClock.php', 'Core/Flow/Flow.php'],
        'Psr\\Http' => ['Core/Http/'],
        // The adapters of the Integration namespace, each typed against the
        // released package it serves a flow to (ADR-022).
        'KaririCode\\Console' => ['Integration/Console/'],
        // The GraphQL rejection is kariricode/graphql's ClientSafe (ADR-023).
        'KaririCode\\GraphQL' => ['Integration/GraphQL/', 'Exception/InputRejectedException.php'],
        'KaririCode\\Grpc' => ['Integration/Grpc/'],
        'KaririCode\\Observability' => ['Integration/Observability/'],
        'KaririCode\\Queue' => ['Integration/Queue/'],
        'KaririCode\\WebSocket' => ['Integration/WebSocket/'],
    ];

    // ── Files ────────────────────────────────────────────────────────────

    #[Test]
    public function everySourceFileIsStrictAndDeclaresExactlyOneNamedType(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            self::assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n", $code, $relative);
            self::assertSame(1, self::namedTypeDeclarations($code), $relative);
            self::assertSame(basename($relative, '.php'), self::reflect($relative)->getShortName(), $relative);
        }
    }

    #[Test]
    public function docblocksMeetTheFiveCommentCriteria(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $doc = (string) self::reflect($relative)->getDocComment();
            $summary = trim((string) preg_replace('#^/\*\*\s*\*\s*#', '', $doc));

            self::assertNotSame('', $doc, $relative . ': C1 role');
            self::assertDoesNotMatchRegularExpression('/^(Represents|This (class|interface|enum|trait)|Class|Interface)\b/', $summary, $relative . ': C1 states a role, not a restatement');

            foreach (self::COMMENT_MARKERS as $marker) {
                self::assertStringContainsString($marker, $doc, $relative);
            }

            self::assertDoesNotMatchRegularExpression('/@(package|author|license)\b/', $code, $relative);
        }
    }

    #[Test]
    public function sectionMarkersAreSeventyTwoColumnsWide(): void
    {
        foreach ([...self::sourceFiles(), ...self::phpFiles(self::ROOT . '/tests')] as $relative => $code) {
            foreach (explode("\n", $code) as $number => $line) {
                if (str_starts_with(ltrim($line), '// ─')) {
                    self::assertSame(self::MARKER_WIDTH, mb_strlen(ltrim($line)), sprintf('%s:%d', $relative, $number + 1));
                }
            }
        }
    }

    // ── Types ────────────────────────────────────────────────────────────

    #[Test]
    public function concreteClassesAreFinal(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if ($type->isInterface() || $type->isEnum() || $type->isTrait() || $type->isAbstract()) {
                continue;
            }

            self::assertTrue($type->isFinal(), $relative);
        }
    }

    #[Test]
    public function theApplicationTheKernelAndTheValuesAreFinalReadonly(): void
    {
        foreach (self::IMMUTABLE_TYPES as $relative) {
            $type = self::reflect($relative);
            self::assertTrue($type->isFinal() && $type->isReadOnly(), $relative);
        }

        self::assertCount(25, self::IMMUTABLE_TYPES);
    }

    #[Test]
    public function readonlyClassesDeclareNoPropertyHooksPerErrataE040(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if (!$type->isReadOnly()) {
                continue;
            }

            foreach ($type->getProperties() as $property) {
                self::assertFalse($property->hasHooks(), $relative . '::$' . $property->getName());
            }

            self::assertSame(1, self::countTokens($code, T_READONLY), $relative . ': readonly repeated inside a readonly class');
        }
    }

    #[Test]
    public function classConstantsAreTyped(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::reflect($relative)->getReflectionConstants() as $constant) {
                if ($constant->isEnumCase()) {
                    continue;
                }

                self::assertTrue($constant->hasType(), $relative . '::' . $constant->getName());
            }
        }
    }

    #[Test]
    public function inheritanceInsideThePackageIsAtMostTwoLevelsDeep(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $depth = 1;

            for ($parent = self::reflect($relative)->getParentClass(); $parent !== false; $parent = $parent->getParentClass()) {
                if (str_starts_with($parent->getName(), self::SOURCE_NAMESPACE)) {
                    ++$depth;
                }
            }

            self::assertLessThanOrEqual(2, $depth, $relative);
        }
    }

    #[Test]
    public function noTypeKeepsMutableStaticState(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::reflect($relative)->getProperties() as $property) {
                self::assertFalse($property->isStatic(), $relative . '::$' . $property->getName());
            }

            self::assertSame(0, preg_match('/^\s*static \$/m', $code), $relative . ': static variable');
        }
    }

    #[Test]
    public function namesAndMethodsAvoidTheForbiddenPatterns(): void
    {
        $forbiddenMethods = ['toarray', 'fromarray', 'jsonserialize', 'tojson', '__get', '__set', '__isset', '__unset', '__call', '__callstatic'];

        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);
            self::assertDoesNotMatchRegularExpression('/(Interface|Manager|Helper|Util|Utils)\z/', $type->getShortName(), $relative);
            self::assertNotContains('JsonSerializable', $type->getInterfaceNames(), $relative);

            foreach ($type->getMethods() as $method) {
                self::assertNotContains(strtolower($method->getName()), $forbiddenMethods, $relative);
            }
        }
    }

    /**
     * Public data is read through properties: no public get method without
     * parameters and no set method with exactly one.
     */
    #[Test]
    public function publicMethodsAreNotAccessors(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            foreach ($type->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $type->getName()) {
                    continue;
                }

                $where = $relative . '::' . $method->getName();
                self::assertFalse(preg_match('/\Aget[A-Z]/', $method->getName()) === 1 && $method->getNumberOfParameters() === 0, $where . ': getter');
                self::assertFalse(preg_match('/\Aset[A-Z]/', $method->getName()) === 1 && $method->getNumberOfParameters() === 1, $where . ': setter');
            }
        }
    }

    /** A pattern anchors its end with `\z`: `$` also matches before a trailing newline. */
    #[Test]
    public function regexesAnchorTheEndWithBackslashZ(): void
    {
        $patterns = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            foreach (PhpToken::tokenize($code) as $token) {
                // Whole patterns only, delimited by / or #; the fragments of a
                // pattern built at run time are left out.
                if ($token->is(T_CONSTANT_ENCAPSED_STRING) && preg_match("#\\A'([/\\#]).*\\1[a-z]*'\\z#s", $token->text, $match) === 1) {
                    ++$patterns;
                    self::assertDoesNotMatchRegularExpression('#\\$' . preg_quote($match[1], '#') . "[a-z]*'\\z#", $token->text, $relative);
                }
            }
        }

        self::assertGreaterThan(0, $patterns);
    }

    #[Test]
    public function callSitesWithThreeOrMoreArgumentsNameThem(): void
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        $offenders = [];
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            foreach ($finder->findInstanceOf($parser->parse($code) ?? [], Node\Expr\CallLike::class) as $call) {
                if ($call->isFirstClassCallable() || count($call->getArgs()) < 3 || self::isExempt($call)) {
                    continue;
                }

                ++$checked;

                foreach ($call->getArgs() as $argument) {
                    if ($argument->name === null && !$argument->unpack) {
                        $offenders[] = sprintf('%s:%d', $relative, $call->getStartLine());

                        break;
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $offenders, 'Spec V4.3.3 §30: name the arguments of every call with three or more.');
    }

    /**
     * kariricode/contract owns ServiceProvider and BindableContainer since
     * 2.11 (its ADR-005); the package declares no contract of its own for
     * components to depend on (ADR-003).
     */
    #[Test]
    public function providersAndContainersAreTheContractsOfKaririCodeContract(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            self::assertStringStartsNotWith('Contract/', $relative);
            $type = self::reflect($relative);
            self::assertTrue(!$type->isInterface() || in_array($type->getShortName(), self::EXCEPTION_INTERFACES, true), $relative . ': an interface of its own');
        }

        self::assertStringContainsString('use KaririCode\\Contract\\DI\\ServiceProvider;', self::sourceFiles()['Core/Application/Application.php']);
        self::assertStringContainsString('use KaririCode\\Contract\\DI\\BindableContainer;', self::sourceFiles()['Core/Application/Application.php']);
    }

    /** ARFA 1.3 E-003: a backed enum names the external contract that reads its values. */
    #[Test]
    public function enumsArePureUnlessAnExternalContractNeedsABackingType(): void
    {
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            $name = self::reflect($relative)->getName();

            if (enum_exists($name)) {
                ++$checked;
                $backed = in_array(needle: $relative, haystack: self::BACKED_ENUMS, strict: true);
                self::assertSame($backed, (new \ReflectionEnum($name))->isBacked(), $relative . ': E-003');
                self::assertTrue($backed || in_array(needle: $relative, haystack: self::PURE_ENUMS, strict: true), $relative . ': a pure enum is listed');

                if ($backed) {
                    self::assertStringContainsString('E-003', $code, $relative . ': the justification is written down');
                }
            }
        }

        self::assertSame(count(self::BACKED_ENUMS) + count(self::PURE_ENUMS), $checked);
    }

    #[Test]
    public function everyDirectoryIsANamespaceSegment(): void
    {
        foreach (['src', 'tests'] as $root) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::ROOT . '/' . $root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST,
            );

            foreach ($iterator as $entry) {
                if ($entry instanceof \SplFileInfo && $entry->isDir()) {
                    self::assertMatchesRegularExpression('/\A[A-Z][A-Za-z0-9]*\z/', $entry->getFilename(), $entry->getPathname());
                }
            }
        }
    }

    // ── Errors ───────────────────────────────────────────────────────────

    #[Test]
    public function errorCodesAreUniqueAndInsideTheReservedBlock(): void
    {
        $codes = [];

        foreach (FrameworkCode::cases() as $case) {
            self::assertGreaterThanOrEqual(self::ERROR_CODE_MIN, $case->value);
            self::assertLessThanOrEqual(self::ERROR_CODE_MAX, $case->value);
            $codes[$case->value] = $case->name;
        }

        self::assertCount(33, $codes);
        self::assertSame('FW', FrameworkCode::prefix());
        self::assertSame([self::ERROR_CODE_MIN, self::ERROR_CODE_MAX], [FrameworkCode::block()->first, FrameworkCode::block()->last]);
    }

    #[Test]
    public function exceptionsAreBuiltOnlyByTheirNamedConstructors(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::EXCEPTIONS as $exception) {
                if ($relative === 'Exception/' . $exception . '.php') {
                    continue;
                }

                self::assertDoesNotMatchRegularExpression('/\bnew\s+' . $exception . '\s*\(/', $code, $relative . ' builds ' . $exception . ' directly');
            }

            self::assertDoesNotMatchRegularExpression('/\bthrow\s+new\s+\\?[A-Za-z]*(Exception|Error)\b/', $code, $relative . ': throws an uncoded exception');
        }
    }

    #[Test]
    public function everyConcreteExceptionBelongsToExactlyOneContractFamilyAndThePackage(): void
    {
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if (!str_starts_with($relative, 'Exception/') || $type->isAbstract() || $type->isEnum() || $type->isInterface()) {
                continue;
            }

            ++$checked;
            $families = array_filter(self::FAMILIES, static fn(string $family): bool => $type->implementsInterface($family));
            self::assertCount(1, $families, $relative);
            self::assertTrue($type->implementsInterface(FrameworkException::class), $relative);
            $parent = $type->getParentClass();
            self::assertNotFalse($parent, $relative);
            self::assertStringStartsWith('KaririCode\\Exception\\', $parent->getName(), $relative . ': built on a kariricode/exception base');
        }

        self::assertSame(count(self::EXCEPTIONS), $checked);
    }

    // ── Package metadata and supply chain ────────────────────────────────

    #[Test]
    public function composerDeclaresArfaAsvsAndSpecVersions(): void
    {
        $composer = self::composer();

        self::assertSame(
            ['arfa' => ['version' => '1.3', 'level' => 1], 'asvs' => ['version' => '5.0', 'level' => 2], 'spec' => '4.11.0', 'error-code-range' => 'FW 9300–9399'],
            self::at($composer, 'extra', 'kariricode'),
            'Spec V4.3.3 E-044 and gate G4',
        );

        // Spec V4.3.3 §31: PHP, the integrator packages, the PSR interfaces
        // the HTTP kernel speaks and the PSR-20 clock of the ARFA core. No
        // KaririCode component is required: each ships its own provider
        // (ADR-003, ADR-007, ADR-015).
        self::assertSame(
            [
                'php' => '^8.4',
                'kariricode/contract' => '^2.16',
                'kariricode/exception' => '^3.0',
                'psr/clock' => '^1.0',
                'psr/http-message' => '^2.0',
                'psr/http-server-handler' => '^1.0',
                'psr/http-server-middleware' => '^1.0',
            ],
            self::at($composer, 'require'),
        );
        self::assertSame(
            [
                'kariricode/dependency-injection', 'kariricode/runtime', 'kariricode/error-handling', 'kariricode/async', 'kariricode/http', 'kariricode/dotenv',
                'kariricode/configurator', 'kariricode/sanitizer', 'kariricode/validator', 'kariricode/transformer', 'kariricode/observability',
                'kariricode/rate-limiter', 'kariricode/authenticator', 'kariricode/tenancy', 'kariricode/console', 'kariricode/queue',
                'kariricode/grpc', 'kariricode/graphql', 'kariricode/websocket',
            ],
            array_keys((array) self::at($composer, 'suggest')),
        );
        // The PSR-7 implementation the suites build messages with, the
        // container the guides' examples boot (ADR-014) and the packages the
        // Integration adapters run against (ADR-022), never a QA tool: the
        // toolchain comes from devkit.php (ADR-011).
        self::assertSame(
            [
                'kariricode/async' => '^6.2',
                'kariricode/console' => '^7.1',
                'kariricode/dependency-injection' => '^5.4.1',
                'kariricode/graphql' => '^6.1',
                'kariricode/grpc' => '^6.1 || ^7.0',
                'kariricode/http' => '^6.3 || ^7.0',
                'kariricode/observability' => '^7.1',
                'kariricode/queue' => '^6.4',
                'kariricode/sanitizer' => '^3.3',
                'kariricode/transformer' => '^4.3',
                'kariricode/validator' => '^5.1',
                'kariricode/websocket' => '^6.1',
            ],
            self::at($composer, 'require-dev'),
        );
        // The packages the Integration adapters are typed against, from their
        // first version for kariricode/exception 3, and kept out of the majors
        // they were not tested on (ADR-021, ADR-022).
        self::assertSame(
            [
                'kariricode/console' => '<7.1 || >=8.0',
                'kariricode/graphql' => '<6.1 || >=7.0',
                'kariricode/grpc' => '<6.1 || >=8.0',
                'kariricode/observability' => '<7.1 || >=8.0',
                'kariricode/queue' => '<6.4 || >=7.0',
                'kariricode/websocket' => '<6.1 || >=7.0',
            ],
            self::at($composer, 'conflict'),
        );
    }

    #[Test]
    public function ecosystemPackagesAreImportedOnlyWhereTheyBelong(): void
    {
        $found = [];
        $imports = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            preg_match_all('/^use ([A-Za-z]+(?:\\\\[A-Za-z]+)*)\\\\[A-Za-z]+(?: as [A-Za-z]+)?;/m', $code, $matches);

            foreach ($matches[1] as $namespace) {
                if (str_starts_with($namespace . '\\', self::SOURCE_NAMESPACE)) {
                    continue;
                }

                ++$imports;
                $prefixes = array_filter(array_keys(self::IMPORTS), static fn(string $prefix): bool => $namespace === $prefix || str_starts_with($namespace, $prefix . '\\'));
                $places = $prefixes === [] ? [] : self::IMPORTS[array_values($prefixes)[0]];
                $allowed = array_filter($places, static fn(string $place): bool => str_starts_with($relative, $place));

                if ($allowed === []) {
                    $found[] = $relative . ': ' . $namespace;
                }
            }
        }

        self::assertGreaterThan(0, $imports);
        self::assertSame([], $found, 'the engine and the rules depend on nothing outside the package (§31)');
    }

    /**
     * Spec V4.3.3 §12: no shared mutable service state. Every property of a
     * service is readonly, outside the documented exceptions.
     */
    #[Test]
    public function servicesKeepNoMutableStateOutsideTheDocumentedExceptions(): void
    {
        $mutable = [];

        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if ($type->isInterface() || $type->isEnum() || str_starts_with($relative, 'Exception/')) {
                continue;
            }

            foreach ($type->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() === $type->getName() && !$property->isReadOnly()) {
                    $mutable[] = $type->getName() . '::$' . $property->getName();
                }
            }
        }

        sort($mutable);
        $expected = self::MUTABLE_STATE;
        sort($expected);
        self::assertSame($expected, $mutable);
    }

    /** Every PSR interface the sources use comes from a direct requirement. */
    #[Test]
    public function everyPsrInterfaceComesFromADirectRequirement(): void
    {
        $required = array_keys((array) self::at(self::composer(), 'require'));
        $vendor = (string) realpath(self::ROOT . '/vendor');
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            preg_match_all('/^use (Psr\\\\[A-Za-z\\\\]+);/m', $code, $matches);

            foreach ($matches[1] as $symbol) {
                ++$checked;

                if (!interface_exists($symbol) && !class_exists($symbol)) {
                    self::fail($relative . ' imports an unknown symbol: ' . $symbol);
                }

                $file = (string) (new ReflectionClass($symbol))->getFileName();
                self::assertStringStartsWith($vendor . '/', $file, $symbol);
                $package = implode('/', array_slice(explode('/', substr($file, strlen($vendor) + 1)), 0, 2));
                self::assertContains($package, $required, $relative . ': ' . $symbol);
            }
        }

        self::assertGreaterThan(0, $checked);
    }

    /** No duck typing and no debugging leftovers: types are checked by the language. */
    #[Test]
    public function noDuckTypingOrDebuggingCallsRemain(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            self::assertDoesNotMatchRegularExpression('/\b(method_exists|property_exists|is_callable|call_user_func|error_log|var_dump|print_r|var_export|debug_zval_refcount)\s*\(/', $code, $relative);
            // Nothing is looked up by class name (ADR-003): the 4.0.1 tarball
            // probed class_exists() and fell back to no-op stubs.
            self::assertDoesNotMatchRegularExpression('/\b(class_exists|interface_exists|function_exists|enum_exists)\s*\(|\bnew\s+\$/', $code, $relative);
        }
    }

    /** Spec V4.3.3 §30: no method of the package takes an `object`. */
    #[Test]
    public function noMethodTakesAnObjectParameter(): void
    {
        $found = [];

        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::reflect($relative)->getMethods() as $method) {
                foreach ($method->getParameters() as $parameter) {
                    $where = $method->getDeclaringClass()->getName() . '::' . $method->getName();

                    if ((string) $parameter->getType() === 'object') {
                        $found[] = $where . '($' . $parameter->getName() . ')';
                    }
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function composerExposesTheQualityGates(): void
    {
        $scripts = self::at(self::composer(), 'scripts');
        self::assertIsArray($scripts);

        foreach ([...self::QUALITY_GATES, 'sbom', 'check'] as $gate) {
            self::assertArrayHasKey($gate, $scripts, 'composer ' . $gate);
        }
    }

    #[Test]
    public function supplyChainIsPinned(): void
    {
        self::assertDoesNotMatchRegularExpression('#^/?composer\.lock$#m', self::document('.gitignore'), 'composer.lock is committed (Spec V4.3.3 §32)');
        $workflows = self::glob('/.github/workflows/*.yml');
        self::assertNotEmpty($workflows);
        $actions = 0;

        foreach ($workflows as $workflow) {
            foreach (self::lines($workflow) as $number => $line) {
                $where = basename($workflow) . ':' . ($number + 1);

                if (preg_match('/^\s*(?:-\s*)?uses:\s*(\S+)/', $line, $match) === 1) {
                    ++$actions;
                    self::assertMatchesRegularExpression('/@[0-9a-f]{40}\z/', $match[1], $where . ': action pinned by commit SHA');
                }

                if (preg_match('/^\s*image:\s*(\S+)/', $line, $match) === 1) {
                    self::assertMatchesRegularExpression('/@sha256:[0-9a-f]{64}\z/', $match[1], $where . ': image pinned by digest');
                }
            }
        }

        self::assertGreaterThan(0, $actions);
    }

    // ── Documentation ────────────────────────────────────────────────────

    #[Test]
    public function documentationFollowsTheCanonicalLayout(): void
    {
        $adrs = self::glob('/docs/adr/ADR-*.md');
        self::assertCount(27, $adrs);

        foreach ($adrs as $path) {
            $adr = (string) file_get_contents($path);

            foreach (self::ADR_SECTIONS as $section) {
                self::assertMatchesRegularExpression('/^' . preg_quote($section, '/') . '$/m', $adr, basename($path));
            }
        }

        self::assertMatchesRegularExpression('/^- \*\*Status: (PENDING|PASS|FAIL)\*\*/m', self::document('docs/quality/QD-V433-COMPLIANCE.md'));

        foreach (['## Threat Model', '## ASVS 5.0', '## Supply Chain'] as $section) {
            self::assertStringContainsString($section, self::document('SECURITY.md'));
        }

        foreach (['## [4.1.0]', '### Spec V4.3.3 conformance (2026-12-06)', '**Breaking**', '**Fixed**', '**Security**'] as $heading) {
            self::assertStringContainsString($heading, self::document('CHANGELOG.md'));
        }
    }

    #[Test]
    public function documentationAndSourcesCiteTheCurrentSpec(): void
    {
        $texts = self::sourceFiles();

        foreach (['README.md', 'SECURITY.md', 'CONTRIBUTING.md', ...self::markdownUnder('docs')] as $relative) {
            if (!in_array(needle: $relative, haystack: self::HISTORICAL_RECORDS, strict: true)) {
                $texts[$relative] = self::document($relative);
            }
        }

        foreach ($texts as $relative => $text) {
            self::assertDoesNotMatchRegularExpression('/Spec V4\.0\b|Specification V4\.0\b|Directive V4\.0\b|\bE-013\b/', $text, $relative . ': cite Spec V4.3.3 and its errata numbers');
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** @return list<string> paths relative to the root */
    private static function markdownUnder(string $directory): array
    {
        $root = (string) realpath(self::ROOT);
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'md') {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        sort($files);

        return $files;
    }

    /** @return list<string> */
    private static function glob(string $pattern): array
    {
        $paths = glob(self::ROOT . $pattern);

        return $paths === false ? [] : $paths;
    }

    /** @return list<string> */
    private static function lines(string $path): array
    {
        $lines = file($path);

        return $lines === false ? [] : $lines;
    }

    /** @return array<mixed> */
    private static function composer(): array
    {
        try {
            $composer = json_decode(self::document('composer.json'), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            self::fail('composer.json is not valid JSON: ' . $error->getMessage());
        }

        self::assertIsArray($composer);

        return $composer;
    }

    private static function at(mixed $data, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }

            $data = $data[$key];
        }

        return $data;
    }

    private static function document(string $relative): string
    {
        $path = self::ROOT . '/' . $relative;
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** @return array<string, string> path relative to src/ => contents */
    private static function sourceFiles(): array
    {
        return self::phpFiles(self::ROOT . '/src');
    }

    /** @return array<string, string> */
    private static function phpFiles(string $directory): array
    {
        $files = [];
        $root = (string) realpath($directory);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }

        ksort($files);
        self::assertNotEmpty($files);

        return $files;
    }

    /** @return ReflectionClass<object> */
    private static function reflect(string $relative): ReflectionClass
    {
        $name = self::SOURCE_NAMESPACE . str_replace('/', '\\', substr($relative, 0, -4));
        self::assertTrue(class_exists($name) || interface_exists($name) || enum_exists($name) || trait_exists($name), $name);

        return new ReflectionClass($name);
    }

    private static function namedTypeDeclarations(string $code): int
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), static fn(PhpToken $token): bool => !$token->isIgnorable()));
        $count = 0;

        foreach ($tokens as $index => $token) {
            $declares = $token->is([T_CLASS, T_INTERFACE, T_ENUM, T_TRAIT]);
            $previous = $tokens[$index - 1] ?? null;
            $next = $tokens[$index + 1] ?? null;

            if ($declares && $previous?->is([T_DOUBLE_COLON, T_NEW]) !== true && $next?->is(T_STRING) === true) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * The printf family, whose arguments follow the format, and calls of a
     * callable the application supplies (an invoker, a recorder), whose
     * parameter names the package cannot know.
     */
    private static function isExempt(Node\Expr\CallLike $call): bool
    {
        if (!$call instanceof Node\Expr\FuncCall) {
            return false;
        }

        return !$call->name instanceof Node\Name
            || in_array(needle: $call->name->toLowerString(), haystack: ['sprintf', 'printf', 'vsprintf'], strict: true);
    }

    private static function countTokens(string $code, int $kind): int
    {
        return count(array_filter(PhpToken::tokenize($code), static fn(PhpToken $token): bool => $token->is($kind)));
    }
}
