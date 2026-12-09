<?php

namespace App\Http\Controllers\Admin;

use App\Actions\DeleteUser;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Numerals;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->withCount('memorials')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $phone = Phone::toE164($search);
                $digits = preg_replace('/\D/', '', Numerals::toWestern($search)) ?? '';

                $query->where(function (Builder $match) use ($search, $phone, $digits): void {
                    $match->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%');
                    if ($phone !== null) {
                        $match->orWhere('phone', $phone);
                    }
                    if ($digits !== '') {
                        $match->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->latest('id')
            ->simplePaginate(50)
            ->withQueryString();

        return view('admin.users', ['users' => $users, 'search' => $search]);
    }

    public function destroy(Request $request, User $user, DeleteUser $delete): RedirectResponse
    {
        if ($request->user()?->is($user)) {
            return back()->with('status', __('admin.cannot_delete_self'));
        }

        $delete->handle($user);

        return redirect()->route('admin.users.index')
            ->with('status', __('admin.deleted', ['phone' => Phone::local((string) $user->phone)]));
    }
}
