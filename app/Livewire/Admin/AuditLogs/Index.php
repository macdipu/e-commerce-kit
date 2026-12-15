<?php

namespace App\Livewire\Admin\AuditLogs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission as P;
use App\Models\User;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts::admin')]
#[Title('Audit log')]
class Index extends Component
{
    use WithPagination;

    public const RANGES = ['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', 'all' => 'All time', 'custom' => 'Pick dates'];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $action = '';

    /** Who did it: a user id, "system" (no user) or "" (everyone). */
    #[Url(except: '')]
    public string $user = '';

    #[Url(except: 'all')]
    public string $range = 'all';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public ?int $expanded = null;

    public function mount(): void
    {
        $this->authorize(P::ViewAuditLog->value);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'action', 'user', 'range', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function toggle(int $id): void
    {
        $this->authorize(P::ViewAuditLog->value);
        $this->expanded = $this->expanded === $id ? null : $id;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'action', 'user', 'range', 'from', 'to');
        $this->resetPage();
    }

    /** Download the filtered log as CSV. Needs its own permission and is itself recorded. */
    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ViewAuditLog->value);
        $this->authorize(P::ExportAuditLog->value);

        $filters = array_filter(['search' => $this->search, 'action' => $this->action, 'user' => $this->user, 'range' => $this->range, 'from' => $this->from, 'to' => $this->to], fn ($v) => $v !== '');
        $count = $this->query()->count();
        $audit->log('audit_log.exported', null, [], ['rows' => $count, 'filters' => $filters]);

        return CsvDownload::make('audit-log', ['When', 'Who', 'Action', 'Target', 'Detail', 'IP', 'Before', 'After'], $this->query()->with('user:id,name')->lazyById(500), fn (AuditLog $log) => [
            $log->created_at->format('Y-m-d H:i:s'),
            $log->user_id === null ? 'System' : $log->user->name,
            $log->action,
            $log->targetLabel(),
            $log->summary(),
            $log->ip,
            $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : '',
            $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : '',
        ]);
    }

    /** @return Builder<AuditLog> */
    private function query(): Builder
    {
        $term = trim($this->search);
        [$start, $end] = $this->period();

        return AuditLog::query()
            ->when($this->action !== '', fn ($q) => $q->where('action', $this->action))
            ->when($this->user === 'system', fn ($q) => $q->whereNull('user_id'))
            ->when(ctype_digit($this->user), fn ($q) => $q->where('user_id', (int) $this->user))
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('created_at', '<=', $end))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('action', 'like', '%'.$term.'%')
                ->orWhere('ip', 'like', '%'.$term.'%')
                ->orWhere('auditable_id', ctype_digit($term) ? (int) $term : -1)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$term.'%'))));
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function period(): array
    {
        $date = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? rescue(fn () => Carbon::createFromFormat('Y-m-d', $v), null, false) : null;

        return match ($this->range) {
            'today' => [now()->startOfDay(), null],
            '7', '30', '90' => [now()->subDays((int) $this->range - 1)->startOfDay(), null],
            'custom' => [$date($this->from)?->startOfDay(), $date($this->to)?->endOfDay()],
            default => [null, null],
        };
    }

    public function render(): View
    {
        return view('livewire.admin.audit-logs.index', [
            'logs' => $this->query()->with('user:id,name,avatar_path')->latest('id')->paginate(10),
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'people' => User::query()->whereIn('id', AuditLog::query()->select('user_id')->whereNotNull('user_id')->distinct())->orderBy('name')->get(['id', 'name']),
            'ranges' => self::RANGES,
            'canExport' => auth()->user()->can(P::ExportAuditLog->value),
            'filtered' => $this->search !== '' || $this->action !== '' || $this->user !== '' || $this->range !== 'all',
        ]);
    }
}
