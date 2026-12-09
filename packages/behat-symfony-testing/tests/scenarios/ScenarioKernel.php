<?php

declare(strict_types=1);

use Behat\Behat\Context\Context;
use Behat\Behat\Tester\Exception\PendingException;
use Behat\Step\Then;
use DAMA\DoctrineTestBundle\DAMADoctrineTestBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\DBAL\Connection;
use FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle;
use GGiraud\BehatScenario\ScenarioVariables;
use GGiraud\BehatSymfony\BehatSymfonyTestingBundle;
use GGiraud\BehatSymfony\KernelHttpClient;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class ScenarioKernel extends Kernel
{
    use MicroKernelTrait;

    /** @return iterable<BundleInterface> */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new FriendsOfBehatSymfonyExtensionBundle();
        yield new BehatSymfonyTestingBundle();
        yield new DoctrineBundle();
        yield new DAMADoctrineTestBundle();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->getTestDirectory().'/cache';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['test' => true, 'secret' => 'scenario-test']);
        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->getTestDirectory().'/markers.sqlite'],
        ]);
        $container->extension('dama_doctrine_test', ['enable_static_connection' => true]);
        $container->extension('behat_symfony_testing', ['mcp_endpoint' => 'http://localhost/test-mcp']);

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        $services->set(ScenarioAssertionsContext::class, ScenarioAssertionsContext::class);
        $services->set(MarkerController::class, MarkerController::class)->tag('controller.service_arguments')->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('create_marker', '/markers')->methods(['POST'])->controller([MarkerController::class, 'create']);
        $routes->add('get_marker', '/markers/{id}')->methods(['GET'])->controller([MarkerController::class, 'read']);
        $routes->add('list_markers', '/markers')->methods(['GET'])->controller([MarkerController::class, 'list']);
        $routes->add('inspect', '/inspect')->methods(['PATCH'])->controller([MarkerController::class, 'inspect']);
        $routes->add('mcp', '/test-mcp')->methods(['POST'])->controller([MarkerController::class, 'mcp']);
    }

    private function getTestDirectory(): string
    {
        return getenv('BEHAT_LIFECYCLE_DIRECTORY') ?: throw new RuntimeException('Missing lifecycle test directory.');
    }
}

final readonly class MarkerController
{
    public function __construct(private Connection $database)
    {
    }

    public function create(Request $request): JsonResponse
    {
        return new JsonResponse($this->insert((string) $request->toArray()['label']) + [
            'actor' => $request->headers->get('X-Email'),
            'contentType' => $request->headers->get('Content-Type'),
        ], 201);
    }

    public function read(int $id): JsonResponse
    {
        $marker = $this->find($id);

        return new JsonResponse($marker, $marker ? 200 : 404);
    }

    public function list(): JsonResponse
    {
        return new JsonResponse($this->database->fetchAllAssociative('SELECT id, label FROM markers ORDER BY id'));
    }

    public function inspect(Request $request): JsonResponse
    {
        return new JsonResponse(['contentType' => $request->headers->get('Content-Type')]);
    }

    public function mcp(Request $request): JsonResponse
    {
        $message = $request->toArray();
        $version = $message['params']['_meta']['io.modelcontextprotocol/protocolVersion'] ?? null;
        if ('2026-07-28' !== $version || $version !== $request->headers->get('MCP-Protocol-Version')
            || 'tools/call' !== $message['method'] || $message['method'] !== $request->headers->get('Mcp-Method')
            || $message['params']['name'] !== $request->headers->get('Mcp-Name')) {
            return new JsonResponse(['error' => 'Invalid MCP request'], 400);
        }

        $arguments = $message['params']['arguments'];
        $payload = match ($message['params']['name']) {
            'write_marker' => $this->insert($arguments['label']),
            'read_marker' => $this->find($arguments['id']),
            'count_markers' => ['count' => (int) $this->database->fetchOne('SELECT COUNT(*) FROM markers')],
        };

        return new JsonResponse(['jsonrpc' => '2.0', 'id' => $message['id'], 'result' => [
            'resultType' => 'complete', 'isError' => false, 'content' => [],
            'structuredContent' => $payload + ['actor' => $request->headers->get('X-Email')],
        ]]);
    }

    /** @return array{id: int, label: string} */
    private function insert(string $label): array
    {
        $this->database->insert('markers', ['label' => $label]);

        return ['id' => (int) $this->database->lastInsertId(), 'label' => $label];
    }

    /** @return array<string, mixed> */
    private function find(int $id): array
    {
        return $this->database->fetchAssociative('SELECT id, label FROM markers WHERE id = ?', [$id]) ?: [];
    }
}

final readonly class ScenarioAssertionsContext implements Context
{
    public function __construct(
        private ScenarioVariables $variables,
        private KernelHttpClient $http,
    ) {
    }

    #[Then('the kernel transport should require selecting an actor')]
    public function assertNoActorSelected(): void
    {
        try {
            $this->http->sendRequest(new PsrRequest('GET', 'http://localhost/markers'));
        } catch (PendingException) {
            return;
        }

        throw new RuntimeException('An actor was carried over or the explicit authentication requirement is disabled.');
    }

    #[Then('the scenario variable :name should be unknown')]
    public function assertUnknown(string $name): void
    {
        try {
            $this->variables->get($name);
        } catch (InvalidArgumentException) {
            return;
        }

        throw new RuntimeException('A scenario variable leaked: '.$name);
    }
}
