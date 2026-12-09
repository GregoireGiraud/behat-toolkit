<?php

declare(strict_types=1);

use Behat\Behat\Tester\Exception\PendingException;
use Behat\Gherkin\Node\PyStringNode;
use FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle;
use GGiraud\BehatMcp\McpContext;
use GGiraud\BehatScenario\ScenarioVariables;
use GGiraud\BehatSymfony\AuthenticationContext;
use GGiraud\BehatSymfony\BehatSymfonyTestingBundle;
use GGiraud\BehatSymfony\KernelHttpClient;
use GGiraud\BehatSymfony\RestContext;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Imbo\BehatApiExtension\ArrayContainsComparator;
use Imbo\BehatApiExtension\Exception\AssertionFailedException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class KernelIntegrationTest extends TestCase
{
    public function testProblemDetailsCanCheckInstanceAndExtensions(): void
    {
        $rest = new RestContext(new KernelHttpClient(new TestingKernel('test', true)));
        $rest->initializeClient([
            'base_uri' => 'http://localhost',
            'handler' => static fn (): FulfilledPromise => new FulfilledPromise(new Response(
                409,
                ['Content-Type' => 'application/problem+json; charset=UTF-8'],
                '{"type":"/errors/conflict","instance":"/requests/42","code":"already-exists","detail":"Conflict."}',
            )),
        ]);
        $rest->setArrayContainsComparator(new ArrayContainsComparator());
        $rest->requestPath('/conflict');

        $rest->assertProblem(409, '/errors/conflict');
        $rest->assertProblem(409, '/errors/conflict', new PyStringNode([
            '{"instance":"/requests/42","code":"already-exists","detail":"Conflict."}',
        ], 0));

        $this->expectException(AssertionFailedException::class);
        $rest->assertProblem(409, '/errors/other');
    }

    public function testUnexpectedRestStatusReportsTheRequestAndViolations(): void
    {
        $rest = new RestContext(new KernelHttpClient(new TestingKernel('test', true)));
        $rest->initializeClient([
            'base_uri' => 'http://localhost',
            'handler' => static fn (): FulfilledPromise => new FulfilledPromise(new Response(
                422,
                body: '{"violations":[{"propertyPath":"title","message":"Required."}]}',
            )),
        ]);
        $rest->requestPath('/pieces', 'POST');

        $this->expectException(AssertionFailedException::class);
        $this->expectExceptionMessage('Expected response code 201, got 422. Request: POST /pieces. Response: {"violations":[{"propertyPath":"title","message":"Required."}]}');
        $rest->assertResponseCodeIs(201);
    }

    public function testTheBundleProvidesRestWithoutAnMcpEndpoint(): void
    {
        $kernel = new TestingKernel('test', true);
        try {
            $kernel->boot();
            $container = $kernel->getContainer();
            self::assertTrue($container->has(RestContext::class));
            self::assertFalse($container->has(McpContext::class));
        } finally {
            $kernel->shutdown();
            new Filesystem()->remove($kernel->getCacheDir());
        }
    }

    public function testImboAndPsr18RunAgainstTheSameKernel(): void
    {
        $kernel = new TestingKernel('test', true);
        try {
            $http = new KernelHttpClient($kernel);
            $auth = new AuthenticationContext($http);
            $auth->authenticate('tester@example.test');

            $rest = new RestContext($http);
            $rest->initializeClient(['base_uri' => 'http://localhost']);
            $rest->setArrayContainsComparator(new ArrayContainsComparator());
            $rest->requestPath('/auth', 'POST');
            self::assertTrue($rest->assertResponseCodeIs(201));
            self::assertTrue($rest->assertResponseBodyContainsJson(new PyStringNode(['{"email":"tester@example.test"}'], 0)));

            $response = $http->sendRequest(new Request('GET', 'http://localhost/events'));
            self::assertSame('fixture', $response->getHeaderLine('Mcp-Session-Id'));
            self::assertSame("data: fixture\n\n", (string) $response->getBody());

            $auth->unauthenticate();
            $response = $http->sendRequest(new Request('POST', 'http://localhost/auth'));
            self::assertSame('{"email":null,"authorization":null}', (string) $response->getBody());
        } finally {
            $kernel->shutdown();
            new Filesystem()->remove($kernel->getCacheDir());
        }
    }

    public function testMultipartUsesBrowserKitUploadsAndCleansTheTemporaryFile(): void
    {
        $kernel = new TestingKernel('test', true);
        $source = tempnam(sys_get_temp_dir(), 'behat-source-');
        self::assertIsString($source);
        self::assertNotFalse(file_put_contents($source, 'test score'));

        try {
            $http = new KernelHttpClient($kernel);
            $http->authenticateAs(null);
            $rest = new RestContext($http);
            $rest->initializeClient(['base_uri' => 'http://localhost']);
            $rest->setArrayContainsComparator(new ArrayContainsComparator());
            $rest->configureRequestOptions(static function (array $options): array {
                $options['form_params']['form[tags][]'] = 'score';

                return $options;
            });
            $rest->addMultipartFileToRequest($source, 'upload[scores][]');
            $rest->requestPath('/upload', 'POST');
            self::assertTrue($rest->assertResponseCodeIs(422));
            self::assertTrue($rest->assertResponseBodyContainsJson(new PyStringNode([
                '{"filename":"'.basename($source).'","content":"test score","tag":"score"}',
            ], 0)));

            $values = new ScenarioVariables();
            $rest = new RestContext($http, $values);
            $rest->initializeClient(['base_uri' => 'http://localhost']);
            $rest->addMultipartFileToRequest($source, 'upload[scores][]');
            $rest->requestPath('/upload', 'POST');
            $rest->saveResponseProperty('temporaryPath', 'upload');
            $path = $values->get('upload');
            self::assertIsString($path);
            self::assertFileDoesNotExist($path);
        } finally {
            $kernel->shutdown();
            new Filesystem()->remove($kernel->getCacheDir());
            unlink($source);
        }
    }

    public function testAuthenticationSelectionAndGuzzleBasicAuth(): void
    {
        $kernel = new TestingKernel('test', true);
        $http = new KernelHttpClient($kernel, requireAuthenticationSelection: true);
        $rest = new RestContext($http);
        $rest->initializeClient(['base_uri' => 'http://localhost']);
        $rest->setArrayContainsComparator(new ArrayContainsComparator());
        try {
            try {
                $rest->requestPath('/auth', 'POST');
                self::fail('An explicit actor or native authentication is required.');
            } catch (PendingException $exception) {
                self::assertSame('You forgot to log in.', $exception->getMessage());
            }

            $rest->configureRequestOptions(static fn (array $options): array => ['auth' => ['native', 'secret']]);
            $rest->requestPath('/auth', 'POST');
            self::assertTrue($rest->assertResponseBodyContainsJson(new PyStringNode([
                '{"email":null,"authorization":"Basic '.base64_encode('native:secret').'"}',
            ], 0)));

            $http->authenticateAs('tester@example.test');
            $response = $http->sendRequest(new Request('POST', 'http://localhost/auth', [
                'Authorization' => 'Bearer fixture',
                'X-Email' => 'ignored@example.test',
            ]));
            self::assertSame('{"email":null,"authorization":"Bearer fixture"}', (string) $response->getBody());
        } finally {
            $kernel->shutdown();
            new Filesystem()->remove($kernel->getCacheDir());
        }
    }

    public function testExplicitHandlerAndConfigurableContentType(): void
    {
        $kernel = new TestingKernel('test', true);
        $http = new KernelHttpClient($kernel);
        $values = new ScenarioVariables();
        $rest = new RestContext($http, $values, 'application/ld+json', 'application/merge-patch+json');
        $rest->initializeClient([
            'base_uri' => 'http://localhost',
            'handler' => static fn (RequestInterface $request): FulfilledPromise => new FulfilledPromise(
                new Response(200, body: json_encode([
                    'path' => $request->getUri()->getPath(),
                    'query' => $request->getUri()->getQuery(),
                    'contentType' => $request->getHeaderLine('Content-Type'),
                    'body' => (string) $request->getBody(),
                ], \JSON_THROW_ON_ERROR)),
            ),
        ]);
        $rest->setArrayContainsComparator(new ArrayContainsComparator());
        $values->set('path', 'with/slash');
        $values->set('ab', 'test');
        $values->set('value', false);
        $rest->setRequestHeader('Authorization', 'Bearer fixture');
        $rest->setRequestBody('{"flag":"%value%"}');
        $query = 'title=r%C3%A9p%C3%A9tition&school=%C3%A9cole%20de';
        $rest->requestPath('/%path%/%ab%face?'.$query, 'PATCH');
        self::assertTrue($rest->assertResponseBodyContainsJson(new PyStringNode([
            json_encode([
                'path' => '/with%2Fslash/testface',
                'query' => $query,
                'contentType' => 'application/merge-patch+json',
                'body' => '{"flag":false}',
            ], \JSON_THROW_ON_ERROR),
        ], 0)));
    }

    public function testUnknownPathVariableStartingWithHexDigitsIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown scenario value: dead');

        new ScenarioVariables()->expandPath('/%dead%');
    }
}

