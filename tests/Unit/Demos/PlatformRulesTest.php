<?php

use App\Enums\DemoExtension;
use App\Enums\DemoStageStatus;
use App\Http\Integrations\GitHub\Data\WorkflowJob;
use App\Models\Demo;
use App\Support\SuiteCrmPassword;

it('names a demo as the workflows do', function (string $client, string $slug): void {
    expect(Demo::slugFor($client))->toBe($slug);
})->with([
    ['Cyclo Simon', 'cyclo-simon'],
    ["L'Épicerie de Noël", 'l-epicerie-de-noel'],
    ['  Œuvres & Cie ! ', 'oeuvres-cie'],
    ['demo-cyclo-simon', 'cyclo-simon'],
    ['Demo Cyclo Simon', 'cyclo-simon'],
    ['!!!', ''],
]);

it('builds the login of the prospect as SuiteCRM does', function (?string $firstName, string $lastName, string $login): void {
    $demo = new Demo(['prospect_first_name' => $firstName, 'prospect_last_name' => $lastName]);

    expect($demo->prospectLogin())->toBe($login);
})->with([
    ['Jean-François', 'Dupont', 'jean-francois.dupont'],
    [null, 'Lefèvre', 'lefevre'],
]);

it('hashes a password in the format SuiteCRM stores', function (): void {
    $hash = SuiteCrmPassword::hash('secret');

    // The format checked by demo-configure.yml and user.php.
    expect($hash)->toMatch('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/')
        // md5 of "secret".
        ->and(password_verify('5ebe2294ecd0e0f08eab7690d2a6ee69', $hash))->toBeTrue();
});

it('adds the extension another one needs, before it', function (): void {
    expect(DemoExtension::withRequirements([DemoExtension::Pwa, DemoExtension::FrenchCompanyValidation]))
        ->toBe([DemoExtension::FrenchCompanyFields, DemoExtension::FrenchCompanyValidation, DemoExtension::Pwa]);
});

it('reads the state of a stage from its job', function (string $status, ?string $conclusion, DemoStageStatus $expected): void {
    expect(DemoStageStatus::ofJob(new WorkflowJob(1, 'deploy / deploy', $status, $conclusion, [])))->toBe($expected);
})->with([
    ['queued', null, DemoStageStatus::Pending],
    ['in_progress', null, DemoStageStatus::Running],
    ['completed', 'success', DemoStageStatus::Done],
    ['completed', 'failure', DemoStageStatus::Failed],
    ['completed', 'cancelled', DemoStageStatus::Failed],
    ['completed', 'skipped', DemoStageStatus::Pending],
]);
