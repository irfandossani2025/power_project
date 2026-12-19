# Sales workflow rollout checklist (not yet release-ready)

Do not deploy until the outstanding items below are resolved and accepted.

## Before rollout

- Verify the actual PHP version, database engine and version, available disk space, and Plesk Git/deployment configuration without exposing credentials.
- Take and verify a recoverable backup of the application, database and configuration. Rehearse restore in an isolated environment.
- Check for duplicate invoices by quotation and reconcile them before applying the unique constraint. The migration intentionally stops on duplicates.
- Check company membership for every existing user. The membership migration only assigns users automatically where there is exactly one company; multi-company installations require a reviewed mapping. Test user onboarding and recovery.
- Validate migrations against a copy of the production schema and actual database version, including foreign keys, nullable unique values and rollback behaviour. Never test against live data.
- Run the complete test suite using the host's database engine and verify simultaneous submissions with separate connections; SQLite tests do not establish production locking behaviour.
- Verify sales data, VAT rounding, ledger balance, stock quantities, historic invoices, role permissions and cross-company access using fictional staging records.
- Test desktop and mobile layouts, navigation, browser print preview and A4 output; confirm dashboard drill-downs and pipeline stages with multiple quotes per lead.
- Build assets off-host with a compatible Node version only if frontend assets change; do not upgrade the host's Node 17.9. No new PDF dependency is intended.
- Obtain sign-off from the business owner and accountant, and schedule a maintenance window.

## Rollout after separate authorization

- Record the deployed commit and take a fresh verified backup. Enable maintenance mode through the available Plesk controls.
- Deploy the reviewed commit via Plesk Git. Apply only the reviewed migrations using a supported Plesk mechanism, checking each result and ensuring the selected database is correct.
- Verify application health and a permitted authenticated page, then check the dashboard and historic invoices. Do not create live financial transactions as a smoke test.
- Disable maintenance mode only after checks pass; monitor application errors and document the outcome.

## Rollback

- If checks fail, enable maintenance mode and stop writes. Restore the prior application revision and the corresponding database backup together; schema rollback alone cannot reliably reverse subsequent business activity.
- Verify restored access and representative read-only records before reopening. Preserve failure details and notify the business owner. Do not overwrite newer data without an agreed recovery plan.
