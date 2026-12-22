<?php

declare(strict_types=1);

namespace App\Security;

use App\Exception\McpApiException;
use App\Http\McpRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Wstrzykuje McpActor do akcji kontrolera. Brak aktora oznacza odmowę, nigdy wartość domyślną.
 */
final class McpActorValueResolver implements ValueResolverInterface
{
    /**
     * @return iterable<McpActor>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (McpActor::class !== $argument->getType()) {
            return [];
        }

        $actor = $request->attributes->get(McpRequest::ATTR_ACTOR);
        if (!$actor instanceof McpActor) {
            throw McpApiException::unauthenticated('actor_not_resolved');
        }

        return [$actor];
    }
}
