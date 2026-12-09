<?php

namespace Iwink\GitLabWebhookBundle\Tests\Fixtures;

use Iwink\GitLabWebhookBundle\Attribute\Webhook;

/**
 * Testable controller.
 * @since 1.0.0
 */
class WebhookController {
	/**
	 * Action without attribute.
	 * @since 1.0.0
	 */
	public function noAttribute(): void {
	}

	/**
	 * Action with a webhook attribute.
	 * @since 1.0.0
	 */
	#[Webhook('pipeline', tokens: ['token'])]
	public function attribute(): void {
	}

	/**
	 * Action with tokens from container parameters.
	 * @since 2.0.0
	 */
	#[Webhook('pipeline', tokens: ['%gitlab.token%', '%gitlab.tokens%', 'prefix-%gitlab.token%'])]
	public function parameterTokens(): void {
	}

	/**
	 * Action with a token that references an unknown parameter.
	 * @since 2.0.0
	 */
	#[Webhook('pipeline', tokens: ['%gitlab.secret_tokn%'])]
	public function unknownParameterToken(): void {
	}

	/**
	 * Action whose token parameter resolves to no tokens.
	 * @since 2.0.0
	 */
	#[Webhook('pipeline', tokens: ['%gitlab.empty%'])]
	public function emptyTokens(): void {
	}

	/**
	 * Action with an array parameter embedded in a token.
	 * @since 2.0.0
	 */
	#[Webhook('pipeline', tokens: ['prefix-%gitlab.tokens%'])]
	public function embeddedArrayToken(): void {
	}

	/**
	 * Action with a token from an array parameter with numeric values.
	 * @since 2.0.0
	 */
	#[Webhook('pipeline', tokens: ['%gitlab.numeric_tokens%'])]
	public function numericTokens(): void {
	}

	/**
	 * Action with a token from an array parameter that contains a nested array.
	 * @since 2.0.0
	 */
	#[Webhook('pipeline', tokens: ['%gitlab.nested_tokens%'])]
	public function nestedArrayToken(): void {
	}

	/**
	 * Action with multiple webhook attributes.
	 * @since 2.0.0
	 */
	#[Webhook('push')]
	#[Webhook('pipeline', tokens: ['token'])]
	public function multiple(): void {
	}
}
