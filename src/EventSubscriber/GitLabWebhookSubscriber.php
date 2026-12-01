<?php

namespace Iwink\GitLabWebhookBundle\EventSubscriber;

use Iwink\GitLabWebhookBundle\Attribute\Webhook;
use Iwink\GitLabWebhookBundle\Event\Exception\InvalidWebhookRequestException;
use Iwink\GitLabWebhookBundle\Event\WebhookEvent;
use Iwink\GitLabWebhookBundle\Event\WebhookEventFactory;
use Iwink\GitLabWebhookBundle\Event\WebhookEventResolver;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Event subscriber to inject {@see WebhookEvent} instances on controller actions.
 * @since 1.0.0
 */
class GitLabWebhookSubscriber implements EventSubscriberInterface {
	/**
	 * Matches a `%parameter%` reference in a token.
	 * @since 2.0.0
	 * @var string
	 */
	private const PARAMETER_PATTERN = '/%([^%]+)%/';

	/**
	 * Matches a token that consists of a single `%parameter%` reference.
	 * @since 2.0.0
	 * @var string
	 */
	private const SINGLE_PARAMETER_PATTERN = '/^%([^%]+)%$/';

	/**
	 * Application environment.
	 * @since 1.0.0
	 * @var string
	 */
	private string $environment;

	/**
	 * Container parameters, used to resolve `%parameter%` references in tokens.
	 * @since 2.0.0
	 * @var ContainerBagInterface
	 */
	private ContainerBagInterface $parameters;

