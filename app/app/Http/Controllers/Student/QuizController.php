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

        $attempts = QuizAttempt::query()
            ->where('student_id', $student->getKey())
            ->whereIn('daily_plan_material_id', $assignments->getCollection()->pluck('id'))
            ->get()
            ->keyBy('daily_plan_material_id');

        $assignments->through(function (DailyPlanMaterial $assignment) use ($attempts): array {
            $attempt = $attempts->get($assignment->getKey());
            $date = $assignment->plan->plan_date->toDateString();

            return [
                'id' => $assignment->getKey(),
                'title' => $assignment->material->title,
                'summary' => $assignment->material->summary,
                'className' => $assignment->plan->learningClass->name,
                'date' => $date,
                'questionCount' => $assignment->material->quizQuestions->count(),
                'totalPoints' => $assignment->material->quizQuestions->sum('points'),
                'available' => $date <= now('Asia/Jakarta')->toDateString(),
                'status' => $attempt?->status,
                'score' => $attempt?->status === QuizAttempt::STATUS_COMPLETED ? $attempt->score : null,
                'href' => route('student.quizzes.show', [
                    'material' => $assignment->material_id,
                    'assignment' => $assignment->getKey(),
                ], false),
            ];
        });

        return Inertia::render('student/Quizzes/Index', [
            'quizzes' => $assignments,
            'filteredMaterial' => $filters['material'] ?? null,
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
                ->firstOrFail();
        } elseif (DailyPlanMaterial::query()
            ->where('material_id', $material->getKey())
            ->where('type', Material::TYPE_QUIZ)
            ->whereHas('plan.learningClass.students', fn ($query) => $query->whereKey($request->user()->getKey()))
            ->exists()) {
            return to_route('student.quizzes.index', ['material' => $material->getKey()]);
        }

        $questions = $material->quizQuestions()->with(['choices' => fn ($query) => $query->orderBy('position')])->get();
        $attempt = $material->attempts()
            ->where('student_id', $request->user()->getKey())
            ->when($assignment, fn ($query) => $query->where('daily_plan_material_id', $assignment->getKey()), fn ($query) => $query->whereNull('daily_plan_material_id'))
            ->with(['answers.question'])
            ->first();

        return Inertia::render('student/Quiz', [
            'material' => $material->only(['id', 'type', 'title', 'summary', 'published_at']),
            'assignmentId' => $assignment?->getKey(),
            'canSubmit' => ! $assignment || $assignment->plan->plan_date->toDateString() <= now('Asia/Jakarta')->toDateString(),
            'timerContext' => StudyTimerContext::forAssignment($assignment),
            'planContext' => $assignment ? [
                'classId' => $assignment->plan()->value('class_id'),
                'date' => $assignment->plan()->value('plan_date'),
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
            'attempt' => $attempt ? $this->studentAttemptData($attempt) : null,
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

            $existingAttempt = $lockedMaterial->attempts()->where('student_id', $student->getKey())
                ->when($assignment, fn ($query) => $query->where('daily_plan_material_id', $assignment->getKey()), fn ($query) => $query->whereNull('daily_plan_material_id'))
                ->exists();
            if ($existingAttempt) {
                throw ValidationException::withMessages(['attempt' => 'Kuis hanya dapat dikirim satu kali.']);
            }

            $questions = $lockedMaterial->quizQuestions()->with('choices')->get();
            $answers = collect($data['answers'])->keyBy('question_id');
            $hasEssay = $questions->contains(fn (QuizQuestion $question) => $question->type === QuizQuestion::TYPE_ESSAY);
            $attempt = $lockedMaterial->attempts()->create([
                'student_id' => $student->getKey(),
                'daily_plan_material_id' => $assignment?->getKey(),
                'status' => $hasEssay ? QuizAttempt::STATUS_AWAITING_REVIEW : QuizAttempt::STATUS_COMPLETED,
                'submitted_at' => now(),
                'score' => null,
            ]);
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
