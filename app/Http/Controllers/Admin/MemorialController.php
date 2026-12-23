<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Memorial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Every memorial page, whatever its visibility: for admins only. */
class MemorialController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $memorials = Memorial::query()
            ->with(['district:id,name_bn,name_en', 'owner:id,phone,email'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('name_bn', 'ilike', $like)->orWhere('name_en', 'ilike', $like));
            })
            ->latest('id')
            ->simplePaginate(50)
            ->withQueryString();

        return view('admin.memorials', ['memorials' => $memorials, 'search' => $search]);
    }

    public function create(): View
    {
        return view('admin.memorial-form', ['memorial' => null]);
    }

    public function edit(Memorial $memorial): View
    {
        return view('admin.memorial-form', ['memorial' => $memorial]);
    }

    public function destroy(Memorial $memorial): RedirectResponse
    {
        $memorial->delete();

        return redirect()->route('admin.memorials.index')
            ->with('status', __('admin.memorial.deleted', ['name' => $memorial->name_bn]));
    }
}
