<?php

namespace App\Http\Controllers\Api;

use App\Enums\Sphere;
use App\Support\ActiveSphere;
use App\Support\Role;
use App\Exceptions\ActionException;
use App\Http\Controllers\AnnualHistoryController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\UsersController;
use App\Models\Accountability;
use App\Models\AccountabilityAttachment;
use App\Models\AccountabilityHistory;
use App\Models\AccountabilityItemStatus;
use App\Models\AccountabilitySpreadsheetEntry;
use App\Models\AdminNotification;
use App\Models\SmtpConfig;
use App\Models\User;
use App\Models\UserAccountabilityPermission;
use App\Models\WhatsappConfig;
use App\Services\AccountabilityListingService;
use App\Services\AccountabilitySubmissionService;
use App\Services\AttachmentService;
use App\Services\ItemReviewService;
use App\Services\PendingByUserService;
use App\Services\GeminiSummaryService;
use App\Services\MobileTokenService;
use App\Services\RagService;
use App\Services\OpenWaService;
use App\Services\PasswordResetService;
use App\Services\ProfileService;
use App\Services\ReminderBellService;
use App\Rules\BrazilianPhone;
use App\Rules\UniqueWhatsapp;
use App\Support\Actor;
use App\Support\DateInput;
use App\Support\Phone;
use App\Support\PhotoStamp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class MobileApiController extends Controller
{
    public function ping()
    {
        return response()->json([
            'ok'      => true,
            'app'     => 'Prestação de Contas API',
            'version' => '1.0.0',
        ]);
    }

    public function quickLoginUsers()
    {
        // Lista de usuários só é exposta no modo de demonstração (QUICK_LOGIN=true)
        if (! config('app.quick_login')) {
            return response()->json(['success' => false, 'error' => 'Login rápido desativado.'], 404);
        }

        $users = User::orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('name', 'asc')
            ->get()
            ->map(static fn ($u) => [
                'id'    => (int) $u->id,
                'name'  => (string) $u->name,
                'email' => (string) $u->email,
                'role'  => (string) ($u->role ?? 'user'),
            ])
            ->all();

        return response()->json([
            'success' => true,
            'data'    => $users,
        ]);
    }

    public function login(Request $request, MobileTokenService $tokens)
    {
        $email    = PasswordResetService::normalizeEmail((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');

        if ($email === '' || $password === '') {
            return response()->json(['success' => false, 'error' => 'Informe e-mail e senha.'], 422);
        }

        $user = User::where('email', $email)->first();
        if (! $user || ! password_verify($password, (string) $user->password_hashed)) {
            Log::warning('Falha de login (app)', ['email' => $email, 'ip' => $request->ip()]);

            return response()->json(['success' => false, 'error' => 'E-mail ou senha inválidos.'], 401);
        }

        Log::info('Login (app)', ['user_id' => (int) $user->id, 'email' => (string) $user->email, 'ip' => $request->ip()]);

        return response()->json([
            'success' => true,
            'token'   => $tokens->issue($user),
            'user'    => $this->formatUser($user),
        ]);
    }

    public function forgotPassword(Request $request, PasswordResetService $passwordReset)
    {
        $email = PasswordResetService::normalizeEmail((string) $request->input('email', ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'error' => 'Informe um e-mail válido.'], 422);
        }

        $result = $passwordReset->issueCode($email);
        if (! $result['success']) {
            return response()->json(['success' => false, 'error' => $result['error']], 500);
        }

        return response()->json([
            'success' => true,
            'message' => PasswordResetService::GENERIC_SENT_MESSAGE,
        ]);
    }

    public function verifyResetCode(Request $request, PasswordResetService $passwordReset)
    {
        $email = (string) $request->input('email', '');
        $code  = preg_replace('/\D/', '', (string) $request->input('code', '')) ?? '';

        if (trim($email) === '' || strlen($code) !== 6) {
            return response()->json(['success' => false, 'error' => 'Informe o e-mail e o código de 6 dígitos.'], 422);
        }

        $result = $passwordReset->verifyCode($email, $code);
        if ($result['token'] === null) {
            return response()->json(['success' => false, 'error' => $result['error']], 422);
        }

        return response()->json(['success' => true, 'message' => 'Código validado! Agora defina sua nova senha.']);
    }

    public function resetPassword(Request $request, PasswordResetService $passwordReset)
    {
        $email    = (string) $request->input('email', '');
        $code     = preg_replace('/\D/', '', (string) $request->input('code', '')) ?? '';
        $password = (string) $request->input('password', '');
        $confirm  = (string) $request->input('password_confirmation', '');

        if (trim($email) === '' || strlen($code) !== 6) {
            return response()->json(['success' => false, 'error' => 'E-mail e código de 6 dígitos são obrigatórios.'], 422);
        }
        if (strlen($password) < 6) {
            return response()->json(['success' => false, 'error' => 'A nova senha deve ter pelo menos 6 caracteres.'], 422);
        }
        if ($password !== $confirm) {
            return response()->json(['success' => false, 'error' => 'A confirmação de senha não confere.'], 422);
        }

        $result = $passwordReset->verifyCode($email, $code);
        if ($result['token'] === null) {
            return response()->json(['success' => false, 'error' => $result['error']], 422);
        }

        if (! $passwordReset->resetPassword($result['token'], $password)) {
            return response()->json(['success' => false, 'error' => 'Não foi possível redefinir a senha. Solicite um novo código.'], 422);
        }

        return response()->json(['success' => true, 'message' => 'Senha redefinida com sucesso! Faça login com sua nova senha.']);
    }

    public function logout(Request $request, MobileTokenService $tokens)
    {
        $tokens->revoke(MobileTokenService::extractToken($request));

        return response()->json(['success' => true]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'user'    => $this->formatUser($user),
        ]);
    }

    public function updateProfile(Request $request, ProfileService $profiles)
    {
        try {
            $user = $profiles->update(
                $request->user(),
                $request->only(['name', 'email', 'whatsapp', 'new_password', 'confirm_password']),
                $request->file('avatar'),
                MobileTokenService::extractToken($request)
            );
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'error' => $e->validator->errors()->first()], 422);
        } catch (ActionException $e) {
            return $this->actionError($e);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'error' => 'Erro ao atualizar perfil.'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Perfil atualizado com sucesso!',
            'user'    => $this->formatUser($user),
        ]);
    }

    public function removeAvatar(Request $request, ProfileService $profiles)
    {
        try {
            $user = $profiles->removeAvatar($request->user());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'error' => 'Erro ao remover foto.'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Foto de perfil removida com sucesso!',
            'user'    => $this->formatUser($user),
        ]);
    }

    public function avatar(int $id, ProfileService $profiles)
    {
        try {
            return $profiles->avatarResponse($id);
        } catch (ActionException) {
            abort(404);
        }
    }

    private function actionError(ActionException $e)
    {
        return response()->json(['success' => false, 'error' => $e->getMessage()], $e->status());
    }

    private function formatUser(User $user): array
    {
        return [
            'id'         => (int) $user->id,
            'name'       => (string) $user->name,
            'email'      => (string) $user->email,
            'whatsapp'   => (string) ($user->whatsapp ?? ''),
            'role'       => (string) ($user->role ?? 'user'),
            // Visualizador: o app mostra tudo como para o administrador, sem botões de alteração
            'read_only'  => Role::isReadOnly($user->role ?? null),
            // Conta de desenvolvedor: o app mostra só o perfil (logs e configurações ficam no web)
            'is_developer' => $user->isDeveloper(),
            'avatar_url' => ! empty($user->avatar)
                ? '/api/mobile/avatar/' . (int) $user->id . '?v=' . time()
                : null,
        ];
    }

    public function accountabilities(Request $request, AccountabilityListingService $listing)
    {
        $items = array_map(static function (array $row) {
            $acc = $row['accountability'];

            return [
                'id'                => (int) $acc['id'],
                'title'             => (string) ($acc['title'] ?? ''),
                'description'       => (string) ($acc['description'] ?? ''),
                'deadline'          => ! empty($acc['deadline']) ? date('d/m/Y', strtotime((string) $acc['deadline'])) : 'Não definido',
                'is_paused'         => ! empty($acc['is_paused']),
                'attachments_count' => $row['attachments_count'],
                'filled_items'      => $row['filled_items'],
                'total_items'       => $row['visible_total'],
                'progress'          => $row['progress'],
            ];
        }, $listing->activeFor(Actor::fromUser($request->user()), ActiveSphere::current()));

        return response()->json([
            'success' => true,
            'sphere'  => ActiveSphere::current()->value,
            'data'    => $items,
        ]);
    }

    /** Checklist da esfera ativa (cabeçalho X-Sphere), usado ao criar uma prestação no app. */
    public function checklistItems()
    {
        $sphere = ActiveSphere::current();
        $items  = [];
        foreach (Accountability::getItems($sphere) as $num => $label) {
            $items[] = ['item_number' => (int) $num, 'title' => rtrim((string) $label, ';.')];
        }

        return response()->json(['success' => true, 'sphere' => $sphere->value, 'data' => $items]);
    }

    public function createAccountability(Request $request)
    {
        $user = $request->user();

        $title       = trim((string) $request->input('title', ''));
        $description = trim((string) $request->input('description', ''));
        $rawDeadline = trim((string) $request->input('deadline', ''));
        $status      = (string) $request->input('status', 'aberta');
        if (! in_array($status, ['aberta', 'em_analise', 'concluida'], true)) {
            $status = 'aberta';
        }

        // Aceita DD/MM/AAAA ou AAAA-MM-DD (data precisa existir: 31/02 é recusado)
        $deadline = DateInput::parse($rawDeadline);
        if ($deadline === false) {
            return response()->json(['success' => false, 'error' => 'Data limite inválida. Use o formato DD/MM/AAAA.'], 422);
        }

        if (mb_strlen($title) < 3 || mb_strlen($title) > 100) {
            return response()->json(['success' => false, 'error' => 'O título deve ter entre 3 e 100 caracteres.'], 422);
        }
        if (mb_strlen($description) > 5000) {
            return response()->json(['success' => false, 'error' => 'A descrição deve ter no máximo 5000 caracteres.'], 422);
        }

        $sphere = ActiveSphere::current();
        if (Accountability::getItems($sphere) === []) {
            return response()->json(['success' => false, 'error' => "Cadastre os itens do checklist {$sphere->label()} no painel web antes de criar uma prestação."], 422);
        }

        $rawEnabledItems = $request->input('enabled_items');
        $enabledItems    = is_array($rawEnabledItems) && ! empty($rawEnabledItems)
            ? Accountability::sanitizeEnabledItems($rawEnabledItems, $sphere)
            : array_keys(Accountability::getItems($sphere));
        if (empty($enabledItems)) {
            return response()->json(['success' => false, 'error' => 'Selecione pelo menos um item do checklist.'], 422);
        }

        try {
            $acc = Accountability::create([
                'sphere'        => $sphere->value,
                'title'         => $title,
                'description'   => $description !== '' ? $description : null,
                'deadline'      => $deadline,
                'status'        => $status,
                'enabled_items' => json_encode($enabledItems),
            ]);

            AccountabilityHistory::log((int) $acc->id, (int) $user->id, "Prestação de contas {$sphere->label()} criada via Mobile com " . count($enabledItems) . ' item(ns) habilitado(s)');

            return response()->json([
                'success' => true,
                'message' => 'Prestação de contas criada com sucesso!',
                'data'    => [
                    'id'    => (int) $acc->id,
                    'title' => (string) $acc->title,
                ],
            ], 201);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => 'Erro ao criar prestação. Tente novamente.'], 500);
        }
    }

    public function showAccountability(Request $request, int $id)
    {
        $user = $request->user();

        $accObj = Accountability::find($id);
        if (! $accObj) {
            return response()->json(['success' => false, 'error' => 'Prestação não encontrada.'], 404);
        }

        $acc          = $accObj->toArray();
        $sphere       = Accountability::sphereOf($acc);
        // Visualizador vê a prestação como o administrador
        $isAdmin      = Role::seesAll($user->role ?? null);
        $enabledItems = Accountability::getEnabledItemsForAccountability($acc);
        $allowedItems = $isAdmin
            ? array_keys($enabledItems)
            : array_values(array_intersect(UserAccountabilityPermission::getAllowedItemsForUser((int) $user->id, $sphere), array_keys($enabledItems)));

        $attsByItem = [];
        foreach (AccountabilityAttachment::where('accountability_id', $id)->orderBy('id', 'desc')->get() as $att) {
            $attsByItem[(int) $att->item_number][] = [
                'id'            => (int) $att->id,
                'original_name' => (string) $att->original_name,
                'file_ext'      => (string) $att->file_ext,
                'file_size'     => (int) $att->file_size,
                'created_at'    => (string) ($att->created_at ?? ''),
            ] + self::attachmentLocation($att);
        }

        $statuses = [];
        $reasons  = [];
        foreach (AccountabilityItemStatus::where('accountability_id', $id)->get() as $st) {
            $statuses[(int) $st->item_number] = (string) $st->status;
            $reasons[(int) $st->item_number]  = (string) ($st->rejection_reason ?? '');
        }

        $isOverdue = ! empty($acc['deadline']) && strtotime((string) $acc['deadline']) < strtotime(date('Y-m-d'));

        if (! $isAdmin) {
            if (! empty($acc['is_paused']) || empty($allowedItems)) {
                return response()->json(['success' => false, 'error' => 'Você não tem acesso a esta prestação de contas.'], 403);
            }
            if (Accountability::isFinalized($acc, $statuses)) {
                return response()->json(['success' => false, 'error' => 'Esta prestação de contas já foi finalizada.'], 403);
            }

            $hasSentAny     = false;
            $hasRejectedAny = false;
            $hasUnsentFiles = false;
            foreach ($allowedItems as $n) {
                $st       = $statuses[$n] ?? 'pendente';
                $hasFiles = ! empty($attsByItem[$n]);
                if (in_array($st, ['enviado', 'confirmado'], true)) {
                    $hasSentAny = true;
                } elseif ($st === 'rejeitado') {
                    $hasRejectedAny = true;
                } elseif ($hasFiles && in_array($st, ['pendente', 'prazo_vencido'], true)) {
                    $hasUnsentFiles = true;
                }
            }
            if ($hasSentAny && ! $hasRejectedAny && ! $hasUnsentFiles) {
                return response()->json(['success' => false, 'error' => 'Você já confirmou o envio desta prestação de contas.'], 403);
            }
        }

        $usersByItem = [];
        if ($isAdmin) {
            $nonAdminUsers = [];
            foreach (User::where('role', Role::USER)->orderBy('name', 'asc')->get() as $u) {
                $nonAdminUsers[(int) $u->id] = [
                    'id'       => (int) $u->id,
                    'name'     => (string) $u->name,
                    'whatsapp' => (string) ($u->whatsapp ?? ''),
                ];
            }
            foreach (UserAccountabilityPermission::where('sphere', $sphere->value)->get() as $perm) {
                $uid = (int) $perm->user_id;
                $in  = (int) $perm->item_number;
                if (isset($nonAdminUsers[$uid])) {
                    $usersByItem[$in][$uid] = $nonAdminUsers[$uid];
                }
            }
        }

        $checklist          = [];
        $allItemsFilled     = true;
        $hasSubmittableItem = false;
        foreach ($enabledItems as $num => $label) {
            $num = (int) $num;
            if (! in_array($num, $allowedItems, true)) {
                continue;
            }
            $st   = $statuses[$num] ?? ($isOverdue ? 'prazo_vencido' : 'pendente');
            $atts = $attsByItem[$num] ?? [];
            if (empty($atts)) {
                $allItemsFilled = false;
            }
            if (in_array($st, ['pendente', 'rejeitado', 'prazo_vencido'], true)) {
                $hasSubmittableItem = true;
            }
            $checklist[] = [
                'item_number'      => $num,
                'title'            => rtrim((string) $label, ';.'),
                'status'           => $st,
                'rejection_reason' => $reasons[$num] ?? '',
                'attachments'      => $atts,
                'assigned_users'   => array_values($usersByItem[$num] ?? []),
            ];
        }

        $adminContacts = [];
        if (! $isAdmin) {
            foreach (User::businessAdmins()->orderBy('id', 'asc')->get() as $adm) {
                if (Phone::toInternational($adm->whatsapp) !== null) {
                    $adminContacts[] = [
                        'id'       => (int) $adm->id,
                        'name'     => (string) $adm->name,
                        'whatsapp' => (string) $adm->whatsapp,
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'               => (int) $acc['id'],
                'sphere'           => $sphere->value,
                'title'            => (string) ($acc['title'] ?? ''),
                'description'      => (string) ($acc['description'] ?? ''),
                'deadline'         => ! empty($acc['deadline']) ? date('d/m/Y', strtotime((string) $acc['deadline'])) : 'Não definido',
                'all_items_filled' => $allItemsFilled && ! empty($checklist),
                'can_submit'       => ! $isAdmin && $allItemsFilled && ! empty($checklist) && $hasSubmittableItem,
                'admin_contacts'   => $adminContacts,
                'rejection_presets' => ($user->role ?? null) === Role::ADMIN ? ItemReviewService::REJECTION_PRESETS : [],
                'items'            => $checklist,
            ],
        ]);
    }

    public function submitAccountability(Request $request, int $id, AccountabilitySubmissionService $submission)
    {
        $user  = $request->user();
        $actor = Actor::fromUser($user);

        try {
            $ctx = $submission->context($actor, $id);
        } catch (ActionException $e) {
            return $this->actionError($e);
        }

        // No app, o envio só é liberado quando todos os itens do usuário possuem anexo
        if (count(array_diff($ctx['allowed'], $ctx['with_files'])) > 0) {
            return response()->json([
                'success' => false,
                'error'   => 'Adicione pelo menos um anexo em todos os seus itens antes de confirmar o envio.',
            ], 422);
        }

        try {
            $result    = $submission->submit($actor, $ctx['accountability'], $ctx['allowed'], $ctx['enabled'], ' via Mobile');
            $sentCount = $result['sent_count'];

            $allAccountabilityFilled = $result['all_filled'];
            $notifyAdmin             = (bool) $request->input('notify_admin', true);
            $accTitle                = (string) ($ctx['accountability']->title ?: "Prestação #{$id}");

            $waMessage   = $allAccountabilityFilled
                ? "Olá! ✅ Todos os anexos foram enviados na prestação de contas *{$accTitle}* (envio finalizado por {$user->name}). Já está pronta para conferência!"
                : "Olá! ✅ Todos os anexos de *{$user->name}* foram enviados na prestação de contas *{$accTitle}* ({$sentCount} item(ns)).";

            $adminWaLinks = [];
            $sentViaApi   = false;
            $waCfg        = null;
            try {
                $waCfg = WhatsappConfig::first();
            } catch (Throwable) {
            }
            $waApiActive = $notifyAdmin && $waCfg && (int) ($waCfg->status ?? 0) === 1;

            foreach (User::businessAdmins()->orderBy('id', 'asc')->get() as $adm) {
                $digits = Phone::toInternational($adm->whatsapp);
                if ($digits === null) {
                    continue;
                }

                $adminWaLinks[] = [
                    'id'    => (int) $adm->id,
                    'name'  => (string) $adm->name,
                    'phone' => (string) $adm->whatsapp,
                    'url'   => 'https://wa.me/' . $digits . '?text=' . rawurlencode($waMessage),
                ];

                if ($waApiActive) {
                    try {
                        $waService = new OpenWaService();
                        $res       = $waService->sendText($digits, $waMessage);
                        if (! empty($res['success'])) {
                            $sentViaApi = true;
                        }
                    } catch (Throwable) {
                    }
                }
            }

            return response()->json([
                'success'                   => true,
                'message'                   => 'Envio confirmado! Sua prestação de contas foi encaminhada para avaliação do Administrador.',
                'all_accountability_filled' => $allAccountabilityFilled,
                'notified_via_api'          => $sentViaApi,
                'admin_wa_links'            => $adminWaLinks,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => 'Erro ao confirmar envio. Tente novamente.'], 500);
        }
    }

    public function remindWhatsapp(Request $request, int $id)
    {
        $admin = $request->user();

        $acc = Accountability::find($id);
        if (! $acc) {
            return response()->json(['success' => false, 'error' => 'Prestação de contas não encontrada.'], 404);
        }

        $targetUserId = (int) $request->input('user_id', 0);
        $targetUser   = User::find($targetUserId);
        if (! $targetUser) {
            return response()->json(['success' => false, 'error' => 'Usuário não encontrado.'], 404);
        }

        $digits = Phone::toInternational($targetUser->whatsapp);
        if ($digits === null) {
            return response()->json(['success' => false, 'error' => 'Este usuário não possui número de WhatsApp cadastrado.'], 422);
        }

        $itemNumber = (int) $request->input('item_number', 0);
        $customText = trim((string) $request->input('custom_message', ''));
        $deadline   = ! empty($acc->deadline) ? date('d/m/Y', strtotime((string) $acc->deadline)) : 'Não definido';

        if ($customText !== '') {
            $text = $customText;
        } else {
            $allItems = Accountability::getItems(Accountability::sphereById($id));
            if ($itemNumber > 0 && isset($allItems[$itemNumber])) {
                $itemLabel = rtrim((string) $allItems[$itemNumber], ';.');
                $numPad    = str_pad((string) $itemNumber, 2, '0', STR_PAD_LEFT);
                $text      = "Olá, {$targetUser->name}! 👋\n\n"
                    . "Lembrete da *Prestação de Contas: {$acc->title}* (Prazo: {$deadline}).\n\n"
                    . "Ainda aguardamos o envio dos anexos do *Item {$numPad} — {$itemLabel}*.\n\n"
                    . "Por favor, acesse o aplicativo Prestação de Contas para anexar os documentos e confirmar o envio. Obrigado!";
            } else {
                $text = "Olá, {$targetUser->name}! 👋\n\n"
                    . "Lembrete da *Prestação de Contas: {$acc->title}* (Prazo: {$deadline}).\n\n"
                    . "Você possui itens pendentes de envio nesta prestação de contas.\n\n"
                    . "Por favor, acesse o aplicativo Prestação de Contas para anexar os documentos e confirmar o envio. Obrigado!";
            }
        }

        // Sininho do usuário cobrado (vale para envio pelo servidor ou pelo WhatsApp do celular do admin)
        $bell = app(ReminderBellService::class);
        if ($itemNumber <= 0 && $customText !== '') {
            // Cobrança geral de "Pendências por Pessoa": uma notificação por prestação pendente
            $bell->notifyAllPending((int) $targetUser->id, Accountability::sphereById($id), (string) $admin->name);
        } else {
            $bell->notify(
                (int) $targetUser->id,
                $id,
                (string) $acc->title,
                $itemNumber > 0 ? [$itemNumber] : [],
                ! empty($acc->deadline) && date('Y-m-d', strtotime((string) $acc->deadline)) < date('Y-m-d'),
                ! empty($acc->deadline) ? $deadline : null,
                (string) $admin->name
            );
        }

        $waUrl      = 'https://wa.me/' . $digits . '?text=' . rawurlencode($text);
        $sentViaApi = false;
        $apiNote    = '';

        // BUS-03: OpenWA desligado no servidor → 409 com code "whatsapp_disabled" (não adianta o app
        // repetir; ele oferece o wa_url para enviar pelo WhatsApp do celular). Nada é auditado.
        $waCfg = null;
        try {
            $waCfg = WhatsappConfig::first();
        } catch (Throwable $e) {
            report($e);
        }
        if ($waCfg === null || (int) ($waCfg->status ?? 0) !== 1) {
            return response()->json([
                'success'      => false,
                'code'         => 'whatsapp_disabled',
                'error'        => 'O envio automático pelo WhatsApp está desativado no servidor.',
                'sent_via_api' => false,
                'wa_url'       => $waUrl,
                'text'         => $text,
            ], 409);
        }

        try {
            $res = (new OpenWaService())->sendText($digits, $text);
            if (! empty($res['success'])) {
                $sentViaApi = true;
            } else {
                // O detalhe do gateway (corpo HTTP, caminhos) fica só no log
                Log::warning('Cobrança WhatsApp não entregue pelo OpenWA: ' . (string) ($res['error'] ?? 'sem detalhe'));
                $apiNote = 'Não foi possível enviar pelo WhatsApp do servidor agora.';
            }
        } catch (Throwable $e) {
            report($e);
            $apiNote = 'Não foi possível enviar pelo WhatsApp do servidor agora.';
        }

        // Auditoria só quando a mensagem foi realmente entregue ao gateway
        if ($sentViaApi) {
            $itemInfo = $itemNumber > 0 ? " (Item {$itemNumber})" : '';
            AccountabilityHistory::log($id, (int) $admin->id, "Enviou cobrança/lembrete via WhatsApp para {$targetUser->name}{$itemInfo}");
        }

        return response()->json([
            'success'      => true,
            'sent_via_api' => $sentViaApi,
            'message'      => $sentViaApi
                ? "Cobrança enviada automaticamente para {$targetUser->name} via WhatsApp!"
                : $apiNote,
            'wa_url'       => $waUrl,
            'text'         => $text,
        ]);
    }

    public function updateItemStatus(Request $request, int $id, int $itemNumber, ItemReviewService $review)
    {
        try {
            $result = $review->setStatus(
                Actor::fromUser($request->user()),
                $id,
                $itemNumber,
                (string) $request->input('status', ''),
                (string) $request->input('rejection_reason', '')
            );
        } catch (ActionException $e) {
            return $this->actionError($e);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'error' => 'Erro ao atualizar a situação do item.'], 500);
        }

        $message = "Item {$itemNumber} marcado como {$result['label']}.";
        if ($result['status'] === 'rejeitado') {
            $message .= $result['notified'] > 0
                ? ' O usuário foi avisado do motivo.'
                : ' Não foi possível avisar o usuário automaticamente (e-mail/WhatsApp inativos ou sem contato).';
        }

        return response()->json(['success' => true, 'message' => $message] + $result);
    }

    public function confirmAllSent(Request $request, int $id, ItemReviewService $review)
    {
        try {
            $count = $review->confirmAllSent(Actor::fromUser($request->user()), $id);
        } catch (ActionException $e) {
            return $this->actionError($e);
        }

        return response()->json([
            'success'   => true,
            'confirmed' => $count,
            'message'   => $count > 0 ? "{$count} item(ns) confirmado(s)." : 'Não há itens enviados aguardando avaliação.',
        ]);
    }

    public function reviewQueue(ItemReviewService $review)
    {
        return response()->json(['success' => true, 'data' => $review->reviewQueue(ActiveSphere::current())]);
    }

    public function pendingByUser(PendingByUserService $pending)
    {
        $rows = array_map(static function (array $row) use ($pending) {
            $row['reminder_text'] = $pending->reminderText($row);

            return $row;
        }, $pending->build(ActiveSphere::current()));

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function uploadAttachment(Request $request, int $id, int $itemNumber, AttachmentService $attachments)
    {
        $actor = Actor::fromUser($request->user());

        // Fila offline do app: o mesmo envio pode chegar mais de uma vez
        $clientUploadId = trim((string) $request->input('client_upload_id', ''));
        if ($clientUploadId !== '') {
            if (! AttachmentService::isValidClientUploadId($clientUploadId)) {
                return response()->json(['success' => false, 'error' => 'Identificador de envio inválido.'], 422);
            }

            $existing = $attachments->findByClientUploadId($actor, $clientUploadId);
            if ($existing !== null) {
                return response()->json([
                    'success'    => true,
                    'duplicate'  => true,
                    'attachment' => $this->formatAttachment($existing),
                ]);
            }
        }

        $file = $request->file('file');
        if (! $file) {
            return response()->json(['success' => false, 'error' => 'Nenhum arquivo recebido. Se a foto for muito grande, tente novamente com menor resolução.'], 422);
        }

        try {
            // Fotos tiradas pela câmera do app chegam com a posição GPS do aparelho
            $location = AttachmentService::parseLocation(
                $request->input('latitude'),
                $request->input('longitude'),
                $request->input('location_accuracy')
            );
            $attachments->assertCanUpload($actor, $id, $itemNumber);
            $att = $attachments->store(
                $actor,
                $id,
                $itemNumber,
                $file,
                $clientUploadId !== '' ? $clientUploadId : null,
                $location,
                // Hora da captura no aparelho (a fila offline envia depois) e endereço aproximado
                $location !== null ? PhotoStamp::parseCapturedAt($request->input('captured_at')) : null,
                $location !== null ? PhotoStamp::parseAddress($request->input('location_address')) : null
            );
        } catch (ActionException $e) {
            return $this->actionError($e);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'error' => 'Erro ao salvar anexo no servidor.'], 500);
        }

        AccountabilityHistory::log($id, $actor->id, "Anexou 1 arquivo(s) no Item {$itemNumber} via Mobile");

        return response()->json([
            'success'    => true,
            'duplicate'  => false,
            'attachment' => $this->formatAttachment($att),
        ]);
    }

    private function formatAttachment(AccountabilityAttachment $att): array
    {
        return [
            'id'            => (int) $att->id,
            'original_name' => (string) $att->original_name,
            'file_ext'      => (string) $att->file_ext,
            'file_size'     => (int) $att->file_size,
        ] + self::attachmentLocation($att);
    }

    /** Posição GPS da foto (null quando o anexo não tem localização). */
    private static function attachmentLocation(AccountabilityAttachment $att): array
    {
        $hasLocation = $att->latitude !== null && $att->longitude !== null;

        return [
            'latitude'          => $hasLocation ? (float) $att->latitude : null,
            'longitude'         => $hasLocation ? (float) $att->longitude : null,
            'location_accuracy' => $hasLocation && $att->location_accuracy !== null ? (int) $att->location_accuracy : null,
        ];
    }

    public function previewAttachment(Request $request, int $attachmentId, AttachmentService $attachments)
    {
        try {
            $att = $attachments->findViewable(Actor::fromUser($request->user()), $attachmentId);

            return $attachments->inlineResponse($att);
        } catch (ActionException $e) {
            return $this->actionError($e);
        }
    }

    public function deleteAttachment(Request $request, int $attachmentId, AttachmentService $attachments)
    {
        try {
            $attachments->delete(Actor::fromUser($request->user()), $attachmentId);
        } catch (ActionException $e) {
            return $this->actionError($e);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'error' => 'Erro ao remover anexo.'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Anexo removido com sucesso!',
        ]);
    }

    public function annualHistory(Request $request)
    {
        $user = $request->user();

        $statusByAcc = [];
        foreach (AccountabilityItemStatus::all() as $st) {
            $statusByAcc[(int) $st->accountability_id][(int) $st->item_number] = (string) $st->status;
        }

        $byYear = [];
        foreach (Accountability::ofSphere(ActiveSphere::current())->orderBy('created_at', 'desc')->get()->toArray() as $acc) {
            $aid = (int) $acc['id'];
            if (! Accountability::isFinalized($acc, $statusByAcc[$aid] ?? [])) {
                continue;
            }
            $yr = AnnualHistoryController::resolveRecordYear($acc);
            $byYear[$yr][] = [
                'id'       => $aid,
                'year'     => $yr,
                'title'    => (string) ($acc['title'] ?? ''),
                'deadline' => ! empty($acc['deadline']) ? date('d/m/Y', strtotime((string) $acc['deadline'])) : 'Não definido',
            ];
        }

        krsort($byYear);

        return response()->json([
            'success' => true,
            'years'   => $byYear,
        ]);
    }

    public function spreadsheetSummary(Request $request)
    {
        $user = $request->user();

        $attCounts = [];
        foreach (AccountabilityAttachment::select('accountability_id')->get() as $att) {
            $aid             = (int) $att->accountability_id;
            $attCounts[$aid] = ($attCounts[$aid] ?? 0) + 1;
        }

        $rejectedByAcc = [];
        foreach (AccountabilityItemStatus::where('status', 'rejeitado')->get() as $st) {
            $rejectedByAcc[(int) $st->accountability_id][] = (int) $st->item_number;
        }

        $sumByAcc = [];
        foreach (AccountabilitySpreadsheetEntry::all() as $e) {
            $aid  = (int) $e->accountability_id;
            $iNum = $e->item_number !== null ? (int) $e->item_number : null;
            if ($iNum !== null && in_array($iNum, $rejectedByAcc[$aid] ?? [], true)) {
                continue;
            }
            if (! isset($sumByAcc[$aid])) {
                $sumByAcc[$aid] = ['entries' => 0, 'receitas' => 0.0, 'aportes' => 0.0, 'despesas' => 0.0];
            }
            $sumByAcc[$aid]['entries']++;
            $amt  = (float) ($e->amount ?? 0);
            $type = (string) ($e->entry_type ?? 'despesa');
            if ($type === 'receita') {
                $sumByAcc[$aid]['receitas'] += $amt;
            } elseif ($type === 'aporte') {
                $sumByAcc[$aid]['aportes'] += $amt;
            } else {
                $sumByAcc[$aid]['despesas'] += $amt;
            }
        }

        $list = [];
        foreach (Accountability::ofSphere(ActiveSphere::current())->orderBy('id', 'desc')->get()->toArray() as $acc) {
            $aid = (int) $acc['id'];
            if (($attCounts[$aid] ?? 0) <= 0) {
                continue;
            }
            $s      = $sumByAcc[$aid] ?? ['entries' => 0, 'receitas' => 0.0, 'aportes' => 0.0, 'despesas' => 0.0];
            $list[] = [
                'id'                => $aid,
                'title'             => (string) ($acc['title'] ?? ''),
                'attachments_count' => $attCounts[$aid],
                'entries_count'     => $s['entries'],
                'receitas'          => round($s['receitas'], 2),
                'aportes'           => round($s['aportes'], 2),
                'despesas'          => round($s['despesas'], 2),
                'saldo'             => round(($s['receitas'] + $s['aportes']) - $s['despesas'], 2),
            ];
        }

        return response()->json(['success' => true, 'data' => $list]);
    }

    public function auditHistory(Request $request)
    {
        $user = $request->user();

        $rows = [];
        try {
            $usersMap = [];
            foreach (User::select('id', 'name')->get() as $u) {
                $usersMap[(int) $u->id] = (string) $u->name;
            }

            $sphereIds = Accountability::withTrashed()->ofSphere(ActiveSphere::current())->select('id');
            foreach (AccountabilityHistory::whereIn('accountability_id', $sphereIds)->orderBy('id', 'desc')->limit(40)->get() as $h) {
                $rows[] = [
                    'id'                => (int) $h->id,
                    'accountability_id' => (int) ($h->accountability_id ?? 0),
                    'user_name'         => $usersMap[(int) ($h->user_id ?? 0)] ?? 'Sistema',
                    'action'            => (string) ($h->status ?? ''),
                    'created_at'        => ! empty($h->created_at) ? date('d/m/Y H:i', strtotime((string) $h->created_at)) : '',
                ];
            }
        } catch (Throwable) {
        }

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function usersList(Request $request)
    {
        $user = $request->user();

        $primaryId = User::primaryAdminId();
        $list      = User::visibleTo($user->isDeveloper())->orderBy('id', 'asc')->get()->map(static fn ($u) => [
            'id'       => (int) $u->id,
            'is_primary_admin' => (int) $u->id === $primaryId,
            'name'     => (string) $u->name,
            'email'    => (string) $u->email,
            'whatsapp' => (string) ($u->whatsapp ?? ''),
            'role'     => (string) ($u->role ?? 'user'),
        ])->all();

        return response()->json(['success' => true, 'data' => $list]);
    }

    public function showUser(Request $request, int $id)
    {
        $auth = $request->user();

        // Contas de desenvolvedor só são visíveis/editáveis por outro desenvolvedor
        $target = User::visibleTo($auth->isDeveloper())->find($id);
        if (! $target) {
            return response()->json(['success' => false, 'error' => 'Usuário não encontrado.'], 404);
        }

        // Permissões e checklist de cada esfera (Estadual/Federal)
        $allowedBySphere = UserAccountabilityPermission::getAllowedItemsBySphere($id);
        $catalogs        = [];
        foreach (Sphere::cases() as $sphere) {
            $catalogs[$sphere->value] = [];
            foreach (Accountability::getItems($sphere) as $num => $label) {
                $catalogs[$sphere->value][] = [
                    'item_number' => (int) $num,
                    'title'       => rtrim((string) $label, ';.'),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'            => (int) $target->id,
                'name'          => (string) $target->name,
                'email'         => (string) $target->email,
                'whatsapp'      => (string) ($target->whatsapp ?? ''),
                'role'          => (string) ($target->role ?? 'user'),
                // Administrador principal: o app trava a troca de perfil
                'is_primary_admin' => $target->isPrimaryAdmin(),
                // Formato antigo (apps desatualizados): só o Estadual
                'allowed_items' => array_map('intval', $allowedBySphere[Sphere::DEFAULT->value] ?? []),
                'all_items'     => $catalogs[Sphere::DEFAULT->value],
                'allowed_items_by_sphere' => $allowedBySphere,
                'catalogs'      => $catalogs,
            ],
        ]);
    }

    public function updateUser(Request $request, int $id)
    {
        $auth = $request->user();

        // Contas de desenvolvedor só são visíveis/editáveis por outro desenvolvedor
        $target = User::visibleTo($auth->isDeveloper())->find($id);
        if (! $target) {
            return response()->json(['success' => false, 'error' => 'Usuário não encontrado.'], 404);
        }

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
            'whatsapp.max'   => 'O WhatsApp deve ter no máximo 30 caracteres.',
            'role.required'  => 'Selecione o perfil do usuário.',
            'password.min'   => 'A nova senha deve ter pelo menos 6 caracteres.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'error' => $validator->errors()->first()], 422);
        }

        try {
            $whatsapp = trim((string) $request->input('whatsapp', ''));
            $data     = [
                'name'     => trim((string) $request->input('name')),
                'email'    => strtolower(trim((string) $request->input('email'))),
                'whatsapp' => Phone::format($whatsapp),
                'role'     => (string) $request->input('role'),
            ];

            if ($target->isPrimaryAdmin() && $data['role'] !== 'admin') {
                return response()->json(['success' => false, 'error' => UsersController::PRIMARY_ADMIN_ROLE_MSG], 422);
            }

            if ($target->isDeveloper()) {
                $data['role'] = 'admin';
            }

            $newPassword = (string) $request->input('password', '');
            if ($newPassword !== '') {
                $data['password_hashed'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }

            $target->update($data);

            if ($newPassword !== '') {
                // Mantém a sessão deste aparelho se o administrador trocou a própria senha
                $keep = (int) $auth->id === (int) $target->id ? MobileTokenService::extractToken($request) : null;
                (new MobileTokenService())->revokeAllFor((int) $target->id, $keep);
            }

            // Aceita {estadual: [...], federal: [...]} ou a lista simples dos apps antigos (= Estadual)
            UserAccountabilityPermission::syncFromInput($id, $request->input('allowed_items') ?? []);

            return response()->json([
                'success' => true,
                'message' => 'Usuário e permissões atualizados com sucesso!',
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => 'Erro ao atualizar usuário. Tente novamente.'], 500);
        }
    }

    public function settingsSummary(Request $request)
    {
        $user = $request->user();

        $smtp = null;
        $wa   = null;
        try {
            $smtp = SmtpConfig::first();
        } catch (Throwable) {
        }
        try {
            $wa = WhatsappConfig::first();
        } catch (Throwable) {
        }

        $ai = new GeminiSummaryService();

        return response()->json([
            'success' => true,
            'data'    => [
                'smtp_active'     => $smtp !== null && (int) ($smtp->status ?? 0) === 1,
                'smtp_host'       => (string) ($smtp?->smtp_host ?? 'Não configurado'),
                'whatsapp_active' => $wa !== null && (int) ($wa->status ?? 0) === 1,
                'whatsapp_url'    => (string) ($wa?->api_url ?? 'http://localhost:2785'),
                'ai_provider'     => strtoupper($ai->getProvider()),
                'ai_model'        => $ai->getModel(),
                'ai_enabled'      => $ai->isEnabled(),
            ],
        ]);
    }

    public function notifications(Request $request)
    {
        $user = $request->user();

        try {
            // Pausar alertas é opção só do administrador; usuário comum sempre recebe as cobranças
            $enabled = ! Role::seesAll($user->role) || $user->notifications_enabled === null
                ? true
                : (bool) $user->notifications_enabled;
            $rows    = AdminNotification::where('user_id', (int) $user->id)
                ->orderBy('id', 'desc')
                ->limit(30)
                ->get()
                ->map(static fn ($n) => [
                    'id'                => (int) $n->id,
                    'accountability_id' => $n->accountability_id ? (int) $n->accountability_id : null,
                    'actor_name'        => (string) ($n->actor_name ?? ''),
                    'title'             => (string) $n->title,
                    'message'           => (string) $n->message,
                    'is_read'           => (bool) $n->is_read,
                    'created_at'        => $n->created_at ? date('d/m/Y H:i', strtotime((string) $n->created_at)) : '',
                ])
                ->all();

            $unread = AdminNotification::where('user_id', (int) $user->id)
                ->where('is_read', false)
                ->count();

            return response()->json([
                'success'      => true,
                'enabled'      => $enabled,
                'unread_count' => $unread,
                'items'        => $rows,
            ]);
        } catch (Throwable) {
            return response()->json([
                'success'      => true,
                'enabled'      => true,
                'unread_count' => 0,
                'items'        => [],
            ]);
        }
    }

    public function toggleNotifications(Request $request)
    {
        $user = $request->user();
        if (! Role::seesAll($user->role)) {
            return response()->json(['success' => false, 'error' => 'Apenas administradores podem pausar as notificações.'], 403);
        }

        $newValue = $request->has('enabled')
            ? (bool) $request->input('enabled')
            : ! ((bool) ($user->notifications_enabled ?? true));

        $user->update(['notifications_enabled' => $newValue]);

        return response()->json([
            'success' => true,
            'enabled' => $newValue,
            'message' => $newValue ? 'Notificações ativadas.' : 'Notificações pausadas.',
        ]);
    }

    public function markNotificationRead(Request $request, int $id)
    {
        $user = $request->user();

        AdminNotification::where('id', $id)->where('user_id', (int) $user->id)->update(['is_read' => true]);

        return response()->json(['success' => true]);
    }

    public function markAllNotificationsRead(Request $request)
    {
        $user = $request->user();

        AdminNotification::where('user_id', (int) $user->id)->where('is_read', false)->update(['is_read' => true]);

        return response()->json(['success' => true]);
    }

    public function ragAsk(Request $request, int $id)
    {
        $user = $this->authenticate($request);
        if (! $user) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        $question = trim((string) $request->input('question', 'Quais documentos estão faltando nesta prestação de contas?'));

        try {
            $rag = new RagService();
            return response()->json($rag->ask($question, $id));
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'error' => 'Erro na consulta RAG: ' . $e->getMessage()], 500);
        }
    }
}
