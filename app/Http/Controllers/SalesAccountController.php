<?php

namespace App\Http\Controllers;

use App\Actions\Configuration\ReadSalesAccount;
use App\Actions\Configuration\SaveSalesAccount;
use App\Exceptions\SalesAccountNotSaved;
use App\Http\Requests\Configuration\UpdateSalesAccountRequest;
use App\Support\Configuration\SalesAccount;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Projets › Configuration › « Compte commercial des démos »
 * (configuration.sales-account): the account created in every new demo, set
 * in GitHub. The password is never sent back, only whether it is set.
 */
final class SalesAccountController extends Controller
{
    public function edit(ReadSalesAccount $readAccount): Response
    {
        try {
            $account = $readAccount->handle();
            $error = null;
        } catch (Throwable $exception) {
            $account = new SalesAccount;
            $error = __('sales_account.load_error', ['reason' => GitHubFailure::reason($exception)]);
        }

        return Inertia::render('SalesAccount/Edit', [
            'account' => $account->toArray(),
            'loadError' => $error,
        ]);
    }

    public function update(UpdateSalesAccountRequest $request, SaveSalesAccount $saveAccount): RedirectResponse
    {
        try {
            $saveAccount->handle($request->account(), $request->password());
        } catch (SalesAccountNotSaved $exception) {
            Inertia::flash('error', __('sales_account.flash.failed', [
                'reason' => GitHubFailure::reason($exception->getPrevious() ?? $exception),
                'saved' => $this->labels($exception->saved),
                'not_saved' => $this->labels($exception->notSaved),
            ]));

            return to_route('sales-account.edit');
        }

        Inertia::flash('success', __('sales_account.flash.saved'));

        return to_route('sales-account.edit');
    }

    /**
     * The settings' names as the page shows them, « aucun » for none.
     *
     * @param  list<string>  $names
     */
    private function labels(array $names): string
    {
        if ($names === []) {
            return __('sales_account.settings.none');
        }

        return implode(', ', array_map(fn (string $name): string => __('sales_account.settings.'.strtolower($name)), $names));
    }
}
