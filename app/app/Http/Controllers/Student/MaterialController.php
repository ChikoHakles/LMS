<?php

namespace App\Http\Controllers\Student;

use App\Contracts\StudentMaterialAssignments;
use App\Http\Controllers\Controller;
use App\Models\DailyPlanMaterial;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Support\StudyTimerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MaterialController extends Controller
{
    public function index(Request $request, StudentMaterialAssignments $assignments): Response
    {
        $student = $request->user();
        Gate::forUser($student)->authorize('viewAny', Material::class);
        $ids = $assignments->materialIdsFor($student);
        $todayJakarta = now('Asia/Jakarta')->toDateString();

        $materials = Material::query()
            ->published()
            ->whereIn('id', $ids)
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        $pageMaterialIds = $materials->getCollection()->pluck('id')->all();
        $classNamesByMaterial = collect();
        if ($pageMaterialIds !== []) {
            $classNamesByMaterial = DB::table('daily_plan_materials')
                ->join('daily_plans', 'daily_plans.id', '=', 'daily_plan_materials.daily_plan_id')
                ->join('learning_classes', 'learning_classes.id', '=', 'daily_plans.class_id')
                ->join('class_students', 'class_students.class_id', '=', 'learning_classes.id')
                ->where('class_students.student_id', $student->getKey())
                ->whereIn('daily_plan_materials.material_id', $pageMaterialIds)
                ->whereDate('daily_plans.plan_date', '<=', $todayJakarta)
                ->select('daily_plan_materials.material_id', 'learning_classes.name')
                ->distinct()
                ->orderBy('learning_classes.name')
                ->get()
                ->groupBy('material_id')
                ->map(fn ($rows) => $rows->pluck('name')->unique()->values()->all());
        }

        $materials->through(function (Material $material) use ($classNamesByMaterial): array {
            return $material->toArray() + [
                'class_names' => $classNamesByMaterial->get($material->getKey(), []),
            ];
        });

        $enrolledClasses = $student->learningClasses()
            ->with('tutor:id,name')
            ->orderBy('learning_classes.name')
            ->get(['learning_classes.id', 'learning_classes.name', 'learning_classes.tutor_id'])
            ->map(fn ($class) => [
                'id' => $class->id,
                'name' => $class->name,
                'tutor_name' => $class->tutor?->name,
            ])
            ->values();

        return Inertia::render('student/Materials/Index', [
            'materials' => $materials,
            'enrolledClasses' => $enrolledClasses,
        ]);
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
