<?php

namespace Iwink\GitLabWebhookBundle\Controller\ArgumentResolver;

use Iwink\GitLabWebhookBundle\Event\WebhookEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Resolves configured {@see WebhookEvent} instances from {@see Request::$attributes} for a supported controller.
 * @since 1.0.0
 */
final class GitLabEventValueResolver implements ValueResolverInterface {
	/**
	 * @inheritDoc
	 * @since 2.0.0
	 * @return WebhookEvent[] The event, or nothing if the argument isn't a webhook event of a webhook request.
	 */
	public function resolve(Request $request, ArgumentMetadata $argument): iterable {
		$hasEvent = $request->attributes->getBoolean('_has_gitlab_event', false);
		if (!$hasEvent || !is_a($argument->getType(), WebhookEvent::class, true)) {
			return [];
		}

		return [$request->attributes->get('_gitlab_event')];
	}
}