final class TestingKernel extends Kernel
{
    use MicroKernelTrait;

    /** @return iterable<BundleInterface> */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new FriendsOfBehatSymfonyExtensionBundle();
        yield new BehatSymfonyTestingBundle();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/behat-symfony-testing-'.getmypid();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['test' => true, 'secret' => 'test']);
        $services = $container->services();
        $services->set(TestingController::class, TestingController::class)->autowire()->tag('controller.service_arguments')->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('auth', '/auth')->controller([TestingController::class, 'authenticate']);
        $routes->add('upload', '/upload')->controller([TestingController::class, 'upload']);
        $routes->add('events', '/events')->controller([TestingController::class, 'events']);
    }
}

final readonly class TestingController
{
    public function authenticate(SymfonyRequest $request): JsonResponse
    {
        return new JsonResponse([
            'email' => $request->headers->get('X-Email'),
            'authorization' => $request->headers->get('Authorization'),
        ], 201);
    }

    public function upload(SymfonyRequest $request): JsonResponse
    {
        $upload = $request->files->all('upload')['scores'][0];
        $tags = $request->request->all('form')['tags'] ?? [];

        return new JsonResponse([
            'filename' => $upload->getClientOriginalName(),
            'content' => $upload->getContent(),
            'temporaryPath' => $upload->getPathname(),
            'tag' => $tags[0] ?? null,
        ], $tags ? 422 : 200);
    }

    public function events(): StreamedResponse
    {
        return new StreamedResponse(static function (): void {
            echo "data: fixture\n\n";
        }, 200, ['Content-Type' => 'text/event-stream', 'Mcp-Session-Id' => 'fixture']);
    }
}
