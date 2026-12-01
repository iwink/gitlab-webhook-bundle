<?php

namespace Iwink\GitLabWebhookBundle\Attribute;

/**
 * Attribute that marks a controller action as a GitLab webhook for an event.
 * @since 2.0.0
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Webhook {
	/**
	 * The event.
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
	 * @param string $event The event, e.g. "push" or "merge request".
	 * @param string[] $tokens Secret tokens, which may contain `%parameter%` references.
	 */
	public function __construct(string $event, array $tokens = []) {
		$this->event = $event;
		$this->tokens = $tokens;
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
