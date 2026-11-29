# UML — Diagramme de classes

Classes du domaine (modèles Eloquent de `app/Models`) avec leurs attributs principaux, leurs méthodes métier et leurs associations. Les services de `app/Services` portent les opérations qui touchent plusieurs classes ; ils sont présentés à la fin.

## Domaine

```mermaid
classDiagram
    direction LR

    class User {
        +int id
        +string email
        +AccountType account_type
        +AccountStatus status
        +datetime locked_until
        +hasRole(roles) bool
        +hasPermission(name) bool
        +assignRole(name)
        +isActive() bool
        +belongsToCompany(company) bool
        +companyRole(company) CompanyMemberRole
    }
    class Role {
        +string name
        +string label
    }
    class Permission {
        +string name
        +string group
    }
    class CandidateProfile {
        +string first_name
        +string last_name
        +ProfileVisibility visibility
        +bool contact_consent
        +fullName() string
    }
    class Resume {
        +string title
        +string mime_type
        +int size
        +bool is_default
    }
    class Company {
        +string legal_name
        +string public_name
        +CompanyVerificationStatus verification_status
        +bool can_publish_unverified
        +isVerified() bool
        +canPublish() bool
        +currentPlan() Plan
    }
    class CompanyDocument {
        +CompanyDocumentType type
        +CompanyDocumentStatus status
        +date expires_at
    }
    class JobOffer {
        +string title
        +string slug
        +JobOfferType type
        +JobOfferStatus status
        +datetime published_at
        +datetime expires_at
        +isOpenForApplications() bool
        +scopePubliclyVisible()
    }
    class Application {
        +ApplicationStatus status
        +string cover_message
        +string resume_snapshot_path
    }
    class ApplicationStatusHistory {
        +ApplicationStatus from_status
        +ApplicationStatus to_status
        +bool visible_to_candidate
    }
    class Interview {
        +datetime scheduled_at
        +InterviewMode mode
        +InterviewStatus status
        +string meeting_url
    }
    class Report {
        +ReportCategory category
        +ReportStatus status
        +string resolution
    }
    class Plan {
        +string slug
        +int price
        +int max_active_jobs
        +int job_duration_days
        +int max_recruiters
    }
    class Subscription {
        +SubscriptionStatus status
        +datetime starts_at
        +datetime ends_at
        +bool is_renewal
        +string payment_reference
    }
    class Invoice {
        +string number
        +int amount
        +InvoiceStatus status
        +datetime paid_at
        +nextNumber()$ string
    }
    class Skill {
        +string name
        +findOrCreateByName(name)$
    }
    class AuditLog {
        +string action
        +json old_values
        +json new_values
        +string reason
    }

    User "0..*" -- "0..*" Role : possède
    Role "0..*" -- "0..*" Permission : accorde
    User "1" -- "0..1" CandidateProfile : a
    CandidateProfile "1" *-- "0..5" Resume : dépose
    CandidateProfile "0..*" -- "0..*" Skill : maîtrise
    User "1..*" -- "0..*" Company : membre (CompanyUser)
    Company "1" *-- "0..*" CompanyDocument : fournit
    Company "1" *-- "0..*" JobOffer : publie
    JobOffer "0..*" -- "0..*" Skill : exige
    CandidateProfile "1" -- "0..*" Application : postule
    JobOffer "1" -- "0..*" Application : reçoit
    Resume "0..1" -- "0..*" Application : accompagne
    Application "1" *-- "1..*" ApplicationStatusHistory : historise
    Application "1" *-- "0..*" Interview : planifie
    User "0..1" -- "0..*" Report : émet
    Report ..> JobOffer : vise
    Report ..> Company : vise
    Report ..> User : vise
    Company "1" -- "0..*" Subscription : souscrit
    Plan "1" -- "0..*" Subscription : définit
    Subscription "1" -- "0..*" Invoice : facture
    Company "1" -- "0..*" Invoice : reçoit
    User "0..1" -- "0..*" AuditLog : effectue
```

Les classes d'historique secondaires (`JobOfferStatusHistory`, `CompanyVerification`, `ReportAction`, `SubscriptionHistory`), les référentiels (`City`, `Department`, `Sector`, `Setting`) et les sections du profil (`Education`, `Experience`, `CandidateLanguage`, `Certification`) sont omis pour la lisibilité ; leurs liens figurent dans le [MCD](02-merise-mcd.md).

## Services métier

```mermaid
classDiagram
    direction LR
    class JobOfferService {
        +create(author, company, data) JobOffer
        +update(job, data) JobOffer
        +submit(job, actor) JobOffer
        +moderate(job, status, moderator, reason) JobOffer
        +close(job, actor, reason) JobOffer
        +transition(job, status, actor, reason) JobOffer
        +expireOutdated() int
    }
    class ApplicationService {
        +apply(candidate, job, resume, message) Application
        +changeStatus(application, status, actor, note, visible) Application
        +withdraw(application, candidate, reason) Application
    }
    class CompanyService {
        +create(owner, data) Company
        +uploadDocument(company, user, file, type, expiresAt) CompanyDocument
        +reviewDocument(document, status, reviewer, reason) CompanyDocument
        +decideVerification(company, status, moderator, reason) Company
        +addMember(company, user, role, by)
    }
    class AutomationService {
        +remindExpiringJobOffers() int
        +remindStaleDrafts() int
        +purgeAbandonedDrafts() int
        +remindUnansweredInterviews() int
        +cancelPastUnansweredInterviews() int
        +flagExpiredCompanyDocuments() int
        +remindIncompleteProfiles() int
        +remindUpcomingInterviews() int
        +remindExpiringSubscriptions() int
        +anonymizeDeletedAccounts() int
    }
    class SubscriptionService {
        +request(company, plan, requester, method) Subscription
        +cancelRequest(subscription, actor) Subscription
        +markInvoicePaid(invoice, admin, method, reference, amount) Invoice
        +cancelInvoice(invoice, admin, reason) Invoice
        +activateManually(company, plan, admin, data) Subscription
        +renew(subscription, admin, payment) Subscription
        +activate(subscription, actor, start, end) Subscription
        +expireOutdated() int
        +remindExpiring(days) int
        +usage(company) array
    }
    class ReportService {
        +create(reporter, reportable, category, description) Report
        +decide(report, moderator, status, note, sanction) Report
    }
    class AccountDataExporter {
        +export(user) array
        +anonymize(user)
    }
    class PrivateFileService {
        +store(file, directory) array
        +download(disk, path, name)
        +delete(disk, path)
        +copy(disk, from, to) string
    }
    class AuditLogger {
        +log(action, subject, old, new, reason)$
    }
    ApplicationService ..> PrivateFileService : copie le CV
    CompanyService ..> PrivateFileService : stocke les justificatifs
    JobOfferService ..> AuditLogger
    CompanyService ..> AuditLogger
    AutomationService ..> AuditLogger
    JobOfferService ..> SubscriptionService : quota par période
    AutomationService ..> SubscriptionService
    AutomationService ..> AccountDataExporter
    ReportService ..> JobOfferService : suspend / clôture
    ReportService ..> CompanyService : suspend l'entreprise
    AccountDataExporter ..> PrivateFileService : efface les CV
    SubscriptionService ..> AuditLogger
```
