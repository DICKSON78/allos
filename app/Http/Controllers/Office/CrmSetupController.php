<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Tag;
use App\Support\Segments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pipelines with their stages, fields of our own, and tags. */
class CrmSetupController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('office/crm/setup', [
            'pipelines' => Pipeline::with(['stages' => fn ($q) => $q->withCount('deals')])->withCount('deals')->orderByDesc('active')->orderBy('position')->orderBy('id')->get(),
            'fields' => CustomField::orderBy('position')->orderBy('id')->get()->groupBy('on'), 'types' => CustomField::TYPES,
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color'])->map(fn ($t) => [...$t->toArray(), 'used' => DB::table('taggables')->where('tag_id', $t->id)->count()]), 'colors' => Tag::COLORS,
        ]);
    }

    public function storePipeline(Request $request): RedirectResponse
    {
        $data = $this->pipeline($request);
        DB::transaction(function () use ($data) {
            $pipeline = Pipeline::create([...$data, 'position' => Pipeline::max('position') + 1]);
            // Something to start from.
            $pipeline->stages()->createMany([['name' => 'First talk', 'chance' => 20, 'position' => 0], ['name' => 'Proposal', 'chance' => 60, 'position' => 1, 'on_quote' => true]]);
        });

        return $this->done('Pipeline added. Now give it your own stages.');
    }

    public function updatePipeline(Request $request, Pipeline $pipeline): RedirectResponse
    {
        $data = $this->pipeline($request);

        if (! ($data['active'] ?? true)) {
            $this->keepOne($pipeline);

            if ($pipeline->deals()->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['active' => 'There are open deals in it. Move or close them first.']);
            }
        }

        $pipeline->update($data);

        return $this->done('Pipeline saved.');
    }

    public function destroyPipeline(Pipeline $pipeline): RedirectResponse
    {
        $this->keepOne($pipeline);

        if ($pipeline->deals()->exists()) {
            throw ValidationException::withMessages(['pipeline' => 'There are deals in it. Turn it off instead.']);
        }

        $pipeline->delete();

        return $this->done('Pipeline removed.');
    }

    public function storeStage(Request $request, Pipeline $pipeline): RedirectResponse
    {
        $this->saveStage($pipeline, null, $request);

        return $this->done('Stage added.');
    }

    public function updateStage(Request $request, PipelineStage $stage): RedirectResponse
    {
        $this->saveStage($stage->pipeline, $stage, $request);

        return $this->done('Stage saved.');
    }

    /** One place to the left or to the right. */
    public function moveStage(Request $request, PipelineStage $stage): RedirectResponse
    {
        $by = $request->validate(['by' => ['required', 'in:-1,1']])['by'];
        $ids = $stage->pipeline->stages->modelKeys();
        $at = array_search($stage->id, $ids, true);

        if (isset($ids[$at + $by])) {
            [$ids[$at], $ids[$at + $by]] = [$ids[$at + $by], $ids[$at]];
            DB::transaction(fn () => array_map(fn ($id, $i) => PipelineStage::whereKey($id)->update(['position' => $i]), $ids, array_keys($ids)));
        }

        return back();
    }

    public function destroyStage(PipelineStage $stage): RedirectResponse
    {
        if ($stage->deals()->exists()) {
            throw ValidationException::withMessages(['stage' => 'There are deals in this stage, also closed ones. Move them first, or give the stage another name.']);
        }

        if ($stage->pipeline->stages->count() === 1) {
            throw ValidationException::withMessages(['stage' => 'A pipeline needs at least one stage.']);
        }

        $stage->delete();

        return $this->done('Stage removed.');
    }

    public function storeField(Request $request): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', Rule::in(array_keys(Segments::ON))]])['on'];
        $data = $this->field($request, $request->validate(['type' => ['required', Rule::in(CustomField::TYPES)]])['type']);
        // Stays as it is when the name changes, because the answers are kept under it.
        $key = $base = Str::limit(Str::slug($data['label'], '_'), 30, '') ?: 'field';

        for ($n = 2; CustomField::where('on', $on)->where('key', $key)->exists(); $n++) {
            $key = "{$base}_{$n}";
        }

        CustomField::create([...$data, 'on' => $on, 'key' => $key, 'type' => $request->input('type'), 'position' => CustomField::where('on', $on)->max('position') + 1]);

        return $this->done('Field added. It is in the forms now.');
    }

    public function updateField(Request $request, CustomField $field): RedirectResponse
    {
        $field->update($this->field($request, $field->type));

        return $this->done('Field saved.');
    }

    public function destroyField(CustomField $field): RedirectResponse
    {
        DB::transaction(function () use ($field) {
            $table = (new (Segments::ON[$field->on]))->getTable();
            DB::table($table)->whereNotNull('custom')->update(['custom' => DB::raw("json_remove(custom, '$.{$field->key}')")]);
            $field->delete();
        });

        return $this->done('Field removed, with its answers.');
    }

    public function updateTag(Request $request, Tag $tag): RedirectResponse
    {
        $tag->update($request->validate(['name' => ['required', 'string', 'max:60', 'not_regex:/,/', Rule::unique('tags')->ignore($tag)], 'color' => ['required', Rule::in(Tag::COLORS)]]));

        return $this->done('Tag saved.');
    }

    public function destroyTag(Tag $tag): RedirectResponse
    {
        $tag->delete();

        return $this->done('Tag removed.');
    }

    private function pipeline(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:60'], 'active' => ['sometimes', 'boolean']]);
    }

    private function keepOne(Pipeline $pipeline): void
    {
        if (Pipeline::where('active', true)->whereKeyNot($pipeline->id)->doesntExist()) {
            throw ValidationException::withMessages(['pipeline' => 'Sales needs at least one pipeline.']);
        }
    }

    private function saveStage(Pipeline $pipeline, ?PipelineStage $stage, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'], 'chance' => ['required', 'integer', 'between:0,100'], 'cold_days' => ['nullable', 'integer', 'between:1,365'],
            'todo' => ['nullable', 'string', 'max:255'], 'todo_days' => ['nullable', 'integer', 'between:0,90'], 'on_quote' => ['boolean'],
        ]);
        DB::transaction(function () use ($pipeline, $stage, $data) {
            if ($data['on_quote'] ?? false) {
                $pipeline->stages()->update(['on_quote' => false]);
            }

            $stage ? $stage->update($data) : $pipeline->stages()->create([...$data, 'position' => $pipeline->stages()->max('position') + 1]);
        });
    }

    private function field(Request $request, string $type): array
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:60'], 'required' => ['boolean'], 'options' => [Rule::requiredIf($type === 'choice'), 'nullable', 'string', 'max:3000']], ['options.required' => 'Write the choices, one on each line.']);
        $options = array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim($o), 0, 100), preg_split('/\r?\n/', $data['options'] ?? '') ?: []))));

        return ['label' => $data['label'], 'required' => $data['required'] ?? false, 'options' => $type === 'choice' ? $options : null];
    }
}
