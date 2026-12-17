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
`RUN /<command name>`).

```php
// illustrative — a kariricode/console command whose encoder writes to the output it is given
public function execute(Input $input, Output $output): ExitCode
{
    return $this->order->handle([$input, $output]);
}
```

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
