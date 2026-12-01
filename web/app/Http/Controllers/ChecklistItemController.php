<?php

namespace App\Http\Controllers;

use App\Enums\Sphere;
use App\Exceptions\ActionException;
use App\Http\Requests\ChecklistItemRequest;
use App\Models\ChecklistItem;
use App\Services\ChecklistItemService;
use App\Support\ActiveSphere;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /checklist-items — itens (documentos exigidos) de cada esfera, cadastrados pelo administrador.
 */
class ChecklistItemController extends Controller
{
    public function __construct(private readonly ChecklistItemService $items) {}

    public function index(Request $request): View
    {
        $sphere = Sphere::tryFrom((string) $request->query('sphere', '')) ?? ActiveSphere::current();

        $rows = ChecklistItem::where('sphere', $sphere->value)->orderBy('item_number')->get();

        return view('checklist_items.index', [
            'userName'  => session('user_name'),
            'username'  => session('username'),
            'userEmail' => session('user_email'),
            'userRole'  => session('user_role') ?? session('role') ?? 'user',
            'sphere'    => $sphere,
            'items'     => $rows->map(fn (ChecklistItem $item) => [
                'model'  => $item,
                'in_use' => $this->items->isInUse($item),
            ])->all(),
        ]);
    }

    public function store(ChecklistItemRequest $request): RedirectResponse
    {
        $sphere = Sphere::from((string) $request->validated('sphere'));
        $item   = $this->items->create($sphere, $request->validated('title'), $request->validated('short_title'));

        return $this->back($sphere)->with('success', "Item {$item->item_number} adicionado ao checklist {$sphere->label()}.");
    }

    public function update(ChecklistItemRequest $request, int $id): RedirectResponse
    {
        try {
            $item = $this->items->update($id, $request->validated('title'), $request->validated('short_title'));
        } catch (ActionException $e) {
            return redirect('/checklist-items')->with('error', $e->getMessage());
        }

        return $this->back($item->sphere)->with('success', "Item {$item->item_number} atualizado.");
    }

    public function delete(int $id): RedirectResponse
    {
        $sphere = ChecklistItem::find($id)?->sphere ?? ActiveSphere::current();

        try {
            $item = $this->items->delete($id);
        } catch (ActionException $e) {
            return $this->back($sphere)->with('error', $e->getMessage());
        }

        return $this->back($sphere)->with('success', "Item {$item->item_number} removido do checklist {$sphere->label()}.");
    }

    private function back(Sphere $sphere): RedirectResponse
    {
        return redirect('/checklist-items?sphere=' . $sphere->value);
    }
}
