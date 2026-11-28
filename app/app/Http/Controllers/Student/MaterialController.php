<?php

namespace App\Http\Controllers\Student;

use App\Contracts\StudentMaterialAssignments;
use App\Http\Controllers\Controller;
use App\Models\DailyPlanMaterial;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Support\StudyTimerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MaterialController extends Controller
{
    public function index(Request $request, StudentMaterialAssignments $assignments): Response
    {
        Gate::forUser($request->user())->authorize('viewAny', Material::class);
        $ids = $assignments->materialIdsFor($request->user());

        $materials = Material::query()
            ->published()
            ->whereIn('id', $ids)
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('student/Materials/Index', ['materials' => $materials]);
    }

    public function show(Request $request, Material $material): Response
    {
        Gate::authorize('view', $material);
        $todayJakarta = now('Asia/Jakarta')->toDateString();
        $assignment = null;

        if ($request->query('assignment') !== null) {
            $assignmentId = filter_var($request->query('assignment'), FILTER_VALIDATE_INT);
            abort_unless($assignmentId !== false, 404);
            $assignment = DailyPlanMaterial::query()
                ->whereKey($assignmentId)
                ->where('material_id', $material->getKey())
                ->where('type', $material->type)
                ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($request->user()->getKey()))
                ->with('plan')
                ->firstOrFail();
            abort_unless($assignment->plan->plan_date->toDateString() <= $todayJakarta, 403);
        } else {
            $assignment = DailyPlanMaterial::query()
                ->select('daily_plan_materials.*')
                ->join('daily_plans', 'daily_plans.id', '=', 'daily_plan_materials.daily_plan_id')
                ->where('daily_plan_materials.material_id', $material->getKey())
                ->where('daily_plan_materials.type', $material->type)
                ->whereDate('daily_plans.plan_date', '<=', $todayJakarta)
                ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($request->user()->getKey()))
                ->orderByDesc('daily_plans.plan_date')
                ->orderByDesc('daily_plan_materials.id')
                ->with('plan')
                ->first();
        }

        if ($material->type === Material::TYPE_VIDEO) {
            $embedUrl = $material->youtubeEmbedUrl();
            abort_unless($embedUrl !== null, 404);

            return Inertia::render('student/Video', [
                'material' => $material->only(['id', 'type', 'title', 'summary', 'published_at']) + [
                    'embedUrl' => $embedUrl,
                    'assignmentId' => $assignment?->getKey(),
                    'completed' => $assignment ? MaterialCompletion::query()->where('user_id', $request->user()->getKey())
                        ->where('daily_plan_material_id', $assignment->getKey())->exists() : false,
                ],
                'timerContext' => StudyTimerContext::forAssignment($assignment),
            ]);
        }

        abort_unless($material->type === Material::TYPE_ARTICLE, 404);

        return Inertia::render('materials/Show', [
            'material' => $material->only(['id', 'type', 'title', 'summary', 'published_at', 'blocks']),
            'canEdit' => false,
            'assignmentId' => $assignment?->getKey(),
            'timerContext' => StudyTimerContext::forAssignment($assignment),
            'completed' => $assignment ? MaterialCompletion::query()->where('user_id', $request->user()->getKey())
                ->where('daily_plan_material_id', $assignment->getKey())->exists() : false,
        ]);
    }
}
