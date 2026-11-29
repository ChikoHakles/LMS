<?php

namespace App\Http\Controllers\Student;

use App\Contracts\StudentMaterialAssignments;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\SubmitQuizRequest;
use App\Models\DailyPlanMaterial;
use App\Models\Material;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Support\StudyTimerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class QuizController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['material' => ['nullable', 'integer']]);
        $student = $request->user();

        $assignments = DailyPlanMaterial::query()
            ->select('daily_plan_materials.*')
            ->join('daily_plans', 'daily_plans.id', '=', 'daily_plan_materials.daily_plan_id')
            ->where('daily_plan_materials.type', Material::TYPE_QUIZ)
            ->whereHas('material', fn ($query) => $query->published()->ofType(Material::TYPE_QUIZ))
            ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($student->getKey()))
            ->when(isset($filters['material']), fn ($query) => $query->where('daily_plan_materials.material_id', $filters['material']))
            ->with(['material.quizQuestions', 'plan.learningClass'])
            ->orderByDesc('daily_plans.plan_date')
            ->orderByDesc('daily_plan_materials.id')
            ->paginate(12)
            ->withQueryString();

        $todayJakarta = now('Asia/Jakarta')->toDateString();
        $pageMaterialIds = $assignments->getCollection()->pluck('material_id')->unique()->values()->all();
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

        $attempts = QuizAttempt::query()
            ->where('student_id', $student->getKey())
            ->whereIn('daily_plan_material_id', $assignments->getCollection()->pluck('id'))
            ->get()
            ->keyBy('daily_plan_material_id');

        $assignments->through(function (DailyPlanMaterial $assignment) use ($attempts, $classNamesByMaterial, $todayJakarta): array {
            $attempt = $attempts->get($assignment->getKey());
            $date = $assignment->plan->plan_date->toDateString();

            return [
                'id' => $assignment->getKey(),
                'title' => $assignment->material->title,
                'summary' => $assignment->material->summary,
                'className' => $assignment->plan->learningClass->name,
                'class_names' => $classNamesByMaterial->get($assignment->material_id, []),
                'date' => $date,
                'questionCount' => $assignment->material->quizQuestions->count(),
                'totalPoints' => $assignment->material->quizQuestions->sum('points'),
                'quiz_duration_minutes' => $assignment->material->quiz_duration_minutes,
                'available' => $date <= $todayJakarta,
                'status' => $attempt?->status,
                'score' => $attempt?->status === QuizAttempt::STATUS_COMPLETED ? $attempt->score : null,
                'href' => route('student.quizzes.show', [
                    'material' => $assignment->material_id,
                    'assignment' => $assignment->getKey(),
                ], false),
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

        return Inertia::render('student/Quizzes/Index', [
            'quizzes' => $assignments,
            'filteredMaterial' => $filters['material'] ?? null,
            'enrolledClasses' => $enrolledClasses,
        ]);
    }

    public function show(Request $request, Material $material): Response|RedirectResponse
    {
        Gate::forUser($request->user())->authorize('view', $material);
        abort_unless($material->type === Material::TYPE_QUIZ && $material->isPublished(), 404);

        $assignmentId = $request->query('assignment');
        $assignment = null;
        if ($assignmentId !== null) {
            abort_unless(filter_var($assignmentId, FILTER_VALIDATE_INT) !== false, 404);
            $assignment = DailyPlanMaterial::query()
                ->whereKey((int) $assignmentId)
                ->where('material_id', $material->getKey())
                ->where('type', Material::TYPE_QUIZ)
                ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($request->user()->getKey()))
                ->with('plan')
                ->firstOrFail();
        } elseif (DailyPlanMaterial::query()
            ->where('material_id', $material->getKey())
            ->where('type', Material::TYPE_QUIZ)
            ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($request->user()->getKey()))
            ->exists()) {
            return to_route('student.quizzes.index', ['material' => $material->getKey()]);
        }

        $canSubmit = ! $assignment || $assignment->plan->plan_date->toDateString() <= now('Asia/Jakarta')->toDateString();

        $questions = $material->quizQuestions()->with(['choices' => fn ($query) => $query->orderBy('position')])->get();
        $attempt = $material->attempts()
            ->where('student_id', $request->user()->getKey())
            ->when($assignment, fn ($query) => $query->where('daily_plan_material_id', $assignment->getKey()), fn ($query) => $query->whereNull('daily_plan_material_id'))
            ->with(['answers.question'])
            ->first();

        if (! $attempt && $canSubmit) {
            $attempt = QuizAttempt::query()->firstOrCreate(
                [
                    'material_id' => $material->getKey(),
                    'student_id' => $request->user()->getKey(),
                    'daily_plan_material_id' => $assignment?->getKey(),
                ],
                [
                    'status' => QuizAttempt::STATUS_IN_PROGRESS,
                    'started_at' => now(),
                    'submitted_at' => null,
                    'score' => null,
                ],
            );
        }

        $isSubmittedAttempt = $attempt !== null && in_array($attempt->status, [QuizAttempt::STATUS_AWAITING_REVIEW, QuizAttempt::STATUS_COMPLETED], true);
        $remainingSeconds = null;
        if (! $isSubmittedAttempt && $attempt !== null && $material->quiz_duration_minutes !== null && $attempt->started_at !== null) {
            $elapsed = (int) $attempt->started_at->diffInSeconds(now(), false);
            $remainingSeconds = max(0, ($material->quiz_duration_minutes * 60) - max(0, $elapsed));
        }

        $dailyRhythmUrl = $assignment
            ? route('student.daily-rhythm', [
                'date' => $assignment->plan->plan_date->toDateString(),
                'class_id' => $assignment->plan->class_id,
            ], false)
            : route('student.daily-rhythm', [], false);

        return Inertia::render('student/Quiz', [
            'material' => $material->only(['id', 'type', 'title', 'summary', 'published_at', 'quiz_duration_minutes']),
            'assignmentId' => $assignment?->getKey(),
            'canSubmit' => $canSubmit,
            'timerContext' => StudyTimerContext::forAssignment($assignment),
            'quizDurationMinutes' => $material->quiz_duration_minutes,
            'attemptStartedAt' => $attempt?->started_at?->toIso8601String(),
            'remainingSeconds' => $remainingSeconds,
            'dailyRhythmUrl' => $dailyRhythmUrl,
            'planContext' => $assignment ? [
                'classId' => $assignment->plan->class_id,
                'date' => $assignment->plan->plan_date->toDateString(),
            ] : null,
            'questions' => $questions->map(fn (QuizQuestion $question) => [
                'id' => $question->id,
                'type' => $question->type,
                'prompt' => $question->prompt,
                'points' => (float) $question->points,
                'choices' => $question->choices->map(fn ($choice) => [
                    'id' => $choice->id,
                    'label' => $choice->label,
                ])->values(),
            ])->values(),
            'attempt' => $isSubmittedAttempt ? $this->studentAttemptData($attempt) : null,
        ]);
    }

    public function submit(SubmitQuizRequest $request, Material $material, StudentMaterialAssignments $assignments): RedirectResponse
    {
        $student = $request->user();
        $data = $request->validated();

        $assignmentId = $data['daily_plan_material_id'] ?? null;
        if ($assignmentId === null && DailyPlanMaterial::query()
            ->where('material_id', $material->getKey())
            ->where('type', Material::TYPE_QUIZ)
            ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($student->getKey()))
            ->exists()) {
            throw ValidationException::withMessages(['daily_plan_material_id' => 'Pilih penugasan kuis dari daftar kuis.']);
        }
        DB::transaction(function () use ($student, $material, $data, $assignments, $assignmentId): void {
            $lockedMaterial = Material::query()->whereKey($material->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedMaterial->isPublished() && $assignments->isAssigned($student, $lockedMaterial), 403);
            $assignment = null;
            if ($assignmentId !== null) {
                $assignment = DailyPlanMaterial::query()
                    ->whereKey($assignmentId)
                    ->where('material_id', $lockedMaterial->getKey())
                    ->where('type', Material::TYPE_QUIZ)
                    ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($student->getKey()))
                    ->with('plan')
                    ->firstOrFail();
                abort_unless($assignment->plan->plan_date->toDateString() <= now('Asia/Jakarta')->toDateString(), 403);
            }

            $existingAttempt = $lockedMaterial->attempts()
                ->where('student_id', $student->getKey())
                ->when($assignment, fn ($query) => $query->where('daily_plan_material_id', $assignment->getKey()), fn ($query) => $query->whereNull('daily_plan_material_id'))
                ->lockForUpdate()
                ->first();
            if ($existingAttempt && $existingAttempt->status !== QuizAttempt::STATUS_IN_PROGRESS) {
                throw ValidationException::withMessages(['attempt' => 'Kuis hanya dapat dikirim satu kali.']);
            }

            $questions = $lockedMaterial->quizQuestions()->with('choices')->get();
            $answers = collect($data['answers'])->keyBy('question_id');
            $hasEssay = $questions->contains(fn (QuizQuestion $question) => $question->type === QuizQuestion::TYPE_ESSAY);
            $nextStatus = $hasEssay ? QuizAttempt::STATUS_AWAITING_REVIEW : QuizAttempt::STATUS_COMPLETED;

            if ($existingAttempt) {
                $existingAttempt->forceFill([
                    'status' => $nextStatus,
                    'started_at' => $existingAttempt->started_at ?? now(),
                    'submitted_at' => now(),
                    'score' => null,
                ])->save();
                $attempt = $existingAttempt;
            } else {
                $attempt = $lockedMaterial->attempts()->create([
                    'student_id' => $student->getKey(),
                    'daily_plan_material_id' => $assignment?->getKey(),
                    'status' => $nextStatus,
                    'started_at' => now(),
                    'submitted_at' => now(),
                    'score' => null,
                ]);
            }
            $automaticScore = 0.0;

            foreach ($questions as $question) {
                $answer = $answers->get($question->getKey());
                if ($question->type === QuizQuestion::TYPE_CHOICE) {
                    $choice = $question->choices->firstWhere('id', (int) $answer['choice_id']);
                    $earned = $choice->is_correct ? (float) $question->points : 0.0;
                    $automaticScore += $earned;
                    $attempt->answers()->create([
                        'question_id' => $question->getKey(),
                        'choice_id' => $choice->getKey(),
                        'score' => $earned,
                    ]);
                } else {
                    $attempt->answers()->create([
                        'question_id' => $question->getKey(),
                        'response' => trim($answer['response']),
                    ]);
                }
            }

            if (! $hasEssay) {
                $attempt->forceFill(['score' => $automaticScore])->save();
            }

            if ($assignment) {
                $student->materialCompletions()->firstOrCreate([
                    'daily_plan_material_id' => $assignment->getKey(),
                ], ['completed_at' => now()]);
            }

        });

        return to_route('student.quizzes.show', array_filter([
            'material' => $material->getKey(),
            'assignment' => $assignmentId,
        ], fn ($value) => $value !== null))->with('status', 'Kuis berhasil dikirim.');
    }

    /** @return array<string, mixed> */
    private function studentAttemptData(QuizAttempt $attempt): array
    {
        return $attempt->only(['id', 'status', 'score', 'submitted_at']) + [
            'answers' => $attempt->answers->map(fn ($answer) => [
                'question_id' => $answer->question_id,
                'choice_id' => $answer->choice_id,
                'response' => $answer->response,
                'score' => $attempt->status === QuizAttempt::STATUS_COMPLETED ? $answer->score : null,
                'comment' => $attempt->status === QuizAttempt::STATUS_COMPLETED ? $answer->reviewer_comment : null,
            ])->values(),
        ];
    }
}
