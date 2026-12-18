<?php

declare(strict_types=1);

/*
 * Instruction lane framework-kernel (KaririCode Specification 4.8.1
 * §13.4, ADR-020): the work the HTTP kernel adds to each request an
 * application serves. Devkit passes the number of passes in $argv[1] and
 * counts the instructions of one steady pass. A pass sends 100 requests,
 * built before the passes, through an HttpKernel with five PSR-15
 * middleware, each adding a request attribute or a response header, and a
 * handler that answers with a JSON response.
 */

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Factory\HttpFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

require __DIR__ . '/../../vendor/autoload.php';

const LANE_REQUESTS = 100;

final readonly class LaneMiddleware implements MiddlewareInterface
{
    public function __construct(private string $name) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request->withAttribute($this->name, true))->withHeader('X-' . $this->name, '1');
    }
}

final readonly class LaneHandler implements RequestHandlerInterface
{
    public function __construct(private HttpFactory $psr17) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->psr17->createResponse(200)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->psr17->createStream('{"order":' . count($request->getAttributes()) . '}'));
    }
}

$psr17 = new HttpFactory();
$kernel = new HttpKernel(
    new LaneHandler($psr17),
    array_map(static fn(string $name): MiddlewareInterface => new LaneMiddleware($name), ['cors', 'auth', 'tenant', 'locale', 'audit']),
);
$requests = [];

for ($request = 0; $request < LANE_REQUESTS; ++$request) {
    $requests[] = $psr17->createServerRequest('GET', 'https://api.example.com/orders/' . $request);
}

$passes = max(1, (int) ($argv[1] ?? 1));
$headers = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    $headers = 0;

    foreach ($requests as $request) {
        $headers += count($kernel->handle($request)->getHeaders());
    }
}

if ($headers !== LANE_REQUESTS * 6) {
    fwrite(STDERR, "framework-kernel: a lane total is off\n");
    exit(1);
}
