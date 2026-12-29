# How to serve a flow on any protocol

A `Flow` holds the business logic of one use case: the DPO gateway, the
pipeline and the adaptive rules of ARFA 1.3. `FlowHandler` serves it over
HTTP; `FlowEdge` serves the same flow behind the native request of any other
protocol, a command line, a gRPC call or a GraphQL operation, so the logic
does not depend on the transport (ARFA 1.3 P4,
[ADR-016](../adr/ADR-016-flows-on-every-protocol.md)).

## Build the edge

The edge takes the flow and two closures of yours: `decode` turns the native
request into the flow's input, and `encode` turns the `FlowResult` into the
protocol's answer. This one serves a command line:

```php
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;

$order = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): mixed => is_array($raw) ? array_map(static fn(mixed $value): mixed => is_string($value) ? trim($value) : $value, $raw) : $raw,
        validate: static fn(mixed $clean): array => is_array($clean) && is_numeric($clean['quantity'] ?? null)
            ? []
            : [new PreparationError(field: 'quantity', code: 'numeric', message: 'The quantity must be a number.')],
        transform: static fn(mixed $clean): mixed => is_array($clean) && is_numeric($clean['quantity'] ?? null) ? (int) $clean['quantity'] : 0,
        construct: static fn(mixed $ready): mixed => $ready,
    ),
    pipeline: new StatePipeline(stages: [Stage::data('double', static fn(int $quantity): int => $quantity * 2)]),
    retention: RetentionPolicy::disabled(),
);

$cli = new FlowEdge(
    flow: $order,
    decode: static fn(mixed $argv): mixed => ['quantity' => is_array($argv) ? $argv[1] ?? '' : ''],
    encode: static fn(FlowResult $result): array => $result->isRejected()
        ? ['exit' => 65, 'stderr' => $result->errors[0]->message]
        : ['exit' => 0, 'stdout' => (string) $result->run?->state->data],
);

assert($cli->handle(['order', ' 21 ']) === ['exit' => 0, 'stdout' => '42']);
assert($cli->handle(['order', 'many']) === ['exit' => 65, 'stderr' => 'The quantity must be a number.']);
```

A rejected input never becomes state: the encoder receives the errors of the
DPO gateway, and answers them in the protocol's terms, here the
`EX_DATAERR` status of sysexits(3).

## Plug it into the protocol

