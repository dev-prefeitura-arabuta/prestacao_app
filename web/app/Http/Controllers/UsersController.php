<?php

namespace App\Http\Controllers;

use App\Support\Role;
use App\Enums\Sphere;
use App\Models\Accountability;
use App\Models\User;
use App\Models\UserAccountabilityPermission;
use App\Rules\BrazilianPhone;
use App\Rules\UniqueWhatsapp;
use App\Services\MobileTokenService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

class UsersController extends Controller
{
    public const PRIMARY_ADMIN_ROLE_MSG = 'O administrador principal sempre será administrador e não pode virar usuário comum.';

    public function index()
    {
        $role            = session('user_role') ?? session('role') ?? 'admin';
        $users           = [];
        $userPermissions = [];

        try {
            $users    = User::visibleTo($this->viewerIsDeveloper())->orderBy('id', 'asc')->get()->toArray();
            foreach (UserAccountabilityPermission::orderBy('item_number', 'asc')->get(['user_id', 'sphere', 'item_number']) as $p) {
                $userPermissions[(int) $p->user_id][(string) $p->sphere][] = (int) $p->item_number;
            }
        } catch (Throwable) {
            $users = [];
        }

        return view('users.index', [
            'userName'        => session('user_name'),
            'username'        => session('username'),
            'userEmail'       => session('user_email'),
            'userRole'        => $role,
            'users'           => $users,
            'userPermissions' => $userPermissions,
            'primaryAdminId'  => User::primaryAdminId(),
        ]);
    }

    public function create()
    {
        return view('users.form', [
            'userName'            => session('user_name'),
            'username'            => session('username'),
            'userEmail'           => session('user_email'),
            'userRole'            => session('user_role') ?? 'admin',
            'isEdit'              => false,
            'user'                => null,
            'catalogs'            => $this->catalogs(),
            'allowedItems'        => [],
        ]);
    }

    public function store(Request $request)
    {
        // Limite de usuários da licença (quando rodando em portal multi-tenant)
        if (app()->bound('current_tenant')) {
            $tenant = app('current_tenant');
            $maxUsers = (int) ($tenant->max_users ?? 0);
            if ($maxUsers > 0) {
                $currentCount = (int) User::where('is_developer', false)->count();
                if ($currentCount >= $maxUsers) {
                    return back()->withInput()->with('errors_list', [
                        "Limite de usuários da licença atingido ({$currentCount}/{$maxUsers}). Solicite ampliação da licença.",
                    ]);
                }
            }
        }

        $validator = Validator::make($request->all(), [
            'name'     => 'required|min:3|max:100',
            'email'    => 'required|email|max:100|unique:users,email',
            'whatsapp' => ['required', 'max:30', new BrazilianPhone(mobileOnly: true), new UniqueWhatsapp()],
            'password' => 'required|min:6',
            'role'     => 'required|in:admin,user,viewer',
        ], [
            'name.required'     => 'O nome é obrigatório.',
            'name.min'          => 'O nome deve ter pelo menos 3 caracteres.',
            'email.required'    => 'O e-mail é obrigatório.',
            'email.email'       => 'Informe um e-mail válido.',
            'email.unique'      => 'Este e-mail já está cadastrado.',
            'whatsapp.required'      => 'O WhatsApp (celular) é obrigatório.',
            'whatsapp.max'      => 'O número de WhatsApp deve ter no máximo 30 caracteres.',
            'password.required' => 'A senha é obrigatória.',
            'password.min'      => 'A senha deve ter pelo menos 6 caracteres.',
            'role.required'     => 'Selecione a permissão do usuário.',
            'role.in'           => 'Permissão inválida.',
        ]);

        if ($validator->fails()) {
            return back()->withInput()->with('errors_list', $validator->errors()->all());
        }

        try {
            $whatsapp = trim((string) $request->input('whatsapp', ''));

            $user = User::create([
                'name'            => trim((string) $request->input('name')),
                'email'           => strtolower(trim((string) $request->input('email'))),
                'whatsapp'        => Phone::format($whatsapp),
                'password_hashed' => password_hash((string) $request->input('password'), PASSWORD_DEFAULT),
                'role'            => (string) $request->input('role'),
            ]);

            $allowedItems = (array) ($request->input('allowed_items') ?? []);
            UserAccountabilityPermission::syncFromInput((int) $user->id, $allowedItems);

            return redirect('/users')->with('success', 'Usuário e permissões de anexos cadastrados com sucesso!');
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Erro ao cadastrar usuário. Tente novamente.');
        }
    }

