# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]
### Added
- `Iwink\GitLabWebhookBundle\Attribute\Webhook` PHP attribute (repeatable, for controller methods).

### Changed
- **Breaking:** webhooks are configured with the `Iwink\GitLabWebhookBundle\Attribute\Webhook` PHP attribute instead of
  the `@Webhook` annotation, e.g. `#[Webhook('pipeline', tokens: ['%gitlab.secret_token%'])]`.
- **Breaking:** requires PHP 8.1 or higher and Symfony 6.4 or 7.x.
- `%parameter%` references in tokens are resolved at runtime; no cache clear is needed after changing a secret.
- Tokens are compared in constant time.
- A token referencing an unknown parameter, or a parameter (or array item) that isn't a string or integer, throws a
  `LogicException` instead of being used literally.
- Event names in `#[Webhook]` are case-insensitive (as in 1.x) and validated: an unknown event throws an
  `InvalidArgumentException`.
- A token configuration that resolves to no tokens denies every request instead of allowing it.
- `GitLabEventValueResolver` implements Symfony's `ValueResolverInterface`; the `GitLabWebhookSubscriber` constructor takes a
  `ContainerBagInterface` instead of an annotation reader.

### Removed
- **Breaking:** the `doctrine/annotations` dependency, `ParameterAwareReader` and its compiler pass.

## [1.2.2] - 2023-07-26
### Fixed
- 8.1 code compatibility.
- Unknown parameters caused an exception to be thrown on replacement.

### Changed
- Updated `doctrine/annotations` dependency to allow `^2.0`.

## [1.2.1] - 2021-05-27
### Fixed
- Support for `SystemEvent::deploykey_create`

## [1.2.0] - 2021-05-18
### Added
- Support for the following GitLab system hooks:
  - `group_create`
  - `group_destroy`
  - `group_rename`
  - `key_create`
  - `key_destroy`
  - `project_create`
  - `project_destroy`
  - `project_rename`
  - `project_transfer`
  - `project_update`
  - `repository_update`
  - `user_add_to_group`
  - `user_add_to_team`
  - `user_create`
  - `user_destroy`
  - `user_failed_login`
  - `user_remove_from_group`
  - `user_remove_from_team`
  - `user_rename`
  - `user_update_for_group`
  - `user_update_for_team`

## [1.1.0] - 2021-03-08
### Added
- Support for a secret token.

## [1.0.0] - 2021-02-19
### Added
- Support for the following GitLab webhook events:
  - `merge requests`
  - `job`
  - `pipeline`
  - `push`
  - `tag push`
  - `comment`
  - `deployment`
  - `feature flag`
  - `issue`
  - `release`
  - `wiki page`

[Unreleased]: https://github.com/iwink/gitlab-webhook-bundle/compare/v1.2.2...main
[1.2.2]: https://github.com/iwink/gitlab-webhook-bundle/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/iwink/gitlab-webhook-bundle/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/iwink/gitlab-webhook-bundle/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/iwink/gitlab-webhook-bundle/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/iwink/gitlab-webhook-bundle/releases/tag/v1.0.0