The edge is called with the request the protocol hands you; the routing of
that request is kariricode/router's, through the normalizer of each protocol
package (kariricode/http, grpc, graphql, websocket, sse and, from
kariricode/console 4.8, `ConsoleNormalizer`, which routes a command run as
`RUN /<command name>`). For a console command and a queued job, the
adapters of the `Integration` namespace write the glue for you
([below](#use-the-adapters-for-the-console-and-the-queue)).

```php
// illustrative — the method of a gRPC service, with its own message types
public function PlaceOrder(OrderRequest $request): OrderReply
{
    return $this->order->handle($request); // the encoder builds the OrderReply
}
```

```php
// illustrative — a GraphQL resolver receives the arguments of the mutation
$resolvers = ['placeOrder' => static fn(mixed $root, array $arguments): mixed => $order->handle($arguments)];
```

## Use the adapters for the console and the queue

`FlowCommand` serves an edge as a kariricode/console command and
`FlowJobHandler` as the handler of a kariricode/queue job
([ADR-022](../adr/ADR-022-the-integration-adapters.md)). Each hands your
decoder a typed request, `ConsoleCall` or `QueueDelivery`, and each comes
with the encoder its protocol needs: `FlowCommand::report()` exits 0, or
prints each error of a rejected input on a line of its own, escaped, and
exits 65 (`EX_DATAERR`); `FlowJobHandler::settle()` sends a job whose input
the flow rejects to the dead-letter queue at once, since a retry cannot
change its input, and `FlowJobHandler::forFlow()` builds the handler with
it. Both need their package installed, kariricode/console `^7.1` and
kariricode/queue `^6.4`:

```php
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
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
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Framework\Integration\Queue\QueueDelivery;
use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Core\Driver\MemoryDriver;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\ValueObject\DispatchOptions;

final readonly class PlaceOrder implements Job
{
    public function __construct(public string $quantity) {}
}

$order = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): mixed => is_array($raw) ? array_map(static fn(mixed $value): mixed => is_string($value) ? trim($value) : $value, $raw) : $raw,
        validate: static fn(mixed $clean): array => is_array($clean) && is_numeric($clean['quantity'] ?? null)
            ? []
            : [new PreparationError(field: 'quantity', code: 'numeric', message: 'The quantity must be a <number>.')],
        transform: static fn(mixed $clean): mixed => is_array($clean) && is_numeric($clean['quantity'] ?? null) ? (int) $clean['quantity'] : 0,
        construct: static fn(mixed $ready): mixed => $ready,
    ),
    pipeline: new StatePipeline(stages: [Stage::data('double', static fn(int $quantity): int => $quantity * 2)]),
    retention: RetentionPolicy::disabled(),
);

// a console command: the definition closure declares its argument
$console = ConsoleServiceProvider::buildApplication('shop', '1.0.0')->add(new FlowCommand(
    name: 'orders:place',
    description: 'Places an order.',
    edge: new FlowEdge(
        flow: $order,
        decode: static fn(ConsoleCall $call): array => ['quantity' => $call->input->getArgument('quantity')],
        encode: FlowCommand::report(...),
    ),
    configure: static function (InputDefinition $definition): void {
        $definition->addArgument(new ArgumentDescriptor(name: 'quantity', description: 'How many.'));
    },
));

assert($console->run('orders:place', new ArrayInput(['quantity' => ' 21 ']), new BufferedOutput())->exitCode === ExitCode::Success);
$refused = $console->run('orders:place', new ArrayInput(['quantity' => 'many']), $output = new BufferedOutput());
assert($refused->exitCode === ExitCode::DataError);
assert(str_contains($output->fetch(), 'quantity: The quantity must be a <number>.')); // escaped: no style opened

// the handler of a queued job
$queue = new JobQueue(new MemoryDriver());
$queue->registerHandler(PlaceOrder::class, FlowJobHandler::forFlow(
    flow: $order,
    decode: static fn(QueueDelivery $delivery): array => ['quantity' => $delivery->job instanceof PlaceOrder ? $delivery->job->quantity : ''],
));

$queue->dispatch(new PlaceOrder(' 21 '));
assert($queue->processNext()?->success === true);

$queue->dispatch(new PlaceOrder('many'), new DispatchOptions(maxRetries: 5));
assert($queue->processNext()?->success === false);
assert($queue->processNext() === null);       // no retry was scheduled
assert($queue->status()->failed === 1);       // the job is in the dead-letter queue
```

A stage that refuses, with an exception that is the caller's fault, answers
the command: `FlowCommand` prints its message on the error output and exits
with the sysexits(3) code of its family, 66 for a `NotFound`, 75 for a
`Conflict`, 77 for a `PermissionDenied`, whatever the `ExitCodePolicy`
([ADR-027](../adr/ADR-027-a-refusal-is-an-answer-of-the-command.md)). The queue
receives the refusal as it was thrown, so an item that does not exist is not
tried again. What fails in a stage arrives at both as `StageFailedException`
(9343): the console's `Application` gives the exit code by its policy, and the
queue tries the job again
([ADR-026](../adr/ADR-026-a-refusal-keeps-its-family.md)). An encoder of your own that answers
something other than an `ExitCode` stops the command with
`NotAnExitCodeException` (9370); one that answers a job with anything but
`null` sends it to the dead-letter queue with `JobNotSettledException`
(9374), because the answer may be a rejection the queue would take for a
success ([ADR-025](../adr/ADR-025-a-job-the-encoder-does-not-settle.md)).

## Use the adapters for gRPC, GraphQL and WebSocket

`FlowService` serves edges as the methods of a kariricode/grpc service,
`FlowResolver` as the resolver of a kariricode/graphql field and
`FlowMessageHandler` as the handler of a kariricode/websocket endpoint
([ADR-023](../adr/ADR-023-the-protocol-edges.md)). A rejected run is
kariricode/contract's `ValidationResult`, so kariricode/exception's
`Failure::invalid($result)` is its failure, and each encoder answers it the
way its package encodes failures, with every field error:

```php
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Integration\GraphQL\FlowResolver;
use KaririCode\Framework\Integration\GraphQL\GraphQLCall;
use KaririCode\Framework\Integration\Grpc\FlowService;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Enum\StatusCode;

$order = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): mixed => $raw,
        validate: static fn(mixed $clean): array => is_array($clean) && is_int($clean['quantity'] ?? null)
            ? []
            : [new PreparationError(field: 'quantity', code: 'integer', message: 'The quantity must be an integer.')],
        transform: static fn(mixed $clean): mixed => is_array($clean) && is_int($clean['quantity'] ?? null) ? $clean['quantity'] : 0,
        construct: static fn(mixed $ready): mixed => $ready,
    ),
    pipeline: new StatePipeline(stages: [Stage::data('double', static fn(int $quantity): int => $quantity * 2)]),
    retention: RetentionPolicy::disabled(),
);

// a gRPC method: OK with the reply you encode, INVALID_ARGUMENT with a violation per error
$orders = new FlowService('shop.Orders', ['Place' => new FlowEdge(
    flow: $order,
    decode: static fn(GrpcRequest $request): mixed => json_decode($request->message, true),
    encode: FlowService::reply(static fn(FlowResult $result): string => json_encode(['quantity' => $result->run?->state->data], JSON_THROW_ON_ERROR)),
)]);

assert($orders->handle('Place', new GrpcRequest('shop.Orders', 'Place', '{"quantity":21}'))->message === '{"quantity":42}');
$refused = $orders->handle('Place', new GrpcRequest('shop.Orders', 'Place', '{"quantity":"many"}'));
assert($refused->status->code === StatusCode::InvalidArgument && $refused->status->details[0]['field'] === 'quantity');
assert($orders->handle('Cancel', new GrpcRequest('shop.Orders', 'Cancel'))->status->code === StatusCode::Unimplemented);

// a GraphQL field: the value you shape, or the field's error with the violations in its extensions
$schema = new Schema(
    query: new ObjectType('Query', [new FieldDefinition('ping', 'String', resolver: static fn(): string => 'pong')]),
    mutation: new ObjectType('Mutation', [new FieldDefinition('place', 'Int', [new Argument('quantity', 'Int')], resolver: new FlowResolver(new FlowEdge(
        flow: $order,
        decode: static fn(GraphQLCall $call): array => $call->arguments,
        encode: FlowResolver::data(static fn(FlowResult $result): mixed => $result->run?->state->data),
    )))]),
);

$placed = (new Executor($schema))->execute(new Operation(OperationType::Mutation, [new Field('place', ['quantity' => 21])]))->toResponse();
assert($placed === ['data' => ['place' => 42]]);
$rejected = (new Executor($schema))->execute(new Operation(OperationType::Mutation, [new Field('place', [])]))->toResponse();
assert($rejected['errors'][0]['extensions']['errors'][0]['field'] === 'quantity'); // and data.place is null
```

`FlowMessageHandler` works the same way for WebSocket: hand it to the
server, and `FlowMessageHandler::reply()` sends the message you build for a
completed run, or `{"error": {"code", "message", "errors"}}` for a rejected
one. The other two protocols need no adapter. `FlowHandler` already serves
HTTP, and its encoder answers a rejection with kariricode/http's problem
details:

```php
// illustrative — needs kariricode/http's ProblemDetails and kariricode/sse, wired by the application
$encode = static fn(FlowResult $result): ResponseInterface => $result->isRejected()
    ? $problems->encode(Failure::invalid($result), $correlationId)   // RFC 9457, with an errors member
    : $responses->json($result->run?->state->data);

// on SSE, a flow serves each event, and a rejected one becomes an error event
$emitter->emit($result->isRejected() ? SseEvent::failure(Failure::invalid($result)) : SseEvent::message($payload));
```

## Export each run

`observe`, on `FlowEdge` and on `FlowHandler`, receives the `FlowResult` and
the request once per call, after the flow and before the encoder: the place
to hand the measurements of the run to your telemetry, synchronously (ARFA
1.3 §10).

```php
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;

$double = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): mixed => $raw,
        validate: static fn(mixed $clean): array => is_int($clean) ? [] : [new PreparationError(field: 'quantity', code: 'integer', message: 'The quantity must be an integer.')],
        transform: static fn(mixed $clean): mixed => $clean,
        construct: static fn(mixed $ready): mixed => $ready,
    ),
    pipeline: new StatePipeline(stages: [Stage::data('double', static fn(int $quantity): int => $quantity * 2)]),
    retention: RetentionPolicy::disabled(),
);
$durations = new ArrayObject();
$observed = new FlowEdge(
    flow: $double,
    decode: static fn(mixed $input): mixed => $input,
    encode: static fn(FlowResult $result): bool => !$result->isRejected(),
    observe: static function (FlowResult $result) use ($durations): void {
        $durations[] = $result->run?->durationMs() ?? 0.0; // to your metrics sink
    },
);

assert($observed->handle(3) === true);
assert($observed->handle('x') === false);
assert(count($durations) === 2);
```

A rejected input is observed too, with no run. The export runs inside the
request, so a slow sink slows the answer; on an event loop, `handleAsync()`
runs `observe` once the result settles, still before the encoder.

A flow that throws has no `FlowResult`, so `observe` does not run. Pass
`observeFailure` to hear of it: it receives the exception and the request,
and the edge then rethrows the exception unchanged
([ADR-024](../adr/ADR-024-a-run-that-throws-is-observed.md)).

With kariricode/observability installed, `FlowTelemetry` is that observer
for you. It records each run under the name you give the flow: `flow.runs`
by outcome, `flow.preparation.errors` by the code of each error of a
rejected input, and the durations of a completed run and of each of its
stages. Its `failed()` is the `observeFailure`: it counts a run that threw,
with the class of the exception. Its labels never hold the input or an error's field, which could
be unbounded:

```php
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\Tracer;

$double = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): mixed => $raw,
        validate: static fn(mixed $clean): array => is_int($clean) ? [] : [new PreparationError(field: 'quantity', code: 'integer', message: 'The quantity must be an integer.')],
        transform: static fn(mixed $clean): mixed => $clean,
        construct: static fn(mixed $ready): mixed => $ready,
    ),
    pipeline: new StatePipeline(stages: [Stage::data('double', static fn(int $quantity): int => $quantity * 2)]),
    retention: RetentionPolicy::disabled(),
);
$metrics = new MetricRegistry();
$telemetry = new FlowTelemetry(new ObservabilityFacade(new StructuredLogger(), $metrics, new Tracer()), 'orders.double');
$observed = new FlowEdge(
    flow: $double,
    decode: static fn(mixed $input): mixed => $input,
    encode: static fn(FlowResult $result): bool => !$result->isRejected(),
    observe: $telemetry(...),
    observeFailure: $telemetry->failed(...),
);

$observed->handle(3);
$observed->handle('x');
$counters = $metrics->collect()->counters;

assert($counters['flow.runs{flow=orders.double,outcome=completed}']->value() === 1.0);
assert($counters['flow.preparation.errors{code=integer,flow=orders.double}']->value() === 1.0);
assert(isset($metrics->collect()->histograms['flow.stage.duration_ms{flow=orders.double,outcome=succeeded,stage=double}']));
```

`BootTelemetry` does the same for a `BootReport`:
`(new BootTelemetry($observability))($application->boot())` records the
duration of the boot and the number of providers, labelled with the
environment.

## Serve it on an event loop

On a server that runs an event loop, `handleAsync()` serves the same edge on
promises, by ARFA's Algorithm 2
([ADR-018](../adr/ADR-018-the-asynchronous-pipeline.md)): it decodes at
once, returns a promise before the first stage runs, and fulfills with what
`encode` answers. A stage that waits on I/O returns the promise of its
non-blocking driver, and the chain waits for it without blocking the other
requests on the loop. The promises come from a kariricode/contract
`PromiseFactory`, which kariricode/async implements:

```php
// illustrative: needs kariricode/async, which this package does not install, and a catalog client that returns promises
use KaririCode\Async\Core\PromiseFactory;
use KaririCode\Contract\Async\Promise;
use KaririCode\EventLoop\LoopFactory;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\State\PayloadState;

// a stage that waits on I/O: the promise of a non-blocking client, adopted by the chain
$price = Stage::state('price', static fn(PayloadState $state): Promise => $catalog->priceOf($state->data)->then(
    static fn(int $price): PayloadState => $state->transform(static fn(int $quantity): int => $quantity * $price),
));

// the command-line edge built above, served on the loop
$loop = LoopFactory::create();
$promises = new PromiseFactory($loop);

$cli->handleAsync(['order', ' 21 '], $promises)->then(
    static fn(array $answer): mixed => print $answer['stdout'] . "\n",
    static fn(\Throwable $error): mixed => print $error->getMessage() . "\n", // what handle() would throw
);
$loop->run();
```

`handleAsync()` never throws: a decoder, a stage or an observer that fails
rejects the promise, so attach a rejection handler to it. A stage that
calls a blocking function stalls every request on the loop; the package
cannot detect it yet (ADR-017, step 3).

## Related

- [Run input through the ARFA flow](run-input-through-the-arfa-flow.md): the
  state, the pipeline, the gateway and the rules a flow is made of.
- [ADR-016](../adr/ADR-016-flows-on-every-protocol.md): why one edge serves
  every protocol, and why there is no flow port in kariricode/contract.
- [ADR-018](../adr/ADR-018-the-asynchronous-pipeline.md): the pipeline on
  kariricode/contract's promise port, and what it measures.
- kariricode/console's ADR-018: the console normalizer.
- [ADR-022](../adr/ADR-022-the-integration-adapters.md): the adapters for
  the console, the queue and observability, and why a rejected job is
  never retried.
- [ADR-023](../adr/ADR-023-the-protocol-edges.md): the adapters for gRPC,
  GraphQL and WebSocket, and a rejected run as the ecosystem's `Failure`.
