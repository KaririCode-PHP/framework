# Run input through the ARFA flow

The kernel implements the Core level of ARFA 1.3: immutable state, a
synchronous pipeline, the DPO gateway and adaptive rules per run
([ADR-015](../adr/ADR-015-arfa-core.md)). This guide builds a sign-up flow
with them, from raw input to the state a pipeline produces, in four steps.
Every example runs as written.

```text
decoded input ─► Preparation: sanitize ─► validate ─► transform ─► construct the DPO
                     │ errors: FlowResult::$errors, no state is created
                     ▼
              PayloadState v1 ─► StatePipeline: stage ─► stage ─► … ─► PipelineRun
                                                                         │
                                 AdaptiveControl: rules on the run ◄─────┘
                                 └─► FlowResult::$next, the flow for the next input
```

The types are `@api` since 4.4.0: within 4.x they keep their names and
signatures (ADR-016). To serve a flow on a protocol other than HTTP, see
[Serve a flow on any protocol](serve-a-flow-on-any-protocol.md).

## 1. Keep data in a PayloadState

A state never changes. `transform()` returns the next version, with the
transition in the history; the hash of each version is the SHA-256 of the
serialized data, so the history forms a chain you can check.

```php
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;

$v1 = PayloadState::create(data: ['items' => [10, 20]], metadata: ['correlation_id' => 'req-42']);
$v2 = $v1->transform(static fn(array $order): array => [...$order, 'total' => 30]);
$v3 = $v2->transform(static fn(array $order): array => [...$order, 'total' => 27]); // a discount

assert($v1->version === 1 && $v2->version === 2 && $v3->version === 3);
assert(!isset($v1->data['total']));                       // the original is untouched
assert($v3->history[1]->inputHash === $v2->hash);         // each transition starts where the last ended
assert($v3->hasIntactHistory());

$v4 = $v3->revertTo(2);                                    // the data of version 2, as version 4
assert($v4 !== null && $v4->version === 4 && $v4->data['total'] === 30);

$bounded = PayloadState::create(data: 0, retention: RetentionPolicy::bounded(2));
for ($i = 0; $i < 5; ++$i) {
    $bounded = $bounded->transform(static fn(int $n): int => $n + 1);
}
assert($bounded->version === 6 && count($bounded->history) === 2); // memory stays bounded
```

Choose the retention policy for the data you carry: `full()` keeps the
whole audit trail, `bounded($last)` the most recent transitions,
`sampled($keep)` the ones a predicate accepts, and `disabled()` none.
Version 1 has no transition, so keep the first state to go back to it.
When the history holds personal data, drop it with `withoutHistory()` once
it is no longer needed.

### Seal personal data and fix the time

ARFA 1.3 §12.5 asks for the sensitive fields of a history to be encrypted.
`sealedWith()` gives a policy your own seal and unseal functions: the
history keeps every snapshot sealed, and `revertTo()` and
`hasIntactHistory()` open it again. Timestamps come from a PSR-20 clock;
pass one to make them exact in tests and replays.

```php
use KaririCode\Framework\Core\State\HistoryProtection;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;
use Psr\Clock\ClockInterface;

$key = sodium_crypto_secretbox_keygen(); // a key per customer lets you shred that customer's histories
$encrypt = static function (string $plain) use ($key): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

    return $nonce . sodium_crypto_secretbox($plain, $nonce, $key);
};
$decrypt = static function (string $sealed) use ($key): string {
    $nonce = substr($sealed, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plain = sodium_crypto_secretbox_open(substr($sealed, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
    assert(is_string($plain));

    return $plain;
};
$sealing = RetentionPolicy::full()->sealedWith(new HistoryProtection(
    seal: static fn(array $data): array => array_replace($data, ['email' => $encrypt($data['email'])]),
    unseal: static fn(array $data): array => array_replace($data, ['email' => $decrypt($data['email'])]),
));
$clock = new class implements ClockInterface {
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-12T10:00:00+00:00');
    }
};

$signUp = PayloadState::create(data: ['email' => 'ana@example.com', 'plan' => 'free'], retention: $sealing, clock: $clock);
$upgraded = $signUp->transform(static fn(array $data): array => array_replace($data, ['plan' => 'pro']));

assert($upgraded->history[0]->snapshot['email'] !== 'ana@example.com'); // kept encrypted
assert($upgraded->hasIntactHistory());                                    // opened to be checked
assert($upgraded->revertTo(2)?->data === ['email' => 'ana@example.com', 'plan' => 'pro']);
assert($upgraded->timestamp === 1_797_069_600_000_000_000);              // nanoseconds since the epoch
```

