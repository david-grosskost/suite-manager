---
name: business-actions
description: "Use when adding a business operation (create a demo, delete it, register a server, invite a user): an action class called by a thin controller, with its Form Request, resource and tests."
---

# Business actions

1. **Action** `app/Actions/<Domain>/<Verb><Noun>.php`: `final class`, dependencies in the
   constructor, one public `handle(...)` with typed arguments (a validated DTO or plain
   values, never the Request). It returns a model or a small result object, and throws a
   domain exception on failure.
2. **Form Request** `app/Http/Requests/<Domain>/<Verb><Noun>Request.php`: rules,
   `authorize()` through the policy, messages from `lang/fr/validation.php` and
   attribute names from `lang/fr/<domain>.php`.
3. **Controller** method: `public function store(CreateDemoRequest $request, CreateDemo $action)`,
   then `$action->handle(...$request->validated())` and a redirect or
   `Inertia::render('<Domain>/<Page>', ['demo' => new DemoResource($demo)])`. Flash
   messages come from `lang/fr`.
4. **Tests**: a unit test of the action (fakes for Saloon, queues, storage) and a feature
   test of the route (roles allowed and refused, validation errors).
5. Long work (a GitHub workflow that runs for minutes) is not awaited in the request: the
   action records the intent and dispatches a queued job that follows it.
