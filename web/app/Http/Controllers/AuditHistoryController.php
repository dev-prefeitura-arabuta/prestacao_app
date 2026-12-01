<?php

namespace App\Http\Controllers;

use App\Support\Role;
use App\Services\AuditHistoryService;
use App\Support\ActiveSphere;
use Illuminate\Contracts\View\View;

class AuditHistoryController extends Controller
{
    public function __construct(private readonly AuditHistoryService $auditHistory) {}

    /**
     * /history — uma linha por prestação, com o total de registros e a última movimentação.
     */
    public function index(): View
    {
        return view('audit_history.index', $this->layoutData() + [
            'summaries' => $this->auditHistory->summaries(ActiveSphere::current()),
        ]);
    }

    /**
     * /history/{id} — trilha completa de auditoria de uma prestação.
     */
    public function show(int $id): View
    {
        $trail = $this->auditHistory->trailFor($id);
        abort_if($trail === null, 404);

        return view('audit_history.show', $this->layoutData() + [
            'trail' => $trail,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function layoutData(): array
    {
        return [
            'userName'  => session('user_name'),
            'username'  => session('username'),
            'userEmail' => session('user_email'),
            'userRole'  => Role::effectiveFromSession(),
        ];
    }
}
