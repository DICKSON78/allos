<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\EmployeeComponent;
use App\Models\PayComponent;
use App\Models\PayGrade;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Salary grades and the allowances and deductions that go with them. */
class PayStructureController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('office/payroll/structure', [
            'grades' => PayGrade::with('components:id,name,kind,calculation,value')->withCount('profiles')->orderBy('min_salary')->get(),
            'components' => PayComponent::orderBy('kind')->orderBy('name')->get(),
        ]);
    }

    public function storeGrade(Request $request): RedirectResponse
    {
        PayGrade::create($this->grade($request));

        return $this->done('Grade added.');
    }

    public function updateGrade(Request $request, PayGrade $grade): RedirectResponse
    {
        $grade->update($this->grade($request, $grade));

        return $this->done('Grade updated.');
    }

    public function destroyGrade(PayGrade $grade): RedirectResponse
    {
        if ($grade->profiles()->exists()) {
            throw ValidationException::withMessages(['grade' => 'Move its employees to another grade first.']);
        }

        $grade->delete();

        return $this->done('Grade removed.');
    }

    public function attach(Request $request, PayGrade $grade): RedirectResponse
    {
        $data = $request->validate(['pay_component_id' => ['required', 'exists:pay_components,id'], 'value' => ['nullable']]);
        $component = PayComponent::find($data['pay_component_id']);
        $grade->components()->syncWithoutDetaching([$component->id => ['value' => self::value($data['value'] ?? null, $component->calculation)]]);

        return $this->done('Grade updated.');
    }

    public function detach(PayGrade $grade, PayComponent $component): RedirectResponse
    {
        $grade->components()->detach($component);

        return $this->done('Grade updated.');
    }

    public function storeComponent(Request $request): RedirectResponse
    {
        PayComponent::create($this->component($request));

        return $this->done('Added.');
    }

    public function updateComponent(Request $request, PayComponent $component): RedirectResponse
    {
        $data = $this->component($request);

        // Shillings and percentages share a column, so own amounts would change meaning.
        if ($data['calculation'] !== $component->calculation && $this->used($component)) {
            throw ValidationException::withMessages(['calculation' => 'It is in use. Add a new one instead of changing how it is calculated.']);
        }

        $component->update($data);

        return $this->done('Updated.');
    }

    public function destroyComponent(PayComponent $component): RedirectResponse
    {
        if ($this->used($component)) {
            throw ValidationException::withMessages(['component' => 'It is in use. Switch it off instead, or take it off the grades and employees first.']);
        }

        $component->delete();

        return $this->done('Removed.');
    }

    /** Text from a form as shillings, or as basis points for a percentage. Empty means "the usual amount". */
    public static function value(mixed $value, string $calculation): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($calculation === 'percent') {
            if (! is_numeric($value) || $value < 0 || $value > 1000) {
                throw ValidationException::withMessages(['value' => 'Enter a percentage, for example 12.5.']);
            }

            return (int) round($value * 100);
        }

        try {
            return Money::parse($value, 'TZS');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['value' => $e->getMessage()]);
        }
    }

    private function used(PayComponent $component): bool
    {
        return EmployeeComponent::where('pay_component_id', $component->id)->exists() || DB::table('pay_component_pay_grade')->where('pay_component_id', $component->id)->exists();
    }

    private function grade(Request $request, ?PayGrade $grade = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('pay_grades')->ignore($grade)], 'description' => ['nullable', 'string', 'max:1000'],
            'min_salary' => ['required'], 'max_salary' => ['required'],
        ]);
        $data['min_salary'] = $this->money($data['min_salary'], 'TZS', 'min_salary', allowZero: true);
        $data['max_salary'] = $this->money($data['max_salary'], 'TZS', 'max_salary');

        if ($data['max_salary'] < $data['min_salary']) {
            throw ValidationException::withMessages(['max_salary' => 'The highest salary must not be below the lowest.']);
        }

        return $data;
    }

    private function component(Request $request): array
    {
        $current = $request->route('component');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('pay_components')->ignore($current)], 'kind' => ['required', Rule::in(['allowance', 'deduction'])],
            'calculation' => ['required', Rule::in(['fixed', 'percent'])], 'value' => ['required'],
            'taxable' => ['required', 'boolean'], 'pensionable' => ['required', 'boolean'], 'before_tax' => ['required', 'boolean'], 'active' => ['required', 'boolean'],
        ]);

        return [...$data, 'value' => self::value($data['value'], $data['calculation'])];
    }
}
