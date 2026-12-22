<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Vacancy;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** How hiring went for the people who applied in one year. */
class RecruitmentReportController extends Controller
{
    public function index(Request $request): Response
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2020,2100']])['year'] ?? now()->year);
        $all = JobApplication::whereYear('created_at', $year)->get(['id', 'vacancy_id', 'status', 'source', 'reached', 'closed_reason', 'created_at', 'closed_at']);
        $hired = $all->where('status', 'hired');
        $days = fn (Collection $list) => $list->isEmpty() ? null : (int) round($list->avg(fn ($a) => $a->created_at->diffInDays($a->closed_at)));
        $offers = JobOffer::whereIn('job_application_id', $all->pluck('id'))->whereNotNull('sent_at')->pluck('status');
        $interviews = Interview::whereIn('job_application_id', $all->pluck('id'))->pluck('status');

        return Inertia::render('office/recruitment/report', [
            'year' => $year,
            'funnel' => collect([...JobApplication::STAGES, 'hired'])->map(fn ($stage, $i) => ['stage' => $stage, 'count' => $all->where('reached', '>=', $i)->count()]),
            'open' => $all->filter->isOpen()->count(), 'hired' => $hired->count(), 'days' => $days($hired),
            'interviews' => ['held' => $interviews->filter(fn ($s) => $s === 'held')->count(), 'no_show' => $interviews->filter(fn ($s) => $s === 'no_show')->count()],
            'offers' => ['sent' => $offers->count(), 'accepted' => $offers->filter(fn ($s) => $s === 'accepted')->count(), 'declined' => $offers->filter(fn ($s) => $s === 'declined')->count()],
            'sources' => $all->groupBy('source')->map(fn ($list, $source) => ['id' => $source, 'applied' => $list->count(), 'interviewed' => $list->where('reached', '>=', 2)->count(), 'hired' => $list->where('status', 'hired')->count()])->sortByDesc('applied')->values(),
            'reasons' => $all->where('status', 'rejected')->countBy(fn ($a) => $a->closed_reason ?? 'other')->sortDesc()->map(fn ($n, $reason) => ['id' => $reason, 'count' => $n])->values(),
            'vacancies' => Vacancy::whereIn('id', $all->pluck('vacancy_id')->unique())->latest('id')->get(['id', 'title', 'openings'])->map(function ($v) use ($all, $days) {
                $list = $all->where('vacancy_id', $v->id);

                return [...$v->only('id', 'title', 'openings'), 'applied' => $list->count(), 'interviewed' => $list->where('reached', '>=', 2)->count(), 'open' => $list->filter->isOpen()->count(), 'hired' => $list->where('status', 'hired')->count(), 'days' => $days($list->where('status', 'hired'))];
            }),
        ]);
    }
}
