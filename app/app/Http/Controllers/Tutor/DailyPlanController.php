<?php

namespace App\Http\Controllers\Tutor;

use App\Http\Controllers\Controller;
use App\Models\DailyPlan;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DailyPlanController extends Controller
{
    /** Human-readable labels are intentionally fixed with the five supported prayer IDs. */
    private const PRAYER_LABELS = [
        'subuh' => 'Subuh',
        'zuhur' => 'Zuhur',
        'asar' => 'Asar',
        'magrib' => 'Magrib',
        'isya' => 'Isya',
    ];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'class_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tutor = $request->user();
        $classes = LearningClass::query()->where('tutor_id', $tutor->getKey())->withCount('students')->orderBy('name')->get();
        $selectedClass = isset($filters['class_id'])
            ? $classes->firstWhere('id', (int) $filters['class_id'])
            : $classes->first();
        if (isset($filters['class_id']) && ! $selectedClass) {
            abort(404);
        }

        $date = $filters['date'] ?? now('Asia/Jakarta')->toDateString();
        $plan = $selectedClass?->dailyPlans()
            ->whereDate('plan_date', $date)
            ->with(['materials.material', 'materials.completions'])
            ->first();
        $students = User::query()
            ->where('role', User::ROLE_STUDENT)
            ->where('status', User::STATUS_ACTIVE)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return Inertia::render('tutor/DailyPlan', [
            'classes' => $classes,
            'students' => $students,
            'selectedClass' => $selectedClass ? [
                'id' => $selectedClass->id,
                'name' => $selectedClass->name,
                'studentIds' => $selectedClass->students()->orderBy('users.name')->pluck('users.id'),
            ] : null,
            'plan' => $plan ? [
                'id' => $plan->id,
                'date' => $plan->plan_date->toDateString(),
                'target_minutes' => $plan->target_minutes,
                'locked' => $plan->materials->contains(fn ($slot) => $slot->completions->isNotEmpty()),
                'article_ids' => $plan->materials->where('type', Material::TYPE_ARTICLE)->pluck('material_id')->map(fn ($id) => (int) $id)->values()->all(),
                'video_ids' => $plan->materials->where('type', Material::TYPE_VIDEO)->pluck('material_id')->map(fn ($id) => (int) $id)->values()->all(),
                'quiz_ids' => $plan->materials->where('type', Material::TYPE_QUIZ)->pluck('material_id')->map(fn ($id) => (int) $id)->values()->all(),
                'materials' => $plan->materials->map(fn ($slot) => [
                    'id' => $slot->id,
                    'type' => $slot->type,
                    'material_id' => $slot->material_id,
                    'title' => $slot->material->title,
                    'position' => $slot->position,
                ])->values(),
            ] : null,
            'date' => $date,
            'materials' => Material::query()->ownedBy($tutor)->published()->orderBy('type')->orderBy('title')
                ->get(['id', 'type', 'title']),
            'prayers' => ['subuh', 'zuhur', 'asar', 'magrib', 'isya'],
        ]);
    }

    public function previewRhythm(Request $request): Response
    {
        $filters = $request->validate([
            'class_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tutor = $request->user();
        $classes = LearningClass::query()
            ->where('tutor_id', $tutor->getKey())
            ->orderBy('name')
            ->get(['id', 'name']);
        $selectedClass = isset($filters['class_id'])
            ? $classes->firstWhere('id', (int) $filters['class_id'])
            : $classes->first();
        if (isset($filters['class_id']) && ! $selectedClass) {
            abort(404);
        }

        $date = $filters['date'] ?? now('Asia/Jakarta')->toDateString();
        $plan = $selectedClass?->dailyPlans()
            ->whereDate('plan_date', $date)
            ->with(['materials.material'])
            ->first();
        $materialsTotal = $plan ? $plan->materials->count() : 0;

        return Inertia::render('student/DailyRhythm', [
            'previewMode' => true,
            'date' => $date,
            'classes' => $classes,
            'selectedClassId' => $selectedClass?->id,
            'summary' => [
                'completed' => 0,
                'total' => count(self::PRAYER_LABELS) + $materialsTotal,
                'prayersCompleted' => 0,
                'materialsCompleted' => 0,
                'materialsTotal' => $materialsTotal,
            ],
            'prayers' => collect(self::PRAYER_LABELS)->map(fn ($label, $id) => [
                'id' => $id,
                'label' => $label,
                'completed' => false,
            ])->values(),
            'plan' => $plan ? [
                'id' => $plan->id,
                'className' => $selectedClass->name,
                'targetMinutes' => $plan->target_minutes,
                'activeMinutes' => 0,
                'materials' => $plan->materials->map(fn ($slot) => [
                    'id' => $slot->id,
                    'type' => $slot->type,
                    'materialId' => $slot->material_id,
                    'title' => $slot->material->title,
                    'summary' => $slot->material->summary,
                    'completed' => false,
                    'href' => route('tutor.materials.show', ['material' => $slot->material_id], false),
                ])->values(),
            ] : null,
        ]);
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('learning_classes', 'name')->where(fn ($query) => $query->where('tutor_id', $request->user()->getKey())),
            ],
        ]);
        $class = new LearningClass(['name' => trim($data['name'])]);
        $class->tutor()->associate($request->user());
        $class->save();

        return to_route('tutor.daily-plans.index', ['class_id' => $class->id])->with('status', 'Kelas berhasil dibuat. Tambahkan murid untuk membagikan tasklist.');
    }

    public function updateStudents(Request $request, LearningClass $learningClass): RedirectResponse
    {
        $this->ownedClass($request, $learningClass);
        $data = $request->validate([
            'student_ids' => ['present', 'array', 'max:500'],
            'student_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);
        $ids = collect($data['student_ids']);
        $validCount = User::query()->whereIn('id', $ids)->where('role', User::ROLE_STUDENT)
            ->where('status', User::STATUS_ACTIVE)->count();
        if ($validCount !== $ids->count()) {
            throw ValidationException::withMessages(['student_ids' => 'Pilih akun murid aktif yang valid.']);
        }
        $removedIds = $learningClass->students()->pluck('users.id')->diff($ids);
        if ($removedIds->isNotEmpty() && MaterialCompletion::query()->whereIn('user_id', $removedIds)
            ->whereHas('planMaterial.plan', fn ($query) => $query->where('class_id', $learningClass->getKey()))->exists()) {
            throw ValidationException::withMessages(['student_ids' => 'Murid dengan penyelesaian tersimpan tidak dapat dikeluarkan dari kelas agar riwayatnya tetap tersedia.']);
        }
        $learningClass->students()->sync($ids->all());

        return to_route('tutor.daily-plans.index', ['class_id' => $learningClass->id])->with('status', 'Daftar murid kelas berhasil disimpan.');
    }

    public function store(Request $request): RedirectResponse
    {
        $classData = $request->validate(['class_id' => ['required', 'integer', 'exists:learning_classes,id']]);
        $tutor = $request->user();
        $class = LearningClass::query()->whereKey($classData['class_id'])->where('tutor_id', $tutor->getKey())->firstOrFail();

        $baseRules = [
            'date' => ['required', 'date_format:Y-m-d'],
            'target_minutes' => ['required', 'integer', 'min:1', 'max:600'],
        ];

        $rawSlots = [];

        if ($request->hasAny(['article_ids', 'video_ids', 'quiz_ids'])) {
            $data = $request->validate($baseRules + [
                'article_ids' => ['nullable', 'array', 'max:50'],
                'article_ids.*' => ['integer', 'exists:materials,id'],
                'video_ids' => ['nullable', 'array', 'max:50'],
                'video_ids.*' => ['integer', 'exists:materials,id'],
                'quiz_ids' => ['nullable', 'array', 'max:50'],
                'quiz_ids.*' => ['integer', 'exists:materials,id'],
            ]);

            foreach ($data['article_ids'] ?? [] as $id) {
                $rawSlots[] = ['type' => Material::TYPE_ARTICLE, 'material_id' => (int) $id];
            }
            foreach ($data['video_ids'] ?? [] as $id) {
                $rawSlots[] = ['type' => Material::TYPE_VIDEO, 'material_id' => (int) $id];
            }
            foreach ($data['quiz_ids'] ?? [] as $id) {
                $rawSlots[] = ['type' => Material::TYPE_QUIZ, 'material_id' => (int) $id];
            }
        } elseif ($request->hasAny(['article_material_id', 'video_material_id', 'quiz_material_id'])) {
            $data = $request->validate($baseRules + [
                'article_material_id' => ['nullable', 'integer', 'exists:materials,id'],
                'video_material_id' => ['nullable', 'integer', 'exists:materials,id'],
                'quiz_material_id' => ['nullable', 'integer', 'exists:materials,id'],
            ]);

            foreach ([
                'article_material_id' => Material::TYPE_ARTICLE,
                'video_material_id' => Material::TYPE_VIDEO,
                'quiz_material_id' => Material::TYPE_QUIZ,
            ] as $field => $type) {
                if (! empty($data[$field])) {
                    $rawSlots[] = ['type' => $type, 'material_id' => (int) $data[$field]];
                }
            }
        } else {
            $data = $request->validate($baseRules + [
                'materials' => ['present', 'array', 'max:150'],
                'materials.*.type' => ['required', 'string', 'in:article,video,quiz'],
                'materials.*.material_id' => ['required', 'integer', 'distinct', 'exists:materials,id'],
            ]);

            $buckets = [
                Material::TYPE_ARTICLE => [],
                Material::TYPE_VIDEO => [],
                Material::TYPE_QUIZ => [],
            ];
            foreach ($data['materials'] as $slot) {
                $buckets[$slot['type']][] = ['type' => $slot['type'], 'material_id' => (int) $slot['material_id']];
            }
            $rawSlots = array_merge($buckets[Material::TYPE_ARTICLE], $buckets[Material::TYPE_VIDEO], $buckets[Material::TYPE_QUIZ]);
        }

        // Deduplicate by material_id while preserving order (articles, then videos, then quizzes).
        $slots = [];
        $seenIds = [];
        foreach ($rawSlots as $slot) {
            if (isset($seenIds[$slot['material_id']])) {
                continue;
            }
            $seenIds[$slot['material_id']] = true;
            $slots[] = $slot;
        }

        if ($slots !== []) {
            $ownedMaterials = Material::query()
                ->whereIn('id', array_column($slots, 'material_id'))
                ->where('owner_id', $tutor->getKey())
                ->get()
                ->keyBy('id');

            foreach ($slots as $slot) {
                $material = $ownedMaterials->get($slot['material_id']);
                if (! $material || $material->type !== $slot['type'] || ! $material->isPublished()) {
                    throw ValidationException::withMessages([
                        'materials' => 'Setiap pilihan harus berupa materi terbit milik Anda dengan jenis yang sesuai.',
                    ]);
                }
            }
        }

        DB::transaction(function () use ($class, $tutor, $data, $slots): void {
            // Serialize writers for this class; the unique class/date key is the final race guard.
            $lockedClass = LearningClass::query()->whereKey($class->getKey())->lockForUpdate()->firstOrFail();
            $plan = $lockedClass->dailyPlans()->whereDate('plan_date', $data['date'])->lockForUpdate()->first();
            if ($plan && $plan->materials()->whereHas('completions')->exists()) {
                throw ValidationException::withMessages([
                    'plan' => 'Tasklist ini sudah memiliki penyelesaian murid dan tidak dapat diubah agar riwayat tetap utuh.',
                ]);
            }

            $plan ??= new DailyPlan;
            $plan->forceFill([
                'plan_date' => $data['date'],
                'target_minutes' => $data['target_minutes'],
                'tutor_id' => $tutor->getKey(),
            ]);
            $plan->learningClass()->associate($lockedClass);
            $plan->save();

            $existingByMaterial = $plan->materials()->get()->keyBy('material_id');
            $incomingMaterialIds = array_column($slots, 'material_id');

            // Only remove slots that were removed from the plan, preserving existing rows and their FKs.
            $removedIds = $existingByMaterial->keys()->diff($incomingMaterialIds)->all();
            if ($removedIds !== []) {
                $plan->materials()->whereIn('material_id', $removedIds)->delete();
            }

            foreach (array_values($slots) as $index => $slot) {
                $position = $index + 1;
                $existing = $existingByMaterial->get($slot['material_id']);
                if ($existing) {
                    $existing->forceFill([
                        'type' => $slot['type'],
                        'position' => $position,
                    ])->save();
                } else {
                    $plan->materials()->create([
                        'material_id' => $slot['material_id'],
                        'tutor_id' => $tutor->getKey(),
                        'type' => $slot['type'],
                        'position' => $position,
                    ]);
                }
            }
        });

        return to_route('tutor.daily-plans.index', ['class_id' => $class->id, 'date' => $data['date']])
            ->with('status', 'Tasklist harian berhasil disimpan.');
    }

    private function ownedClass(Request $request, LearningClass $learningClass): LearningClass
    {
        abort_unless($learningClass->tutor_id === $request->user()->getKey(), 404);

        return $learningClass;
    }
}
