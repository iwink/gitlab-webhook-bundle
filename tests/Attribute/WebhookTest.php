<?php

namespace Iwink\GitLabWebhookBundle\Tests\Attribute;

use Iwink\GitLabWebhookBundle\Attribute\Webhook;
use Iwink\GitLabWebhookBundle\Tests\Fixtures\WebhookController;
use Iwink\GitLabWebhookBundle\Tests\TestCase;

/**
 * Unit tests for {@see Webhook}.
 * @since 1.0.0
 */
class WebhookTest extends TestCase {
	/**
	 * Test case for {@see Webhook::getEvent()}.
	 * @since 1.0.0
	 */
	public function testGetEvent(): void {
		self::assertSame('type', (new Webhook('type'))->getEvent());
	}

	/**
	 * Test case for {@see Webhook::getTokens()}.
	 * @since 1.1.0
	 */
	public function testGetTokens(): void {
		self::assertSame(['token'], (new Webhook('type', ['token']))->getTokens());
		self::assertSame([], (new Webhook('type'))->getTokens());
	}

	/**
	 * Test case for reading repeated {@see Webhook} attributes from a method.
	 * @since 2.0.0
	 */
	public function testRepeatable(): void {
		$attributes = (new \ReflectionMethod(WebhookController::class, 'multiple'))->getAttributes(Webhook::class);
		$events = array_map(static fn(\ReflectionAttribute $attribute): string => $attribute->newInstance()->getEvent(), $attributes);

		self::assertSame(['push', 'pipeline'], $events);
	}
}
