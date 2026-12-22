<?php

declare(strict_types=1);

namespace App\Security;

use App\Exception\McpApiException;
use App\Http\McpRequest;
use App\Repository\UserRepository;
use App\Support\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Uwierzytelnia serwer MCP (X-MCP-Service-Token) i ustala operatora (X-Actor-User-Id).
 *
 * Działa po RouterListener (priorytet 32), żeby nazwa narzędzia z trasy była dostępna dla audytu.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 8)]
final readonly class McpAuthenticationListener
{
    /** Krótszy skonfigurowany token jest traktowany jak brak tokenu: wszystkie wywołania są odrzucane. */
    private const int MIN_TOKEN_LENGTH = 32;

    public function __construct(
        #[Autowire(env: 'MCP_SERVICE_TOKEN')]
        private string $serviceToken,
        private UserRepository $users,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !McpRequest::isMcpPath($request)) {
            return;
        }

        $provided = $request->headers->get(McpRequest::HEADER_SERVICE_TOKEN);
        if (\strlen($this->serviceToken) < self::MIN_TOKEN_LENGTH) {
            throw McpApiException::unauthenticated('service_token_not_configured');
        }
        if (null === $provided || !hash_equals($this->serviceToken, $provided)) {
            throw McpApiException::unauthenticated('invalid_service_token');
        }

        $userId = Uuid::normalize($request->headers->get(McpRequest::HEADER_ACTOR_USER_ID))
            ?? throw McpApiException::unauthenticated('missing_or_malformed_actor');

        $user = $this->users->findActorStatus($userId);
        if (null === $user) {
            throw McpApiException::unauthenticated('unknown_actor')->withAuditMetadata(['actor_user_id' => $userId]);
        }
        if (!$user['isActive']) {
            throw McpApiException::unauthenticated('inactive_actor')->withAuditUserId($userId);
        }

        $request->attributes->set(McpRequest::ATTR_ACTOR, new McpActor($userId, $user['role']));
    }
}
