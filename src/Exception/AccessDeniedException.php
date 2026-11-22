<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * Владелец компании нажал «Отказать» на экране согласия.
 */
final class AccessDeniedException extends OAuthException {}
