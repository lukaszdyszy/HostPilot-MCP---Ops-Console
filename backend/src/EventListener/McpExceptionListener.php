<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Exception\McpApiException;
use App\Http\McpRequest;
use App\Security\McpActor;
use App\Service\Mcp\McpAuditLogger;
use App\Support\Uuid;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Zamienia wyjątki w /api/internal/mcp na odpowiedzi JSON bez szczegółów wewnętrznych
 * i zapisuje odmowy oraz błędy walidacji w audit_logs.
 *
 * Priorytet -32: po ErrorListener::logKernelException (0), przed RouterListener (-64)
 * i ErrorListener::onKernelException (-128).
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -32)]
final readonly class McpExceptionListener
{
    public function __construct(
        private McpAuditLogger $audit,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!McpRequest::isMcpPath($request)) {
            return;
        }

        $exception = $event->getThrowable();
        if ($exception instanceof McpApiException) {
            $this->recordAudit($request, $exception);
            $event->setResponse(self::error($exception->getStatusCode(), $exception->errorCode, $exception->publicMessage, $exception->fields));

            return;
        }

        if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500) {
            $event->setResponse(self::error($exception->getStatusCode(), 'http_error', 'Nieprawidłowe żądanie.'));

            return;
        }

        $event->setResponse(self::error(500, 'internal_error', 'Wystąpił błąd wewnętrzny.'));
    }

    private function recordAudit(Request $request, McpApiException $exception): void
    {
        $tool = $request->attributes->get(McpRequest::ATTR_TOOL);
        if (!\is_string($tool)) {
            return;
        }

        $actor = $request->attributes->get(McpRequest::ATTR_ACTOR);
        $metadata = $exception->getAuditMetadata();
        $requestedServiceId = Uuid::normalize($request->attributes->get('serviceId'));
        if (null !== $requestedServiceId && null === $exception->getHostingServiceId()) {
            $metadata['requested_service_id'] = $requestedServiceId;
        }

        try {
            $this->audit->record(
                $tool,
                $exception->decision,
                $exception->getAuditUserId() ?? ($actor instanceof McpActor ? $actor->userId : null),
                $exception->getClientAccountId(),
                $exception->getHostingServiceId(),
                $metadata,
            );
        } catch (\Throwable $auditFailure) {
            // Odmowa i tak trafia do klienta. Brak wpisu w audycie musi być widoczny w logach.
            $this->logger->error('Failed to write MCP audit log entry.', ['exception' => $auditFailure, 'action' => $tool]);
        }
    }

    /**
     * @param list<string> $fields
     */
    private static function error(int $status, string $code, string $message, array $fields = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ([] !== $fields) {
            $error['fields'] = $fields;
        }

        return new JsonResponse(['error' => $error], $status);
    }
}
