<?php

namespace Iwink\GitLabWebhookBundle\Attribute;

use Iwink\GitLabWebhookBundle\Event\WebhookEventResolver;

/**
 * Attribute that marks a controller action as a GitLab webhook for an event.
 * @since 2.0.0
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Webhook {
	/**
	 * The event type, normalized to lower case (e.g. "merge request").
	 * @since 2.0.0
	 * @var string
	 */
	private string $event;

	/**
	 * Secret tokens, which may contain `%parameter%` references.
	 * @since 2.0.0
	 * @var string[]
	 */
	private array $tokens;

	/**
	 * Creates a new attribute.
	 * @since 2.0.0
	 * @param string $event The event, e.g. "push" or "merge request"; case-insensitive.
	 * @param string[] $tokens Secret tokens, which may contain `%parameter%` references.
	 * @throws \InvalidArgumentException If the event isn't a known GitLab webhook event.
	 */
	public function __construct(string $event, array $tokens = []) {
		$this->event = self::normalizeEvent($event);
		$this->tokens = $tokens;
	}

	/**
	 * Returns the event type of a GitLab webhook event name, in the form the incoming events are matched against.
	 * @since 2.0.0
	 * @param string $event The event name.
	 * @return string The event type.
	 * @throws \InvalidArgumentException If the event isn't a known GitLab webhook event.
	 */
	private static function normalizeEvent(string $event): string {
		$class = WebhookEventResolver::resolveClassByType($event);
		if (null === $class || (new \ReflectionClass($class))->isAbstract()) {
			throw new \InvalidArgumentException(sprintf('Unknown GitLab webhook event "%s".', $event));
		}

		return WebhookEventResolver::resolveTypeByClass($class);
	}

	/**
	 * Returns the event.
	 * @since 2.0.0
	 * @return string The event.
	 */
	public function getEvent(): string {
		return $this->event;
	}

	/**
	 * Returns the tokens.
	 * @since 2.0.0
	 * @return string[] The tokens.
	 */
	public function getTokens(): array {
		return $this->tokens;
	}
}
