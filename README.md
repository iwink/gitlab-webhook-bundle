# GitLab Webhook Bundle

[![License](https://poser.pugx.org/iwink/gitlab-webhook-bundle/license.png)](https://packagist.org/packages/iwink/gitlab-webhook-bundle)
[![Tag](https://img.shields.io/github/v/tag/iwink/gitlab-webhook-bundle)](https://github.com/iwink/gitlab-webhook-bundle/releases)
[![Build Status](https://img.shields.io/github/actions/workflow/status/iwink/gitlab-webhook-bundle/test.yml?label=phpunit)](https://github.com/iwink/gitlab-webhook-bundle/actions?query=workflow%3A%22Tests%22)

Symfony bundle to process [GitLab webhooks](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html).

## Installation

To use this bundle, install it using [Composer](https://getcomposer.org): `composer require iwink/gitlab-webhook-bundle`. If 
your project uses [Symfony Flex](https://github.com/symfony/flex), you are done. If not, make sure to enable the bundle
in your project's `config/bundles.php`.

Requires PHP 8.2 or higher and Symfony 6.4 or 7.x.

### Upgrading from 1.x

- Replace every `@Webhook(...)` docblock annotation with the `#[Webhook(...)]` attribute and import
  `Iwink\GitLabWebhookBundle\Attribute\Webhook` instead of `Iwink\GitLabWebhookBundle\Annotation\Webhook`:
  `@Webhook("push", tokens={"%gitlab.secret_token%"})` becomes `#[Webhook('push', tokens: ['%gitlab.secret_token%'])]`.
- The bundle no longer needs `doctrine/annotations` and no longer replaces the `annotations.reader` service.
- If you defined `GitLabWebhookSubscriber` yourself, its second argument is now the `parameter_bag` service.

## Usage

To mark a controller as a GitLab webhook, you can use the `#[Webhook('event')]` attribute on your controller action and
define a `Iwink\GitLabWebhookBundle\Event\WebhookEvent` argument in your method:

```php
<?php

namespace App\Controller;

use Iwink\GitLabWebhookBundle\Attribute\Webhook;
use Iwink\GitLabWebhookBundle\Event\PipelineEvent;
use Iwink\GitLabWebhookBundle\Scheduler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/webhook', name: 'webhook_')]
class WebhookController {
    #[Route('/pipeline', name: 'pipeline')]
    #[Webhook('pipeline')]
    public function pipeline(PipelineEvent $event, Scheduler $scheduler): JsonResponse {
        $status = $event->getObjectAttributes()['status'];
        if ('success' === $status) {
            $scheduler->schedule([$this, 'expensiveOperation'], ['one', true]);
        }

        return new JsonResponse();
    }

    public function expensiveOperation(string $name, bool $valid): void {
        // Does something expensive
    }
}

```

The example above marks the `pipeline` method as a webhook which receives a 
[`Pipeline Hook`](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#pipeline-events) event by using 
the `#[Webhook('pipeline')]` attribute. The event is injected into the method's `$event` argument. The injection is based
on the typehint (`PipelineEvent`) of the argument, the argument's name doesn't matter. Because GitLab expects a response 
[as soon as possible](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#webhook-endpoint-tips), the 
expensive part of the webhook is scheduled and executed after a response has been sent by the 
`Iwink\GitLabWebhookBundle\Scheduler::schedule()` method.

### Secured webhooks

GitLab has the option to secure a webhook with a 
[secret token](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#secret-token). You can define these 
secret tokens in a webhook attribute:

```php
<?php

namespace App\Controller;

use Iwink\GitLabWebhookBundle\Attribute\Webhook;
use Iwink\GitLabWebhookBundle\Event\PipelineEvent;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/webhook', name: 'webhook_')]
class WebhookController {
    #[Route('/pipeline', name: 'pipeline')]
    #[Webhook('pipeline', tokens: ['secret_token'])]
    public function pipeline(PipelineEvent $event): JsonResponse {
        // Handle request
    }
}

```

The received `Pipeline Hook` request should now contain the secret token (provided by the `X-GitLab-Token` header), otherwise the request fails. The `tokens` 
should be defined as an array because it's possible to define multiple tokens for the same attribute since multiple 
GitLab projects might trigger the same webhook. The tokens can also be defined as a 
[configuration parameter](https://symfony.com/doc/current/configuration.html#configuration-parameters) using the 
`%parameter.name%` format: `#[Webhook('pipeline', tokens: ['%gitlab.secret_token%'])]`. Since parameters can contain 
[environment variables](https://symfony.com/doc/current/configuration.html#configuration-based-on-environment-variables),
configuring the secrets is very flexible.

Parameters are resolved at runtime, so changing a secret (e.g. an environment variable) doesn't require clearing the 
cache. A token that is exactly an array parameter (`'%gitlab.secret_tokens%'`) accepts each of its values. An unknown
parameter, or a parameter (or array item) that isn't a string or integer, throws a `LogicException`, so a
misconfigured parameter never turns into a literal, guessable token.

### Multiple webhooks

It's possible to register multiple webhooks to a single controller by using multiple `#[Webhook]` attributes:

```php
<?php

namespace App\Controller;

use Iwink\GitLabWebhookBundle\Attribute\Webhook;
use Iwink\GitLabWebhookBundle\Event\MergeRequestEvent;
use Iwink\GitLabWebhookBundle\Event\PushEvent;
use Iwink\GitLabWebhookBundle\Event\WebhookEvent;
use Iwink\GitLabWebhookBundle\Scheduler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/webhook', name: 'webhook_')]
class WebhookController {
    #[Route('/pipeline', name: 'pipeline')]
    #[Webhook('push')]
    #[Webhook(event: 'merge request')]
    public function pipeline(WebhookEvent $event, Scheduler $scheduler): JsonResponse {
        if (
            ($event instanceof PushEvent && 'some/project' === $event->getProject()['name'])
            || ($event instanceof MergeRequestEvent && 'success' === $event->getObjectAttributes()['status'])
        ) {
            $scheduler->schedule([$this, 'expensiveOperation']);
        }

        return new JsonResponse();
    }

    public function expensiveOperation(): void {
        // Does something expensive
    }
}

```

The injected `$event` is now either a `Iwink\GitLabWebhookBundle\Event\PushEvent` or a 
`Iwink\GitLabWebhookBundle\Event\MergeRequestEvent`. Both the positional (`#[Webhook('push')]`) and the named 
(`#[Webhook(event: 'merge request')]`) syntax give the same result.

### Supported webhooks

The following webhooks are supported:

- [**comment**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#comment-events) ([`Iwink\GitLabWebhookBundle\Event\CommentEvent`](src/Event/CommentEvent.php))
- [**deployment**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#deployment-events) ([`Iwink\GitLabWebhookBundle\Event\DeploymentEvent`](src/Event/DeploymentEvent.php))
- [**feature flag**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#feature-flag-events) ([`Iwink\GitLabWebhookBundle\Event\FeatureFlagEvent`](src/Event/FeatureFlagEvent.php))
- [**issue**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#issue-events) ([`Iwink\GitLabWebhookBundle\Event\IssueEvent`](src/Event/IssueEvent.php))
- [**job**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#job-events) ([`Iwink\GitLabWebhookBundle\Event\JobEvent`](src/Event/JobEvent.php))
- [**merge request**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#merge-request-events) ([`Iwink\GitLabWebhookBundle\Event\MergeRequestEvent`](src/Event/MergeRequestEvent.php))
- [**pipeline**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#pipeline-events) ([`Iwink\GitLabWebhookBundle\Event\PipelineEvent`](src/Event/PipelineEvent.php))
- [**push**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#push-events) ([`Iwink\GitLabWebhookBundle\Event\PushEvent`](src/Event/PushEvent.php))
- [**release**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#release-events) ([`Iwink\GitLabWebhookBundle\Event\ReleaseEvent`](src/Event/ReleaseEvent.php))
- [**system**](https://docs.gitlab.com/ee/system_hooks/system_hooks.html) ([`Iwink\GitLabWebhookBundle\Event\SystemEvent`](src/Event/SystemEvent.php))
- [**tag**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#tag-events) ([`Iwink\GitLabWebhookBundle\Event\TagEvent`](src/Event/TagEvent.php))
- [**wiki page**](https://docs.gitlab.com/ee/user/project/integrations/webhooks.html#wiki-page-events) ([`Iwink\GitLabWebhookBundle\Event\WikiPageEvent`](src/Event/WikiPageEvent.php))