`unseal` must give back the bytes the data had: `array_replace()` keeps
the order of the keys, where `+` moves the replaced key to the front and
breaks the hash check. Without a clock, a state reads the system clock.

## 2. Run stages in a pipeline

A stage is a name and a closure. `Stage::data()` receives the data and
returns the next data; `Stage::state()` receives the whole state. The
strategy decides what a stage that throws does to the run.

```php
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Exception\StageFailedException;

$stages = [
    Stage::data('total', static fn(array $order): array => [...$order, 'total' => array_sum($order['items'])]),
    Stage::state('fraud-check', static fn(PayloadState $state): PayloadState => throw new RuntimeException('Service unavailable.')),
    Stage::data('tax', static fn(array $order): array => [...$order, 'tax' => intdiv($order['total'], 10)]),
];
$order = PayloadState::create(data: ['items' => [10, 20]]);

try {
    (new StatePipeline($stages))->run($order);                  // FailFast is the default
    assert(false, 'FailFast stops at the first failure');
} catch (StageFailedException $error) {
    assert($error->getCode() === 9343);
    assert($error->state?->errors[0]->stage === 'fraud-check');   // the state at the failure, with the error
}

$run = (new StatePipeline(stages: $stages, strategy: ErrorStrategy::Accumulate))->run($order);

assert($run->state->data['tax'] === 3);                        // the next stages ran
assert($run->state->errors[0]->message === 'Service unavailable.');
assert($run->stages[1]->outcome === StageOutcome::Failed);
assert($run->metric('processor.total.success') === 1.0);
assert($run->metric('pipeline.errors.count') === 1.0);
```

A stage also says no: there is not enough stock, the item does not exist, the
role does not allow it. Throw the exception of that family. The run stops with
it, and each protocol answers it by its family: 409, 404 or 403 on HTTP. A
queue sends the job to its dead letters at once, or tries it again for a family
that may pass later, such as `Conflict`.

```php
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;

final class SoldOut extends RuntimeException implements Conflict {}

$reserve = Stage::data('reserve', static fn(array $order): array => throw new SoldOut('Not enough units.'));

try {
    (new StatePipeline([$reserve]))->run(PayloadState::create(data: ['quantity' => 6]));
    assert(false, 'a refusal stops the run');
} catch (SoldOut $refusal) {
    assert(Failure::of($refusal)->category === Category::Conflict);   // 409
}
```

With `ErrorStrategy::Custom`, a handler returns an `ErrorAction` for each
error: `Continue` keeps it in the state, `Skip` leaves it out, `Halt`
stops the run. An `Error`, such as a `TypeError`, is a defect and always
reaches the caller.

## 3. Prepare the input into a DPO

`Preparation` runs the four phases in a fixed order and builds the DPO
only when validation found nothing. The phases are closures, so the rules
come from wherever they live; here they are plain code.

```php
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;

final readonly class SignUp
{
    public function __construct(public string $email, public string $name) {}
}

$preparation = new Preparation(
    sanitize: static fn(mixed $raw): array => array_map(static fn(mixed $value): string => trim((string) $value), (array) $raw),
    validate: static fn(mixed $clean): array => filter_var($clean['email'] ?? '', FILTER_VALIDATE_EMAIL) === false
        ? [new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.')]
        : [],
    transform: static fn(mixed $clean): array => [...$clean, 'email' => strtolower($clean['email'])],
    construct: static fn(mixed $ready): SignUp => new SignUp(email: $ready['email'], name: $ready['name']),
);

$prepared = $preparation->prepare(['email' => ' Ana@Example.COM ', 'name' => ' Ana ']);
assert($prepared->isValid() && $prepared->value instanceof SignUp);
assert($prepared->value->email === 'ana@example.com' && $prepared->value->name === 'Ana');

$rejected = $preparation->prepare(['email' => 'nope', 'name' => 'Ana']);
assert(!$rejected->isValid() && $rejected->value === null);
assert($rejected->errors[0]->field === 'email');
```

