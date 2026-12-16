---
name: github-workflows
description: "Use when the suite-manager launches or follows a GitHub Actions workflow of the SuiteCRM platform (Créer une démo, Supprimer une démo, later Passer en prod): Saloon connector, dispatch, finding the run, following it, reading its summary."
---

# GitHub workflows through Saloon

- One connector `app/Http/Integrations/GitHub/GitHubConnector.php`, base URL
  `https://api.github.com`, headers `Accept: application/vnd.github+json` and
  `X-GitHub-Api-Version`. Authentication behind an interface (`GitHubCredentials`),
  chosen in `AppServiceProvider`: `GitHubAppInstallation` when `GITHUB_APP_ID` is set (a
  `GitHubAppJwt` signed with the App's key at `GITHUB_APP_PRIVATE_KEY_PATH`, exchanged by
  `CreateInstallationAccessToken` for an installation token, cached encrypted until 5
  minutes before it expires), otherwise `PersonalAccessToken` (`GITHUB_TOKEN`). The key
  file is never read, logged or shown anywhere else.
- Requests, one class each: `DispatchWorkflow` (POST
  `/repos/{owner}/{repo}/actions/workflows/{file}/dispatches`, `ref` + `inputs`),
  `ListWorkflowRuns` (GET `.../actions/workflows/{file}/runs?event=workflow_dispatch`),
  `GetWorkflowRun`, `ListRunJobs`. Responses mapped to small DTOs.
- The dispatch sends `return_run_details: true` (GitHub, February 2026): the answer
  (200) gives the run it created (`workflow_run_id`, `html_url`), so there is no need to
  look for it among the runs. Actions: `App\Actions\GitHub\LaunchWorkflow` (returns a
  `DispatchedRun`) and `GetWorkflowRunProgress` (run + jobs + steps); a repository is
  named with `Repository::ofPlatform('suitecrm-core')`.
- Follow a run from a queued job, every 5 to 10 s, with a time limit; store each step's
  status on the model so the page can show it (Inertia polling or a reload every few
  seconds is enough at first).
- Never pass a secret as a workflow input: inputs are visible in the run's logs. A
  password goes as a hash only (bcrypt, the way `SALES_PASSWORD_HASH` already works).
- Rate limits: read `X-RateLimit-Remaining`; back off instead of failing the page.
- Tests: Saloon `MockClient` with recorded fixtures; one test per request and one for the
  run matching.
