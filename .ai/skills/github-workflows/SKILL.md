---
name: github-workflows
description: "Use when the Suite Manager launches or follows a GitHub Actions workflow of the SuiteCRM platform (Créer une démo, Supprimer une démo, later Passer en prod): Saloon connector, dispatch, finding the run, following it, reading its summary."
---

# GitHub workflows through Saloon

- One connector `app/Http/Integrations/GitHub/GitHubConnector.php`, base URL
  `https://api.github.com`, headers `Accept: application/vnd.github+json` and
  `X-GitHub-Api-Version`. Authentication behind an interface (`GitHubCredentials`),
  bound in `AppServiceProvider` to `GitHubAppInstallation`, the only one: a `GitHubAppJwt`
  (`GITHUB_APP_ID`, key at `GITHUB_APP_PRIVATE_KEY_PATH`) exchanged by
  `CreateInstallationAccessToken` for a token of the installation
  (`GITHUB_APP_INSTALLATION_ID`), cached encrypted until 5 minutes before it expires. No
  personal token. The key file is never read, logged or shown anywhere else.
- Tests never use the App of the `.env` (`GITHUB_APP_ID` is empty in `phpunit.xml`): bind
  `Tests\Fakes\FakeGitHubCredentials` (`$this->app->instance(GitHubCredentials::class, …)`)
  or pass it to `new GitHubConnector(…)`; the App itself is tested with a key generated in
  the test (`tests/Unit/GitHub/GitHubAppTest.php`).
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
- Repository settings for the release workflow (devkit 0.39): `SyncRepositorySettings`
  gives every non-archived `suitecrm-*` repository of the installation
  (`ListPlatformRepositories`, `GET /installation/repositories`, every page) the Actions
  variable `SUITE_MANAGER_APP_CLIENT_ID` (created, updated or left) and the secret
  `SUITE_MANAGER_APP_PRIVATE_KEY` (the App's key, sealed with the repository's public key,
  `sodium_crypto_box_seal`, rewritten each time). One result per repository, a failure
  never stops the others; `--dry-run` reads only. Command
  `github:sync-repository-settings` (daily in production, `routes/console.php`), page
  `Repositories/Index` (`repositories.manage`). Never put the key or an encrypted value in
  a log, an exception, an output or a test (`GitHubFailure::reason()` keeps only status and
  GitHub's message).
- Automatic merge (`MergeFixes`, command `github:merge-fixes`, every 15 minutes in
  production, page `AutoMerge/Index`): Dependabot pull requests only, kept when they change
  only dependency files, move only `david-grosskost/suitecrm-devkit` or
  `david-grosskost/suitecrm-ext-*` by a patch (`DependabotUpdates` reads title and body,
  ignores `<details>`, gives up in doubt), are `clean` and every check run of the head
  commit succeeded; squash-merged with that `sha`. Decisions go to `auto_merge_decisions`
  once per commit and outcome; a dry run merges and records nothing.
- Clients (« Clients » page, `clients.view`): `ReadClients` lists the `suitecrm-client-*`
  repositories but the template and reads, per client, the environment `production`:
  `ListDeployments` then `ListDeploymentStatuses` (the newest deployment whose latest
  state is `success`; older ones turn `inactive`), `GetEnvironmentVariable` (`APP_HOST`,
  `DEPLOY_HOST`, matched with `Server.host` by name or by the IPv4 addresses `HostResolver` finds for it) and `GetLatestRelease` (404: none). Kept 5
  minutes in the cache as plain arrays (`cache.serializable_classes` is false: no objects
  in the cache); `RefreshClients` forgets it. Needs the App's `Deployments` and
  `Environments` read permissions.
- Client actions (`ClientActionController`, permissions `clients.deploy`,
  `clients.staging-refresh`, `clients.extensions`): `DeployClientVersion` (deploy.yml from
  the tag), `PrepareClientStaging` (staging.yml from main, `refresh`, `extensions`),
  `InstallClientExtensions` (extensions.yml from main), all through `StartClientRun`: one
  run at a time per repository and environment (cache lock + `client_runs` in progress),
  record, `LaunchWorkflow`, then `FollowClientRun` (`RefreshClientRun`: `GetWorkflowRun`,
  status `waiting` = approval awaited in GitHub, never given here; at the end the clients
  list cache is forgotten). The client's page lists `ListRepositoryRuns` filtered on the
  three workflows, joined with `client_runs` by `run_id` for who launched it.
