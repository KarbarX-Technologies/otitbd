<?php

namespace App\Http\Controllers;

use App\Enums\Audience;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Enums\Visibility;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\Person;
use App\Support\FamilyTree;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MemorialController extends Controller
{
    /**
     * A memorial page. A page the visitor may not open answers "not found", never "forbidden",
     * so nobody can tell that a private page exists.
     */
    public function show(Request $request, Memorial $memorial): View
    {
        $this->authorizeView($request, $memorial);

        $memorial->load(['district', 'upazila', 'union']);

        $isFamily = $memorial->isFamily($request->user());
        $media = $memorial->media()->visibleTo($request->user(), $memorial)->where('status', MediaStatus::Ready)
            ->when($isFamily, fn ($query) => $query->with('uploader'))->get();

        return view('memorial', [
            'memorial' => $memorial,
            'tree' => $this->treeLink($request, $memorial, $isFamily),
            'media' => $media,
            'portrait' => $media->first(fn (Media $item): bool => $item->kind === MediaKind::Photo && $item->audience === Audience::Everyone),
            'stories' => $memorial->stories()->visibleTo($request->user(), $memorial)->get(),
            'names' => $isFamily ? $memorial->familyNames() : [],
            'messages' => $memorial->messages()->approved()->get(),
            'circle' => $memorial->notable_field ? $memorial->notableCircle() : ['groups' => [], 'links' => []],
            'pageUrl' => $this->pageUrl($memorial),
            'isFamily' => $isFamily,
        ]);
    }

    /** The family tree, when there is something in it this visitor may see or start. */
    private function treeLink(Request $request, Memorial $memorial, bool $isFamily): ?FamilyTree
    {
        if (! config('features.family_tree')) {
            return null;
        }
        $tree = FamilyTree::open($memorial, $request->user());

        return $tree->hasRelatives() || ($isFamily && $request->user()?->can('growTree', $memorial)) ? $tree : null;
    }

    /**
     * A card to print, with a QR code that opens the page. A family-only page has none:
     * nobody outside the family could open what the code points at.
     */
    public function card(Request $request, Memorial $memorial): View
    {
        $this->authorizeView($request, $memorial);

        if ($memorial->visibility === Visibility::Family) {
            abort(404);
        }

        $pageUrl = $this->pageUrl($memorial);
        $qr = new QRCode(new QROptions([
            'eccLevel' => EccLevel::M,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
        ]));

        return view('memorial-card', [
            'memorial' => $memorial,
            'pageUrl' => $pageUrl,
            'qrSvg' => $qr->render($pageUrl),
        ]);
    }

    /** A page the visitor may not open answers "not found". */
    private function authorizeView(Request $request, Memorial $memorial): void
    {
        $key = $request->query('key');

        if (Gate::denies('view', [$memorial, is_string($key) ? $key : null])) {
            abort(404);
        }
    }

    /** The address to share: a link-only page carries its secret key. */
    private function pageUrl(Memorial $memorial): string
    {
        return $memorial->visibility === Visibility::Link
            ? route('memorials.show', [$memorial, 'key' => $memorial->link_token])
            : route('memorials.show', $memorial);
    }

    /** An empty form, or one with the name and years of someone in the family tree. */
    public function create(Request $request): View
    {
        $slug = $request->query('person');
        $person = is_string($slug) && config('features.family_tree') ? Person::query()->where('slug', $slug)->first() : null;
        abort_if($person !== null && Gate::denies('makePage', $person), 404);

        return view('memorial-editor', ['memorial' => null, 'own' => false, 'person' => $person, 'forTree' => $this->isForTree($request)]);
    }

    /** Prepare your own page while alive; one each, so a second visit opens the one you have. */
    public function createOwn(Request $request): View|RedirectResponse
    {
        $ownPage = $request->user()?->ownPage()->first();
        if ($ownPage !== null) {
            return redirect()->route('memorials.edit', $ownPage);
        }

        return view('memorial-editor', ['memorial' => null, 'own' => true, 'forTree' => $this->isForTree($request)]);
    }

    /** Is this page being made to start a family tree from? */
    private function isForTree(Request $request): bool
    {
        return config('features.family_tree') && $request->query('for') === 'tree';
    }

    /** Only the owner may edit; anyone else is told the page does not exist, as on show(). */
    public function edit(Memorial $memorial): View
    {
        if (Gate::denies('update', $memorial)) {
            abort(404);
        }

        return view('memorial-editor', ['memorial' => $memorial, 'own' => $memorial->isOwnPageWhileAlive()]);
    }

    /** The owner gives the page to someone else; not found for anyone but the owner. */
    public function handOver(Memorial $memorial): View
    {
        abort_if(Gate::denies('transfer', $memorial), 404);

        return view('family.hand-over', ['memorial' => $memorial]);
    }

    /** The page's family; not found for anyone else. */
    public function members(Memorial $memorial): View
    {
        abort_if(Gate::denies('seeFamily', $memorial), 404);

        return view('family.members', ['memorial' => $memorial]);
    }

    /** Where a member, or the owner, adds photos and their own story. */
    public function add(Memorial $memorial): View
    {
        abort_if(! $memorial->takesMembers() || Gate::denies('contribute', $memorial), 404);

        return view('family.add', ['memorial' => $memorial]);
    }

    /** What relatives added, for the owner to decide; not found for anyone else. */
    public function approve(Memorial $memorial): View
    {
        abort_if(Gate::denies('approve', $memorial), 404);

        return view('family.approve', ['memorial' => $memorial]);
    }
}
