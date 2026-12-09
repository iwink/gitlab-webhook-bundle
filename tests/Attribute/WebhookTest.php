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
		self::assertSame('pipeline', (new Webhook('pipeline'))->getEvent());
	}

	/**
	 * Data provider for {@see WebhookTest::testEventIsNormalized()}.
	 * @since 2.0.0
	 * @return string[][] The data set.
	 */
	public function eventNameDataProvider(): array {
		return [
			'Capitalized' => ['Pipeline', 'pipeline'],
			'Multiple words' => ['Merge Request', 'merge request'],
			'Upper case' => ['TAG', 'tag'],
		];
	}

	/**
	 * Test case for {@see Webhook::getEvent()} normalizing the event name.
	 * @since 2.0.0
	 * @param string $event The configured event.
	 * @param string $expected The normalized event.
	 * @dataProvider eventNameDataProvider The data provider.
	 */
	public function testEventIsNormalized(string $event, string $expected): void {
		self::assertSame($expected, (new Webhook($event))->getEvent());
	}

	/**
	 * Data provider for {@see WebhookTest::testUnknownEvent()}.
	 * @since 2.0.0
	 * @return string[][] The data set.
	 */
	public function unknownEventDataProvider(): array {
		return [
			'Typo' => ['merge_request'],
			'Abstract base event' => ['webhook'],
		];
	}

	/**
	 * Test case for {@see Webhook::__construct()} with an unknown event.
	 * @since 2.0.0
	 * @param string $event The configured event.
	 * @dataProvider unknownEventDataProvider The data provider.
	 */
	public function testUnknownEvent(string $event): void {
		$message = sprintf('Unknown GitLab webhook event "%s".', $event);
		$this->expectExceptionObject(new \InvalidArgumentException($message));

		new Webhook($event);
	}

	/**
	 * Test case for {@see Webhook::getTokens()}.
	 * @since 1.1.0
	 */
	public function testGetTokens(): void {
		self::assertSame(['token'], (new Webhook('push', ['token']))->getTokens());
		self::assertSame([], (new Webhook('push'))->getTokens());
	}

	/**
	 * Test case for reading repeated {@see Webhook} attributes from a method.
	 * @since 2.0.0
	 */
	public function testRepeatable(): void {
		$attributes = (new \ReflectionMethod(WebhookController::class, 'multiple'))->getAttributes(Webhook::class);
		$events = array_map(
			static fn(\ReflectionAttribute $attribute): string => $attribute->newInstance()->getEvent(),
			$attributes
		);

		self::assertSame(['push', 'pipeline'], $events);
	}
}
