// Typy domenowe odzwierciedlające schemat bazy (backend/migrations).

export type UserRole = 'viewer' | 'support_agent' | 'admin'
export type PlanTier = 'starter' | 'business' | 'ecommerce_pro'
export type AccessScope = 'read_only' | 'operations' | 'full_admin'
export type ServiceType = 'web_hosting' | 'woocommerce' | 'custom_app'
export type ServiceStatus = 'healthy' | 'degraded' | 'maintenance' | 'suspended'
export type JobStatus = 'queued' | 'running' | 'completed' | 'failed' | 'rejected'
export type RiskLevel = 'medium' | 'high'
export type ApprovalStatus = 'pending' | 'approved' | 'rejected' | 'expired'
export type ActorType = 'user' | 'ai_agent_mcp' | 'system_worker'
export type AuditDecision = 'allowed' | 'denied' | 'pending_approval' | 'validation_failed'

export interface HostingService {
  id: string
  clientAccountId: string
  domainName: string
  serviceType: ServiceType
  status: ServiceStatus
  sslExpiresAt: string | null
  phpVersion: string | null
  createdAt: string
}

export interface PendingApproval {
  id: string
  hostingServiceId: string
  requestedByUserId: string
  toolName: string
  proposedArguments: Record<string, unknown>
  riskLevel: RiskLevel
  status: ApprovalStatus
  decidedByUserId: string | null
  decidedAt: string | null
  expiresAt: string
  createdAt: string
}

export interface AuditLogEntry {
  id: string
  userId: string | null
  clientAccountId: string | null
  hostingServiceId: string | null
  actorType: ActorType
  actionName: string
  decision: AuditDecision
  metadata: Record<string, unknown>
  createdAt: string
}

/** Jawne rozdzielenie stanów ładowania / błędu / danych. */
export type AsyncState<T> =
  | { kind: 'idle' }
  | { kind: 'loading' }
  | { kind: 'error'; message: string }
  | { kind: 'success'; data: T }
