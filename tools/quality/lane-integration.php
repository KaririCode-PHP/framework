<?php

declare(strict_types=1);

/*
 * Instruction lane framework-integration (KaririCode Specification 4.8.1
 * §13.4, ADR-022): the work the adapters of the Integration namespace add
 * to each job a worker runs and each command a console runs. Devkit passes
 * the number of passes in $argv[1] and counts the instructions of one
 * steady pass. A pass runs 100 jobs through a FlowJobHandler and 100 calls
 * through a FlowCommand, both over a sign-up flow of one stage, each run
 * exported by a FlowTelemetry. The jobs, their envelopes and the console's
 * input, parsed against the command's definition, and output are built
 * before the passes, and the observability records nothing, so the count
 * is the framework's own and the flow's.
 */

use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Core\ConcreteInputDefinition;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Integration\Console\ConsoleCall;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Framework\Integration\Queue\QueueDelivery;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Core\JobEnvelope;
use KaririCode\Queue\Core\JobIdentifier;

require __DIR__ . '/../../vendor/autoload.php';

const LANE_RUNS = 100;

final readonly class LaneSignUp implements Job
{
    public function __construct(
        public string $email,
        public string $name,
    ) {}
}

/** Counts the metrics it is given and keeps none of them. */
final class LaneObservability implements Observability
{
    public int $recorded = 0;

    public function log(LogLevel $level, string $message, array $context = []): void {}

    public function increment(string $metric, float $value = 1.0, array $labels = []): void
    {
        ++$this->recorded;
    }

    public function gauge(string $metric, float $value, array $labels = []): void
    {
        ++$this->recorded;
    }

    public function histogram(string $metric, float $value, array $labels = []): void
    {
        ++$this->recorded;
    }

    public function startSpan(string $name, SpanKind $kind = SpanKind::Internal, Span|SpanContext|null $parent = null): Span
    {
        throw new LogicException('The lane records metrics, not spans.');
    }

    public function activeSpan(): ?Span
    {
        return null;
    }

    public function flush(): void {}

    public function shutdown(): void {}
}

$flow = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): array => array_map(static fn(mixed $value): string => strtolower(trim((string) $value)), (array) $raw),
        validate: static fn(mixed $clean): array => str_contains($clean['email'] ?? '', '@')
            ? []
            : [new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.')],
        transform: static fn(mixed $clean): mixed => $clean,
        construct: static fn(mixed $ready): mixed => $ready,
    ),
    pipeline: new StatePipeline([Stage::data('greet', static fn(array $signUp): array => [...$signUp, 'greeting' => 'Welcome, ' . ucfirst($signUp['name'])])]),
    retention: RetentionPolicy::bounded(4),
);
$observability = new LaneObservability();
$telemetry = (new FlowTelemetry($observability, 'users.sign-up'))(...);
$handler = new FlowJobHandler(new FlowEdge(
    flow: $flow,
    decode: static fn(QueueDelivery $delivery): array => $delivery->job instanceof LaneSignUp ? ['email' => $delivery->job->email, 'name' => $delivery->job->name] : [],
    encode: FlowJobHandler::settle(...),
    observe: $telemetry,
));
$command = new FlowCommand(
    name: 'users:sign-up',
    description: 'Signs a user up.',
    edge: new FlowEdge(
        flow: $flow,
        decode: static fn(ConsoleCall $call): array => ['email' => $call->input->getArgument('email'), 'name' => $call->input->getArgument('name')],
        encode: FlowCommand::report(...),
        observe: $telemetry,
    ),
    configure: static function (InputDefinition $definition): void {
        $definition->addArgument(new ArgumentDescriptor(name: 'email', description: 'The email.'));
        $definition->addArgument(new ArgumentDescriptor(name: 'name', description: 'The name.'));
    },
);
$definition = new ConcreteInputDefinition();
$command->configure($definition);

$createdAt = new DateTimeImmutable('2026-12-18T12:00:00+00:00');
$deliveries = [];
$calls = [];

for ($i = 0; $i < LANE_RUNS; ++$i) {
    $job = new LaneSignUp(email: ' USER' . $i . '@EXAMPLE.COM ', name: 'user ' . $i);
    $deliveries[] = [$job, new JobEnvelope(job: $job, id: JobIdentifier::at($createdAt), createdAt: $createdAt)];
    $input = new ArrayInput(['email' => 'user' . $i . '@example.com', 'name' => 'user ' . $i]);
    $input->parse($definition);
    $calls[] = $input;
}

$output = new BufferedOutput();
$passes = max(1, (int) ($argv[1] ?? 1));
$completed = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($deliveries as [$job, $envelope]) {
        $handler->handle($job, $envelope);
        ++$completed;
    }

    foreach ($calls as $input) {
        $completed += $command->execute($input, $output) === ExitCode::Success ? 1 : 0;
    }
}

// Each completed run records flow.runs, flow.duration_ms and the stage's flow.stage.duration_ms.
if ($completed !== $passes * 2 * LANE_RUNS || $observability->recorded !== $completed * 3 || $output->fetch() !== '') {
    fwrite(STDERR, "framework-integration: a lane total is off\n");
    exit(1);
}
