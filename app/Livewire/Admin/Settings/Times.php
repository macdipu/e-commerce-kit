<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Handover\Models\TimeSlot;
use App\Domain\Handover\OpeningHours;
use App\Domain\Handover\TimeSlots;
use App\Domain\Settings\SettingsRepository;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Clock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Opening hours (Restaurant) and the times customers can choose (Delivery and pickup times). */
#[Layout('layouts::admin')]
#[Title('Opening & times')]
class Times extends Component
{
    /** @var array<int, array{open: bool, from: string, until: string}> weekday => hours */
    public array $week = [];

    /** @var array<int, array{id: int|null, days: list<int|string>, starts: string, ends: string, for: string, max: string}> */
    public array $ranges = [];

    public bool $asap = true;

    public string $daysAhead = '';

    public string $leadMinutes = '';

    public function mount(): void
    {
        $this->allow();
        $week = OpeningHours::week();
        foreach (array_keys(OpeningHours::DAYS) as $day) {
            // Nothing saved yet: every day looks open, and stays unlimited until saved.
            $this->week[$day] = ['open' => $week === [] || isset($week[$day]), 'from' => $week[$day][0] ?? '10:00', 'until' => $week[$day][1] ?? '22:00'];
        }
        $this->ranges = TimeSlot::query()->orderBy('starts')->get()->map(fn (TimeSlot $s) => ['id' => $s->id, 'days' => array_map('strval', $s->days), 'starts' => $s->starts, 'ends' => $s->ends, 'for' => $s->for, 'max' => (string) $s->max_orders])->all();
        $this->asap = TimeSlots::asapAllowed();
        $this->daysAhead = (string) TimeSlots::setting('days_ahead');
        $this->leadMinutes = (string) TimeSlots::setting('lead_minutes');
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageSettings->value);
        abort_unless(Modules::on('restaurant') || Modules::on('slots'), 404);
    }

    /** Screen only. */
    public function addSlot(): void
    {
        $this->ranges[] = ['id' => null, 'days' => array_map('strval', array_keys(OpeningHours::DAYS)), 'starts' => '16:00', 'ends' => '18:00', 'for' => 'both', 'max' => ''];
    }

    /** Screen only: removed when saved. */
    public function removeSlot(int $index): void
    {
        unset($this->ranges[$index]);
        $this->ranges = array_values($this->ranges);
    }

    /** Stop or start taking orders right now. */
    public function togglePause(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->allow();
        $pause = ! OpeningHours::paused();
        $settings->set('hours.paused_until', $pause ? Clock::endOfShopDay()->toDateTimeString() : null);
        $audit->log($pause ? 'orders.paused' : 'orders.resumed');
        $this->dispatch('hs-toast', message: $pause ? 'The website takes no orders now.' : 'The website takes orders again.');
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->allow();
        $time = ['required', 'date_format:H:i'];
        $rules = [];
        if (Modules::on('restaurant')) {
            $rules += ['week' => ['required', 'array:0,1,2,3,4,5,6'], 'week.*.open' => ['boolean'], 'week.*.from' => $time, 'week.*.until' => $time];
        }
        if (Modules::on('slots')) {
            $rules += [
                'ranges' => ['array', 'max:50'], 'ranges.*.days' => ['required', 'array', 'min:1'], 'ranges.*.days.*' => [Rule::in(array_keys(OpeningHours::DAYS))],
                'ranges.*.starts' => $time, 'ranges.*.ends' => [...$time, 'after:ranges.*.starts'], 'ranges.*.for' => [Rule::in(array_keys(TimeSlot::FOR))],
                'ranges.*.max' => ['nullable', 'integer', 'min:1', 'max:1000'], 'asap' => ['boolean'],
                'daysAhead' => ['required', 'integer', 'min:0', 'max:30'], 'leadMinutes' => ['required', 'integer', 'min:0', 'max:2880'],
            ];
        }
        $this->validate($rules, [
            'ranges.*.days.required' => 'Tick at least one day.', 'ranges.*.ends.after' => 'The end must be later than the start.',
            '*.*.*.date_format' => 'Enter a time.', '*.*.*.required' => 'Enter a time.',
        ]);

        if (Modules::on('restaurant')) {
            $week = [];
            foreach ($this->week as $day => $h) {
                if ($h['open']) {
                    $week[(int) $day] = [$h['from'], $h['until']];
                }
            }
            if ($week === []) {
                $this->addError('week', 'Open on at least one day. To close for a while, use “Stop taking orders”.');

                return;
            }
            $settings->set('hours.week', $week);
        }
        if (Modules::on('slots')) {
            DB::transaction(function () {
                $keep = [];
                foreach ($this->ranges as $s) {
                    $slot = ($s['id'] ? TimeSlot::query()->find($s['id']) : null) ?? new TimeSlot;
                    $slot->fill(['days' => array_map('intval', $s['days']), 'starts' => $s['starts'], 'ends' => $s['ends'], 'for' => $s['for'], 'max_orders' => $s['max'] !== '' ? (int) $s['max'] : null])->save();
                    $keep[] = $slot->id;
                }
                TimeSlot::query()->whereKeyNot($keep)->delete(); // orders keep the time they were given
            });
            $settings->setMany('slots', ['asap' => $this->asap, 'days_ahead' => (int) $this->daysAhead, 'lead_minutes' => (int) $this->leadMinutes]);
        }
        $audit->log('settings.times_updated');
        session()->flash('status', 'Times saved.');
        $this->redirectRoute('admin.settings.times', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.settings.times', [
            'paused' => OpeningHours::paused(),
            'open' => OpeningHours::isOpen(),
            'hours' => Modules::on('restaurant'),
            'times' => Modules::on('slots'),
        ]);
    }
}