    public function edit(int $id)
    {
        try {
            $user = $this->findManageable($id);
            if ($user === null) {
                return redirect('/users')->with('error', 'Usuário não encontrado.');
            }
            $allowedItems = UserAccountabilityPermission::getAllowedItemsBySphere($id);
        } catch (Throwable) {
            return redirect('/users')->with('error', 'Não foi possível carregar o usuário no banco de dados.');
        }

        return view('users.form', [
            'userName'            => session('user_name'),
            'username'            => session('username'),
            'userEmail'           => session('user_email'),
            'userRole'            => session('user_role') ?? 'admin',
            'isEdit'              => true,
            'user'                => $user->toArray(),
            'catalogs'            => $this->catalogs(),
            'allowedItems'        => $allowedItems,
            'isPrimaryAdmin'      => $user->isPrimaryAdmin(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'name'     => 'required|min:3|max:100',
            'email'    => "required|email|max:100|unique:users,email,{$id}",
            'whatsapp' => ['required', 'max:30', new BrazilianPhone(mobileOnly: true), new UniqueWhatsapp($id)],
            'role'     => 'required|in:admin,user,viewer',
            'password' => 'nullable|min:6',
        ], [
            'name.required'  => 'O nome é obrigatório.',
            'name.min'       => 'O nome deve ter pelo menos 3 caracteres.',
            'email.required' => 'O e-mail é obrigatório.',
            'email.email'    => 'Informe um e-mail válido.',
            'email.unique'   => 'Este e-mail já está em uso por outro usuário.',
            'whatsapp.required'   => 'O WhatsApp (celular) é obrigatório.',
            'whatsapp.max'   => 'O número de WhatsApp deve ter no máximo 30 caracteres.',
            'role.required'  => 'Selecione a permissão do usuário.',
            'password.min'   => 'A nova senha deve ter pelo menos 6 caracteres.',
        ]);

        if ($validator->fails()) {
            return back()->withInput()->with('errors_list', $validator->errors()->all());
        }

        try {
            $user = $this->findManageable($id);
            if ($user === null) {
                return redirect('/users')->with('error', 'Usuário não encontrado.');
            }

            $whatsapp = trim((string) $request->input('whatsapp', ''));

            $data = [
                'name'     => trim((string) $request->input('name')),
                'email'    => strtolower(trim((string) $request->input('email'))),
                'whatsapp' => Phone::format($whatsapp),
                'role'     => (string) $request->input('role'),
            ];

            if ($user->isPrimaryAdmin() && $data['role'] !== 'admin') {
                return back()->withInput()->with('error', self::PRIMARY_ADMIN_ROLE_MSG);
            }

            // Conta de desenvolvedor é sempre administrador
            if ($user->isDeveloper()) {
                $data['role'] = 'admin';
            }

            $newPassword = (string) $request->input('password');
            if ($newPassword !== '') {
                $data['password_hashed'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }

            $user->update($data);

            if ($newPassword !== '') {
                (new MobileTokenService())->revokeAllFor($id);
            }

            $allowedItems = (array) ($request->input('allowed_items') ?? []);
            UserAccountabilityPermission::syncFromInput($id, $allowedItems);

            if ((int) session('user_id') === $id) {
                session([
                    'user_name'  => $data['name'],
                    'user_email' => $data['email'],
                    'user_role'  => $data['role'],
                    'role'       => $data['role'],
                ]);
            }

            return redirect('/users')->with('success', 'Usuário e permissões de campos atualizados com sucesso!');
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Erro ao atualizar usuário. Tente novamente.');
        }
    }

    public function delete(int $id)
    {
        if ((int) session('user_id') === $id) {
            return redirect('/users')->with('error', 'Você não pode excluir sua própria conta enquanto estiver logado.');
        }

        try {
            $user = $this->findManageable($id);
            if ($user === null) {
                return redirect('/users')->with('error', 'Usuário não encontrado.');
            }

            if ($user->isPrimaryAdmin()) {
                return redirect('/users')->with('error', 'O administrador principal não pode ser excluído.');
            }

            UserAccountabilityPermission::where('user_id', $id)->delete();
            $name = $user->name;
            $user->delete();

            return redirect('/users')->with('success', 'Usuário "' . $name . '" excluído com sucesso!');
        } catch (Throwable $e) {
            report($e);

            return redirect('/users')->with('error', 'Erro ao excluir usuário. Tente novamente.');
        }
    }

    public function updateRole(Request $request, int $id)
    {
        $newRole = (string) $request->input('role');
        if (! in_array($newRole, Role::ALL, true)) {
            return back()->with('error', 'Permissão inválida.');
        }

        try {
            $user = $this->findManageable($id);
            if ($user === null) {
                return back()->with('error', 'Usuário não encontrado.');
            }

            if ($user->isDeveloper() && $newRole !== 'admin') {
                return back()->with('error', 'A conta de desenvolvedor precisa ser administrador.');
            }

            if ($user->isPrimaryAdmin() && $newRole !== 'admin') {
                return back()->with('error', self::PRIMARY_ADMIN_ROLE_MSG);
            }

            $user->update(['role' => $newRole]);

            return redirect('/users')->with('success', 'Permissão de "' . $user->name . '" atualizada com sucesso!');
        } catch (Throwable) {
            return back()->with('error', 'Não foi possível atualizar a permissão no banco de dados.');
        }
    }

    /**
     * Checklist de cada esfera para os blocos de permissão do formulário.
     *
     * @return array<string, array<int, string>> [esfera => [item_number => título]]
     */
    private function catalogs(): array
    {
        $catalogs = [];
        foreach (Sphere::cases() as $sphere) {
            $catalogs[$sphere->value] = Accountability::getItems($sphere);
        }

        return $catalogs;
    }

    private function viewerIsDeveloper(): bool
    {
        return (bool) session('is_developer');
    }

    /**
     * Busca um usuário que o administrador logado pode gerenciar.
     * Contas de desenvolvedor só são visíveis/editáveis por outro desenvolvedor.
     */
    private function findManageable(int $id): ?User
    {
        return User::visibleTo($this->viewerIsDeveloper())->find($id);
    }
}
