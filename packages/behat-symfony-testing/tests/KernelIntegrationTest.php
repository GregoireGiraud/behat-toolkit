<?php

declare(strict_types=1);

use Behat\Behat\Tester\Exception\PendingException;
use Behat\Gherkin\Node\PyStringNode;
use Ggiraud\BehatScenario\ScenarioValues;
use Ggiraud\BehatSymfony\AuthenticationContext;
use Ggiraud\BehatSymfony\KernelHttpClient;
use Ggiraud\BehatSymfony\NotificationContext;
use Ggiraud\BehatSymfony\RecordingNotifier;
use Ggiraud\BehatSymfony\RestContext;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Imbo\BehatApiExtension\ArrayContainsComparator;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class KernelIntegrationTest extends TestCase
{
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
            $rest->requestPath('/notify', 'POST');
            self::assertTrue($rest->assertResponseCodeIs(201));
            self::assertTrue($rest->assertResponseBodyContainsJson(new PyStringNode(['{"email":"tester@example.test"}'], 0)));

            $notifier = $kernel->getContainer()->get(RecordingNotifier::class);
            self::assertInstanceOf(RecordingNotifier::class, $notifier);
            $notifications = new NotificationContext($notifier);
            $notifications->assertCount(1);
            $notifications->assertSubject('New request');

            $response = $http->sendRequest(new Request('GET', 'http://localhost/events'));
            self::assertSame('fixture', $response->getHeaderLine('Mcp-Session-Id'));
            self::assertSame("data: fixture\n\n", (string) $response->getBody());

            $auth->unauthenticate();
            $notifications->resetNotifications();
            $notifications->assertCount(0);
            $response = $http->sendRequest(new Request('POST', 'http://localhost/notify'));
            self::assertSame('{"email":null}', (string) $response->getBody());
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

            $values = new ScenarioValues();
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

    public function testMissingLoginIsPendingAndAnExplicitHandlerIsUsed(): void
    {
        $kernel = new TestingKernel('test', true);
        $http = new KernelHttpClient($kernel);
        $values = new ScenarioValues();
        $rest = new RestContext($http, $values);
        $rest->initializeClient([
            'base_uri' => 'http://localhost',
            'handler' => static fn (RequestInterface $request): FulfilledPromise => new FulfilledPromise(
                new Response(200, body: json_encode([
                    'path' => $request->getUri()->getPath(),
                    'contentType' => $request->getHeaderLine('Content-Type'),
                    'body' => (string) $request->getBody(),
                ], \JSON_THROW_ON_ERROR)),
            ),
        ]);
        $rest->setArrayContainsComparator(new ArrayContainsComparator());
        try {
            $rest->requestPath('/never', 'GET');
            self::fail('A REST request without an authentication choice should be pending.');
        } catch (PendingException $exception) {
            self::assertSame('You forgot to log in.', $exception->getMessage());
        }

        $values->set('path', 'with/slash');
        $values->set('value', false);
        $rest->setRequestHeader('Authorization', 'Bearer fixture');
        $rest->setRequestBody('{"flag":"%value%"}');
        $rest->requestPath('/%path%', 'PATCH');
        self::assertTrue($rest->assertResponseBodyContainsJson(new PyStringNode([
            '{"path":"/with%2Fslash","contentType":"application/merge-patch+json","body":"{\"flag\":false}"}',
        ], 0)));
    }
}

final class TestingKernel extends Kernel
{
    use MicroKernelTrait;

    /** @return iterable<FrameworkBundle> */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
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
        $services->set(RecordingNotifier::class)->public();
        $services->alias(NotifierInterface::class, RecordingNotifier::class);
        $services->set(TestingController::class, TestingController::class)->autowire()->tag('controller.service_arguments')->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('notify', '/notify')->controller([TestingController::class, 'notify']);
        $routes->add('upload', '/upload')->controller([TestingController::class, 'upload']);
        $routes->add('events', '/events')->controller([TestingController::class, 'events']);
    }
}

final readonly class TestingController
{
    public function __construct(private NotifierInterface $notifier)
    {
    }

    public function notify(SymfonyRequest $request): JsonResponse
    {
        $this->notifier->send(new Notification('New request'));

        return new JsonResponse(['email' => $request->headers->get('X-Email')], 201);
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
