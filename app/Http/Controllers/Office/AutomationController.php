<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\AssignmentRule;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\ScoreRule;
use App\Models\Sequence;
use App\Models\SequenceRun;
use App\Models\SequenceStep;
use App\Models\Setting;
use App\Models\User;
use App\Services\AutomationService;
use App\Support\MailText;
use App\Support\Segments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Who gets new leads, what they are worth, and the emails that follow by themselves. */
class AutomationController extends Controller
{
    public function __construct(private AutomationService $automation) {}

    public function index(): Response
    {
        return Inertia::render('office/crm/automation', [
            'fields' => Segments::describe('lead'), 'assign' => AssignmentRule::orderBy('position')->orderBy('id')->get(), 'scores' => ScoreRule::orderByDesc('points')->get(),
            'users' => User::active()->permission('crm.manage')->orderBy('name')->get(['id', 'name']),
            'sequences' => Sequence::withCount(['steps', 'runs', 'runs as active_count' => fn ($q) => $q->active(), 'runs as answered_count' => fn ($q) => $q->where('reason', 'answered')])->orderByDesc('active')->orderBy('name')->get(),
            'canMail' => Setting::canSendMail(),
        ]);
    }

    public function storeAssign(Request $request): RedirectResponse
    {
        AssignmentRule::create([...$this->assignment($request), 'position' => AssignmentRule::max('position') + 1]);

        return $this->done('Rule added. It counts for leads that come from now on.');
    }

    public function updateAssign(Request $request, AssignmentRule $rule): RedirectResponse
    {
        $rule->update($this->assignment($request));

        return $this->done('Rule saved.');
    }

    public function destroyAssign(AssignmentRule $rule): RedirectResponse
    {
        $rule->delete();

        return $this->done('Rule removed.');
    }

    /** The first rule that fits decides, so the order matters. */
    public function upAssign(AssignmentRule $rule): RedirectResponse
    {
        $ids = AssignmentRule::orderBy('position')->orderBy('id')->pluck('id')->all();
        $at = array_search($rule->id, $ids, true);

        if ($at > 0) {
            [$ids[$at - 1], $ids[$at]] = [$ids[$at], $ids[$at - 1]];
            DB::transaction(fn () => array_map(fn ($id, $i) => AssignmentRule::whereKey($id)->update(['position' => $i]), $ids, array_keys($ids)));
        }

        return back();
    }

    public function storeScore(Request $request): RedirectResponse
    {
        ScoreRule::create($this->points($request));
        $this->automation->score();

        return $this->done('Rule added. All open leads were counted again.');
    }

    public function updateScore(Request $request, ScoreRule $rule): RedirectResponse
    {
        $rule->update($this->points($request));
        $this->automation->score();

        return $this->done('Rule saved. All open leads were counted again.');
    }

    public function destroyScore(ScoreRule $rule): RedirectResponse
    {
        $rule->delete();
        $this->automation->score();

        return $this->done('Rule removed.');
    }

    public function storeSequence(Request $request): RedirectResponse
    {
        $sequence = Sequence::create(['name' => $request->validate(['name' => ['required', 'string', 'max:100']])['name'], 'rules' => []]);

        return $this->done('Now add the steps.', "/office/crm/automation/sequences/{$sequence->id}");
    }

    public function sequence(Sequence $sequence): Response
    {
        return Inertia::render('office/crm/sequence', [
            'sequence' => $sequence->load('steps'), 'kinds' => SequenceStep::KINDS, 'words' => MailText::FIELDS, 'fields' => Segments::describe('lead'), 'canMail' => Setting::canSendMail(),
            'runs' => $sequence->runs()->with('lead:id,name,organization', 'deal:id,title', 'user:id,name')->orderByRaw("status = 'active' desc")->latest('id')->paginate(30),
            'reasons' => $sequence->runs()->toBase()->selectRaw('coalesce(reason, status) as why, count(*) as n')->groupBy('why')->pluck('n', 'why'),
        ]);
    }

