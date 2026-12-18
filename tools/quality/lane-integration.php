<?php

declare(strict_types=1);

/*
 * Instruction lane framework-integration (KaririCode Specification 4.8.1
 * §13.4, ADR-022): the work the adapters of the Integration namespace add
 * to each job a worker runs, each command a console runs, each gRPC call
 * and each WebSocket message (ADR-023). Devkit passes the number of passes
 * in $argv[1] and counts the instructions of one steady pass. A pass runs
 * 100 jobs through a FlowJobHandler, 100 calls through a FlowCommand, 100
 * gRPC calls through a FlowService and 100 messages through a
 * FlowMessageHandler, all over a sign-up flow of one stage, each run
 * The jobs, their envelopes, the console's input, parsed against the
 * command's definition, its output, the gRPC requests and the messages are
 * built before the passes, and the observability and the connection keep
 * nothing, so the count is the framework's own and the flow's.
 */

use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Core\ConcreteInputDefinition;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Integration\Console\ConsoleCall;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Framework\Integration\Grpc\FlowService;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Framework\Integration\Queue\QueueDelivery;
use KaririCode\Framework\Integration\WebSocket\FlowMessageHandler;
use KaririCode\Framework\Integration\WebSocket\WebSocketCall;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Core\JobEnvelope;
use KaririCode\Queue\Core\JobIdentifier;
use KaririCode\WebSocket\Contract\Connection;
use KaririCode\WebSocket\Core\Handshake\HandshakeRequest;
use KaririCode\WebSocket\Core\Message\Message;
use KaririCode\WebSocket\Enum\CloseCode;
use KaririCode\WebSocket\Enum\ConnectionState;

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

/** Counts the messages it is sent and keeps none of them. */
final class LaneConnection implements Connection
{
    public int $sent = 0;

    public function id(): string
    {
        return 'lane';
    }

    public function state(): ConnectionState
    {
        return ConnectionState::Open;
    }

    public function remoteAddress(): string
    {
        return '127.0.0.1:50000';
    }

    public function request(): HandshakeRequest
    {
        throw new LogicException('The lane reads no handshake.');
    }

    public function path(): string
    {
        return '/lane';
    }

    public function subprotocol(): ?string
    {
        return null;
    }

    public function send(Message $message): void
    {
        ++$this->sent;
    }

    public function ping(string $payload = ''): void {}

    public function close(CloseCode|int $code = CloseCode::NormalClosure, string $reason = ''): void {}

    public function attribute(string $name, mixed $default = null): mixed
    {
        return $default;
    }

    public function putAttribute(string $name, mixed $value): void {}

    public function attributes(): array
    {
        return [];
    }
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
$service = new FlowService('users.Accounts', ['SignUp' => new FlowEdge(
    flow: $flow,
    decode: static fn(GrpcRequest $request): mixed => json_decode($request->message, true),
    encode: FlowService::reply(static fn(FlowResult $result): string => '{"ok":true}'),
    observe: $telemetry,
)]);
$messages = new FlowMessageHandler(new FlowEdge(
    flow: $flow,
    decode: static fn(WebSocketCall $call): mixed => json_decode($call->message->payload, true),
    encode: FlowMessageHandler::reply(static fn(FlowResult $result): ?Message => Message::text('{"ok":true}')),
    observe: $telemetry,
));
$connection = new LaneConnection();
$definition = new ConcreteInputDefinition();
$command->configure($definition);

$createdAt = new DateTimeImmutable('2026-12-18T12:00:00+00:00');
$deliveries = [];
$calls = [];
$requests = [];
$frames = [];

for ($i = 0; $i < LANE_RUNS; ++$i) {
    $job = new LaneSignUp(email: ' USER' . $i . '@EXAMPLE.COM ', name: 'user ' . $i);
    $deliveries[] = [$job, new JobEnvelope(job: $job, id: JobIdentifier::at($createdAt), createdAt: $createdAt)];
    $input = new ArrayInput(['email' => 'user' . $i . '@example.com', 'name' => 'user ' . $i]);
    $input->parse($definition);
    $calls[] = $input;
    $body = json_encode(['email' => 'user' . $i . '@example.com', 'name' => 'user ' . $i], JSON_THROW_ON_ERROR);
    $requests[] = new GrpcRequest(service: 'users.Accounts', method: 'SignUp', message: $body);
    $frames[] = Message::text($body);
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

    foreach ($requests as $request) {
        $completed += $service->handle('SignUp', $request)->isOk() ? 1 : 0;
    }

    foreach ($frames as $frame) {
        $messages->onMessage($connection, $frame);
        ++$completed;
    }
}

// Each completed run records flow.runs, flow.duration_ms and the stage's flow.stage.duration_ms.
if ($completed !== $passes * 4 * LANE_RUNS || $observability->recorded !== $completed * 3 || $output->fetch() !== '' || $connection->sent !== $passes * LANE_RUNS) {
    fwrite(STDERR, "framework-integration: a lane total is off\n");
    exit(1);
}
