<?php

namespace Iwink\GitLabWebhookBundle\Tests\EventSubscriber;

use Iwink\GitLabWebhookBundle\Event\Exception\InvalidWebhookRequestException;
use Iwink\GitLabWebhookBundle\Event\PipelineEvent;
use Iwink\GitLabWebhookBundle\EventSubscriber\GitLabWebhookSubscriber;
use Iwink\GitLabWebhookBundle\Tests\Fixtures\WebhookController;
use Iwink\GitLabWebhookBundle\Tests\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBag;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Unit tests for {@see GitLabWebhookSubscriber}.
 * @since 1.0.0
 */
class GitLabWebhookSubscriberTest extends TestCase {
	/**
	 * The event subscriber.
	 * @since 1.0.0
	 * @var GitLabWebhookSubscriber
	 */
	private GitLabWebhookSubscriber $subscriber;

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->subscriber = $this->createSubscriber('test');
	}

	/**
	 * Creates a subscriber with fixed container parameters.
	 * @since 2.0.0
	 * @param string $environment The environment.
	 * @return GitLabWebhookSubscriber The subscriber.
	 */
	private function createSubscriber(string $environment): GitLabWebhookSubscriber {
		$parameters = new ParameterBag([
			'gitlab.token' => 'secret',
			'gitlab.tokens' => ['first', 'second'],
			'gitlab.empty' => [],
			'gitlab.numeric_tokens' => [12345],
			'gitlab.nested_tokens' => [['secret']],
		]);

		return new GitLabWebhookSubscriber($environment, new ContainerBag(new Container($parameters)));
	}

	/**
	 * Creates a POST request with a GitLab payload.
	 * @since 2.0.0
	 * @param string $objectKind The payload's object kind.
	 * @param string $eventHeader The X-Gitlab-Event header.
	 * @param string|null $token The X-Gitlab-Token header, if any.
	 * @return Request The request.
	 */
	private function createWebhookRequest(string $objectKind, string $eventHeader, ?string $token = null): Request {
		$request = Request::create('/', 'POST', [], [], [], [], \json_encode(['object_kind' => $objectKind]));
		$request->headers->set('X-Gitlab-Event', [$eventHeader]);
		if (null !== $token) {
			$request->headers->set('X-Gitlab-Token', $token);
		}

		return $request;
	}

	/**
	 * Creates a {@see ControllerEvent} to pass to the event subscriber.
	 * @since 1.0.0
	 * @param callable $controller The controller.
	 * @param Request $request The request.
	 * @return ControllerEvent The event.
	 */
	private function createControllerEvent(callable $controller, Request $request): ControllerEvent {
		return new ControllerEvent(
			$this->createMock(HttpKernelInterface::class),
			$controller,
			$request,
			HttpKernelInterface::MAIN_REQUEST,
		);
	}

	/**
	 * Creates a {@see ControllerEvent} for an action of {@see WebhookController}.
	 * @since 2.0.0
	 * @param string $action The action.
	 * @param Request $request The request.
	 * @return ControllerEvent The event.
	 */
	private function createWebhookControllerEvent(string $action, Request $request): ControllerEvent {
		return $this->createControllerEvent([new WebhookController(), $action], $request);
	}

	/**
	 * Creates a {@see ControllerArgumentsEvent} to pass to the event subscriber.
	 * @since 1.0.0
	 * @return ControllerArgumentsEvent The event.
	 */
	private function createControllerArgumentsEvent(): ControllerArgumentsEvent {
		$request = Request::create('/');
		$request->attributes->set('_gitlab_event', new PipelineEvent([]));
		$request->attributes->set('_has_gitlab_event', true);

		return new ControllerArgumentsEvent(
			$this->createMock(HttpKernelInterface::class),
			static fn(): bool => true,
			[],
			$request,
			HttpKernelInterface::MAIN_REQUEST,
		);
	}

	/**
	 * Creates a {@see ExceptionEvent} to pass to the event subscriber.
	 * @since 1.0.0
	 * @param \Throwable $e The exception.
	 * @return ExceptionEvent The event.
	 */
	private function createExceptionEvent(\Throwable $e): ExceptionEvent {
		$request = Request::create('/');
		$request->attributes->set('_gitlab_event', new PipelineEvent([]));
		$request->attributes->set('_has_gitlab_event', true);

		return new ExceptionEvent(
			$this->createMock(HttpKernelInterface::class),
			$request,
			HttpKernelInterface::MAIN_REQUEST,
			$e,
		);
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with a closure as controller.
	 * @since 1.0.0
	 */
	public function testOnControllerClosure(): void {
		$request = Request::create('/');
		$event = $this->createControllerEvent(static fn(): bool => true, $request);

		$this->subscriber->onController($event);
		self::assertFalse($request->attributes->getBoolean('_has_gitlab_event'));
		self::assertFalse($request->attributes->has('_gitlab_event'));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} without attributes.
	 * @since 1.0.0
	 */
	public function testOnControllerNoAttribute(): void {
		$request = Request::create('/', 'GET');
		$event = $this->createWebhookControllerEvent('noAttribute', $request);

		$this->subscriber->onController($event);
		self::assertFalse($request->attributes->getBoolean('_has_gitlab_event'));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an invalid HTTP method.
	 * @since 1.0.0
	 */
	public function testOnControllerInvalidMethod(): void {
		$this->expectExceptionObject(new MethodNotAllowedHttpException(['POST']));

		$request = Request::create('/');
		$event = $this->createWebhookControllerEvent('attribute', $request);

		$this->subscriber->onController($event);
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an invalid payload.
	 * @since 1.0.0
	 */
	public function testOnControllerInvalidPayload(): void {
		$exception = new InvalidWebhookRequestException('Missing webhook header.');
		$this->expectExceptionObject(new BadRequestHttpException(
			$exception->getMessage(),
			$exception,
		));

		$request = Request::create('/', 'POST');
		$event = $this->createWebhookControllerEvent('attribute', $request);

		$this->subscriber->onController($event);
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an unsupported event.
	 * @since 1.0.0
	 */
	public function testOnControllerUnsupportedEvent(): void {
		$this->expectExceptionObject(new BadRequestHttpException('This webhook does not support the "job" event.'));

		$payload = ['object_kind' => 'build'];
		$request = Request::create('/', 'POST', [], [], [], [], \json_encode($payload));
		$request->headers->set('X-Gitlab-Event', ['Job Hook']);
		$event = $this->createWebhookControllerEvent('attribute', $request);

		$this->subscriber->onController($event);
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an unauthorized request.
	 * @since 1.1.0
	 */
	public function testOnControllerUnauthorized(): void {
		$this->expectExceptionObject(new UnauthorizedHttpException('GitLab secret token', 'Missing secret token.'));

		$payload = ['object_kind' => 'pipeline'];
		$request = Request::create('/', 'POST', [], [], [], [], \json_encode($payload));
		$request->headers->set('X-Gitlab-Event', ['Pipeline Hook']);
		$event = $this->createWebhookControllerEvent('attribute', $request);

		$this->subscriber->onController($event);
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an access denied request.
	 * @since 1.1.0
	 */
	public function testOnControllerAccessDenied(): void {
		$this->expectExceptionObject(new AccessDeniedHttpException('Invalid secret token.'));

		$payload = ['object_kind' => 'pipeline'];
		$request = Request::create('/', 'POST', [], [], [], [], \json_encode($payload));
		$request->headers->set('X-Gitlab-Event', ['Pipeline Hook']);
		$request->headers->set('X-Gitlab-Token', 'invalid');
		$event = $this->createWebhookControllerEvent('attribute', $request);

		$this->subscriber->onController($event);
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()}.
	 * @since 1.0.0
	 */
	public function testOnController(): void {
		$payload = ['object_kind' => 'pipeline'];
		$request = Request::create('/', 'POST', [], [], [], [], \json_encode($payload));
		$request->headers->set('X-Gitlab-Event', ['Pipeline Hook']);
		$request->headers->set('X-Gitlab-Token', 'token');
		$event = $this->createWebhookControllerEvent('attribute', $request);

		$this->subscriber->onController($event);
		self::assertEquals(new PipelineEvent($payload), $request->attributes->get('_gitlab_event'));
	}

	/**
	 * Data provider for {@see GitLabWebhookSubscriberTest::testOnControllerParameterTokens()}.
	 * @since 2.0.0
	 * @return mixed[][] The data set.
	 */
	public function parameterTokensDataProvider(): array {
		return [
			'String parameter' => ['secret', true],
			'Array parameter, first value' => ['first', true],
			'Array parameter, second value' => ['second', true],
			'Embedded parameter' => ['prefix-secret', true],
			'Unresolved reference' => ['%gitlab.token%', false],
		];
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with tokens from container parameters.
	 * @since 2.0.0
	 * @param string $token The token sent by GitLab.
	 * @param bool $accepted Whether the token is accepted.
	 * @dataProvider parameterTokensDataProvider The data provider.
	 */
	public function testOnControllerParameterTokens(string $token, bool $accepted): void {
		if (!$accepted) {
			$this->expectExceptionObject(new AccessDeniedHttpException('Invalid secret token.'));
		}

		$request = $this->createWebhookRequest('pipeline', 'Pipeline Hook', $token);
		$this->subscriber->onController($this->createWebhookControllerEvent('parameterTokens', $request));

		self::assertInstanceOf(PipelineEvent::class, $request->attributes->get('_gitlab_event'));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} when the configured tokens resolve to none.
	 * @since 2.0.0
	 */
	public function testOnControllerEmptyTokensDenies(): void {
		$this->expectExceptionObject(new AccessDeniedHttpException('Invalid secret token.'));

		$request = $this->createWebhookRequest('pipeline', 'Pipeline Hook', 'anything');
		$this->subscriber->onController($this->createWebhookControllerEvent('emptyTokens', $request));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an array parameter inside a token.
	 * @since 2.0.0
	 */
	public function testOnControllerEmbeddedArrayToken(): void {
		$message = 'Parameter "gitlab.tokens" in a webhook token must be a string or an integer.';
		$this->expectExceptionObject(new \LogicException($message));

		$request = $this->createWebhookRequest('pipeline', 'Pipeline Hook', 'anything');
		$this->subscriber->onController($this->createWebhookControllerEvent('embeddedArrayToken', $request));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with a token referencing an unknown parameter.
	 * @since 2.0.0
	 */
	public function testOnControllerUnknownParameterToken(): void {
		$this->expectExceptionObject(new \LogicException('Unknown parameter "gitlab.secret_tokn" in a webhook token.'));

		$request = $this->createWebhookRequest('pipeline', 'Pipeline Hook', '%gitlab.secret_tokn%');
		$this->subscriber->onController($this->createWebhookControllerEvent('unknownParameterToken', $request));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an array parameter containing an array.
	 * @since 2.0.0
	 */
	public function testOnControllerNestedArrayToken(): void {
		$message = 'Parameter "gitlab.nested_tokens" in a webhook token must be a string or an integer.';
		$this->expectExceptionObject(new \LogicException($message));

		$request = $this->createWebhookRequest('pipeline', 'Pipeline Hook', 'Array');
		$this->subscriber->onController($this->createWebhookControllerEvent('nestedArrayToken', $request));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with an array parameter of numbers.
	 * @since 2.0.0
	 */
	public function testOnControllerNumericArrayToken(): void {
		$request = $this->createWebhookRequest('pipeline', 'Pipeline Hook', '12345');
		$this->subscriber->onController($this->createWebhookControllerEvent('numericTokens', $request));

		self::assertInstanceOf(PipelineEvent::class, $request->attributes->get('_gitlab_event'));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onController()} with multiple attributes on one action.
	 * @since 2.0.0
	 */
	public function testOnControllerMultipleAttributes(): void {
		$request = $this->createWebhookRequest('push', 'Push Hook');
		$this->subscriber->onController($this->createWebhookControllerEvent('multiple', $request));

		self::assertTrue($request->attributes->getBoolean('_has_gitlab_event'));
		self::assertNotNull($request->attributes->get('_gitlab_event'));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onControllerArguments()}.
	 * @since 1.0.0
	 */
	public function testOnControllerArguments(): void {
		$event = $this->createControllerArgumentsEvent();
		$request = $event->getRequest();

		$this->subscriber->onControllerArguments($event);
		self::assertFalse($request->attributes->has('_gitlab_event'));
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onException()} without a webhook event.
	 * @since 1.0.0
	 */
	public function testOnExceptionNoWebhookEvent(): void {
		$event = $this->createExceptionEvent(new \Exception());
		$event->getRequest()->attributes->remove('_has_gitlab_event');

		$response = $event->getResponse();
		$this->subscriber->onException($event);
		self::assertSame($response, $event->getResponse());
	}

	/**
	 * Data provider for {@see GitLabWebhookSubscriber::onException()}.
	 * @since 1.0.0
	 * @return mixed[] The data set.
	 */
	public function onExceptionDataProvider(): array {
		return [
			'Common exception' => [
				new \Exception('Exception'),
				new JsonResponse(['status' => 500, 'message' => 'Exception'], 500),
			],
			'HTTP exception' => [
				new NotFoundHttpException('Not found'),
				new JsonResponse(['status' => 404, 'message' => 'Not found'], 404),
			],
			'HTTP exception in dev' => [
				$e = new BadRequestHttpException('Bad request'),
				new JsonResponse(['status' => 400, 'message' => 'Bad request', 'trace' => $e->getTrace()], 400),
				'dev',
			],
		];
	}

	/**
	 * Test case for {@see GitLabWebhookSubscriber::onException()} without a webhook event.
	 * @since 1.0.0
	 * @param \Throwable $exception The exception.
	 * @param Response $expected The response.
	 * @param string $environment The environment.
	 * @dataProvider onExceptionDataProvider The data provider.
	 */
	public function testOnException(\Throwable $exception, Response $expected, string $environment = 'test'): void {
		$event = $this->createExceptionEvent($exception);

		$subscriber = $this->createSubscriber($environment);
		$subscriber->onException($event);

		$actual = $event->getResponse();

		// Fix 'date' headers, these might differ
		foreach ([$expected, $actual] as $response) {
			$response->headers->set(
				'date',
				sprintf('%s GMT', (new \DateTime('2020-01-01 00:00:00'))->format('D, d M Y H:i:s')),
			);
		}

		self::assertEquals($expected, $actual);
	}
}