    /** The whole sequence at once. Whoever is on the way goes on with the step of the same place. */
    public function updateSequence(Request $request, Sequence $sequence): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'active' => ['boolean'], 'auto' => ['boolean'], 'match' => ['required', 'in:all,any'], 'rules' => ['nullable', 'array'],
            'steps' => ['nullable', 'array', 'max:20'], 'steps.*.kind' => ['required', Rule::in(SequenceStep::KINDS)], 'steps.*.wait_days' => ['required', 'integer', 'between:0,365'],
            'steps.*.subject' => ['required', 'string', 'max:200'], 'steps.*.body' => ['nullable', 'required_if:steps.*.kind,email', 'string', 'max:20000'],
        ], ['steps.*.subject.required' => 'Every step needs a subject.', 'steps.*.body.required_if' => 'Write the text of every email.']);
        $steps = $data['steps'] ?? [];

        foreach ($steps as $i => $s) {
            MailText::check("steps.{$i}.subject", $s['subject']);
            MailText::check("steps.{$i}.body", $s['body'] ?? null);
        }

        if (($data['active'] ?? false) && ! $steps) {
            throw ValidationException::withMessages(['active' => 'Add a step before you turn it on.']);
        }

        DB::transaction(function () use ($sequence, $data, $steps) {
            $sequence->update(['name' => $data['name'], 'active' => $data['active'] ?? false, 'auto' => $data['auto'] ?? false, 'match' => $data['match'], 'rules' => Segments::clean('lead', $data['rules'] ?? [])]);
            $sequence->steps()->delete();
            $sequence->steps()->createMany(array_map(fn ($s, $i) => [...array_intersect_key($s, array_flip(['kind', 'wait_days', 'subject'])), 'body' => $s['body'] ?? null, 'position' => $i], array_values($steps), array_keys(array_values($steps))));
        });

        return $this->done('Sequence saved.');
    }

    public function destroySequence(Sequence $sequence): RedirectResponse
    {
        if ($sequence->runs()->active()->exists()) {
            throw ValidationException::withMessages(['sequence' => 'People are still in it. Turn it off, or stop them first.']);
        }

        $sequence->delete();

        return $this->done('Sequence removed. The emails that were sent stay.', '/office/crm/automation');
    }

    public function start(Request $request, string $on, int $id): RedirectResponse
    {
        $about = match ($on) {
            'lead' => Lead::findOrFail($id), 'deal' => Deal::with('client', 'contact')->findOrFail($id), default => abort(404)
        };
        $data = $request->validate(['sequence_id' => ['required', 'exists:sequences,id'], 'contact_id' => ['nullable', 'integer']]);
        $contact = $about instanceof Deal && ($data['contact_id'] ?? null) ? Contact::where('client_id', $about->client_id)->findOrFail($data['contact_id']) : null;
        $this->automation->start(Sequence::findOrFail($data['sequence_id']), $about, $request->user(), $contact);

        return $this->done('Started. It stops by itself when the person answers.');
    }

    public function stop(SequenceRun $run): RedirectResponse
    {
        SequenceRun::active()->whereKey($run->id)->update(['status' => 'stopped', 'reason' => 'by_hand', 'finished_at' => now(), 'next_at' => null]);

        return $this->done('Stopped.');
    }

    private function assignment(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'active' => ['boolean'], 'match' => ['required', 'in:all,any'], 'rules' => ['nullable', 'array'], 'user_ids' => ['required', 'array', 'min:1'], 'user_ids.*' => [$this->activeUser()]], ['user_ids.required' => 'Choose at least one person.']);
        $ids = array_values(array_unique(array_map(intval(...), $data['user_ids'])));

        if (User::permission('crm.manage')->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['user_ids' => 'Choose only people who may work with leads.']);
        }

        return [...$data, 'active' => $data['active'] ?? false, 'user_ids' => $ids, 'rules' => Segments::clean('lead', $data['rules'] ?? [])];
    }

    private function points(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'active' => ['boolean'], 'match' => ['required', 'in:all,any'], 'rules' => ['required', 'array', 'min:1'], 'points' => ['required', 'integer', 'between:-100,100', 'not_in:0']], ['rules.required' => 'Say which leads get these points.']);
        $rules = Segments::clean('lead', $data['rules']);

        if (in_array('score', array_column($rules, 'field'), true)) {
            throw ValidationException::withMessages(['rules' => 'Points cannot depend on the points.']);
        }

        return [...$data, 'active' => $data['active'] ?? false, 'rules' => $rules];
    }
}