	/**
	 * Creates a new event subscriber.
	 * @since 1.0.0
	 * @param string $environment Application environment.
	 * @param ContainerBagInterface $parameters Container parameters.
	 */
	public function __construct(string $environment, ContainerBagInterface $parameters) {
		$this->environment = $environment;
		$this->parameters = $parameters;
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 * @codeCoverageIgnore
	 */
	public static function getSubscribedEvents(): array {
		return [
			ControllerEvent::class => ['onController'],
			ControllerArgumentsEvent::class => ['onControllerArguments'],
			ExceptionEvent::class => ['onException'],
		];
	}

	/**
	 * Resolves a {@see WebhookEvent} from the {@see Request} if the controller has a {@see Webhook} attribute.
	 * @since 1.0.0
	 * @param ControllerEvent $event The event.
	 */
	public function onController(ControllerEvent $event): void {
		$tokensByEvent = $this->getTokensByEvent($event);
		$attributes = $event->getRequest()->attributes;

		$attributes->set('_has_gitlab_event', [] !== $tokensByEvent);
		if ([] === $tokensByEvent) {
			return;
		}

		try {
			$attributes->set('_gitlab_event', $this->createWebhookEvent($event->getRequest(), $tokensByEvent));
		} catch (InvalidWebhookRequestException $e) {
			throw new BadRequestHttpException($e->getMessage(), $e);
		}
	}

	/**
	 * Returns the configured tokens per event type; tokens of repeated attributes for one event are merged.
	 * @since 2.0.0
	 * @param ControllerEvent $event The event.
	 * @return array<string, string[]> The unresolved tokens, keyed by event type.
	 */
	private function getTokensByEvent(ControllerEvent $event): array {
		$tokensByEvent = [];
		foreach ($event->getAttributes()[Webhook::class] ?? [] as $webhook) {
			$tokens = $tokensByEvent[$webhook->getEvent()] ?? [];
			$tokensByEvent[$webhook->getEvent()] = array_merge($tokens, $webhook->getTokens());
		}

		return $tokensByEvent;
	}

	/**
	 * Replaces `%parameter%` references in tokens by their container parameter.
	 * @since 2.0.0
	 * @param string[] $tokens The tokens.
	 * @return string[] The resolved tokens.
	 */
	private function resolveTokens(array $tokens): array {
		$resolved = [];
		foreach ($tokens as $token) {
			$resolved = array_merge($resolved, $this->resolveToken($token));
		}

		return $resolved;
	}

	/**
	 * Resolves a single token; a token that is exactly an array parameter yields all its values.
	 * @since 2.0.0
	 * @param string $token The token.
	 * @return string[] The resolved tokens.
	 */
	private function resolveToken(string $token): array {
		$isSingleParameter = 1 === preg_match(self::SINGLE_PARAMETER_PATTERN, $token, $matches);
		if ($isSingleParameter && $this->parameters->has($matches[1])) {
			$value = $this->parameters->get($matches[1]);
			if (is_array($value)) {
				return array_map(fn($item): string => $this->toToken($matches[1], $item), array_values($value));
			}
		}

		$resolver = fn(array $match): string => $this->resolveParameter($match);

		return [preg_replace_callback(self::PARAMETER_PATTERN, $resolver, $token)];
	}

	/**
	 * Returns the value of a matched `%parameter%` reference.
	 * @since 2.0.0
	 * @param string[] $match The regex match: the full reference and the parameter name.
	 * @return string The value.
	 * @throws \LogicException If the parameter is unknown, or not a string or an integer.
	 */
	private function resolveParameter(array $match): string {
		$name = $match[1];
		if (!$this->parameters->has($name)) {
			throw new \LogicException(sprintf('Unknown parameter "%s" in a webhook token.', $name));
		}

		return $this->toToken($name, $this->parameters->get($name));
	}

	/**
	 * Converts a parameter value to a token; only strings and integers are valid tokens.
	 * @since 2.0.0
	 * @param string $name The parameter name.
	 * @param mixed $value The parameter value.
	 * @return string The token.
	 * @throws \LogicException If the value isn't a string or an integer.
	 */
	private function toToken(string $name, $value): string {
		if (!is_string($value) && !is_int($value)) {
			$message = sprintf('Parameter "%s" in a webhook token must be a string or an integer.', $name);
			throw new \LogicException($message);
		}

		return (string) $value;
	}

	/**
	 * Creates the {@see WebhookEvent} from the request and validates its type and token.
	 * @since 2.0.0
	 * @param Request $request The request.
	 * @param array<string, string[]> $tokensByEvent The allowed tokens, keyed by event type.
	 * @return WebhookEvent The event.
	 * @throws InvalidWebhookRequestException If the request isn't a valid webhook request.
	 */
	private function createWebhookEvent(Request $request, array $tokensByEvent): WebhookEvent {
		if ('POST' !== $request->getMethod()) {
			throw new MethodNotAllowedHttpException(['POST']);
		}

		$webhookEvent = WebhookEventFactory::createFromRequest($request);
		$type = WebhookEventResolver::resolveTypeByClass(get_class($webhookEvent));
		if (!array_key_exists($type, $tokensByEvent)) {
			throw new BadRequestHttpException(sprintf('This webhook does not support the "%s" event.', $type));
		}

		$this->validateToken($request->headers->get('X-Gitlab-Token'), $tokensByEvent[$type]);

		return $webhookEvent;
	}

	/**
	 * Validates the request's secret token if tokens are configured; tokens resolving to none deny all.
	 * @since 2.0.0
	 * @param string|null $token The token from the request.
	 * @param string[] $configuredTokens The configured, unresolved tokens.
	 */
	private function validateToken(?string $token, array $configuredTokens): void {
		if ([] === $configuredTokens) {
			return;
		}

		if (null === $token || '' === $token) {
			throw new UnauthorizedHttpException('GitLab secret token', 'Missing secret token.');
		}

		if (!$this->matchesAny($token, $this->resolveTokens($configuredTokens))) {
			throw new AccessDeniedHttpException('Invalid secret token.');
		}
	}

	/**
	 * Returns whether the token equals one of the allowed tokens, compared in constant time.
	 * @since 2.0.0
	 * @param string $token The token from the request.
	 * @param string[] $allowedTokens The allowed tokens.
	 * @return bool Whether the token is allowed.
	 */
	private function matchesAny(string $token, array $allowedTokens): bool {
		foreach ($allowedTokens as $allowedToken) {
			if (hash_equals($allowedToken, $token)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Removes the {@see WebhookEvent} from {@see Request::$attributes} if it's a webhook request.
	 * @since 1.0.0
	 * @param ControllerArgumentsEvent $event The event.
	 */
	public function onControllerArguments(ControllerArgumentsEvent $event): void {
		$attributes = $event->getRequest()->attributes;
		if ($attributes->getBoolean('_has_gitlab_event', false)) {
			$attributes->remove('_gitlab_event');
		}
	}

	/**
	 * Returns a JSON response if it's a webhook request.
	 * @since 1.0.0
	 * @param ExceptionEvent $event The event.
	 */
	public function onException(ExceptionEvent $event): void {
		if (!$event->getRequest()->attributes->getBoolean('_has_gitlab_event', false)) {
			return;
		}

		$exception = $event->getThrowable();
		$statusCode = $exception instanceof HttpExceptionInterface
			? $exception->getStatusCode()
			: Response::HTTP_INTERNAL_SERVER_ERROR;
		$data = ['status' => $statusCode, 'message' => $exception->getMessage()];

		if ('dev' === $this->environment) {
			$data = array_merge($data, ['trace' => $exception->getTrace()]);
		}

		$event->setResponse(new JsonResponse($data, $statusCode));
	}
}
