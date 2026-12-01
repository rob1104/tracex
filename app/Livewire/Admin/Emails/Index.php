<?php

namespace App\Livewire\Admin\Emails;

use App\Models\EmailAccount;
use App\Models\Profile;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public $search = '';

    public $showModal = false;

    public $showPasswordModal = false;

    public $showDeleteModal = false;

    public $deletingEmailAccountId = null;

    public $replacementEmailAccountIds = [];

    public $emailId = null;

    #[Validate('nullable|string|max:255')]
    public $alias = '';

    #[Validate('required|email|max:255')]
    public $email = '';

    #[Validate('required|string|max:255')]
    public $password = '';

    #[Validate('required|in:active,suspended')]
    public $status = 'active';

    public $revealedPassword = '';

    public $created_by = '';

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public $showMassAssignModal = false;

    public $sourceGestorId = '';

    public $destinationGestorId = '';

    public $sourceAccounts = [];

    public $selectedAccounts = [];

    public function updatedSourceGestorId($value)
    {
        $this->authorizeAccountManagement();

        if ((auth()->user()->isCuentas() || auth()->user()->isSupervisor()) && $value != auth()->id()) {
            return;
        }
        if ($value) {
            $this->sourceAccounts = EmailAccount::where('created_by', $value)->orderBy('email', 'asc')->get();
            $this->selectedAccounts = $this->sourceAccounts->pluck('id')->toArray();
        } else {
            $this->sourceAccounts = [];
            $this->selectedAccounts = [];
        }
    }

    public function toggleSelectAll()
    {
        if (count($this->selectedAccounts) === count($this->sourceAccounts)) {
            $this->selectedAccounts = [];
        } else {
            $this->selectedAccounts = $this->sourceAccounts->pluck('id')->toArray();
        }
    }

    public function openMassAssignModal()
    {
        $this->authorizeAccountManagement();
        $this->reset(['sourceGestorId', 'destinationGestorId', 'sourceAccounts', 'selectedAccounts']);
        $this->showMassAssignModal = true;
    }

    public function executeMassAssignment()
    {
        $this->authorizeAccountManagement();

        if ((auth()->user()->isCuentas() || auth()->user()->isSupervisor()) && $this->sourceGestorId != auth()->id()) {
            abort(403);
        }
        $this->validate([
            'sourceGestorId' => 'required|exists:users,id',
            'destinationGestorId' => 'required|exists:users,id|different:sourceGestorId',
            'selectedAccounts' => 'required|array|min:1',
            'selectedAccounts.*' => 'exists:email_accounts,id',
        ], [
            'destinationGestorId.different' => 'El gestor destino no puede ser el mismo que el gestor origen.',
            'selectedAccounts.required' => 'Debes seleccionar al menos una cuenta para reasignar.',
        ]);

        EmailAccount::whereIn('id', $this->selectedAccounts)->update(['created_by' => $this->destinationGestorId]);
        Profile::whereIn('email_account_id', $this->selectedAccounts)->update(['created_by' => $this->destinationGestorId]);

        $this->showMassAssignModal = false;
        session()->flash('status', 'Cuentas y sus perfiles asociados han sido reasignados correctamente.');
    }

    public function create()
    {
        $this->authorizeAccountManagement();
        $this->resetValidation();
        $this->reset(['emailId', 'alias', 'email', 'password', 'status']);
        $this->status = 'active';
        $this->created_by = auth()->user()->isAdmin() ? '' : auth()->id();
        $this->showModal = true;
    }

    private function canManageEmail(EmailAccount $account): bool
    {
        if (auth()->user()->isAdmin()) {
            return true;
        }

        if (auth()->user()->isUser()) {
            return false;
        }

        if ($account->created_by === auth()->id()) {
            return true;
        }

        if (auth()->user()->isSupervisor()) {
            $monitoredIds = auth()->user()->monitoredCollaboratorIds() ?? [0];

            return $account->profiles()
                ->whereHas('users', fn ($query) => $query->whereIn('users.id', $monitoredIds))
                ->exists();
        }

        if ($account->created_by === null) {
            return true;
        }

        return (bool) ($account->creator && $account->creator->isAdmin());
    }

    private function canViewEmail(EmailAccount $account): bool
    {
        if (auth()->user()->isAdmin() || $this->canManageEmail($account)) {
            return true;
        }

        return auth()->user()->isUser()
            && $account->profiles()->whereHas('users', fn ($query) => $query->where('users.id', auth()->id()))->exists();
    }

    private function authorizeAccountManagement(): void
    {
        abort_unless(auth()->user()->canMonitorCollaborators() || auth()->user()->isCuentas(), 403);
    }

    public function edit($id)
    {
        $this->resetValidation();
        $account = EmailAccount::findOrFail($id);

        if (! $this->canManageEmail($account)) {
            abort(403);
        }

        $this->emailId = $account->id;
        $this->alias = $account->alias;
        $this->email = $account->email;
        try {
            $this->password = $account->password; // Will be decrypted automatically thanks to casting
        } catch (\Throwable $e) {
            $this->password = '';
        }
        $this->status = $account->status ?: 'active';
        $this->created_by = $account->created_by;
        $this->showModal = true;
    }

    public function save()
    {
        $this->authorizeAccountManagement();

        $rules = [
            'alias' => 'nullable|string|max:255',
            'email' => 'required|email|max:255|unique:email_accounts,email,'.$this->emailId,
            'password' => 'required|string|max:255',
            'status' => 'required|in:active,suspended',
        ];

        if (auth()->user()->isAdmin()) {
            $rules['created_by'] = 'required|exists:users,id';
        }

        $this->validate($rules);

        $data = [
            'alias' => $this->alias,
            'email' => $this->email,
            'password' => $this->password, // Encrypted casting will encrypt this on save
            'status' => $this->status,
        ];

        if (auth()->user()->isAdmin()) {
            $data['created_by'] = $this->created_by;
        } else {
            $data['created_by'] = auth()->id();
        }

        if ($this->emailId) {
            $account = EmailAccount::find($this->emailId);
            if (! $this->canManageEmail($account)) {
                abort(403);
            }
            $account->update($data);
            session()->flash('status', 'Cuenta actualizada correctamente.');
        } else {
            EmailAccount::create($data);
            session()->flash('status', 'Cuenta creada correctamente.');
        }

        $this->showModal = false;
    }

    public function toggleStatus($id)
    {
        $account = EmailAccount::findOrFail($id);
        if (! $this->canManageEmail($account)) {
            abort(403);
        }
        $account->status = $account->status === 'active' ? 'suspended' : 'active';
        $account->save();
    }

    public function delete(int $id): void
    {
        $this->authorizeAccountManagement();

        $account = EmailAccount::findOrFail($id);
        if (! $this->canManageEmail($account)) {
            abort(403);
        }

        $facebookProfiles = $account->profiles()
            ->whereRaw('LOWER(social_network) = ?', ['facebook'])
            ->get();

        $this->resetValidation();
        $this->deletingEmailAccountId = $account->id;
        $this->replacementEmailAccountIds = $facebookProfiles
            ->mapWithKeys(fn (Profile $profile): array => [$profile->id => ''])
            ->all();
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        $this->authorizeAccountManagement();
        $this->resetValidation();

        $accountId = (int) $this->deletingEmailAccountId;

        $reassignedProfileCount = DB::transaction(function () use ($accountId): int|false {
            $account = EmailAccount::with('creator')->lockForUpdate()->findOrFail($accountId);

            if (! $this->canManageEmail($account)) {
                abort(403);
            }

            $facebookProfiles = $account->profiles()
                ->whereRaw('LOWER(social_network) = ?', ['facebook'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $rules = [
                'replacementEmailAccountIds' => ['array'],
            ];
            $messages = [];

            foreach ($facebookProfiles as $profile) {
                $field = 'replacementEmailAccountIds.'.$profile->id;
                $rules[$field] = ['required', 'integer', 'exists:email_accounts,id', 'not_in:'.$account->id];
                $messages[$field.'.required'] = 'Selecciona otro correo para el perfil '.$profile->name.'.';
                $messages[$field.'.integer'] = 'Selecciona un correo válido para el perfil '.$profile->name.'.';
                $messages[$field.'.exists'] = 'El correo seleccionado para el perfil '.$profile->name.' ya no existe.';
                $messages[$field.'.not_in'] = 'Elige un correo distinto al que vas a eliminar.';
            }

            $this->validate($rules, $messages);

            $replacementIds = collect($facebookProfiles)
                ->map(fn (Profile $profile): int => (int) $this->replacementEmailAccountIds[$profile->id])
                ->unique()
                ->values();

            $replacementAccounts = EmailAccount::with('creator')
                ->whereIn('id', $replacementIds)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($facebookProfiles as $profile) {
                $replacementAccountId = (int) $this->replacementEmailAccountIds[$profile->id];
                $replacementAccount = $replacementAccounts->get($replacementAccountId);

                if (! $replacementAccount || ! $this->canManageEmail($replacementAccount)) {
                    $this->addError(
                        'replacementEmailAccountIds.'.$profile->id,
                        'Selecciona un correo activo que puedas administrar.'
                    );

                    return false;
                }
            }

            foreach ($facebookProfiles as $profile) {
                $profile->email_account_id = (int) $this->replacementEmailAccountIds[$profile->id];
                $profile->save();
            }

            $account->delete();

            return $facebookProfiles->count();
        });

        if ($reassignedProfileCount === false) {
            return;
        }

        $this->showDeleteModal = false;
        $this->deletingEmailAccountId = null;
        $this->replacementEmailAccountIds = [];

        session()->flash(
            'status',
            $reassignedProfileCount > 0
                ? 'Perfiles de Facebook reasignados y cuenta de correo eliminada correctamente.'
                : 'Cuenta de correo eliminada correctamente.'
        );
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->deletingEmailAccountId = null;
        $this->replacementEmailAccountIds = [];
        $this->resetValidation();
    }

    private function availableReplacementEmailAccounts(EmailAccount $deletingAccount): Collection
    {
        return EmailAccount::with('creator')
            ->where('id', '!=', $deletingAccount->id)
            ->where('status', 'active')
            ->orderBy('email')
            ->get()
            ->filter(fn (EmailAccount $account): bool => $this->canManageEmail($account))
            ->values();
    }

    public function revealPassword($id)
    {
        $account = EmailAccount::findOrFail($id);
        if (! $this->canManageEmail($account)) {
            abort(403);
        }
        $this->revealedPassword = $account->password; // Decrypted string
        $this->showPasswordModal = true;
    }

    public $showProfilesModal = false;

    public $selectedAccountForProfiles = null;

    public function viewProfiles($id)
    {
        $account = EmailAccount::with('profiles')->findOrFail($id);
        if (! $this->canViewEmail($account)) {
            abort(403);
        }
        if (auth()->user()->isUser()) {
            $account->setRelation('profiles', $account->profiles()
                ->whereHas('users', fn ($query) => $query->where('users.id', auth()->id()))
                ->get());
        }
        $this->selectedAccountForProfiles = $account;
        $this->showProfilesModal = true;
    }

    public $statusFilter = '';

    public $gestorFilter = '';

    public $profilesFilter = '';

    public $filterDateFrom = '';

    public $filterDateTo = '';

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function updatingGestorFilter()
    {
        $this->resetPage();
    }

    public function updatingProfilesFilter()
    {
        $this->resetPage();
    }

    public function updatingFilterDateFrom()
    {
        $this->resetPage();
    }

    public function updatingFilterDateTo()
    {
        $this->resetPage();
    }

    public function buildQuery()
    {
        $query = EmailAccount::with(['creator', 'profiles']);

        if (auth()->user()->isUser()) {
            $query->with(['profiles' => fn ($profileQuery) => $profileQuery
                ->whereHas('users', fn ($userQuery) => $userQuery->where('users.id', auth()->id()))]);
            $query->whereHas('profiles.users', fn ($userQuery) => $userQuery->where('users.id', auth()->id()));
        } elseif (auth()->user()->isCuentas()) {
            $query->where(function ($q) {
                $q->where('created_by', auth()->id())
                    ->orWhereNull('created_by')
                    ->orWhereHas('creator', fn ($cq) => $cq->where('role', 'admin'));
            });
        } elseif (auth()->user()->isSupervisor()) {
            $monitoredIds = auth()->user()->monitoredCollaboratorIds() ?? [0];
            $query->where(function ($q) use ($monitoredIds) {
                $q->where('created_by', auth()->id())
                    ->orWhereHas('profiles.users', fn ($userQuery) => $userQuery->whereIn('users.id', $monitoredIds));
            });
        } elseif ($this->gestorFilter) {
            $query->where('created_by', $this->gestorFilter);
        }

        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        if ($this->profilesFilter === 'with') {
            $query->has('profiles');
        } elseif ($this->profilesFilter === 'without') {
            $query->doesntHave('profiles');
        }

        if ($this->filterDateFrom) {
            $query->whereDate('created_at', '>=', $this->filterDateFrom);
        }
        if ($this->filterDateTo) {
            $query->whereDate('created_at', '<=', $this->filterDateTo);
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('email', 'like', '%'.$this->search.'%')
                    ->orWhere('alias', 'like', '%'.$this->search.'%');
            });
        }

        return $query->latest();
    }

    public function exportCsv()
    {
        $this->authorizeExport();
        $accounts = $this->buildQuery()->get();

        return response()->streamDownload(function () use ($accounts) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF"); // UTF-8 BOM
            fputcsv($file, ['ID', 'Alias', 'Email', 'Estado', 'Gestor Asignado', 'Perfiles Vinculados', 'Fecha de Creación']);

            foreach ($accounts as $a) {
                fputcsv($file, [
                    $a->id,
                    $a->alias ?? 'N/A',
                    $a->email,
                    $a->status === 'active' ? 'Activa' : 'Suspendida',
                    $a->creator ? $a->creator->name : 'N/A',
                    $a->profiles->count(),
                    $a->created_at->format('Y-m-d H:i:s'),
                ]);
            }
            fclose($file);
        }, 'reporte_cuentas_correo_'.date('Y-m-d').'.csv');
    }

    public function exportPdf()
    {
        $this->authorizeExport();
        $accounts = $this->buildQuery()->get();

        $filters = [
            'search' => $this->search,
            'status' => $this->statusFilter === 'active' ? 'Activas' : ($this->statusFilter === 'suspended' ? 'Suspendidas' : 'Todas'),
            'profiles' => $this->profilesFilter === 'with' ? 'Con perfiles' : ($this->profilesFilter === 'without' ? 'Sin perfiles' : 'Todos'),
            'filterDateFrom' => $this->filterDateFrom,
            'filterDateTo' => $this->filterDateTo,
        ];

        if ($this->gestorFilter) {
            $gestor = User::find($this->gestorFilter);
            $filters['gestor'] = $gestor ? $gestor->name : null;
        }

        $pdf = Pdf::loadView('pdf.emails', [
            'accounts' => $accounts,
            'filters' => $filters,
            'generator' => auth()->user(),
        ])->setPaper('letter', 'landscape');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->stream();
        }, 'reporte_cuentas_correo_'.date('Y-m-d').'.pdf');
    }

    private function authorizeExport(): void
    {
        abort_unless(auth()->user()->canMonitorCollaborators() || auth()->user()->isCuentas(), 403);
    }

    public function render()
    {
        $accountPendingDeletion = null;
        $facebookProfilesToReassign = collect();
        $replacementEmailAccounts = collect();
        $otherAssociatedProfileCount = 0;

        if ($this->showDeleteModal && $this->deletingEmailAccountId) {
            $accountPendingDeletion = EmailAccount::with('creator')->find($this->deletingEmailAccountId);

            if ($accountPendingDeletion && $this->canManageEmail($accountPendingDeletion)) {
                $facebookProfilesToReassign = $accountPendingDeletion->profiles()
                    ->whereRaw('LOWER(social_network) = ?', ['facebook'])
                    ->orderBy('name')
                    ->get();
                $otherAssociatedProfileCount = $accountPendingDeletion->profiles()
                    ->whereRaw('LOWER(social_network) != ?', ['facebook'])
                    ->count();
                $replacementEmailAccounts = $this->availableReplacementEmailAccounts($accountPendingDeletion);
            }
        }

        return view('livewire.admin.emails.index', [
            'accounts' => $this->buildQuery()->paginate(15),
            'cuentasUsers' => auth()->user()->canMonitorCollaborators() || auth()->user()->isCuentas() ? User::whereIn('role', ['admin', 'supervisor', 'cuentas'])->where('is_active', true)->orderBy('name')->get() : [],
            'accountPendingDeletion' => $accountPendingDeletion,
            'facebookProfilesToReassign' => $facebookProfilesToReassign,
            'replacementEmailAccounts' => $replacementEmailAccounts,
            'otherAssociatedProfileCount' => $otherAssociatedProfileCount,
        ])->layout('layouts.app');
    }
}
