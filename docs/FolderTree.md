# ServiceAnker – Projekt- und Verzeichnisstruktur (FolderTree)

> [!NOTE] Automatisch generierte Dokumentation
> Diese Datei bildet die vollständige Verzeichnis- und Dateistruktur des Repositories ab.
> Sie wird automatisiert über `php bin/generate_folder_tree.php` gepflegt und über `php bin/verify_docs.php` sowie Pre-Commit-Hooks auf Konsistenz geprüft.

```text
serviceanker/                       # Repository-Root
│
├── .agents/                                # Regeln und Definitionen für KI-Coding-Agenten
│   └── rules/                              # Verbindliche Richtlinien für LLM-Agenten
│       ├── documentation_maintenance.md    # Synchronisations- & Documentation-as-Code-Regel
│       ├── gui_guidelines.md               # Verbindliche GUI-, View- & Link-Escaping-Richtlinie
│       └── security_guidelines.md          # Verbindliche Security- & Hardening-Invarianten
├── .dockerignore                           # Ausschlussregeln für Docker-Build-Kontexte
├── .env.example                            # Vorlage für Umgebungsvariablen (im Git)
├── .gitattributes                          # Git-Attribute (Line-Endings, Diff-Verhalten)
├── .githooks/                              # Automatisierte Git-Hooks (Pre-Commit-Validierung)
│   └── pre-commit                          # Pre-Commit-Hook: Prüft und synchronisiert Dokumentation
├── .github/                                # GitHub-Workflows, Templates und CI/CD-Pipelines
│   ├── ISSUE_TEMPLATE/                     # Strukturierte GitHub-Issue-Formulare (Bug-Report, Feature-Vorschlag)
│   │   ├── bug_report.yml
│   │   ├── config.yml
│   │   └── feature_request.yml
│   ├── PULL_REQUEST_TEMPLATE.md            # Verbindliche Pull-Request-Vorlage inkl. DCO- & CI-Checkliste
│   └── workflows/                          # CI-Automatisierungen (Testing, Doku-Prüfung, DCO)
│       ├── dco-check.yml                   # CI-Prüfung auf Developer Certificate of Origin (Signed-off-by)
│       ├── demo-reset.yml                  # Geplanter täglicher Demo-Reset via Token-Endpunkt (demo.serviceanker.org)
│       ├── documentation-check.yml         # CI-Prüfung für Documentation-as-Code, GUI- & Security-Tests
│       └── pages.yml                       # GitHub-Pages-Build & -Deployment für serviceanker.org (MkDocs Material)
├── .gitignore                              # Ausschlussregeln für Git (Secrets, Runtime-Logs)
├── AGENTS.md                               # Richtlinien für KI-Agenten & Entwickler
├── app/                                    # Gesamter PHP-Anwendungscode (Namespace: App\)
│   ├── Config/                             # Zentrale Konfigurationsdateien (Routen)
│   │   └── routes.php                      # Zentrale Definition aller HTTP- & API-Routen
│   ├── Controllers/                        # Controller (Request-Handling, Service-Aufrufe, HTML/JSON)
│   │   ├── Admin/                          # Admin-spezifische Controller für Systemverwaltung
│   │   │   ├── AccessGovernanceController.php
│   │   │   ├── AppProcurementBlueprintController.php
│   │   │   ├── CannedResponseAdminController.php
│   │   │   ├── CategoryController.php
│   │   │   ├── ChangeTemplateController.php
│   │   │   ├── CmdbApiKeyController.php
│   │   │   ├── CmdbTemplateController.php
│   │   │   ├── CsatController.php
│   │   │   ├── CustomGroupController.php
│   │   │   ├── DeploymentTypeController.php
│   │   │   ├── ExternalCmdbController.php
│   │   │   ├── GdprController.php
│   │   │   ├── IncidentIntakeAreaController.php
│   │   │   ├── LdapController.php
│   │   │   ├── LlmController.php
│   │   │   ├── MacroAdminController.php
│   │   │   ├── MailAccountController.php
│   │   │   ├── MailAdministrationController.php
│   │   │   ├── MailMonitorController.php
│   │   │   ├── OidcSecurityController.php
│   │   │   ├── RoleController.php
│   │   │   ├── RoutingRuleController.php
│   │   │   ├── ScimAdminController.php
│   │   │   ├── ServiceCenterController.php
│   │   │   ├── SlaProfileController.php
│   │   │   ├── StatusController.php
│   │   │   ├── SystemLogController.php
│   │   │   ├── SystemSettingsController.php
│   │   │   ├── TemplateController.php
│   │   │   ├── UserController.php
│   │   │   ├── VulnerabilityAdminController.php
│   │   │   └── WebhookController.php
│   │   ├── Api/                            # API- & Fetch-Endpunkte (JSON-Responses)
│   │   │   ├── AppProcurementApiController.php
│   │   │   ├── CategoryApiController.php
│   │   │   ├── ChangeApiController.php
│   │   │   ├── CiTopologyApiController.php
│   │   │   ├── CmdbDiscoveryApiController.php
│   │   │   ├── CollisionController.php
│   │   │   ├── DatabaseMigrationApiController.php
│   │   │   ├── DataManagementApiController.php
│   │   │   ├── DeflectionController.php
│   │   │   ├── DemoApiController.php
│   │   │   ├── ExternalCmdbApiController.php
│   │   │   ├── KpiController.php
│   │   │   ├── LdapApiController.php
│   │   │   ├── LlmApiController.php
│   │   │   ├── LocationApiController.php
│   │   │   ├── MacroApiController.php
│   │   │   ├── MailAccountApiController.php
│   │   │   ├── MailMonitorApiController.php
│   │   │   ├── MaintenanceModeApiController.php
│   │   │   ├── MajorIncidentApiController.php
│   │   │   ├── MonitoringAlertApiController.php
│   │   │   ├── ProblemApiController.php
│   │   │   ├── ScimApiController.php
│   │   │   ├── SmartSearchApiController.php
│   │   │   ├── StatusApiController.php
│   │   │   ├── SystemLogApiController.php
│   │   │   ├── SystemUpdateApiController.php
│   │   │   ├── TemplateApiController.php
│   │   │   ├── TicketAiApiController.php
│   │   │   ├── TicketApiController.php
│   │   │   ├── UserUiPreferenceApiController.php
│   │   │   └── VulnerabilityApiController.php
│   │   ├── AppearanceController.php        # CSP-konforme, Read-Only-fähige Auslieferung von storage/appearance/custom-scheme.css
│   │   ├── AppProcurementController.php
│   │   ├── AuditLogController.php
│   │   ├── AuthController.php
│   │   ├── ChangeController.php
│   │   ├── CmdbController.php
│   │   ├── ContractController.php
│   │   ├── DashboardController.php
│   │   ├── DataManagementController.php
│   │   ├── DocumentationController.php
│   │   ├── FeedbackController.php
│   │   ├── GlobalSearchController.php
│   │   ├── Irm/                            # Identity & Role Management (IRM) Controller
│   │   │   ├── AccessRequestController.php
│   │   │   ├── CertificationController.php
│   │   │   ├── EntitlementController.php
│   │   │   ├── PositionController.php
│   │   │   ├── ProvisioningConnectorController.php
│   │   │   ├── ProvisioningQueueController.php
│   │   │   └── TargetSystemImportController.php
│   │   ├── KnowledgeBaseController.php
│   │   ├── LicenseController.php
│   │   ├── LocaleController.php
│   │   ├── LocationController.php
│   │   ├── MajorIncidentController.php
│   │   ├── OrderController.php
│   │   ├── PasswordResetController.php
│   │   ├── ProblemController.php
│   │   ├── ProcurementReportingController.php
│   │   ├── ProfileController.php
│   │   ├── ProfileDeputyController.php
│   │   ├── ProfileMfaController.php
│   │   ├── ProfileNotificationController.php
│   │   ├── ReportController.php
│   │   ├── SacmController.php
│   │   ├── StatusPageController.php
│   │   ├── TicketController.php
│   │   ├── UserQuickLinkController.php
│   │   └── VulnerabilityController.php
│   ├── Core/                               # Mini-Framework / Infrastruktur (Container, Router, View, DB)
│   │   ├── AppVersion.php                  # Zentrale SemVer-Versionsquelle (liest VERSION)
│   │   ├── Autoloader.php
│   │   ├── CliGuard.php
│   │   ├── ClockInterface.php
│   │   ├── Container.php
│   │   ├── Crypto.php
│   │   ├── Csrf.php
│   │   ├── CsvSafetyHelper.php
│   │   ├── Database.php
│   │   ├── DatabaseConnection.php
│   │   ├── DemoMode.php
│   │   ├── DocumentationHeaderValidator.php  # Validator & Synchronisations-Helper für das 4-Zeilen-Doku-Kopfbereich-Schema
│   │   ├── Env.php
│   │   ├── EventDispatcher.php
│   │   ├── IconHelper.php
│   │   ├── ImportExportSchemaSyncValidator.php
│   │   ├── LocaleContext.php
│   │   ├── LocaleFormatter.php
│   │   ├── LocaleRegistry.php
│   │   ├── MarkdownHelper.php
│   │   ├── NativeDiagramRenderer.php
│   │   ├── ProcessLock.php
│   │   ├── QueryNormalizer.php
│   │   ├── RateLimiter.php
│   │   ├── Request.php
│   │   ├── RequestCache.php
│   │   ├── Response.php
│   │   ├── Router.php
│   │   ├── Session.php
│   │   ├── SmtpClient.php
│   │   ├── SvgSanitizer.php
│   │   ├── SystemClock.php
│   │   ├── Translator.php
│   │   ├── UrlSafetyValidator.php
│   │   └── View.php
│   ├── DTOs/                               # Typisierte Datentransferobjekte (readonly classes)
│   │   ├── AccessGovernance/
│   │   │   ├── AccessGovernanceContextDto.php
│   │   │   ├── AccessGovernanceFindingDto.php
│   │   │   ├── AccessGovernanceSummaryDto.php
│   │   │   ├── EffectiveUserProfileDto.php
│   │   │   ├── EntityImpactReportDto.php
│   │   │   └── InlineImpactSummaryDto.php
│   │   ├── AddChangeCommentDto.php
│   │   ├── AddTicketCollaborationDto.php
│   │   ├── AddTicketCommentDto.php
│   │   ├── AddTicketCoRequesterDto.php
│   │   ├── AdHocExportRequestDto.php
│   │   ├── AdHocImportPreviewRequestDto.php
│   │   ├── AdvanceChangePhaseDto.php
│   │   ├── AiKbDraftResponseDto.php
│   │   ├── AiModelDto.php
│   │   ├── AiReplySuggestionRequestDto.php
│   │   ├── AiReplySuggestionResponseDto.php
│   │   ├── AiSummaryResponseDto.php
│   │   ├── AiTaskExecutionResultDto.php
│   │   ├── AiTriageResponseDto.php
│   │   ├── AppearanceSettingsDto.php
│   │   ├── ApplyWorkaroundDto.php
│   │   ├── Approval/
│   │   │   └── ApprovalHubSummaryDto.php
│   │   ├── AssignCiUserDto.php
│   │   ├── AssignTicketDto.php
│   │   ├── AssignUserPositionDto.php
│   │   ├── AssignUsersToRoleDto.php
│   │   ├── AssignUsersToRoleResultDto.php
│   │   ├── AuditLogFilterDto.php
│   │   ├── AutoMappingSuggestionDto.php
│   │   ├── BareMetalPreFlightResultDto.php
│   │   ├── BareMetalSetupConfigDto.php
│   │   ├── BrandingSettingsDto.php
│   │   ├── CancelAdhocApprovalDto.php
│   │   ├── CaptureSollEntitlementDto.php
│   │   ├── CertificationScheduleOverviewRowDto.php
│   │   ├── CertificationScheduleSettingsDto.php
│   │   ├── ChangePasswordDto.php
│   │   ├── ChangePrimaryRequesterDto.php
│   │   ├── ChangeTicketStatusDto.php
│   │   ├── CiSelectionOptionDto.php
│   │   ├── CmdbDiscoveryPayloadDto.php
│   │   ├── CmdbNumberingRuleDto.php
│   │   ├── CmdbNumberPreviewDto.php
│   │   ├── CmdbWriteBackPayloadDto.php
│   │   ├── CompleteTicketCollaborationDto.php
│   │   ├── ConnectionTestResultDto.php
│   │   ├── Contract/
│   │   │   ├── AssignLicenseDto.php
│   │   │   ├── CreateContractDto.php
│   │   │   ├── CreateSoftwareLicenseDto.php
│   │   │   ├── EvaluateContractPolicyResultDto.php
│   │   │   ├── RecordAssetDisposalDto.php
│   │   │   ├── SaveContractPolicyRuleDto.php
│   │   │   ├── UpdateContractDto.php
│   │   │   ├── UpdateSoftwareLicenseDto.php
│   │   │   └── UploadContractAttachmentDto.php
│   │   ├── CreateCertificationCampaignDto.php
│   │   ├── CreateChangeRequestDto.php
│   │   ├── CreateChangeSubtaskDto.php
│   │   ├── CreateCiBaselineDto.php
│   │   ├── CreateCiChangeAttributeDto.php
│   │   ├── CreateCiRelationshipDto.php
│   │   ├── CreateCmdbApiKeyDto.php
│   │   ├── CreateConfigurationItemDto.php
│   │   ├── CreateHolidayDto.php
│   │   ├── CreateIncidentDto.php
│   │   ├── CreateIrmEntitlementDto.php
│   │   ├── CreateIrmProvisioningConnectorDto.php
│   │   ├── CreateKbArticleDto.php
│   │   ├── CreateKnownErrorDto.php
│   │   ├── CreateLocationDto.php
│   │   ├── CreateMonitoringTokenDto.php
│   │   ├── CreateOrgPositionDto.php
│   │   ├── CreateProblemOrChangeDto.php
│   │   ├── CreateRoleDto.php
│   │   ├── CreateRoutingRuleDto.php
│   │   ├── CreateServiceAnkerLiveSnapshotDto.php
│   │   ├── CreateServiceRequestDto.php
│   │   ├── CreateTargetImportTemplateDto.php
│   │   ├── CreateTargetSystemSnapshotDto.php
│   │   ├── CreateUserRequestDto.php
│   │   ├── CreateWebhookSubscriptionDto.php
│   │   ├── Csat/
│   │   │   ├── CsatConfigurationDto.php
│   │   │   ├── CsatMetricsDto.php
│   │   │   ├── CsatReportFilterDto.php
│   │   │   └── SubmitFeedbackDto.php
│   │   ├── CustomFieldDefinitionDto.php
│   │   ├── CustomModePaletteDto.php
│   │   ├── DataAccessPolicyEntryDto.php
│   │   ├── Database/
│   │   │   ├── DatabaseHardeningCheckItemDto.php
│   │   │   ├── DatabaseHardeningStatusDto.php
│   │   │   └── GenerateDatabaseGrantsDto.php
│   │   ├── DataPackageEntityPreviewDto.php
│   │   ├── DataPackageExecutionRequestDto.php
│   │   ├── DataPackageExecutionResultDto.php
│   │   ├── DataPackageExportRequestDto.php
│   │   ├── DataPackagePreviewResultDto.php
│   │   ├── DeactivateUserDto.php
│   │   ├── DecideApprovalDto.php
│   │   ├── DecideCertificationItemDto.php
│   │   ├── DecideChangeApprovalDto.php
│   │   ├── DecidePermissionGrantDto.php
│   │   ├── DecommissionServiceCenterDto.php
│   │   ├── DeflectionSuggestionDto.php
│   │   ├── DemoLoginRequestDto.php
│   │   ├── DemoResetResultDto.php
│   │   ├── Documentation/
│   │   │   ├── DocumentationVisibilityItemDto.php
│   │   │   ├── ResolvedDocumentationFileDto.php
│   │   │   └── SaveDocumentationVisibilityDto.php
│   │   ├── EmailAuthEvaluationDto.php
│   │   ├── EnableMaintenanceModeDto.php
│   │   ├── EndUserPositionDto.php
│   │   ├── EnqueueMailDto.php
│   │   ├── EvaluateCiPolicyResultDto.php
│   │   ├── ExportDocumentDto.php
│   │   ├── ExportExecutionRequestDto.php
│   │   ├── ExternalAssetDto.php
│   │   ├── FieldMappingItemDto.php
│   │   ├── FormattedCustomFieldDto.php
│   │   ├── GdprAnonymizationRequestDto.php
│   │   ├── GdprAnonymizationResultDto.php
│   │   ├── GeneratedConfigFilesDto.php
│   │   ├── GlobalSearchResponseDto.php
│   │   ├── GlobalSearchResultItemDto.php
│   │   ├── ImportExecutionRequestDto.php
│   │   ├── ImportExecutionResultDto.php
│   │   ├── ImportPreviewRequestDto.php
│   │   ├── ImportPreviewResultDto.php
│   │   ├── ImportRowPreviewDto.php
│   │   ├── InboundEmailAttachmentDto.php
│   │   ├── InboundEmailDto.php
│   │   ├── InboundThreadActionResultDto.php
│   │   ├── InstallationReportDto.php
│   │   ├── IrmDeltaResultDto.php
│   │   ├── KpiDashboardDto.php
│   │   ├── LdapSyncResultDto.php
│   │   ├── LinkBroadcastTicketDto.php
│   │   ├── LinkMasterTicketDto.php
│   │   ├── LinkTicketAssetDto.php
│   │   ├── LocaleManifestDto.php
│   │   ├── LocalizationSettingsDto.php
│   │   ├── LogDirectoryDiagnosticDto.php
│   │   ├── LogEntryDto.php
│   │   ├── LogFileInfoDto.php
│   │   ├── LoginRequestDto.php
│   │   ├── LogReadRequestDto.php
│   │   ├── LogReadResultDto.php
│   │   ├── LogRotationConfigDto.php
│   │   ├── LogRotationResultDto.php
│   │   ├── Macro/
│   │   │   ├── CreateCannedResponseDto.php
│   │   │   ├── CreateTicketMacroDto.php
│   │   │   ├── ExecuteMacroDto.php
│   │   │   ├── MacroActionDefinitionDto.php
│   │   │   ├── UpdateCannedResponseDto.php
│   │   │   └── UpdateTicketMacroDto.php
│   │   ├── MailMonitorStatsDto.php
│   │   ├── MajorIncident/
│   │   │   ├── AddTimelineEntryDto.php
│   │   │   ├── AssignResponderDto.php
│   │   │   ├── BroadcastStatusUpdateDto.php
│   │   │   ├── CloseMajorIncidentDto.php
│   │   │   ├── DeclareMajorIncidentDto.php
│   │   │   └── UpdateMajorIncidentStatusDto.php
│   │   ├── Module/
│   │   │   ├── ModuleStatusInfoDto.php
│   │   │   ├── RequestModuleStateChangeDto.php
│   │   │   └── ReviewModuleStateChangeDto.php
│   │   ├── MonitoringAlertDto.php
│   │   ├── MoveUserPositionDto.php
│   │   ├── MsGraphTokenResponseDto.php
│   │   ├── Navigation/
│   │   │   ├── NavigationContextDto.php
│   │   │   ├── NavigationGroupDto.php
│   │   │   └── NavigationItemDto.php
│   │   ├── NotificationPreferenceItemDto.php
│   │   ├── OidcCallbackDto.php
│   │   ├── OidcDiscoveryDto.php
│   │   ├── OverrideTicketPriorityDto.php
│   │   ├── PaginationDto.php
│   │   ├── PriorityCalculationResultDto.php
│   │   ├── Problem/
│   │   │   ├── CreateProblemDto.php
│   │   │   ├── LinkIncidentDto.php
│   │   │   ├── PublishWorkaroundDto.php
│   │   │   ├── ResolveProblemDto.php
│   │   │   ├── UnlinkIncidentDto.php
│   │   │   └── UpdateProblemRcaDto.php
│   │   ├── ProcessUserDepartureDto.php
│   │   ├── Procurement/
│   │   │   ├── AddProcurementCommentDto.php
│   │   │   ├── AnalyzeProcurementDocumentsRequestDto.php
│   │   │   ├── AnswerClarificationDto.php
│   │   │   ├── CreateProcurementRequestDto.php
│   │   │   ├── DelegateProcurementTestGateDto.php
│   │   │   ├── ExecuteProcurementTransitionDto.php
│   │   │   ├── InsertAdhocGateDto.php
│   │   │   ├── ProcurementAccessContextDto.php
│   │   │   ├── ProcurementAiPrefillResultDto.php
│   │   │   ├── ProcurementBlueprintDetailReportDto.php
│   │   │   ├── ProcurementKpiSummaryDto.php
│   │   │   ├── ProcurementReportingFilterDto.php
│   │   │   ├── ProcurementSlaMetricsDto.php
│   │   │   ├── ProcurementTestSummaryDto.php
│   │   │   ├── ReassignProcurementGateDto.php
│   │   │   ├── ReopenGateDto.php
│   │   │   ├── RequestClarificationDto.php
│   │   │   ├── RestartProcurementFromRejectedDto.php
│   │   │   ├── SaveProcurementBlueprintDto.php
│   │   │   ├── SaveProcurementPdfSettingsDto.php
│   │   │   ├── SaveProcurementTestCaseDto.php
│   │   │   ├── SendProcurementEmailDto.php
│   │   │   ├── SubmitGateDecisionDto.php
│   │   │   ├── SubmitGateVoteDto.php
│   │   │   ├── UpdateProcurementRequestDto.php
│   │   │   └── UploadProcurementAttachmentDto.php
│   │   ├── QuickInspectResultDto.php
│   │   ├── QuickLinkCreateDto.php
│   │   ├── QuickLinkUpdateDto.php
│   │   ├── ReclassifyAndDeclareMajorDto.php
│   │   ├── ReclassifyAndLinkProblemDto.php
│   │   ├── ReclassifyTicketDto.php
│   │   ├── ReclassifyTicketResultDto.php
│   │   ├── RecordAuditLogDto.php
│   │   ├── RegularizeCertificationItemDto.php
│   │   ├── RemoveTicketCollaborationDto.php
│   │   ├── RemoveTicketCoRequesterDto.php
│   │   ├── RenderedEmailTemplateDto.php
│   │   ├── ReportExportRequestDto.php
│   │   ├── RequestAdhocApprovalDto.php
│   │   ├── RequestDualControlRemovalDto.php
│   │   ├── RequestEntitlementDto.php
│   │   ├── RequestPermissionGrantDto.php
│   │   ├── RequestRoleAssignmentGrantDto.php
│   │   ├── ResetFailedLoginAttemptsDto.php
│   │   ├── ResolveCiDriftDto.php
│   │   ├── ResolveConflictDto.php
│   │   ├── ResolvedIncidentRoutingDto.php
│   │   ├── ResolveTicketFollowUpDto.php
│   │   ├── SaveAppearanceSettingsDto.php
│   │   ├── SaveBrandingSettingsDto.php
│   │   ├── SaveBroadcastDto.php
│   │   ├── SaveCategoryDto.php
│   │   ├── SaveCertificationScheduleDto.php
│   │   ├── SaveChangeTemplateDto.php
│   │   ├── SaveCiPolicyRuleDto.php
│   │   ├── SaveCmdbTypeTemplateDto.php
│   │   ├── SaveCustomGroupDto.php
│   │   ├── SaveDeploymentTypeDto.php
│   │   ├── SaveEmailNotificationTemplateDto.php
│   │   ├── SaveExternalConnectorDto.php
│   │   ├── SaveGlobalMailSettingsDto.php
│   │   ├── SaveHttpsEnforcementDto.php
│   │   ├── SaveImportExportTemplateDto.php
│   │   ├── SaveIncidentIntakeAreaDto.php
│   │   ├── SaveLdapConfigDto.php
│   │   ├── SaveLdapGroupMappingDto.php
│   │   ├── SaveMailAccountDto.php
│   │   ├── SaveMailCenterProfileDto.php
│   │   ├── SaveMonitoredServiceDto.php
│   │   ├── SaveNotificationPreferencesDto.php
│   │   ├── SaveOidcConfigDto.php
│   │   ├── SaveRoleDataAccessPoliciesDto.php
│   │   ├── SaveServiceCenterDto.php
│   │   ├── SaveSslCertificateDto.php
│   │   ├── SaveTicketTemplateDto.php
│   │   ├── SaveUserDeputyDto.php
│   │   ├── Scim/
│   │   │   ├── CreateScimGroupMappingDto.php
│   │   │   └── CreateScimTokenDto.php
│   │   ├── SendChangeEmailDto.php
│   │   ├── SenderMailboxCheckResultDto.php
│   │   ├── SendTicketEmailDto.php
│   │   ├── SetTicketFollowUpDto.php
│   │   ├── SlaMetricsDto.php
│   │   ├── SmartSearchRequestDto.php
│   │   ├── SmartSearchResponseDto.php
│   │   ├── SslCertificateDetailsDto.php
│   │   ├── SslSettingsDto.php
│   │   ├── SubscribeBroadcastDto.php
│   │   ├── SyncServiceCenterHandlersDto.php
│   │   ├── SystemUpdateComponentDto.php
│   │   ├── SystemUpdateReportDto.php
│   │   ├── TablePreferencesDto.php
│   │   ├── TestLdapBindDto.php
│   │   ├── TestLdapConnectionDto.php
│   │   ├── TestMsGraphConnectionDto.php
│   │   ├── TicketAutoCloseConfigDto.php
│   │   ├── TicketAutoClosePreviewDto.php
│   │   ├── TicketAutoCloseRunResultDto.php
│   │   ├── TicketAutoCloseStatusDto.php
│   │   ├── TicketCustomFieldsViewDto.php
│   │   ├── TicketFilterDto.php
│   │   ├── TicketFollowUpConfigDto.php
│   │   ├── TicketFollowUpRunResultDto.php
│   │   ├── TicketHeartbeatDto.php
│   │   ├── TicketIntakeSnapshotDto.php
│   │   ├── TicketReclassificationEligibilityDto.php
│   │   ├── TicketStateMachineConfigDto.php
│   │   ├── TrackDeflectionEventDto.php
│   │   ├── TransferTicketServiceCenterDto.php
│   │   ├── UnassignCiUserDto.php
│   │   ├── UpdateAiTaskConfigDto.php
│   │   ├── UpdateChangeRequestDto.php
│   │   ├── UpdateCiAccessControlDto.php
│   │   ├── UpdateCmdbApiKeyDto.php
│   │   ├── UpdateConfigurationItemDto.php
│   │   ├── UpdateConfigurationItemStatusDto.php
│   │   ├── UpdateDualControlPermissionsDto.php
│   │   ├── UpdateHolidayDto.php
│   │   ├── UpdateInternalServiceAnkerConnectorDto.php
│   │   ├── UpdateIrmEntitlementDto.php
│   │   ├── UpdateIrmProvisioningConnectorDto.php
│   │   ├── UpdateKbArticleDto.php
│   │   ├── UpdateLlmConfigDto.php
│   │   ├── UpdateLocalizationSettingsDto.php
│   │   ├── UpdateLocationDto.php
│   │   ├── UpdateMaintenanceScheduleDto.php
│   │   ├── UpdateOrgPositionDto.php
│   │   ├── UpdateRoleDto.php
│   │   ├── UpdateRolePermissionsDto.php
│   │   ├── UpdateRoutingRuleDto.php
│   │   ├── UpdateSlaProfileDto.php
│   │   ├── UpdateTargetImportTemplateDto.php
│   │   ├── UpdateUserDto.php
│   │   ├── UpdateUserLocaleDto.php
│   │   ├── UpdateUserLocationDto.php
│   │   ├── UpdateWebhookSubscriptionDto.php
│   │   ├── UploadedFileDto.php
│   │   ├── UserNotificationPreferencesDto.php
│   │   ├── Vulnerability/
│   │   │   ├── AdvisoryProductGroupDto.php
│   │   │   ├── AdvisoryTriageFilterDto.php
│   │   │   ├── AdvisoryVendorGroupDto.php
│   │   │   ├── BulkFindingsActionDto.php
│   │   │   ├── BulkFindingsResultDto.php
│   │   │   ├── BulkTriageAdvisoriesDto.php
│   │   │   ├── BulkTriageResultDto.php
│   │   │   ├── CiSoftwareComponentDto.php
│   │   │   ├── CiSoftwareComponentFilterDto.php
│   │   │   ├── CreateFindingsForNewMatchesDto.php
│   │   │   ├── CreateVulnerabilityAdvisoryDto.php
│   │   │   ├── CreateVulnerabilityCampaignDto.php
│   │   │   ├── CreateVulnerabilityFindingDto.php
│   │   │   ├── DecideVulnerabilityExceptionDto.php
│   │   │   ├── FeedSyncResultDto.php
│   │   │   ├── NormalizedAdvisoryProductDto.php
│   │   │   ├── NormalizedScanBatchDto.php
│   │   │   ├── NormalizedScannerFindingDto.php
│   │   │   ├── NormalizedScannerHostDto.php
│   │   │   ├── ParsedPurlDto.php
│   │   │   ├── RecorrelationRequestDto.php
│   │   │   ├── RecorrelationResultDto.php
│   │   │   ├── RequestVulnerabilityExceptionDto.php
│   │   │   ├── SaveScannerConnectorDto.php
│   │   │   ├── SaveVulnerabilityAutomationRuleDto.php
│   │   │   ├── SaveVulnerabilityExclusionRuleDto.php
│   │   │   ├── SaveVulnerabilityFeedSourceDto.php
│   │   │   ├── SaveVulnerabilityMitigationTemplateDto.php
│   │   │   ├── SaveVulnerabilitySlaPolicyDto.php
│   │   │   ├── SaveVulnerabilityWatchlistDto.php
│   │   │   ├── SbomDocumentSummaryDto.php
│   │   │   ├── SbomHostMetadataDto.php
│   │   │   ├── SbomImportResultDto.php
│   │   │   ├── ScanIngestSummaryDto.php
│   │   │   ├── TriageAdvisoryDto.php
│   │   │   ├── VexExportDocumentDto.php
│   │   │   ├── VexExportOptionsDto.php
│   │   │   ├── VulnerabilityAiDraftDto.php
│   │   │   ├── VulnerabilityDashboardKpiDto.php
│   │   │   ├── VulnerabilityFindingFilterDto.php
│   │   │   ├── VulnerabilityRiskAssessmentDto.php
│   │   │   ├── VulnerabilityTrendPointDto.php
│   │   │   ├── WatchlistPreviewResultDto.php
│   │   │   └── WatchlistSuggestionDto.php
│   │   └── WorkflowStepDefinitionDto.php
│   ├── Enums/                              # PHP 8.2+ Native Backed Enums (Domänenzustände)
│   │   ├── AccessGovernanceEntityType.php
│   │   ├── AccessGovernanceFindingSeverity.php
│   │   ├── AdvisoryMatchType.php
│   │   ├── AiTask.php
│   │   ├── ApplicationDeploymentModel.php
│   │   ├── ApprovalStatus.php
│   │   ├── BrandLogoDisplayMode.php
│   │   ├── BroadcastSeverity.php
│   │   ├── BroadcastStatus.php
│   │   ├── ChangeCategory.php
│   │   ├── ChangeOutcome.php
│   │   ├── ChangePhase.php
│   │   ├── ChangeRiskLevel.php
│   │   ├── ChangeTargetType.php
│   │   ├── CiAccessControlStatus.php
│   │   ├── CiBaselineStatus.php
│   │   ├── CiDriftStatus.php
│   │   ├── CiDriftType.php
│   │   ├── CiNetworkExposure.php
│   │   ├── CiPolicyRuleType.php
│   │   ├── CiPolicySeverity.php
│   │   ├── CiRelationType.php
│   │   ├── CiSecurityCriticality.php
│   │   ├── CiStatus.php
│   │   ├── CiType.php
│   │   ├── CmdbConflictStatus.php
│   │   ├── CmdbNumberCounterScope.php
│   │   ├── CmdbNumberField.php
│   │   ├── CmdbNumberResetPeriod.php
│   │   ├── CmdbProviderType.php
│   │   ├── CmdbQueueStatus.php
│   │   ├── CmdbSyncMode.php
│   │   ├── CmdbSyncStatus.php
│   │   ├── CollisionMode.php
│   │   ├── ColorScheme.php
│   │   ├── ContractDocumentCategory.php
│   │   ├── ContractPolicyRuleType.php
│   │   ├── ContractPolicySeverity.php
│   │   ├── ContractStatus.php
│   │   ├── ContractType.php
│   │   ├── CustomFieldType.php
│   │   ├── DarkModeMood.php
│   │   ├── DataAccessAction.php
│   │   ├── DataPackageFormat.php
│   │   ├── DeflectionAction.php
│   │   ├── DeflectionResultType.php
│   │   ├── DeploymentEnvironment.php
│   │   ├── EmailDirection.php
│   │   ├── EmailRecipientType.php
│   │   ├── ExportFormat.php
│   │   ├── Impact.php
│   │   ├── ImportExportDomain.php
│   │   ├── ImportExportType.php
│   │   ├── ImportJobStatus.php
│   │   ├── ImportMode.php
│   │   ├── ImportTransactionMode.php
│   │   ├── IrmAssignmentType.php
│   │   ├── IrmCampaignPhase.php
│   │   ├── IrmCampaignStatus.php
│   │   ├── IrmCampaignTriggerSource.php
│   │   ├── IrmCampaignType.php
│   │   ├── IrmCertificationInterval.php
│   │   ├── IrmConnectorAuthType.php
│   │   ├── IrmConnectorType.php
│   │   ├── IrmDecision.php
│   │   ├── IrmDeltaStatus.php
│   │   ├── IrmEntitlementMappingField.php
│   │   ├── IrmEntitlementStatus.php
│   │   ├── IrmProvisioningType.php
│   │   ├── IrmQueueAction.php
│   │   ├── IrmQueueStatus.php
│   │   ├── IrmRiskLevel.php
│   │   ├── IrmScheduleComplianceStatus.php
│   │   ├── IrmSollCaptureProvisionMode.php
│   │   ├── IrmUserMappingField.php
│   │   ├── KedbStatus.php
│   │   ├── LdapEncryption.php
│   │   ├── LdapSyncStatus.php
│   │   ├── LicenseModel.php
│   │   ├── LlmProvider.php
│   │   ├── LocationType.php
│   │   ├── LogSeverity.php
│   │   ├── MacroActionType.php
│   │   ├── MailAuthCheckMode.php
│   │   ├── MailPostProcessAction.php
│   │   ├── MailProviderType.php
│   │   ├── MailQuarantineStatus.php
│   │   ├── MailQueueStatus.php
│   │   ├── MailSyncStatus.php
│   │   ├── MajorIncidentEventType.php
│   │   ├── MajorIncidentStatus.php
│   │   ├── MatchConfidence.php
│   │   ├── MIMResponderRole.php
│   │   ├── ModuleRequestStatus.php
│   │   ├── NotificationEvent.php
│   │   ├── NotificationPreset.php
│   │   ├── PermissionGrantStatus.php
│   │   ├── PermissionGrantType.php
│   │   ├── Priority.php
│   │   ├── ProblemStatus.php
│   │   ├── ProcurementDocumentCategory.php
│   │   ├── ProcurementGateStatus.php
│   │   ├── ProcurementSlaStatus.php
│   │   ├── ProcurementStatus.php
│   │   ├── ProcurementTestStatus.php
│   │   ├── ReportType.php
│   │   ├── ScannerIntegrationMode.php
│   │   ├── ScannerProviderType.php
│   │   ├── ScanScope.php
│   │   ├── SenderMailboxCheckStatus.php
│   │   ├── ServiceCenterMemberRole.php
│   │   ├── ServiceCenterSupportLevel.php
│   │   ├── ServiceHealthStatus.php
│   │   ├── SlaStatus.php
│   │   ├── SoftwareComponentSource.php
│   │   ├── StateMachineMode.php
│   │   ├── SystemEmailTemplate.php
│   │   ├── SystemModule.php
│   │   ├── SystemUpdateStatus.php
│   │   ├── TicketCollaborationStatus.php
│   │   ├── TicketCollaborationTargetType.php
│   │   ├── TicketFollowUpStatus.php
│   │   ├── TicketStatus.php
│   │   ├── TicketType.php
│   │   ├── TransferNotificationMode.php
│   │   ├── UnmatchedHostStatus.php
│   │   ├── Urgency.php
│   │   ├── UserRole.php
│   │   ├── VulnerabilityAdvisoryTriageStatus.php
│   │   ├── VulnerabilityAutomationAction.php
│   │   ├── VulnerabilityCampaignStatus.php
│   │   ├── VulnerabilityCorrelationScope.php
│   │   ├── VulnerabilityExceptionStatus.php
│   │   ├── VulnerabilityExceptionType.php
│   │   ├── VulnerabilityExclusionMatchScope.php
│   │   ├── VulnerabilityFeedProvider.php
│   │   ├── VulnerabilityFindingStatus.php
│   │   ├── VulnerabilityItsmTargetType.php
│   │   ├── VulnerabilitySeverity.php
│   │   ├── VulnerabilitySlaStatus.php
│   │   ├── WebhookPayloadFormat.php
│   │   ├── WebhookStatus.php
│   │   ├── WorkflowApproverSource.php
│   │   ├── WorkflowConditionOperator.php
│   │   ├── WorkflowStepStatus.php
│   │   └── WorkflowStepType.php
│   ├── Events/                             # Event-Klassen für Observer-Pattern
│   │   ├── ApprovalDecidedEvent.php
│   │   ├── ApprovalRequestedEvent.php
│   │   ├── Contracts/                      # Event-Interfaces
│   │   │   └── EventListenerInterface.php
│   │   ├── Listeners/                      # Synchrone & asynchrone Event-Listener
│   │   │   ├── CloseChildTicketsListener.php
│   │   │   ├── IrmTicketApprovalListener.php
│   │   │   ├── PauseSlaOnPendingListener.php
│   │   │   ├── QueueCsatFeedbackListener.php
│   │   │   ├── QueueNotificationMailListener.php
│   │   │   ├── QueueProcurementNotificationMailListener.php
│   │   │   ├── QueueWebhookEventListener.php
│   │   │   ├── StartSlaTimerListener.php
│   │   │   └── WorkflowChildTicketListener.php
│   │   ├── ProcurementClarificationAnsweredEvent.php
│   │   ├── ProcurementClarificationRequestedEvent.php
│   │   ├── ProcurementCompletedEvent.php
│   │   ├── ProcurementEmailReceivedEvent.php
│   │   ├── ProcurementGateAssignedEvent.php
│   │   ├── ProcurementRejectedEvent.php
│   │   ├── SlaBreachedEvent.php
│   │   ├── TicketApprovalRejectedEvent.php
│   │   ├── TicketAssignedEvent.php
│   │   ├── TicketCollaborationAddedEvent.php
│   │   ├── TicketCollaborationCompletedEvent.php
│   │   ├── TicketCommentedEvent.php
│   │   ├── TicketCoRequesterAddedEvent.php
│   │   ├── TicketCreatedEvent.php
│   │   ├── TicketEmailReceivedEvent.php
│   │   ├── TicketEmailSentEvent.php
│   │   ├── TicketFullyApprovedEvent.php
│   │   ├── TicketReclassifiedEvent.php
│   │   ├── TicketStatusChangedEvent.php
│   │   └── TicketTransferredEvent.php
│   ├── Exceptions/                         # Domänenspezifische Fehlerklassen
│   │   ├── AuthorizationException.php
│   │   ├── ConflictException.php
│   │   ├── HttpRedirectException.php
│   │   ├── InvalidStateTransitionException.php
│   │   ├── NotFoundException.php
│   │   ├── ScimException.php
│   │   └── ValidationException.php
│   ├── Middleware/                         # HTTP-Middleware (Auth, Csrf, Rbac, Maintenance)
│   │   ├── AuthMiddleware.php
│   │   ├── CsrfMiddleware.php
│   │   ├── DemoModeRestrictionMiddleware.php
│   │   ├── HttpsEnforcementMiddleware.php
│   │   ├── LocaleMiddleware.php
│   │   ├── MaintenanceModeMiddleware.php
│   │   ├── MiddlewareInterface.php
│   │   ├── ModuleEnabledMiddleware.php
│   │   ├── RbacMiddleware.php
│   │   └── RevisorReadOnlyMiddleware.php
│   ├── Models/                             # Fachdatenobjekte & Entitäten (kein SQL, kein PDO)
│   │   ├── AiTaskConfiguration.php
│   │   ├── AppProcurementAttachment.php
│   │   ├── AppProcurementBlueprint.php
│   │   ├── AppProcurementClarification.php
│   │   ├── AppProcurementComment.php
│   │   ├── AppProcurementEmail.php
│   │   ├── AppProcurementGateInstance.php
│   │   ├── AppProcurementGateVote.php
│   │   ├── AppProcurementRequest.php
│   │   ├── AppProcurementSlaPause.php
│   │   ├── AppProcurementTestCase.php
│   │   ├── AssetDisposal.php
│   │   ├── AuditLog.php
│   │   ├── BroadcastSubscriber.php
│   │   ├── CannedResponse.php
│   │   ├── ChangeApproval.php
│   │   ├── ChangeAttachment.php
│   │   ├── ChangeComment.php
│   │   ├── ChangeDeploymentType.php
│   │   ├── ChangeEmail.php
│   │   ├── ChangeRequest.php
│   │   ├── ChangeSubtask.php
│   │   ├── ChangeTemplate.php
│   │   ├── ChangeWorkflowStep.php
│   │   ├── CiBaseline.php
│   │   ├── CiBaselineItem.php
│   │   ├── CiChangeAttribute.php
│   │   ├── CiDrift.php
│   │   ├── CiPolicyRule.php
│   │   ├── CiPolicyViolation.php
│   │   ├── CiRelationship.php
│   │   ├── CiSoftwareComponent.php
│   │   ├── CiTopologyEdge.php
│   │   ├── CiTopologyNode.php
│   │   ├── CiUserAssignment.php
│   │   ├── CmdbApiKey.php
│   │   ├── CmdbExternalConnector.php
│   │   ├── CmdbSyncConflict.php
│   │   ├── CmdbSyncQueueItem.php
│   │   ├── CmdbTypeTemplate.php
│   │   ├── ConfigurationItem.php
│   │   ├── Contract.php
│   │   ├── ContractAttachment.php
│   │   ├── ContractPolicyRule.php
│   │   ├── ContractPolicyViolation.php
│   │   ├── CustomCiType.php
│   │   ├── CustomGroup.php
│   │   ├── DataAccessPolicy.php
│   │   ├── EmailNotificationTemplate.php
│   │   ├── GdprCleanupLog.php
│   │   ├── Holiday.php
│   │   ├── ImportExportTemplate.php
│   │   ├── ImportJob.php
│   │   ├── IncidentIntakeArea.php
│   │   ├── IrmCertificationCampaign.php
│   │   ├── IrmCertificationItem.php
│   │   ├── IrmCertificationSchedule.php
│   │   ├── IrmEntitlement.php
│   │   ├── IrmProvisioningConnector.php
│   │   ├── IrmProvisioningQueueItem.php
│   │   ├── IrmTargetImportTemplate.php
│   │   ├── IrmTargetSystemSnapshot.php
│   │   ├── IrmTargetSystemSnapshotItem.php
│   │   ├── IrmUserEntitlement.php
│   │   ├── KbArticle.php
│   │   ├── KnownError.php
│   │   ├── LdapConfig.php
│   │   ├── LdapGroupMapping.php
│   │   ├── LdapUserRecord.php
│   │   ├── LicenseAssignment.php
│   │   ├── LlmConfiguration.php
│   │   ├── Location.php
│   │   ├── MailAccount.php
│   │   ├── MailCenterProfile.php
│   │   ├── MailIngestLog.php
│   │   ├── MailQuarantineAttachment.php
│   │   ├── MailQueueItem.php
│   │   ├── MajorIncident.php
│   │   ├── MajorIncidentResponder.php
│   │   ├── MajorIncidentTimelineEntry.php
│   │   ├── ModuleActivationRequest.php
│   │   ├── MonitoredService.php
│   │   ├── MonitoringApiToken.php
│   │   ├── OidcConfig.php
│   │   ├── OrgPosition.php
│   │   ├── PasswordReset.php
│   │   ├── Permission.php
│   │   ├── PermissionGrantRequest.php
│   │   ├── Problem.php
│   │   ├── ProblemAssetLink.php
│   │   ├── ProblemIncidentLink.php
│   │   ├── Role.php
│   │   ├── RoutingRule.php
│   │   ├── ScimApiToken.php
│   │   ├── ScimGroupMapping.php
│   │   ├── ServiceCatalogItem.php
│   │   ├── ServiceCenter.php
│   │   ├── ServiceCenterGroup.php
│   │   ├── ServiceIncidentBroadcast.php
│   │   ├── SlaPause.php
│   │   ├── SlaProfile.php
│   │   ├── SoftwareLicense.php
│   │   ├── Ticket.php
│   │   ├── TicketApproval.php
│   │   ├── TicketApprovalVote.php
│   │   ├── TicketAssetLink.php
│   │   ├── TicketAttachment.php
│   │   ├── TicketCategory.php
│   │   ├── TicketCollaboration.php
│   │   ├── TicketComment.php
│   │   ├── TicketCoRequester.php
│   │   ├── TicketDeflectionLog.php
│   │   ├── TicketEmail.php
│   │   ├── TicketFeedback.php
│   │   ├── TicketFollowUp.php
│   │   ├── TicketLock.php
│   │   ├── TicketMacro.php
│   │   ├── TicketMacroAction.php
│   │   ├── TicketNumberAlias.php
│   │   ├── TicketSubtask.php
│   │   ├── TicketWorkflowStep.php
│   │   ├── User.php
│   │   ├── UserDeputy.php
│   │   ├── UserPosition.php
│   │   ├── UserQuickLink.php
│   │   ├── VulnerabilityAdvisory.php
│   │   ├── VulnerabilityAdvisoryMatch.php
│   │   ├── VulnerabilityAdvisoryProduct.php
│   │   ├── VulnerabilityAutomationRule.php
│   │   ├── VulnerabilityCampaign.php
│   │   ├── VulnerabilityComment.php
│   │   ├── VulnerabilityCorrelationRun.php
│   │   ├── VulnerabilityException.php
│   │   ├── VulnerabilityExclusionRule.php
│   │   ├── VulnerabilityFeedSource.php
│   │   ├── VulnerabilityFeedSyncRun.php
│   │   ├── VulnerabilityFinding.php
│   │   ├── VulnerabilityFindingSource.php
│   │   ├── VulnerabilityItsmLink.php
│   │   ├── VulnerabilityMetricSnapshot.php
│   │   ├── VulnerabilityMitigationTemplate.php
│   │   ├── VulnerabilityScannerConnector.php
│   │   ├── VulnerabilityScanRun.php
│   │   ├── VulnerabilitySlaPolicy.php
│   │   ├── VulnerabilityUnmatchedHost.php
│   │   ├── VulnerabilityWatchlist.php
│   │   ├── WebhookQueueItem.php
│   │   └── WebhookSubscription.php
│   ├── Repositories/                       # PDO-Persistenzschicht (Prepared Statements, kein SQL in Controllern)
│   │   ├── AiTaskConfigurationRepository.php
│   │   ├── AppProcurementBlueprintRepository.php
│   │   ├── AppProcurementEmailRepository.php
│   │   ├── AppProcurementGateRepository.php
│   │   ├── AppProcurementRepository.php
│   │   ├── AppProcurementSlaRepository.php
│   │   ├── AppProcurementTestCaseRepository.php
│   │   ├── AssetDisposalRepository.php
│   │   ├── AuditLogRepository.php
│   │   ├── CannedResponseRepository.php
│   │   ├── ChangeEmailRepository.php
│   │   ├── ChangeManagementRepository.php
│   │   ├── ChangeTemplateRepository.php
│   │   ├── ChangeWorkflowRepository.php
│   │   ├── CiBaselineRepository.php
│   │   ├── CiChangeAttributeRepository.php
│   │   ├── CiDriftRepository.php
│   │   ├── CiPolicyRepository.php
│   │   ├── CiSoftwareComponentRepository.php
│   │   ├── CiTopologyRepository.php
│   │   ├── CiUserAssignmentRepository.php
│   │   ├── CmdbApiKeyRepository.php
│   │   ├── CmdbExternalConnectorRepository.php
│   │   ├── CmdbNumberSequenceRepository.php
│   │   ├── CmdbRepository.php
│   │   ├── CmdbSyncConflictRepository.php
│   │   ├── CmdbSyncQueueRepository.php
│   │   ├── CmdbTypeTemplateRepository.php
│   │   ├── ContractAttachmentRepository.php
│   │   ├── ContractPolicyRepository.php
│   │   ├── ContractRepository.php
│   │   ├── CsatRepository.php
│   │   ├── CustomGroupRepository.php
│   │   ├── DataAccessPolicyRepository.php
│   │   ├── EmailNotificationTemplateRepository.php
│   │   ├── ImportExportTemplateRepository.php
│   │   ├── ImportJobRepository.php
│   │   ├── IncidentIntakeAreaRepository.php
│   │   ├── IrmCertificationScheduleRepository.php
│   │   ├── IrmProvisioningConnectorRepository.php
│   │   ├── IrmRepository.php
│   │   ├── IrmTargetSystemRepository.php
│   │   ├── KnowledgeBaseRepository.php
│   │   ├── LdapConfigRepository.php
│   │   ├── LdapGroupMappingRepository.php
│   │   ├── LlmConfigurationRepository.php
│   │   ├── LocationRepository.php
│   │   ├── MailAccountRepository.php
│   │   ├── MailCenterProfileRepository.php
│   │   ├── MailMonitorRepository.php
│   │   ├── MailSettingsRepository.php
│   │   ├── MajorIncidentRepository.php
│   │   ├── MajorIncidentTimelineRepository.php
│   │   ├── ModuleRepository.php
│   │   ├── MonitoringTokenRepository.php
│   │   ├── NotificationPreferenceRepository.php
│   │   ├── OidcConfigRepository.php
│   │   ├── PasswordResetRepository.php
│   │   ├── PermissionGrantRequestRepository.php
│   │   ├── PermissionRepository.php
│   │   ├── ProblemLinkRepository.php
│   │   ├── ProblemRepository.php
│   │   ├── ReportingRepository.php
│   │   ├── RoleRepository.php
│   │   ├── ScimMappingRepository.php
│   │   ├── ScimTokenRepository.php
│   │   ├── ServiceCatalogRepository.php
│   │   ├── ServiceCenterRepository.php
│   │   ├── SlaRepository.php
│   │   ├── SoftwareLicenseRepository.php
│   │   ├── SslSettingsRepository.php
│   │   ├── StatusPageRepository.php
│   │   ├── TicketCategoryRepository.php
│   │   ├── TicketCollaborationRepository.php
│   │   ├── TicketCoRequesterRepository.php
│   │   ├── TicketDeflectionLogRepository.php
│   │   ├── TicketEmailRepository.php
│   │   ├── TicketFollowUpRepository.php
│   │   ├── TicketMacroRepository.php
│   │   ├── TicketNumberAliasRepository.php
│   │   ├── TicketRepository.php
│   │   ├── UserDeputyRepository.php
│   │   ├── UserQuickLinkRepository.php
│   │   ├── UserRepository.php
│   │   ├── VulnerabilityAdvisoryRepository.php
│   │   ├── VulnerabilityCampaignRepository.php
│   │   ├── VulnerabilityCorrelationRunRepository.php
│   │   ├── VulnerabilityExceptionRepository.php
│   │   ├── VulnerabilityExclusionRuleRepository.php
│   │   ├── VulnerabilityFeedRepository.php
│   │   ├── VulnerabilityFindingRepository.php
│   │   ├── VulnerabilityMetricSnapshotRepository.php
│   │   ├── VulnerabilityMitigationTemplateRepository.php
│   │   ├── VulnerabilityScannerRepository.php
│   │   ├── VulnerabilitySlaPolicyRepository.php
│   │   ├── WebhookRepository.php
│   │   └── WorkflowRepository.php
│   └── Services/                           # ITIL-Geschäftslogik & Transaktionshoheit (Services)
│       ├── AccessGovernanceService.php
│       ├── AiConfigurationService.php
│       ├── AppProcurementAccessService.php
│       ├── AppProcurementAiAssistantService.php
│       ├── AppProcurementBlueprintService.php
│       ├── AppProcurementPdfService.php
│       ├── AppProcurementReportingService.php
│       ├── AppProcurementService.php
│       ├── AppProcurementSlaService.php
│       ├── AppProcurementTestService.php
│       ├── ApprovalHubService.php
│       ├── ApprovalWorkflowService.php
│       ├── AssetDisposalService.php
│       ├── AssetLabelService.php
│       ├── AttachmentService.php
│       ├── AuditLoggerService.php
│       ├── AuthService.php
│       ├── BareMetalSetupService.php
│       ├── BrandingService.php
│       ├── CannedResponseService.php
│       ├── CategoryService.php
│       ├── ChangeEmailService.php
│       ├── ChangeManagementService.php
│       ├── ChangeTemplateService.php
│       ├── ChangeWorkflowService.php
│       ├── CiAssignmentService.php
│       ├── CiBaselineService.php
│       ├── CiChangeExecutionService.php
│       ├── CiDriftDetectionService.php
│       ├── CiPolicyEvaluationService.php
│       ├── CiTopologyService.php
│       ├── Cmdb/
│       │   ├── ExternalCmdbAdapterFactory.php
│       │   ├── ExternalCmdbAdapterInterface.php
│       │   └── IdoitJsonRpcAdapter.php
│       ├── CmdbDiscoveryService.php
│       ├── CmdbNumberingService.php
│       ├── CmdbService.php
│       ├── ColorSchemeService.php
│       ├── ContractAttachmentService.php
│       ├── ContractPolicyEvaluationService.php
│       ├── Contracts/                      # Service-Interfaces & Verträge
│       │   ├── LdapClientInterface.php
│       │   └── MsGraphClientInterface.php
│       ├── ContractService.php
│       ├── CsatService.php
│       ├── CustomGroupService.php
│       ├── DataAccessPolicyService.php
│       ├── DatabaseGrantGeneratorService.php
│       ├── DatabaseMigrationService.php
│       ├── DataPackageService.php
│       ├── DataSampleGeneratorService.php
│       ├── DemoModeService.php
│       ├── DocumentationLocaleService.php
│       ├── DocumentationVisibilityService.php
│       ├── EmailAuthenticationService.php
│       ├── EmailTemplateService.php
│       ├── ExportService.php
│       ├── ExternalCmdbConflictService.php
│       ├── ExternalCmdbSyncService.php
│       ├── ExternalCmdbWriteBackService.php
│       ├── GdprAnonymizerService.php
│       ├── GlobalSearchService.php
│       ├── ImapIngestService.php
│       ├── ImportExport/                   # Domänen-spezifische Import/Export-Handler
│       │   ├── ActorScopedImportExportHandlerInterface.php
│       │   ├── CmdbImportExportHandler.php
│       │   ├── ContractImportExportHandler.php
│       │   ├── CsvParser.php
│       │   ├── DataPackageArchiveCodec.php
│       │   ├── DomainImportExportCapabilitiesInterface.php
│       │   ├── DomainImportExportHandlerInterface.php
│       │   ├── ImportExportRegistry.php
│       │   ├── ImportFieldAutoMapper.php
│       │   ├── IrmImportExportHandler.php
│       │   ├── JsonParser.php
│       │   ├── KnowledgeImportExportHandler.php
│       │   ├── LocationImportExportHandler.php
│       │   ├── ServiceDeskImportExportHandler.php
│       │   ├── UserImportExportHandler.php
│       │   └── ValidationResultDto.php
│       ├── ImportExportTemplateService.php
│       ├── ImportService.php
│       ├── IncidentIntakeAreaService.php
│       ├── IncidentIntakeService.php
│       ├── IrmCertificationScheduleService.php
│       ├── IrmLifecycleService.php
│       ├── IrmProvisioningConnectorService.php
│       ├── IrmProvisioningService.php
│       ├── IrmService.php
│       ├── IrmServiceAnkerConnectorService.php
│       ├── IrmTargetSystemService.php
│       ├── KnowledgeBaseService.php
│       ├── LdapAuthService.php
│       ├── LdapClientService.php
│       ├── LdapSyncService.php
│       ├── LicenseComplianceService.php
│       ├── Llm/                            # LLM-Clients & KI-Integration (Ollama)
│       │   ├── AiPromptSanitizer.php
│       │   └── OllamaClient.php
│       ├── LlmConfigurationService.php
│       ├── LocaleService.php
│       ├── LocationService.php
│       ├── LogRotationService.php
│       ├── MacroExecutionService.php
│       ├── MailAccountService.php
│       ├── MailAdministrationService.php
│       ├── MailMonitorService.php
│       ├── MaintenanceModeService.php
│       ├── MajorIncidentService.php
│       ├── ModuleManagementService.php
│       ├── MonitoringIngestService.php
│       ├── MsGraphClientService.php
│       ├── NavigationService.php
│       ├── NotificationPreferenceService.php
│       ├── OidcAuthService.php
│       ├── PasswordResetService.php
│       ├── PriorityMatrixService.php
│       ├── ProblemService.php
│       ├── ProcurementDocumentExtractorService.php
│       ├── ProcurementEmailService.php
│       ├── ReportingService.php
│       ├── RoleService.php
│       ├── RoutingRuleService.php
│       ├── SbomImportService.php
│       ├── ScimProvisioningService.php
│       ├── ServiceCatalogValidator.php
│       ├── ServiceCenterScopeService.php
│       ├── ServiceCenterService.php
│       ├── SlaCalculatorService.php
│       ├── SmartSearchService.php
│       ├── SmtpQueueService.php
│       ├── SslCertificateService.php
│       ├── StatusPageService.php
│       ├── SystemHealthService.php
│       ├── SystemLogService.php
│       ├── SystemUpdateCheckService.php
│       ├── TemplateManagementService.php
│       ├── TicketAiAssistantService.php
│       ├── TicketAutoCloseService.php
│       ├── TicketCollaborationService.php
│       ├── TicketCoRequesterService.php
│       ├── TicketCustomFieldFormatterService.php
│       ├── TicketDeflectionService.php
│       ├── TicketEmailService.php
│       ├── TicketFollowUpService.php
│       ├── TicketReclassificationService.php
│       ├── TicketService.php
│       ├── TicketStateMachine.php
│       ├── TicketTransferService.php
│       ├── TotpService.php
│       ├── UserDeputyService.php
│       ├── UserQuickLinkService.php
│       ├── UserService.php
│       ├── UserUiPreferenceService.php
│       ├── Vulnerability/
│       │   ├── CertBundRssFeedAdapter.php
│       │   ├── CisaKevFeedAdapter.php
│       │   ├── ConfigurableCsvScannerAdapter.php
│       │   ├── CsafFeedAdapter.php
│       │   ├── DefenderTvmScannerAdapter.php
│       │   ├── FirstEpssFeedAdapter.php
│       │   ├── GenericJsonScannerAdapter.php
│       │   ├── NvdCveFeedAdapter.php
│       │   ├── OpenVasScannerAdapter.php
│       │   ├── OsvFeedAdapter.php
│       │   ├── PackageVersionComparator.php
│       │   ├── PurlHelper.php
│       │   ├── QualysVmdrScannerAdapter.php
│       │   ├── SarifScannerAdapter.php
│       │   ├── ScannerAdapterFactory.php
│       │   ├── ScannerAdapterInterface.php
│       │   ├── TenableScannerAdapter.php
│       │   ├── VulnerabilityFeedAdapterFactory.php
│       │   ├── VulnerabilityFeedAdapterInterface.php
│       │   ├── VulnerabilityHttpClient.php
│       │   ├── VulnerabilityProductNormalizer.php
│       │   └── WazuhScannerAdapter.php
│       ├── VulnerabilityAccessService.php
│       ├── VulnerabilityAiAssistantService.php
│       ├── VulnerabilityAssetMatcherService.php
│       ├── VulnerabilityCorrelationService.php
│       ├── VulnerabilityExceptionService.php
│       ├── VulnerabilityExclusionService.php
│       ├── VulnerabilityFeedSyncService.php
│       ├── VulnerabilityItsmBridgeService.php
│       ├── VulnerabilityMitigationTemplateService.php
│       ├── VulnerabilityNotificationService.php
│       ├── VulnerabilityPdfReportService.php
│       ├── VulnerabilityReportingService.php
│       ├── VulnerabilityRiskScoringService.php
│       ├── VulnerabilityScannerIngestService.php
│       ├── VulnerabilityService.php
│       ├── VulnerabilitySlaService.php
│       ├── VulnerabilityTriageService.php
│       ├── VulnerabilityVexExportService.php
│       └── WebhookQueueService.php
├── bin/                                    # Wartungs-, Test- & Dokumentationsskripte
│   ├── generate_db_grants.php
│   ├── generate_folder_tree.php            # Automatisierter FolderTree-Generator
│   ├── install-hooks.sh                    # Aktiviert Git-Pre-Commit-Hooks lokal
│   ├── migrate.php
│   ├── render_diagrams.php                 # CLI-Batch-Brücke zum nativen SVG-Rendering von Mermaid-Diagrammen (MkDocs / serviceanker.org)
│   ├── serviceanker-linux-sbom.sh          # Abhängigkeitsfreier POSIX-sh Linux-SBOM-Generator & API-Push-Client (CycloneDX 1.5, dpkg/rpm/apk)
│   ├── sync_doc_version.php                # Synchronisiert Versionszeilen aller verwalteten DE/EN-Dokumente mit VERSION
│   ├── test.php                            # CLI-Test-Runner für PHP-Unit-Tests
│   ├── verify_docs.php                     # Documentation-as-Code Integritätsprüfer
│   └── worker.php                          # Hintergrund-Worker für asynchrone Tasks
├── CHANGELOG.md                            # Chronologische Release- & Änderungshistorie (Keep a Changelog)
├── cli/                                    # Konsolenskripte & Cronjob-Worker (CLI-Ausführung)
│   ├── bootstrap_cli.php
│   ├── cron_contract_monitor.php
│   ├── cron_external_cmdb_sync.php
│   ├── cron_gdpr_cleanup.php
│   ├── cron_irm_lifecycle.php
│   ├── cron_irm_provision.php
│   ├── cron_log_rotation.php
│   ├── cron_mail_ingest.php
│   ├── cron_mail_queue.php
│   ├── cron_procurement_sla_check.php
│   ├── cron_sacm_policy_audit.php
│   ├── cron_sla_check.php
│   ├── cron_ticket_auto_close.php
│   ├── cron_ticket_follow_up.php
│   ├── cron_vulnerability_feed_sync.php
│   ├── cron_vulnerability_recorrelate.php
│   ├── cron_vulnerability_scanner_sync.php
│   ├── cron_vulnerability_sla_check.php
│   ├── cron_webhook_queue.php
│   ├── generate_db_grants.php
│   ├── generate_install_report.php
│   ├── import_vulnerability_feed_offline.php
│   ├── ldap_sync.php
│   ├── migrate.php                         # Führt neue SQL-Migrationen transaktional aus
│   ├── reset_demo.php
│   ├── seed.php                            # Spielt Basis-Rollen und Test-User ein
│   ├── seed_irm.php
│   ├── setup_baremetal.php
│   └── worker_cmdb_sync_queue.php
├── CODE_OF_CONDUCT.md                      # Verhaltenskodex für die Community (Contributor Covenant)
├── CONTRIBUTING.md                         # Leitfaden für Community-Beiträge, DCO & Qualitäts-Checks
├── database/                               # Datenbank-Versionierung & Seeds
│   ├── migrations/                         # Chronologisch nummerierte SQL-Migrationen
│   │   ├── 001_init_core_rbac_audit.sql
│   │   ├── 002_create_tickets_and_comments.sql
│   │   ├── 003_create_sla_and_holidays.sql
│   │   ├── 004_create_cmdb_and_approvals.sql
│   │   ├── 005_enterprise_reporting_and_gdpr.sql
│   │   ├── 006_extend_templates_and_catalog.sql
│   │   ├── 007_create_service_centers.sql
│   │   ├── 008_create_ldap_configuration.sql
│   │   ├── 009_extend_rbac_and_user_management.sql
│   │   ├── 010_create_mail_accounts_ms_graph.sql
│   │   ├── 011_create_mail_administration_and_monitor.sql
│   │   ├── 012_create_status_page_and_maintenance.sql
│   │   ├── 013_create_cmdb_qr_and_discovery.sql
│   │   ├── 014_create_webhooks.sql
│   │   ├── 015_add_keywords_and_llm_deflection.sql
│   │   ├── 017_ticket_email_communication.sql
│   │   ├── 018_assign_deflection_use_to_all_roles.sql
│   │   ├── 019_create_csat_feedback_and_options.sql
│   │   ├── 020_sla_matrix_and_rules_enhancements.sql
│   │   ├── 021_service_center_decommission_and_groups.sql
│   │   ├── 022_create_password_resets.sql
│   │   ├── 023_create_ssl_settings.sql
│   │   ├── 024_extend_catalog_templates_and_workflows.sql
│   │   ├── 025_create_identity_and_rights_management_irm.sql
│   │   ├── 026_create_external_database_permissions.sql
│   │   ├── 027_create_import_export_module.sql
│   │   ├── 028_complex_workflows_and_orchestration.sql
│   │   ├── 029_create_audit_view_ip_permission_and_dual_control.sql
│   │   ├── 030_create_enterprise_change_management.sql
│   │   ├── 031_add_positions_to_cmdb_cis.sql
│   │   ├── 032_create_irm_target_system_imports_and_reconciliation.sql
│   │   ├── 033_create_cmdb_type_templates.sql
│   │   ├── 034_add_subtask_templates_to_service_catalog_items.sql
│   │   ├── 035_create_module_management_and_dual_control.sql
│   │   ├── 036_ticket_activity_and_user_reads.sql
│   │   ├── 037_create_ai_task_configurations.sql
│   │   ├── 038_integrate_ai_domain_assistants.sql
│   │   ├── 039_add_is_sla_enabled_to_service_catalog_items.sql
│   │   ├── 040_create_problem_management.sql
│   │   ├── 041_create_major_incident_management.sql
│   │   ├── 042_create_canned_responses_and_macros.sql
│   │   ├── 043_create_contracts_and_licenses.sql
│   │   ├── 044_create_oidc_and_mfa.sql
│   │   ├── 045_create_scim_provisioning.sql
│   │   ├── 046_create_user_notification_preferences.sql
│   │   ├── 047_extend_approvals_with_positions_groups_and_deputies.sql
│   │   ├── 048_create_user_quick_links.sql
│   │   ├── 049_create_dynamic_dual_control_and_privileged_roles.sql
│   │   ├── 050_create_service_configuration_management_sacm.sql
│   │   ├── 051_create_category_management_and_service_center_mapping.sql
│   │   ├── 052_external_cmdb_connectors_and_sync_queue.sql
│   │   ├── 053_create_application_procurement_and_onboarding.sql
│   │   ├── 054_update_application_procurement_enterprise_governance.sql
│   │   ├── 055_add_procurement_ownership_and_triage_support.sql
│   │   ├── 056_add_target_ci_type_to_procurement.sql
│   │   ├── 057_add_governance_form_schema_to_blueprints.sql
│   │   ├── 058_add_procurement_gate_assign_permission.sql
│   │   ├── 059_add_procurement_functional_admin_and_roles.sql
│   │   ├── 060_create_app_procurement_test_cases.sql
│   │   ├── 061_add_procurement_notifications_and_blueprint_recipients.sql
│   │   ├── 062_add_replaces_procurement_id.sql
│   │   ├── 063_add_procurement_blueprint_allowed_service_centers.sql
│   │   ├── 064_add_procurement_slas_and_reporting.sql
│   │   ├── 065_add_webhook_secret_to_cmdb_connectors.sql
│   │   ├── 066_add_email_notification_templates.sql
│   │   ├── 067_harden_dual_control_defaults_and_removal.sql
│   │   ├── 068_decouple_change_management.sql
│   │   ├── 069_harden_security_dual_control_permissions.sql
│   │   ├── 070_cleanup_legacy_change_tickets.sql
│   │   ├── 071_add_procurement_email_communication.sql
│   │   ├── 072_add_internationalization_support.sql
│   │   ├── 073_add_user_ui_preferences.sql
│   │   ├── 074_add_ticket_collaboration_and_adhoc_approvals.sql
│   │   ├── 075_harden_approval_authorization_and_override.sql
│   │   ├── 076_add_center_transfer_notification_mode.sql
│   │   ├── 077_create_vulnerability_management_core.sql
│   │   ├── 078_create_vulnerability_feeds_and_watchlists.sql
│   │   ├── 079_create_vulnerability_scanner_connectors.sql
│   │   ├── 080_create_vulnerability_campaigns_and_automation.sql
│   │   ├── 081_create_vulnerability_exclusion_rules.sql
│   │   ├── 082_create_vulnerability_correlation_runs.sql
│   │   ├── 083_create_vulnerability_mitigation_templates_and_renewals.sql
│   │   ├── 084_create_vulnerability_metric_snapshots.sql
│   │   ├── 085_widen_vulnerability_cvss_vector_columns.sql
│   │   ├── 086_expand_asset_manager_role_permissions.sql
│   │   ├── 087_add_service_center_teamlead_scope.sql
│   │   ├── 088_irm_provisioning_connectors_and_queue_tickets.sql
│   │   ├── 089_create_irm_certification_schedules.sql
│   │   ├── 090_add_combined_certification_and_access_control.sql
│   │   ├── 091_add_cmdb_numbering_templates.sql
│   │   ├── 092_add_custom_cmdb_device_types.sql
│   │   ├── 093_extend_contracts_documents_and_policies.sql
│   │   ├── 094_add_ticket_auto_close.sql
│   │   ├── 095_extend_cmdb_health_policies.sql
│   │   ├── 096_add_ticket_co_requesters.sql
│   │   ├── 097_add_users_last_totp_time_step.sql
│   │   ├── 098_add_service_center_users_source.sql
│   │   ├── 099_secure_inbound_mail_threading_and_quarantine.sql
│   │   ├── 100_harden_machine_api_scopes.sql
│   │   ├── 101_add_ticket_number_aliases.sql
│   │   ├── 102_reset_initial_ticket_customer_response_flag.sql
│   │   ├── 103_add_ticket_follow_ups.sql
│   │   ├── 104_add_irm_internal_serviceanker_connector.sql
│   │   ├── 105_irm_internal_connector_dual_control_bridge.sql
│   │   ├── 106_add_locations_and_personal_ci_assignments.sql
│   │   ├── 107_add_guided_incident_intake_and_ci_routing.sql
│   │   ├── 108_add_ticket_intake_snapshot.sql
│   │   ├── 109_add_system_logs_permission.sql
│   │   ├── 110_add_irm_queue_force_manual_ticket.sql
│   │   ├── 111_add_data_access_policies_and_permissions.sql
│   │   ├── mysql/
│   │   │   ├── 001_init_core_rbac_audit.sql
│   │   │   ├── 002_create_tickets_and_comments.sql
│   │   │   ├── 003_create_sla_and_holidays.sql
│   │   │   ├── 004_create_cmdb_and_approvals.sql
│   │   │   ├── 005_enterprise_reporting_and_gdpr.sql
│   │   │   ├── 006_extend_templates_and_catalog.sql
│   │   │   ├── 007_create_service_centers.sql
│   │   │   ├── 008_create_ldap_configuration.sql
│   │   │   ├── 009_extend_rbac_and_user_management.sql
│   │   │   ├── 010_create_mail_accounts_ms_graph.sql
│   │   │   ├── 011_create_mail_administration_and_monitor.sql
│   │   │   ├── 012_create_status_page_and_maintenance.sql
│   │   │   ├── 013_create_cmdb_qr_and_discovery.sql
│   │   │   ├── 014_create_webhooks.sql
│   │   │   ├── 015_add_keywords_and_llm_deflection.sql
│   │   │   ├── 017_ticket_email_communication.sql
│   │   │   ├── 018_assign_deflection_use_to_all_roles.sql
│   │   │   ├── 019_create_csat_feedback_and_options.sql
│   │   │   ├── 020_sla_matrix_and_rules_enhancements.sql
│   │   │   ├── 021_service_center_decommission_and_groups.sql
│   │   │   ├── 022_create_password_resets.sql
│   │   │   ├── 023_create_ssl_settings.sql
│   │   │   ├── 024_extend_catalog_templates_and_workflows.sql
│   │   │   ├── 025_create_identity_and_rights_management_irm.sql
│   │   │   ├── 026_create_external_database_permissions.sql
│   │   │   ├── 027_create_import_export_module.sql
│   │   │   ├── 028_complex_workflows_and_orchestration.sql
│   │   │   ├── 029_create_audit_view_ip_permission_and_dual_control.sql
│   │   │   ├── 030_create_enterprise_change_management.sql
│   │   │   ├── 031_add_positions_to_cmdb_cis.sql
│   │   │   ├── 032_create_irm_target_system_imports_and_reconciliation.sql
│   │   │   ├── 033_create_cmdb_type_templates.sql
│   │   │   ├── 034_add_subtask_templates_to_service_catalog_items.sql
│   │   │   ├── 035_create_module_management_and_dual_control.sql
│   │   │   ├── 036_ticket_activity_and_user_reads.sql
│   │   │   ├── 037_create_ai_task_configurations.sql
│   │   │   ├── 038_integrate_ai_domain_assistants.sql
│   │   │   ├── 039_add_is_sla_enabled_to_service_catalog_items.sql
│   │   │   ├── 040_create_problem_management.sql
│   │   │   ├── 041_create_major_incident_management.sql
│   │   │   ├── 042_create_canned_responses_and_macros.sql
│   │   │   ├── 043_create_contracts_and_licenses.sql
│   │   │   ├── 044_create_oidc_and_mfa.sql
│   │   │   ├── 045_create_scim_provisioning.sql
│   │   │   ├── 046_create_user_notification_preferences.sql
│   │   │   ├── 047_extend_approvals_with_positions_groups_and_deputies.sql
│   │   │   ├── 048_create_user_quick_links.sql
│   │   │   ├── 049_create_dynamic_dual_control_and_privileged_roles.sql
│   │   │   ├── 050_create_service_configuration_management_sacm.sql
│   │   │   ├── 051_create_category_management_and_service_center_mapping.sql
│   │   │   ├── 052_external_cmdb_connectors_and_sync_queue.sql
│   │   │   ├── 053_create_application_procurement_and_onboarding.sql
│   │   │   ├── 054_update_application_procurement_enterprise_governance.sql
│   │   │   ├── 055_add_procurement_ownership_and_triage_support.sql
│   │   │   ├── 056_add_target_ci_type_to_procurement.sql
│   │   │   ├── 057_add_governance_form_schema_to_blueprints.sql
│   │   │   ├── 058_add_procurement_gate_assign_permission.sql
│   │   │   ├── 059_add_procurement_functional_admin_and_roles.sql
│   │   │   ├── 060_create_app_procurement_test_cases.sql
│   │   │   ├── 061_add_procurement_notifications_and_blueprint_recipients.sql
│   │   │   ├── 062_add_replaces_procurement_id.sql
│   │   │   ├── 063_add_procurement_blueprint_allowed_service_centers.sql
│   │   │   ├── 064_add_procurement_slas_and_reporting.sql
│   │   │   ├── 065_add_webhook_secret_to_cmdb_connectors.sql
│   │   │   ├── 066_add_email_notification_templates.sql
│   │   │   ├── 067_harden_dual_control_defaults_and_removal.sql
│   │   │   ├── 068_decouple_change_management.sql
│   │   │   ├── 069_harden_security_dual_control_permissions.sql
│   │   │   ├── 070_cleanup_legacy_change_tickets.sql
│   │   │   ├── 071_add_procurement_email_communication.sql
│   │   │   ├── 072_add_internationalization_support.sql
│   │   │   ├── 073_add_user_ui_preferences.sql
│   │   │   ├── 074_add_ticket_collaboration_and_adhoc_approvals.sql
│   │   │   ├── 075_harden_approval_authorization_and_override.sql
│   │   │   ├── 076_add_center_transfer_notification_mode.sql
│   │   │   ├── 077_create_vulnerability_management_core.sql
│   │   │   ├── 078_create_vulnerability_feeds_and_watchlists.sql
│   │   │   ├── 079_create_vulnerability_scanner_connectors.sql
│   │   │   ├── 080_create_vulnerability_campaigns_and_automation.sql
│   │   │   ├── 081_create_vulnerability_exclusion_rules.sql
│   │   │   ├── 082_create_vulnerability_correlation_runs.sql
│   │   │   ├── 083_create_vulnerability_mitigation_templates_and_renewals.sql
│   │   │   ├── 084_create_vulnerability_metric_snapshots.sql
│   │   │   ├── 085_widen_vulnerability_cvss_vector_columns.sql
│   │   │   ├── 086_expand_asset_manager_role_permissions.sql
│   │   │   ├── 087_add_service_center_teamlead_scope.sql
│   │   │   ├── 088_irm_provisioning_connectors_and_queue_tickets.sql
│   │   │   ├── 089_create_irm_certification_schedules.sql
│   │   │   ├── 090_add_combined_certification_and_access_control.sql
│   │   │   ├── 091_add_cmdb_numbering_templates.sql
│   │   │   ├── 092_add_custom_cmdb_device_types.sql
│   │   │   ├── 093_extend_contracts_documents_and_policies.sql
│   │   │   ├── 094_add_ticket_auto_close.sql
│   │   │   ├── 095_extend_cmdb_health_policies.sql
│   │   │   ├── 096_add_ticket_co_requesters.sql
│   │   │   ├── 097_add_users_last_totp_time_step.sql
│   │   │   ├── 098_add_service_center_users_source.sql
│   │   │   ├── 099_secure_inbound_mail_threading_and_quarantine.sql
│   │   │   ├── 100_harden_machine_api_scopes.sql
│   │   │   ├── 101_add_ticket_number_aliases.sql
│   │   │   ├── 102_reset_initial_ticket_customer_response_flag.sql
│   │   │   ├── 103_add_ticket_follow_ups.sql
│   │   │   ├── 104_add_irm_internal_serviceanker_connector.sql
│   │   │   ├── 105_irm_internal_connector_dual_control_bridge.sql
│   │   │   ├── 106_add_locations_and_personal_ci_assignments.sql
│   │   │   ├── 107_add_guided_incident_intake_and_ci_routing.sql
│   │   │   ├── 108_add_ticket_intake_snapshot.sql
│   │   │   ├── 109_add_system_logs_permission.sql
│   │   │   ├── 110_add_irm_queue_force_manual_ticket.sql
│   │   │   └── 111_add_data_access_policies_and_permissions.sql
│   │   ├── pgsql/
│   │   │   ├── 001_init_core_rbac_audit.sql
│   │   │   ├── 002_create_tickets_and_comments.sql
│   │   │   ├── 003_create_sla_and_holidays.sql
│   │   │   ├── 004_create_cmdb_and_approvals.sql
│   │   │   ├── 005_enterprise_reporting_and_gdpr.sql
│   │   │   ├── 006_extend_templates_and_catalog.sql
│   │   │   ├── 007_create_service_centers.sql
│   │   │   ├── 008_create_ldap_configuration.sql
│   │   │   ├── 009_extend_rbac_and_user_management.sql
│   │   │   ├── 010_create_mail_accounts_ms_graph.sql
│   │   │   ├── 011_create_mail_administration_and_monitor.sql
│   │   │   ├── 012_create_status_page_and_maintenance.sql
│   │   │   ├── 013_create_cmdb_qr_and_discovery.sql
│   │   │   ├── 014_create_webhooks.sql
│   │   │   ├── 015_add_keywords_and_llm_deflection.sql
│   │   │   ├── 017_ticket_email_communication.sql
│   │   │   ├── 018_assign_deflection_use_to_all_roles.sql
│   │   │   ├── 019_create_csat_feedback_and_options.sql
│   │   │   ├── 020_sla_matrix_and_rules_enhancements.sql
│   │   │   ├── 021_service_center_decommission_and_groups.sql
│   │   │   ├── 022_create_password_resets.sql
│   │   │   ├── 023_create_ssl_settings.sql
│   │   │   ├── 024_extend_catalog_templates_and_workflows.sql
│   │   │   ├── 025_create_identity_and_rights_management_irm.sql
│   │   │   ├── 026_create_external_database_permissions.sql
│   │   │   ├── 027_create_import_export_module.sql
│   │   │   ├── 028_complex_workflows_and_orchestration.sql
│   │   │   ├── 029_create_audit_view_ip_permission_and_dual_control.sql
│   │   │   ├── 030_create_enterprise_change_management.sql
│   │   │   ├── 031_add_positions_to_cmdb_cis.sql
│   │   │   ├── 032_create_irm_target_system_imports_and_reconciliation.sql
│   │   │   ├── 033_create_cmdb_type_templates.sql
│   │   │   ├── 034_add_subtask_templates_to_service_catalog_items.sql
│   │   │   ├── 035_create_module_management_and_dual_control.sql
│   │   │   ├── 036_ticket_activity_and_user_reads.sql
│   │   │   ├── 037_create_ai_task_configurations.sql
│   │   │   ├── 038_integrate_ai_domain_assistants.sql
│   │   │   ├── 039_add_is_sla_enabled_to_service_catalog_items.sql
│   │   │   ├── 040_create_problem_management.sql
│   │   │   ├── 041_create_major_incident_management.sql
│   │   │   ├── 042_create_canned_responses_and_macros.sql
│   │   │   ├── 043_create_contracts_and_licenses.sql
│   │   │   ├── 044_create_oidc_and_mfa.sql
│   │   │   ├── 045_create_scim_provisioning.sql
│   │   │   ├── 046_create_user_notification_preferences.sql
│   │   │   ├── 047_extend_approvals_with_positions_groups_and_deputies.sql
│   │   │   ├── 048_create_user_quick_links.sql
│   │   │   ├── 049_create_dynamic_dual_control_and_privileged_roles.sql
│   │   │   ├── 050_create_service_configuration_management_sacm.sql
│   │   │   ├── 051_create_category_management_and_service_center_mapping.sql
│   │   │   ├── 052_external_cmdb_connectors_and_sync_queue.sql
│   │   │   ├── 053_create_application_procurement_and_onboarding.sql
│   │   │   ├── 054_update_application_procurement_enterprise_governance.sql
│   │   │   ├── 055_add_procurement_ownership_and_triage_support.sql
│   │   │   ├── 056_add_target_ci_type_to_procurement.sql
│   │   │   ├── 057_add_governance_form_schema_to_blueprints.sql
│   │   │   ├── 058_add_procurement_gate_assign_permission.sql
│   │   │   ├── 059_add_procurement_functional_admin_and_roles.sql
│   │   │   ├── 060_create_app_procurement_test_cases.sql
│   │   │   ├── 061_add_procurement_notifications_and_blueprint_recipients.sql
│   │   │   ├── 062_add_replaces_procurement_id.sql
│   │   │   ├── 063_add_procurement_blueprint_allowed_service_centers.sql
│   │   │   ├── 064_add_procurement_slas_and_reporting.sql
│   │   │   ├── 065_add_webhook_secret_to_cmdb_connectors.sql
│   │   │   ├── 066_add_email_notification_templates.sql
│   │   │   ├── 067_harden_dual_control_defaults_and_removal.sql
│   │   │   ├── 068_decouple_change_management.sql
│   │   │   ├── 069_harden_security_dual_control_permissions.sql
│   │   │   ├── 070_cleanup_legacy_change_tickets.sql
│   │   │   ├── 071_add_procurement_email_communication.sql
│   │   │   ├── 072_add_internationalization_support.sql
│   │   │   ├── 073_add_user_ui_preferences.sql
│   │   │   ├── 074_add_ticket_collaboration_and_adhoc_approvals.sql
│   │   │   ├── 075_harden_approval_authorization_and_override.sql
│   │   │   ├── 076_add_center_transfer_notification_mode.sql
│   │   │   ├── 077_create_vulnerability_management_core.sql
│   │   │   ├── 078_create_vulnerability_feeds_and_watchlists.sql
│   │   │   ├── 079_create_vulnerability_scanner_connectors.sql
│   │   │   ├── 080_create_vulnerability_campaigns_and_automation.sql
│   │   │   ├── 081_create_vulnerability_exclusion_rules.sql
│   │   │   ├── 082_create_vulnerability_correlation_runs.sql
│   │   │   ├── 083_create_vulnerability_mitigation_templates_and_renewals.sql
│   │   │   ├── 084_create_vulnerability_metric_snapshots.sql
│   │   │   ├── 085_widen_vulnerability_cvss_vector_columns.sql
│   │   │   ├── 086_expand_asset_manager_role_permissions.sql
│   │   │   ├── 087_add_service_center_teamlead_scope.sql
│   │   │   ├── 088_irm_provisioning_connectors_and_queue_tickets.sql
│   │   │   ├── 089_create_irm_certification_schedules.sql
│   │   │   ├── 090_add_combined_certification_and_access_control.sql
│   │   │   ├── 091_add_cmdb_numbering_templates.sql
│   │   │   ├── 092_add_custom_cmdb_device_types.sql
│   │   │   ├── 093_extend_contracts_documents_and_policies.sql
│   │   │   ├── 094_add_ticket_auto_close.sql
│   │   │   ├── 095_extend_cmdb_health_policies.sql
│   │   │   ├── 096_add_ticket_co_requesters.sql
│   │   │   ├── 097_add_users_last_totp_time_step.sql
│   │   │   ├── 098_add_service_center_users_source.sql
│   │   │   ├── 099_secure_inbound_mail_threading_and_quarantine.sql
│   │   │   ├── 100_harden_machine_api_scopes.sql
│   │   │   ├── 101_add_ticket_number_aliases.sql
│   │   │   ├── 102_reset_initial_ticket_customer_response_flag.sql
│   │   │   ├── 103_add_ticket_follow_ups.sql
│   │   │   ├── 104_add_irm_internal_serviceanker_connector.sql
│   │   │   ├── 105_irm_internal_connector_dual_control_bridge.sql
│   │   │   ├── 106_add_locations_and_personal_ci_assignments.sql
│   │   │   ├── 107_add_guided_incident_intake_and_ci_routing.sql
│   │   │   ├── 108_add_ticket_intake_snapshot.sql
│   │   │   ├── 109_add_system_logs_permission.sql
│   │   │   ├── 110_add_irm_queue_force_manual_ticket.sql
│   │   │   └── 111_add_data_access_policies_and_permissions.sql
│   │   └── sqlsrv/
│   │       ├── 001_init_core_rbac_audit.sql
│   │       ├── 002_create_tickets_and_comments.sql
│   │       ├── 003_create_sla_and_holidays.sql
│   │       ├── 004_create_cmdb_and_approvals.sql
│   │       ├── 005_enterprise_reporting_and_gdpr.sql
│   │       ├── 006_extend_templates_and_catalog.sql
│   │       ├── 007_create_service_centers.sql
│   │       ├── 008_create_ldap_configuration.sql
│   │       ├── 009_extend_rbac_and_user_management.sql
│   │       ├── 010_create_mail_accounts_ms_graph.sql
│   │       ├── 011_create_mail_administration_and_monitor.sql
│   │       ├── 012_create_status_page_and_maintenance.sql
│   │       ├── 013_create_cmdb_qr_and_discovery.sql
│   │       ├── 014_create_webhooks.sql
│   │       ├── 015_add_keywords_and_llm_deflection.sql
│   │       ├── 017_ticket_email_communication.sql
│   │       ├── 018_assign_deflection_use_to_all_roles.sql
│   │       ├── 019_create_csat_feedback_and_options.sql
│   │       ├── 020_sla_matrix_and_rules_enhancements.sql
│   │       ├── 021_service_center_decommission_and_groups.sql
│   │       ├── 022_create_password_resets.sql
│   │       ├── 023_create_ssl_settings.sql
│   │       ├── 024_extend_catalog_templates_and_workflows.sql
│   │       ├── 025_create_identity_and_rights_management_irm.sql
│   │       ├── 026_create_external_database_permissions.sql
│   │       ├── 027_create_import_export_module.sql
│   │       ├── 028_complex_workflows_and_orchestration.sql
│   │       ├── 029_create_audit_view_ip_permission_and_dual_control.sql
│   │       ├── 030_create_enterprise_change_management.sql
│   │       ├── 031_add_positions_to_cmdb_cis.sql
│   │       ├── 032_create_irm_target_system_imports_and_reconciliation.sql
│   │       ├── 033_create_cmdb_type_templates.sql
│   │       ├── 034_add_subtask_templates_to_service_catalog_items.sql
│   │       ├── 035_create_module_management_and_dual_control.sql
│   │       ├── 036_ticket_activity_and_user_reads.sql
│   │       ├── 037_create_ai_task_configurations.sql
│   │       ├── 038_integrate_ai_domain_assistants.sql
│   │       ├── 039_add_is_sla_enabled_to_service_catalog_items.sql
│   │       ├── 040_create_problem_management.sql
│   │       ├── 041_create_major_incident_management.sql
│   │       ├── 042_create_canned_responses_and_macros.sql
│   │       ├── 043_create_contracts_and_licenses.sql
│   │       ├── 044_create_oidc_and_mfa.sql
│   │       ├── 045_create_scim_provisioning.sql
│   │       ├── 046_create_user_notification_preferences.sql
│   │       ├── 047_extend_approvals_with_positions_groups_and_deputies.sql
│   │       ├── 048_create_user_quick_links.sql
│   │       ├── 049_create_dynamic_dual_control_and_privileged_roles.sql
│   │       ├── 050_create_service_configuration_management_sacm.sql
│   │       ├── 051_create_category_management_and_service_center_mapping.sql
│   │       ├── 052_external_cmdb_connectors_and_sync_queue.sql
│   │       ├── 053_create_application_procurement_and_onboarding.sql
│   │       ├── 054_update_application_procurement_enterprise_governance.sql
│   │       ├── 055_add_procurement_ownership_and_triage_support.sql
│   │       ├── 056_add_target_ci_type_to_procurement.sql
│   │       ├── 057_add_governance_form_schema_to_blueprints.sql
│   │       ├── 058_add_procurement_gate_assign_permission.sql
│   │       ├── 059_add_procurement_functional_admin_and_roles.sql
│   │       ├── 060_create_app_procurement_test_cases.sql
│   │       ├── 061_add_procurement_notifications_and_blueprint_recipients.sql
│   │       ├── 062_add_replaces_procurement_id.sql
│   │       ├── 063_add_procurement_blueprint_allowed_service_centers.sql
│   │       ├── 064_add_procurement_slas_and_reporting.sql
│   │       ├── 065_add_webhook_secret_to_cmdb_connectors.sql
│   │       ├── 066_add_email_notification_templates.sql
│   │       ├── 067_harden_dual_control_defaults_and_removal.sql
│   │       ├── 068_decouple_change_management.sql
│   │       ├── 069_harden_security_dual_control_permissions.sql
│   │       ├── 070_cleanup_legacy_change_tickets.sql
│   │       ├── 071_add_procurement_email_communication.sql
│   │       ├── 072_add_internationalization_support.sql
│   │       ├── 073_add_user_ui_preferences.sql
│   │       ├── 074_add_ticket_collaboration_and_adhoc_approvals.sql
│   │       ├── 075_harden_approval_authorization_and_override.sql
│   │       ├── 076_add_center_transfer_notification_mode.sql
│   │       ├── 077_create_vulnerability_management_core.sql
│   │       ├── 078_create_vulnerability_feeds_and_watchlists.sql
│   │       ├── 079_create_vulnerability_scanner_connectors.sql
│   │       ├── 080_create_vulnerability_campaigns_and_automation.sql
│   │       ├── 081_create_vulnerability_exclusion_rules.sql
│   │       ├── 082_create_vulnerability_correlation_runs.sql
│   │       ├── 083_create_vulnerability_mitigation_templates_and_renewals.sql
│   │       ├── 084_create_vulnerability_metric_snapshots.sql
│   │       ├── 085_widen_vulnerability_cvss_vector_columns.sql
│   │       ├── 086_expand_asset_manager_role_permissions.sql
│   │       ├── 087_add_service_center_teamlead_scope.sql
│   │       ├── 088_irm_provisioning_connectors_and_queue_tickets.sql
│   │       ├── 089_create_irm_certification_schedules.sql
│   │       ├── 090_add_combined_certification_and_access_control.sql
│   │       ├── 091_add_cmdb_numbering_templates.sql
│   │       ├── 092_add_custom_cmdb_device_types.sql
│   │       ├── 093_extend_contracts_documents_and_policies.sql
│   │       ├── 094_add_ticket_auto_close.sql
│   │       ├── 095_extend_cmdb_health_policies.sql
│   │       ├── 096_add_ticket_co_requesters.sql
│   │       ├── 097_add_users_last_totp_time_step.sql
│   │       ├── 098_add_service_center_users_source.sql
│   │       ├── 099_secure_inbound_mail_threading_and_quarantine.sql
│   │       ├── 100_harden_machine_api_scopes.sql
│   │       ├── 101_add_ticket_number_aliases.sql
│   │       ├── 102_reset_initial_ticket_customer_response_flag.sql
│   │       ├── 103_add_ticket_follow_ups.sql
│   │       ├── 104_add_irm_internal_serviceanker_connector.sql
│   │       ├── 105_irm_internal_connector_dual_control_bridge.sql
│   │       ├── 106_add_locations_and_personal_ci_assignments.sql
│   │       ├── 107_add_guided_incident_intake_and_ci_routing.sql
│   │       ├── 108_add_ticket_intake_snapshot.sql
│   │       ├── 109_add_system_logs_permission.sql
│   │       ├── 110_add_irm_queue_force_manual_ticket.sql
│   │       └── 111_add_data_access_policies_and_permissions.sql
│   └── seeds/                              # Initiale Stammdaten & Entwicklungs-Testdaten
│       ├── DatabaseSeeder.php
│       └── IrmSeeder.php
├── deploy.bat                              # Deployment-Hilfsskript für Windows-Umgebungen
├── deploy.ps1                              # PowerShell-basiertes Deployment-Skript
├── deploy.sh                               # Produktions-Deployment-Skript für Linux/Unix
├── docker/                                 # Docker-Konfigurationen (Nginx, PHP, MariaDB)
│   ├── apache-security.conf
│   ├── php-opcache.ini
│   └── php-security.ini
├── docker-compose.prod.yml                 # Produktions-Compose-Setup mit Härtung
├── docker-compose.snap.yml                 # Optionales Opt-in-Kompatibilitäts-Override für Ubuntu Snap-Docker (ohne no-new-privileges)
├── docker-compose.yml                      # Lokale Entwicklungsumgebung (App, MySQL 8.4, Mailpit)
├── Dockerfile                              # Container-Build (PHP 8.4, Apache, FOSS-Basis & optionales MS-SQL-Opt-in)
├── docs/                                   # Projektdokumentation im Repository
│   ├── ADMIN_MANUAL.md                     # Administrator-Handbuch für Betrieb & Konfiguration
│   ├── ai_guidelines.md                    # KI- & LLM-Governance-Leitplanken
│   ├── architecture_decisions.md           # Architecture Decision Records (ADRs)
│   ├── en/
│   │   ├── ADMIN_MANUAL.md
│   │   ├── hardening.md
│   │   ├── modules/
│   │   │   ├── admin/
│   │   │   │   ├── 00_base.md
│   │   │   │   ├── 01_ticketing.md
│   │   │   │   ├── 02_change_management.md
│   │   │   │   ├── 03_cmdb.md
│   │   │   │   ├── 04_irm.md
│   │   │   │   ├── 05_knowledge_base.md
│   │   │   │   ├── 06_reporting_csat.md
│   │   │   │   ├── 07_status_page.md
│   │   │   │   ├── 08_ai_assistant.md
│   │   │   │   ├── 09_problem_management.md
│   │   │   │   ├── 10_major_incidents.md
│   │   │   │   ├── 11_canned_responses_macros.md
│   │   │   │   ├── 12_contract_and_license_management.md
│   │   │   │   ├── 13_app_procurement.md
│   │   │   │   ├── 14_scim.md
│   │   │   │   ├── 15_self_service_orders.md
│   │   │   │   └── 16_vulnerability_management.md
│   │   │   └── user/
│   │   │       ├── 00_base.md
│   │   │       ├── 01_ticketing.md
│   │   │       ├── 02_change_management.md
│   │   │       ├── 03_cmdb.md
│   │   │       ├── 04_irm.md
│   │   │       ├── 05_knowledge_base.md
│   │   │       ├── 06_reporting_csat.md
│   │   │       ├── 07_status_page.md
│   │   │       ├── 08_ai_assistant.md
│   │   │       ├── 09_problem_management.md
│   │   │       ├── 10_major_incidents.md
│   │   │       ├── 11_canned_responses_macros.md
│   │   │       ├── 12_contract_and_license_management.md
│   │   │       ├── 13_app_procurement.md
│   │   │       ├── 14_scim.md
│   │   │       ├── 15_self_service_orders.md
│   │   │       └── 16_vulnerability_management.md
│   │   ├── PERMISSIONS.md
│   │   ├── TECHNICAL_DOCUMENTATION.md
│   │   ├── user_manual/
│   │   │   ├── 01_requester_guide.md
│   │   │   ├── 02_agent_guide.md
│   │   │   ├── 03_approver_guide.md
│   │   │   └── 04_itil_specialist_guide.md
│   │   └── USER_MANUAL.md
│   ├── features/                           # Modulare Feature-Spezifikationen (F-001 bis F-028)
│   │   ├── 001-ticket-templates-webgui.md
│   │   ├── 002-service-centers-esm.md
│   │   ├── 003-ldap-integration-webgui.md
│   │   ├── 004-user-role-permission-management.md
│   │   ├── 005-ms-graph-mail-integration.md
│   │   ├── 006-mail-administration-and-monitor.md
│   │   ├── 007-oidc-sso-and-mfa.md
│   │   ├── 008-csat-feedback-loop.md
│   │   ├── 009-maintenance-and-status-page.md
│   │   ├── 010-asset-tracking-and-cmdb-discovery.md
│   │   ├── 011-webhook-event-automation.md
│   │   ├── 012-smart-search-ticket-deflection-and-llm.md
│   │   ├── 013-ticket-email-communication-and-replies.md
│   │   ├── 014-identity-and-rights-management-irm.md
│   │   ├── 015-dynamic-templates-cmdb-workflows.md
│   │   ├── 016-external-database-support.md
│   │   ├── 017-configurable-import-export-module.md
│   │   ├── 018-enterprise-change-management.md
│   │   ├── 019-modular-architecture-and-module-management.md
│   │   ├── 020-native-bare-metal-setup-assistant.md
│   │   ├── 021-selective-deployment-seeding.md
│   │   ├── 022-ticket-email-reply-and-forward.md
│   │   ├── 023-ticket-ergonomics-sticky-actions-and-collapsible-sidebar.md
│   │   ├── 024-ticket-activity-tracking-and-response-indicators.md
│   │   ├── 025-ticket-numbering-scheme.md
│   │   ├── 026-collapsible-ticket-history-stream.md
│   │   ├── 027-modular-ai-core-and-task-configuration.md
│   │   ├── 028-ai-domain-integration-and-assistants.md
│   │   ├── 029-optional-template-sla-deactivation.md
│   │   ├── 030-database-privilege-separation-and-audit-hardening.md
│   │   ├── 031-problem-management-and-rca.md
│   │   ├── 032-canned-responses-and-macros.md
│   │   ├── 033-major-incident-management-and-war-room.md
│   │   ├── 034-scim-identity-provisioning-api.md
│   │   ├── 035-contract-and-license-management-sam.md
│   │   ├── 036-configurable-ticket-state-machine.md
│   │   ├── 037-unified-role-based-documentation-center.md
│   │   ├── 038-modular-notification-preferences.md
│   │   ├── 039-extended-approvals-positions-groups-deputies.md
│   │   ├── 040-topbar-quick-access-and-global-search.md
│   │   ├── 041-unified-modal-and-toast-system.md
│   │   ├── 042-dynamic-dual-control-permissions-and-privileged-roles.md
│   │   ├── 043-service-configuration-management-sacm.md
│   │   ├── 044-central-category-management-and-service-center-mapping.md
│   │   ├── 045-bidirectional-external-cmdb-connector.md
│   │   ├── 046-application-procurement-and-onboarding.md
│   │   ├── 047-app-procurement-test-documentation.md
│   │   ├── 048-procurement-workflow-notifications.md
│   │   ├── 049-procurement-restart-from-rejected.md
│   │   ├── 050-blueprint-service-center-restriction.md
│   │   ├── 051-deep-link-redirect-after-login.md
│   │   ├── 052-procurement-standardized-dossier-pdf.md
│   │   ├── 053-procurement-slas-and-process-reporting.md
│   │   ├── 054-self-service-orders-module-and-navigation-widget.md
│   │   ├── 055-procurement-progressive-dossier-layout.md
│   │   ├── 056-flexible-blueprint-workflow-and-triage-engine.md
│   │   ├── 057-procurement-dossier-sidebar.md
│   │   ├── 058-system-settings-org-positions-fallback.md
│   │   ├── 059-windows-server-iis-fastcgi-deployment.md
│   │   ├── 060-modular-base-and-module-manuals.md
│   │   ├── 061-dark-mode-and-theme-switcher.md
│   │   ├── 062-configurable-color-schemes-and-corporate-design.md
│   │   ├── 063-blueprint-designer-navigation-and-color-coding.md
│   │   ├── 064-environment-aware-db-hardening-instructions.md
│   │   ├── 065-decouple-mail-from-ticketing.md
│   │   ├── 066-hybrid-error-modal-and-layout-error-page.md
│   │   ├── 067-configurable-user-manual-visibility.md
│   │   ├── 068-editable-system-email-templates.md
│   │   ├── 069-unified-view-layout-and-filter-standards.md
│   │   ├── 070-dual-control-hardening-and-role-matrix-link.md
│   │   ├── 071-decouple-change-management.md
│   │   ├── 072-procurement-email-communication.md
│   │   ├── 073-demo-mode-and-public-portal.md
│   │   ├── 074-internationalization-and-multilingual-support.md
│   │   ├── 075-multilingual-documentation-and-website.md
│   │   ├── 076-ticket-list-ergonomics-column-filters-and-customization.md
│   │   ├── 077-ticket-collaboration-and-adhoc-approvals.md
│   │   ├── 078-ticket-detail-ergonomics-sticky-sidebar-and-footer.md
│   │   ├── 079-approval-authorization-hardening-and-override-dual-control.md
│   │   ├── 080-service-center-admin-ergonomics-and-transfer-notifications.md
│   │   ├── 081-vulnerability-management-core-sbom-and-risk-governance.md
│   │   ├── 082-public-vulnerability-feeds-cert-bund-and-triage.md
│   │   ├── 083-external-vulnerability-scanners-and-lifecycle.md
│   │   ├── 084-vulnerability-itsm-closed-loop-reporting-and-ai.md
│   │   ├── 085-advisory-bulk-triage-and-exclusion-governance.md
│   │   ├── 086-vulnerability-inventory-recorrelation-and-reopening.md
│   │   ├── 087-vulnerability-notifications-finding-bulk-and-ci-followup.md
│   │   ├── 088-watchlist-dry-run-suggestions-and-exception-renewals.md
│   │   ├── 089-vulnerability-risk-trends-and-vex-export.md
│   │   ├── 090-vulnerability-cmdb-change-integration-hardening.md
│   │   ├── 091-bilingual-deployment-scripts.md
│   │   ├── 092-role-adaptive-dashboard-approval-hub-and-ux-parity.md
│   │   ├── 093-itsm-core-ux-accessibility-and-css-remediation.md
│   │   ├── 094-process-excellence-revisor-hub-scaling-and-gui-polish.md
│   │   ├── 095-service-center-scoped-teamlead-governance.md
│   │   ├── 096-log-rotation-and-overflow-protection.md
│   │   ├── 097-custom-role-editing-and-base-role-change.md
│   │   ├── 098-filesystem-hardening-and-storage-diagnostics.md
│   │   ├── 099-admin-navigation-and-settings-restructuring.md
│   │   ├── 100-irm-usability-provisioning-connectors-and-manual-fallback.md
│   │   ├── 101-unified-table-pagination.md
│   │   ├── 102-adaptive-viewport-table-pagination.md
│   │   ├── 103-irm-positions-mover-and-leaver-workflows.md
│   │   ├── 104-irm-request-recipient-first-filtering.md
│   │   ├── 105-irm-certification-schedules-and-automation.md
│   │   ├── 106-irm-combined-certification-access-control-and-soll-capture.md
│   │   ├── 107-cmdb-numbering-templates.md
│   │   ├── 108-linux-sbom-inventory-and-distro-correlation.md
│   │   ├── 109-custom-cmdb-device-types.md
│   │   ├── 110-contract-documents-and-health-policies.md
│   │   ├── 111-unified-toast-notifications-and-scroll-preservation.md
│   │   ├── 112-automatic-ticket-closure-from-resolved.md
│   │   ├── 113-configurable-cmdb-health-policies.md
│   │   ├── 114-ticket-co-requesters-and-on-behalf-of.md
│   │   ├── 115-unified-ticket-create-layout.md
│   │   ├── 116-corporate-design-studio-and-white-labeling.md
│   │   ├── 117-ticket-reclassification-and-escalation-entry.md
│   │   ├── 118-secure-inbound-email-threading-and-quarantine.md
│   │   ├── 119-external-attack-surface-hardening.md
│   │   ├── 120-maintenance-mode-expected-end.md
│   │   ├── 121-table-fullscreen-focus-mode.md
│   │   ├── 122-ticket-follow-ups-and-reminders.md
│   │   ├── 123-enterprise-scalability-quick-wins.md
│   │   ├── 124-irm-internal-serviceanker-connector.md
│   │   ├── 125-irm-serviceanker-connector-dual-control-bridge.md
│   │   ├── 126-locations-and-personal-ci-assignments.md
│   │   ├── 127-guided-incident-intake-and-ci-routing.md
│   │   ├── 128-web-gui-system-log-viewer.md
│   │   ├── 129-unified-table-footer-and-coverage.md
│   │   ├── 130-universal-sidebar-and-container-scroll-preservation.md
│   │   ├── 131-native-diagram-renderer-and-website-integration.md
│   │   ├── 132-access-governance-overview-and-group-navigation.md
│   │   ├── 133-irm-business-owner-self-grant-and-soll-capture.md
│   │   ├── 134-data-access-policies-and-quick-ux.md
│   │   ├── 135-data-domain-expansion-and-relations.md
│   │   ├── 136-cross-domain-data-packages.md
│   │   ├── 137-system-version-and-docker-update-check.md
│   │   └── _template.md
│   ├── FolderTree.md                       # Automatisierte Projekt- und Verzeichnisstruktur
│   ├── gui_guidelines.md                   # GUI Design- & Gestaltungsrichtlinien
│   ├── hardening.md                        # Sicherheits- & Produktionshärtungsleitfaden
│   ├── modules/
│   │   ├── admin/
│   │   │   ├── 00_base.md
│   │   │   ├── 01_ticketing.md
│   │   │   ├── 02_change_management.md
│   │   │   ├── 03_cmdb.md
│   │   │   ├── 04_irm.md
│   │   │   ├── 05_knowledge_base.md
│   │   │   ├── 06_reporting_csat.md
│   │   │   ├── 07_status_page.md
│   │   │   ├── 08_ai_assistant.md
│   │   │   ├── 09_problem_management.md
│   │   │   ├── 10_major_incidents.md
│   │   │   ├── 11_canned_responses_macros.md
│   │   │   ├── 12_contract_and_license_management.md
│   │   │   ├── 13_app_procurement.md
│   │   │   ├── 14_scim.md
│   │   │   ├── 15_self_service_orders.md
│   │   │   └── 16_vulnerability_management.md
│   │   └── user/
│   │       ├── 00_base.md
│   │       ├── 01_ticketing.md
│   │       ├── 02_change_management.md
│   │       ├── 03_cmdb.md
│   │       ├── 04_irm.md
│   │       ├── 05_knowledge_base.md
│   │       ├── 06_reporting_csat.md
│   │       ├── 07_status_page.md
│   │       ├── 08_ai_assistant.md
│   │       ├── 09_problem_management.md
│   │       ├── 10_major_incidents.md
│   │       ├── 11_canned_responses_macros.md
│   │       ├── 12_contract_and_license_management.md
│   │       ├── 13_app_procurement.md
│   │       ├── 14_scim.md
│   │       ├── 15_self_service_orders.md
│   │       └── 16_vulnerability_management.md
│   ├── PERMISSIONS.md                      # Detaillierte Referenz aller RBAC-Berechtigungen & Rollen
│   ├── roadmap.md                          # Produkt-Roadmap & Status geplanter Features
│   ├── specifications_v3.md                # Historische V3-Basis-Spezifikation
│   ├── TECHNICAL_DOCUMENTATION.md          # Technische Gesamtdokumentation (Master-Referenz)
│   ├── user_manual/                        # Modulare Benutzer-Handbücher nach Rollen & Zielgruppen
│   │   ├── 01_requester_guide.md           # Leitfaden für Endanwender & Ticketersteller (Self-Service)
│   │   ├── 02_agent_guide.md               # Handbuch für Ticketbearbeiter & Support-Teams (Desk & Agents)
│   │   ├── 03_approver_guide.md            # Leitfaden für Freigabeberechtigte & Manager (Approver / CAB)
│   │   └── 04_itil_specialist_guide.md     # Handbuch für ITIL-Spezialisten & Revisoren (ECM, MIM, Problem, CMDB & SAM)
│   └── USER_MANUAL.md                      # Benutzer-Handbuch (Gesamtreferenz & Modul-Übersicht)
├── lang/
│   ├── de/
│   │   ├── admin.php
│   │   ├── admin_settings.php
│   │   ├── admin_templates.php
│   │   ├── ai.php
│   │   ├── auth.php
│   │   ├── changes.php
│   │   ├── cmdb.php
│   │   ├── common.php
│   │   ├── emails.php
│   │   ├── enums.php
│   │   ├── errors.php
│   │   ├── irm.php
│   │   ├── js.php
│   │   ├── kb.php
│   │   ├── locations.php
│   │   ├── manifest.php
│   │   ├── navigation.php
│   │   ├── pdf.php
│   │   ├── portal.php
│   │   ├── problems.php
│   │   ├── procurement.php
│   │   ├── reports.php
│   │   ├── roles_permissions.php
│   │   ├── tickets.php
│   │   ├── validation.php
│   │   └── vulnerabilities.php
│   └── en/
│       ├── admin.php
│       ├── admin_settings.php
│       ├── admin_templates.php
│       ├── ai.php
│       ├── auth.php
│       ├── changes.php
│       ├── cmdb.php
│       ├── common.php
│       ├── emails.php
│       ├── enums.php
│       ├── errors.php
│       ├── irm.php
│       ├── js.php
│       ├── kb.php
│       ├── locations.php
│       ├── manifest.php
│       ├── navigation.php
│       ├── pdf.php
│       ├── portal.php
│       ├── problems.php
│       ├── procurement.php
│       ├── reports.php
│       ├── roles_permissions.php
│       ├── tickets.php
│       ├── validation.php
│       └── vulnerabilities.php
├── LICENSE                                 # GNU Affero General Public License v3.0 or later (AGPL-3.0-or-later)
├── mkdocs.en.yml
├── mkdocs.yml                              # MkDocs-Material-Konfiguration für das Projektportal (serviceanker.org)
├── public/                                 # DOCUMENT ROOT des Webservers (einziger öffentlich erreichbarer Ordner)
│   ├── .htaccess                           # Apache URL-Rewriting auf index.php
│   ├── assets/                             # Statische Web-Assets (CSS, JS, Icons)
│   │   ├── css/
│   │   │   ├── components.css
│   │   │   └── main.css
│   │   ├── favicon.svg
│   │   └── js/
│   │       ├── app.js
│   │       ├── modules/
│   │       │   ├── admin_catalog_macros.js
│   │       │   ├── admin_groups.js
│   │       │   ├── admin_integrations.js
│   │       │   ├── admin_mail.js
│   │       │   ├── admin_service_routing.js
│   │       │   ├── admin_settings.js
│   │       │   ├── admin_templates.js
│   │       │   ├── admin_users_rbac.js
│   │       │   ├── api.js
│   │       │   ├── catalog.js
│   │       │   ├── cmdb_assets.js
│   │       │   ├── cmdb_health.js
│   │       │   ├── collision.js
│   │       │   ├── contracts.js
│   │       │   ├── data_management.js
│   │       │   ├── deflection.js
│   │       │   ├── docs.js
│   │       │   ├── dual_list.js
│   │       │   ├── forms.js
│   │       │   ├── i18n.js
│   │       │   ├── irm.js
│   │       │   ├── ldap.js
│   │       │   ├── locations.js
│   │       │   ├── major_incidents.js
│   │       │   ├── modal.js
│   │       │   ├── portal_profile.js
│   │       │   ├── procurement.js
│   │       │   ├── procurement_blueprint_designer.js
│   │       │   ├── procurement_email.js
│   │       │   ├── scroll_preservation.js
│   │       │   ├── scroll_restoration.js
│   │       │   ├── searchable_select.js
│   │       │   ├── sidebar.js
│   │       │   ├── smart_search.js
│   │       │   ├── system_logs.js
│   │       │   ├── table_viewport.js
│   │       │   ├── theme.js
│   │       │   ├── tickets.js
│   │       │   ├── ticket_actions.js
│   │       │   ├── ticket_collaboration.js
│   │       │   ├── ticket_co_requesters.js
│   │       │   ├── ticket_reclassification.js
│   │       │   ├── topbar.js
│   │       │   ├── user_menu.js
│   │       │   └── vulnerability.js
│   │       └── ticket-ai-assistant.js
│   ├── index.php                           # Front-Controller (Einstiegspunkt für HTTP-Requests)
│   └── web.config
├── README.en.md
├── README.md                               # Open-Source-Projektüberblick, Schnellstart & Lizenzhinweise
├── SECURITY.md                             # Sicherheitsrichtlinie & Responsible Disclosure (GitHub Advisories)
├── storage/                                # Dateispeicher (außerhalb des Document Roots)
│   ├── .gitkeep
│   ├── attachments/                        # Sichere Ticket-Dateianhänge (nicht öffentlich)
│   │   ├── .gitkeep
│   │   └── procurement/
│   │       └── .gitkeep
│   ├── contract_attachments/
│   │   └── .gitkeep
│   ├── exports/                            # Temporäre CSV/PDF-Exporte
│   │   └── .gitkeep
│   ├── imports/
│   │   ├── .gitkeep
│   │   ├── archive/
│   │   │   └── .gitkeep
│   │   ├── errors/
│   │   │   └── .gitkeep
│   │   └── staging/
│   │       └── .gitkeep
│   ├── install/
│   │   └── .gitkeep
│   ├── locks/
│   │   └── .gitkeep
│   ├── logs/                               # Applikations- & Cronjob-Logs
│   │   └── .gitkeep
│   ├── procurement_attachments/
│   │   └── .gitkeep
│   └── ssl/
│       └── .gitkeep
├── tests/                                  # Automatisierte Tests
│   └── Unit/                               # Unit-Tests für ITIL-Logik & Dokumentationsintegrität
│       ├── AccessGovernanceOverviewAndGroupNavigationTest.php
│       ├── AdaptiveViewportTablePaginationTest.php
│       ├── AdminNavigationAndSettingsRestructuringTest.php
│       ├── AiDomainIntegrationAndAssistantsTest.php
│       ├── AiIntegrationHardeningTest.php
│       ├── AppProcurementAccessTest.php
│       ├── AppProcurementProgressiveDossierTest.php
│       ├── AppProcurementRestartTest.php
│       ├── AppProcurementServiceTest.php
│       ├── AppProcurementTestDocumentationTest.php
│       ├── ApprovalAuthorizationHardeningTest.php
│       ├── AppVersionAndDocHeaderTest.php
│       ├── AuditViewIpAndDualControlTest.php
│       ├── BareMetalSetupServiceTest.php
│       ├── BilingualDeploymentScriptsTest.php
│       ├── BlueprintDesignerNavigationAndColorCodingTest.php
│       ├── BlueprintServiceCenterRestrictionTest.php
│       ├── CannedResponsesAndMacrosTest.php
│       ├── CategoryManagementTest.php
│       ├── CmdbAssetTrackingAndDiscoveryTest.php
│       ├── CmdbHealthPoliciesTest.php
│       ├── CmdbNumberingTemplatesTest.php
│       ├── CmdbPositionResponsibilitiesAndEditTest.php
│       ├── CmdbTypeTemplatesTest.php
│       ├── CollapsibleTicketHistoryTest.php
│       ├── ComplexWorkflowOrchestrationTest.php
│       ├── ComplianceAuditWave1HardeningTest.php
│       ├── ComplianceAuditWave2HardeningTest.php
│       ├── ComplianceAuditWave3HardeningTest.php
│       ├── ComplianceAuditWave4HardeningTest.php
│       ├── ConfigurableColorSchemesTest.php
│       ├── ConfigurableImportExportModuleTest.php
│       ├── ContractAndLicenseManagementTest.php
│       ├── ContractDocumentsAndHealthPoliciesTest.php
│       ├── CorporateDesignStudioAndBrandingTest.php
│       ├── CsatFeedbackLoopTest.php
│       ├── CustomCmdbDeviceTypesTest.php
│       ├── DataAccessPoliciesAndQuickUxTest.php
│       ├── DatabasePrivilegeHardeningTest.php
│       ├── DataDomainExpansionAndRelationsTest.php
│       ├── DataPackagesTest.php
│       ├── DeepLinkPostLoginRedirectTest.php
│       ├── DemoModeTest.php
│       ├── DocumentationIntegrityTest.php
│       ├── DocumentationLocaleTest.php
│       ├── DocumentationVisibilityServiceTest.php
│       ├── DynamicDualControlAndPrivilegedRolesTest.php
│       ├── DynamicTemplatesCmdbWorkflowsTest.php
│       ├── EmailTemplateServiceTest.php
│       ├── EnterpriseChangeManagementTest.php
│       ├── EnterpriseScalabilityQuickWinsTest.php
│       ├── ExtendedApprovalsAndDeputiesTest.php
│       ├── ExternalAttackSurfaceHardeningTest.php
│       ├── ExternalCmdbIntegrationTest.php
│       ├── ExternalDatabaseSupportTest.php
│       ├── FlexibleBlueprintWorkflowAndTriageTest.php
│       ├── GuidedIncidentIntakeAndCiRoutingTest.php
│       ├── HybridErrorModalTest.php
│       ├── I18nIntegrityTest.php
│       ├── IdentityAndRightsManagementIrmTest.php
│       ├── ImportExportSchemaSyncTest.php
│       ├── IrmCertificationScheduleTest.php
│       ├── IrmCombinedCertificationAndSollCaptureTest.php
│       ├── IrmDualControlBridgeTest.php
│       ├── IrmInternalServiceAnkerConnectorTest.php
│       ├── IrmPositionsMoverAndLeaverTest.php
│       ├── IrmRequestRecipientFirstFilteringTest.php
│       ├── IrmSelfGrantAndSollCaptureTest.php
│       ├── IrmSollIstReconciliationTest.php
│       ├── IrmUsabilityAndConnectorsTest.php
│       ├── ItsmCoreUxAndAccessibilityTest.php
│       ├── KnowledgeBaseManualIntegrationTest.php
│       ├── LdapIntegrationTest.php
│       ├── LinuxSbomAndDistroCorrelationTest.php
│       ├── LocaleAndTranslatorTest.php
│       ├── LocationAndPersonalCiAssignmentTest.php
│       ├── LogRotationAndOverflowProtectionTest.php
│       ├── MailAccountIntegrationTest.php
│       ├── MailAdministrationAndMonitorTest.php
│       ├── MailTicketingDecouplingTest.php
│       ├── MaintenanceModeTest.php
│       ├── MajorIncidentManagementTest.php
│       ├── Milestone4Test.php
│       ├── Milestone5Test.php
│       ├── ModularAiCoreAndTaskConfigurationTest.php
│       ├── ModuleManagementDualControlTest.php
│       ├── NativeDiagramRendererTest.php
│       ├── NavigationServiceAndOrdersModuleTest.php
│       ├── NotificationPreferencesTest.php
│       ├── OidcAndMfaIntegrationTest.php
│       ├── OptionalTemplateSlaDeactivationTest.php
│       ├── PasswordResetTest.php
│       ├── PriorityMatrixTest.php
│       ├── ProblemManagementTest.php
│       ├── ProcessExcellenceAndRevisorHubTest.php
│       ├── ProcessLockAndRestartResilienceTest.php
│       ├── ProcurementEmailCommunicationTest.php
│       ├── ProcurementSlaAndReportingTest.php
│       ├── ProcurementStandardizedDossierPdfTest.php
│       ├── ProcurementWorkflowNotificationsTest.php
│       ├── ProfilePasswordChangeTest.php
│       ├── RequestTest.php
│       ├── RoleAdaptiveDashboardAndUxParityTest.php
│       ├── RoleBasedDocumentationCenterTest.php
│       ├── RoutingRuleServiceTest.php
│       ├── SacmServiceTest.php
│       ├── ScimProvisioningTest.php
│       ├── SecureInboundMailThreadingTest.php
│       ├── SecurityAndPortabilityRegressionTest.php
│       ├── SecurityAuditPhase1HardeningTest.php
│       ├── SecurityAuditPhase2HardeningTest.php
│       ├── SecurityAuditPhase3HardeningTest.php
│       ├── SecurityAuditPhase4Wave1Test.php
│       ├── SecurityAuditPhase4Wave2Test.php
│       ├── SecurityAuditPhase4Wave3Test.php
│       ├── SecurityAuditPhase4Wave4Test.php
│       ├── SecurityAuditRemediationTest.php
│       ├── SecurityAuditV161Phase1Test.php
│       ├── SecurityAuditV161Phase2Test.php
│       ├── SecurityAuditV161Phase3Test.php
│       ├── SecurityHardeningTest.php
│       ├── SelectiveSeedingTest.php
│       ├── ServiceCatalogViewAndSearchTest.php
│       ├── ServiceCenterErgonomicsAndTransferNotificationsTest.php
│       ├── ServiceCenterScopedTeamleadGovernanceTest.php
│       ├── ServiceCenterTest.php
│       ├── SlaCalculatorTest.php
│       ├── SlaRulesAndCustomMatrixTest.php
│       ├── SmartSearchAndDeflectionTest.php
│       ├── SmtpClientTest.php
│       ├── SslCertificateManagementTest.php
│       ├── StateMachineTest.php
│       ├── StatusPageTest.php
│       ├── SystemHealthServiceTest.php
│       ├── SystemLogViewerTest.php
│       ├── SystemSettingsDocumentationIntegrationTest.php
│       ├── SystemSettingsOrgPositionsFallbackTest.php
│       ├── SystemUpdateCheckTest.php
│       ├── TableFullscreenModeTest.php
│       ├── TemplateManagementTest.php
│       ├── TicketActivityTrackingTest.php
│       ├── TicketAutoCloseTest.php
│       ├── TicketCollaborationAndAdhocApprovalsTest.php
│       ├── TicketCoRequestersTest.php
│       ├── TicketCustomFieldFormatterTest.php
│       ├── TicketDetailErgonomicsTest.php
│       ├── TicketEmailCommunicationTest.php
│       ├── TicketFollowUpTest.php
│       ├── TicketListErgonomicsTest.php
│       ├── TicketNumberingSchemeTest.php
│       ├── TicketReclassificationTest.php
│       ├── TopbarQuickAccessAndGlobalSearchTest.php
│       ├── UnifiedTableCoverageTest.php
│       ├── UnifiedTablePaginationTest.php
│       ├── UnifiedTicketCreateLayoutTest.php
│       ├── UnifiedToastAndScrollPreservationTest.php
│       ├── UniversalScrollPreservationTest.php
│       ├── UserRoleManagementTest.php
│       ├── ViewTimezoneFormatTest.php
│       ├── VulnerabilityBulkTriageAndExclusionsTest.php
│       ├── VulnerabilityCmdbChangeIntegrationTest.php
│       ├── VulnerabilityCoreAndGovernanceTest.php
│       ├── VulnerabilityCorrelationPrecisionTest.php
│       ├── VulnerabilityInventoryRecorrelationTest.php
│       ├── VulnerabilityItsmReportingAndAiTest.php
│       ├── VulnerabilityNotificationsAndBulkFindingsTest.php
│       ├── VulnerabilityPublicFeedsAndTriageTest.php
│       ├── VulnerabilityScannersAndLifecycleTest.php
│       ├── VulnerabilityTestHarness.php
│       ├── VulnerabilityTrendsAndVexExportTest.php
│       ├── VulnerabilityWatchlistPreviewAndRenewalsTest.php
│       └── WebhookEventAutomationTest.php
├── THIRD_PARTY_NOTICES.md                  # Drittanbieter-Attribution (SVG-Icons) & Hinweise zu optionalen Komponenten
├── VERSION                                 # Zentrale SemVer-Projektversion (Single Source of Truth für App & Dokumentation)
├── views/                                  # Serverseitige HTML-Templates (PHP Views)
│   ├── admin/                              # Admin-Oberflächen & Verwaltungstemplates
│   │   ├── access_overview/
│   │   │   └── index.php
│   │   ├── canned_responses/
│   │   │   └── index.php
│   │   ├── categories/
│   │   │   ├── form.php
│   │   │   └── index.php
│   │   ├── change_templates/
│   │   │   ├── form.php
│   │   │   └── index.php
│   │   ├── cmdb_api_keys.php
│   │   ├── cmdb_external/
│   │   │   ├── conflicts.php
│   │   │   ├── form.php
│   │   │   └── index.php
│   │   ├── cmdb_templates/
│   │   │   ├── form.php
│   │   │   └── index.php
│   │   ├── csat/
│   │   │   └── index.php
│   │   ├── gdpr.php
│   │   ├── groups/
│   │   │   └── index.php
│   │   ├── incident_intake_areas/
│   │   │   └── index.php
│   │   ├── ldap.php
│   │   ├── llm/
│   │   │   └── index.php
│   │   ├── macros/
│   │   │   └── index.php
│   │   ├── mail/
│   │   │   ├── center_profile_edit.php
│   │   │   ├── index.php
│   │   │   └── template_edit.php
│   │   ├── mail_accounts/
│   │   │   ├── form.php
│   │   │   └── index.php
│   │   ├── procurement_blueprints/
│   │   │   ├── form.php
│   │   │   └── index.php
│   │   ├── roles.php
│   │   ├── role_dual_control.php
│   │   ├── role_permissions.php
│   │   ├── routing_rules.php
│   │   ├── scim/
│   │   │   └── index.php
│   │   ├── security/
│   │   │   └── sso.php
│   │   ├── services/
│   │   │   └── index.php
│   │   ├── service_centers/
│   │   │   └── index.php
│   │   ├── settings/
│   │   │   ├── documentation.php
│   │   │   ├── partials/
│   │   │   │   └── system_logs_tab.php
│   │   │   ├── platform.php
│   │   │   └── system.php
│   │   ├── sla_profiles.php
│   │   ├── templates/
│   │   │   ├── form.php
│   │   │   └── index.php
│   │   ├── transitions/
│   │   │   └── index.php
│   │   ├── users.php
│   │   ├── user_edit.php
│   │   ├── vulnerabilities/
│   │   │   └── index.php
│   │   └── webhooks.php
│   ├── audit/
│   │   └── index.php
│   ├── auth/
│   │   ├── forgot_password.php
│   │   ├── login.php
│   │   ├── mfa.php
│   │   ├── reset_invalid.php
│   │   └── reset_password.php
│   ├── changes/
│   │   ├── calendar.php
│   │   ├── create.php
│   │   ├── edit.php
│   │   ├── index.php
│   │   └── show.php
│   ├── cmdb/
│   │   ├── baselines.php
│   │   ├── baseline_detail.php
│   │   ├── baseline_diff.php
│   │   ├── drifts.php
│   │   ├── edit.php
│   │   ├── health.php
│   │   ├── index.php
│   │   ├── label.php
│   │   ├── mobile_scan.php
│   │   ├── show.php
│   │   └── topology.php
│   ├── contracts/
│   │   ├── create.php
│   │   ├── edit.php
│   │   ├── health.php
│   │   ├── index.php
│   │   └── show.php
│   ├── dashboard/
│   │   ├── index.php
│   │   └── partials/
│   │       └── navigation_tiles.php
│   ├── data/
│   │   ├── export_index.php
│   │   ├── history.php
│   │   ├── import_wizard.php
│   │   ├── packages.php
│   │   ├── partials/
│   │   │   └── tabs.php
│   │   ├── permissions.php
│   │   ├── templates_export.php
│   │   ├── templates_import.php
│   │   └── template_form.php
│   ├── errors/
│   │   ├── http_error.php
│   │   └── module_disabled.php
│   ├── feedback/
│   │   ├── invalid.php
│   │   ├── show.php
│   │   └── success.php
│   ├── irm/
│   │   ├── actual_entitlements_index.php
│   │   ├── actual_entitlements_show.php
│   │   ├── actual_entitlements_templates.php
│   │   ├── certification_index.php
│   │   ├── certification_show.php
│   │   ├── entitlements_index.php
│   │   ├── my_access.php
│   │   ├── positions_index.php
│   │   ├── positions_show.php
│   │   ├── provisioning_connectors.php
│   │   ├── queue_index.php
│   │   ├── request_index.php
│   │   └── team_access.php
│   ├── kb/
│   │   ├── edit.php
│   │   ├── index.php
│   │   └── show.php
│   ├── layouts/                            # Basis-Layouts (App, Guest, Portal)
│   │   ├── app.php
│   │   └── guest.php
│   ├── licenses/
│   │   ├── create.php
│   │   ├── edit.php
│   │   ├── index.php
│   │   └── show.php
│   ├── locations/
│   │   └── index.php
│   ├── maintenance.php
│   ├── major_incidents/
│   │   ├── index.php
│   │   ├── pir.php
│   │   └── war_room.php
│   ├── orders/
│   │   └── index.php
│   ├── partials/                           # Wiederverwendbare UI-Komponenten & Partials
│   │   ├── broadcast_banner.php
│   │   ├── doc_explorer_sidebar.php
│   │   ├── flash_messages.php
│   │   ├── pagination.php
│   │   ├── sidebar.php
│   │   ├── status_badge.php
│   │   └── table_footer.php
│   ├── problems/
│   │   ├── create.php
│   │   ├── index.php
│   │   └── show.php
│   ├── procurement/
│   │   ├── create.php
│   │   ├── edit.php
│   │   ├── index.php
│   │   ├── reporting.php
│   │   ├── reporting_blueprint.php
│   │   ├── select_blueprint.php
│   │   ├── show.php
│   │   └── _test_matrix.php
│   ├── profile/
│   │   ├── deputies.php
│   │   ├── index.php
│   │   ├── mfa.php
│   │   └── notifications.php
│   ├── reports/
│   │   └── index.php
│   ├── requester/
│   │   └── dashboard.php
│   ├── revisor/
│   │   └── index.php
│   ├── status/
│   │   └── index.php
│   ├── tickets/
│   │   ├── create_incident.php
│   │   ├── create_request.php
│   │   ├── index.php
│   │   ├── partials/
│   │   │   └── create_attachments_card.php
│   │   └── show.php
│   └── vulnerabilities/
│       ├── advisory_show.php
│       ├── campaigns.php
│       ├── campaign_show.php
│       ├── exceptions.php
│       ├── imports.php
│       ├── index.php
│       ├── reports.php
│       ├── shadow_it.php
│       ├── show.php
│       └── triage.php
└── website/                                # Projekt-Website & GitHub-Pages-Quellen (DE/EN-Landingpage, Impressum, Datenschutz)
    ├── assets/
    │   ├── extra.css
    │   └── favicon.svg
    ├── datenschutz.md
    ├── en/
    │   ├── imprint.md
    │   ├── index.md
    │   └── privacy.md
    ├── impressum.md
    ├── index.md
    ├── prepare_docs.py                     # Staging-Skript zur Bündelung von Website & kuratierten Handbüchern für MkDocs
    ├── requirements-docs.in
    └── requirements-docs.txt
```