When using attributes, decode the request into a typed draft first. Reject
missing fields and wrong types before constructing it. Put the sanitizer
in the first phase so the validator and transformer receive the same
clean object. The validator's result implements the shared
`ValidationResult` contract. Preparation reads its errors directly.

```php
// illustrative: $draft declares Sanitize, Validate and Transform attributes
use KaririCode\Framework\Core\Preparation\Preparation;

$preparation = new Preparation(
    sanitize: static fn(object $raw): object => $sanitizer->sanitize($raw)->object,
    validate: static fn(object $clean) => $validator->validate($clean),
    transform: static fn(object $clean): object => $transformer->transform($clean)->object,
    construct: static fn(object $ready): SignUp => new SignUp(email: $ready->email, name: $ready->name),
);
$result = $preparation->prepare($draft);
```

Only the selected fields enter the command. When validation fails,
neither transformation nor construction runs. See the
[orders example](https://github.com/KaririCode-PHP/examples/tree/main/framework-orders)
for the real processors, a validation group and tests of the phase order.

## 4. Put it together in a Flow

A `Flow` is the preparation, the pipeline, the retention policy and,
optionally, adaptive control. `run()` returns a `FlowResult`; its `$next`
is the flow for the next input, reconfigured when a rule matched.

```php
use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\Comparison;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;

$welcomed = new ArrayObject();
$flow = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): array => array_map(static fn(mixed $value): string => trim((string) $value), (array) $raw),
        validate: static fn(mixed $clean): array => str_contains($clean['email'] ?? '', '@')
            ? []
            : [new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.')],
        transform: static fn(mixed $clean): array => $clean,
        construct: static fn(mixed $ready): array => $ready,
    ),
    pipeline: new StatePipeline([
        Stage::data('account', static fn(array $signUp): array => [...$signUp, 'id' => 7]),
        Stage::state('welcome-mail', static function (PayloadState $state) use ($welcomed): PayloadState {
            $welcomed->append($state->data['email']);

            return $state;
        }),
    ]),
    retention: RetentionPolicy::bounded(10),
    control: new AdaptiveControl([
        // When the mail stage fails, leave it out of the next runs and say so.
        new ThresholdRule(metric: 'processor.welcome-mail.failure', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::skipStage('welcome-mail')),
        new ThresholdRule(metric: 'processor.welcome-mail.failure', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::alert('The welcome mail is failing.')),
    ]),
);

$rejected = $flow->run(['email' => 'nope']);
assert($rejected->isRejected() && $rejected->run === null);          // no state was created

$result = $flow->run(['email' => 'ana@example.com'], ['correlation_id' => 'req-43']);
assert(!$result->isRejected());
assert($result->run?->state->data['id'] === 7);
assert($result->run->state->metadata === ['correlation_id' => 'req-43']);
assert($result->run->stages[1]->outcome === StageOutcome::Succeeded);
assert($result->actions === [] && $result->next === $flow);          // no rule matched
assert($welcomed->getArrayCopy() === ['ana@example.com']);
```

Decode the input before `run()` and encode the result after it with the
protocol you serve: a rejected input becomes a 422 response with
`FlowResult::$errors`, and a completed one the response built from
`FlowResult::$run->state`. Rules see one run at a time, the Core level;
rules over many requests need a worker runtime (level 3).

## Further reading

- [ADR-015: the kernel implements the ARFA 1.3 Core](../adr/ADR-015-arfa-core.md)
- [SPEC-001 §6 and §7.1 to §7.5](../spec/SPEC-001-framework.md): the
  types, their rules and their error codes
- [The cost of the ARFA core](../explanation/the-cost-of-the-arfa-core.md):
  what the state, its hash and its history cost, measured
- ARFA 1.3 §3.3 (the execution), §4 (state and pipeline), §5 (DPO) and §9
  (adaptive control), in [KaririCode-PHP/specification](https://github.com/KaririCode-PHP/specification/tree/main/arfa)
