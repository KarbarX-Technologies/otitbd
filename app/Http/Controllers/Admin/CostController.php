<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cost;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Admins record the bills that the public cost ledger shows. */
class CostController extends Controller
{
    public function index(): View
    {
        return view('admin.costs', [
            'costs' => Cost::query()->latest('spent_on')->latest('id')->simplePaginate(50),
        ]);
    }

    public function create(): View
    {
        return view('admin.cost-form', ['cost' => null]);
    }

    public function edit(Cost $cost): View
    {
        return view('admin.cost-form', ['cost' => $cost]);
    }

    public function destroy(Cost $cost): RedirectResponse
    {
        $cost->delete();

        return redirect()->route('admin.costs.index')->with('status', __('admin.cost.deleted'));
    }
}
