<?php

namespace App\Http\Controllers\Tutor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tutor\GradeEssayRequest;
use App\Models\Material;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EssayReviewController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Material::class);
        $tutor = $request->user();

        $filters = $request->validate([
            'quiz' => ['nullable', 'integer'],
        ]);

        $selectedQuizModel = null;
        if (isset($filters['quiz'])) {
            $selectedQuizModel = Material::query()->whereKey((int) $filters['quiz'])->first();
            if (! $selectedQuizModel || $selectedQuizModel->type !== Material::TYPE_QUIZ) {
                abort(404);
            }
            abort_unless($selectedQuizModel->owner_id === $tutor->getKey(), 403);
        }

        $ownedQuizzes = Material::query()
            ->ownedBy($tutor)
            ->ofType(Material::TYPE_QUIZ)
            ->published()
            ->with(['quizQuestions' => fn ($query) => $query->orderBy('position')])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        $quizIds = $ownedQuizzes->modelKeys();
        if ($selectedQuizModel && ! $ownedQuizzes->contains('id', $selectedQuizModel->getKey())) {
            $selectedQuizModel->load(['quizQuestions' => fn ($query) => $query->orderBy('position')]);
            $quizIds[] = $selectedQuizModel->getKey();
        }

        $assignedRowsByQuiz = collect();
        $attemptsByQuiz = collect();
        if ($quizIds !== []) {
            $assignedRowsByQuiz = DB::table('daily_plan_materials')
                ->join('daily_plans', 'daily_plans.id', '=', 'daily_plan_materials.daily_plan_id')
                ->join('learning_classes', 'learning_classes.id', '=', 'daily_plans.class_id')
                ->join('class_students', 'class_students.class_id', '=', 'learning_classes.id')
                ->join('users', 'users.id', '=', 'class_students.student_id')
                ->whereIn('daily_plan_materials.material_id', $quizIds)
                ->where('learning_classes.tutor_id', $tutor->getKey())
                ->where('users.role', User::ROLE_STUDENT)
                ->where('users.status', User::STATUS_ACTIVE)
                ->select(
                    'daily_plan_materials.material_id',
                    'users.id as student_id',
                    'users.name as student_name',
                    'users.email as student_email',
                    'learning_classes.name as class_name',
                )
                ->distinct()
                ->get()
                ->groupBy('material_id');

            $attemptsByQuiz = QuizAttempt::query()
                ->whereIn('material_id', $quizIds)
                ->with([
                    'student:id,name,email',
                    'answers.question',
                    'dailyPlanMaterial.plan.learningClass:id,name,tutor_id',
                ])
                ->orderByDesc('id')
                ->get()
                ->groupBy('material_id');
        }

        $quizSummaries = [];
        $studentRecordsByQuiz = [];

        foreach ($ownedQuizzes as $quiz) {
            [$summary, $records] = $this->buildQuizProgressData(
                $quiz,
                $assignedRowsByQuiz->get($quiz->getKey(), collect()),
                $attemptsByQuiz->get($quiz->getKey(), collect()),
                $tutor->getKey(),
            );
            $quizSummaries[] = $summary;
            $studentRecordsByQuiz[$quiz->getKey()] = $records;
        }

        $selectedQuizSummary = null;
        $selectedStudentRecords = [];
        if ($selectedQuizModel) {
            if (isset($studentRecordsByQuiz[$selectedQuizModel->getKey()])) {
                $selectedQuizSummary = collect($quizSummaries)->firstWhere('id', $selectedQuizModel->getKey());
                $selectedStudentRecords = $studentRecordsByQuiz[$selectedQuizModel->getKey()];
            } else {
                [$selectedQuizSummary, $selectedStudentRecords] = $this->buildQuizProgressData(
                    $selectedQuizModel,
                    $assignedRowsByQuiz->get($selectedQuizModel->getKey(), collect()),
                    $attemptsByQuiz->get($selectedQuizModel->getKey(), collect()),
                    $tutor->getKey(),
                );
            }
        }

        $pending = QuizAnswer::query()
            ->whereNull('graded_at')
            ->whereHas('question', fn ($query) => $query->where('type', QuizQuestion::TYPE_ESSAY))
            ->whereHas('attempt', fn ($query) => $query
                ->where('status', QuizAttempt::STATUS_AWAITING_REVIEW)
                ->whereHas('material', fn ($query) => $query->where('owner_id', $tutor->getKey())))
            ->with(['question.material', 'attempt.student'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (QuizAnswer $answer) => [
                'id' => $answer->id,
                'attempt_id' => $answer->attempt_id,
                'student' => ['name' => $answer->attempt->student->name],
                'material' => ['id' => $answer->question->material->id, 'title' => $answer->question->material->title],
                'question' => ['id' => $answer->question->id, 'prompt' => $answer->question->prompt, 'points' => (float) $answer->question->points],
                'response' => $answer->response,
                'submitted_at' => $answer->attempt->submitted_at,
            ])->values();

        return Inertia::render('tutor/EssayReview', [
            'quizzes' => $quizSummaries,
            'selectedQuiz' => $selectedQuizSummary,
            'studentRecords' => $selectedStudentRecords,
            'pendingAnswers' => $pending,
        ]);
    }

    /**
     * @param  Collection<int, object>  $assignedRows
     * @param  Collection<int, QuizAttempt>  $attempts
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function buildQuizProgressData(Material $quiz, Collection $assignedRows, Collection $attempts, int $tutorId): array
    {
        $maxScore = (float) $quiz->quizQuestions->sum('points');
        $hasEssayQuestions = $quiz->quizQuestions->contains(fn (QuizQuestion $q) => $q->type === QuizQuestion::TYPE_ESSAY);

        /** @var array<int, array{student_id: int, student_name: string, student_email: string, class_names: array<string, bool>}> $studentsMap */
        $studentsMap = [];

        foreach ($assignedRows as $row) {
            $sid = (int) $row->student_id;
            if (! isset($studentsMap[$sid])) {
                $studentsMap[$sid] = [
                    'student_id' => $sid,
                    'student_name' => (string) $row->student_name,
                    'student_email' => (string) $row->student_email,
                    'class_names' => [],
                ];
            }
            $studentsMap[$sid]['class_names'][(string) $row->class_name] = true;
        }

        // Filter attempts to tutor's classes or direct attempts (where daily_plan_material_id is null).
        $relevantAttempts = $attempts->filter(function (QuizAttempt $attempt) use ($tutorId): bool {
            if ($attempt->daily_plan_material_id === null) {
                return true;
            }

            return $attempt->dailyPlanMaterial?->plan?->learningClass?->tutor_id === $tutorId;
        });

        foreach ($relevantAttempts as $attempt) {
            if (! $attempt->student) {
                continue;
            }
            $sid = (int) $attempt->student_id;
            if (! isset($studentsMap[$sid])) {
                $studentsMap[$sid] = [
                    'student_id' => $sid,
                    'student_name' => (string) $attempt->student->name,
                    'student_email' => (string) $attempt->student->email,
                    'class_names' => [],
                ];
            }
            $className = $attempt->dailyPlanMaterial?->plan?->learningClass?->name;
            if (is_string($className) && $className !== '') {
                $studentsMap[$sid]['class_names'][$className] = true;
            }
        }

        $attemptsByStudent = $relevantAttempts->groupBy('student_id');

        $counts = [
            'not_started' => 0,
            'in_progress' => 0,
            'pending_grading' => 0,
            'graded' => 0,
        ];

        $records = [];
        foreach ($studentsMap as $sid => $info) {
            /** @var Collection<int, QuizAttempt> $studentAttempts */
            $studentAttempts = $attemptsByStudent->get($sid, collect());
            /** @var QuizAttempt|null $chosenAttempt */
            $chosenAttempt = $studentAttempts
                ->sortByDesc(fn (QuizAttempt $a) => [$this->attemptStatusPriority($a->status), $a->id])
                ->first();

            [$statusKey, $statusLabel] = $this->resolveStudentQuizStatus($chosenAttempt);
            $counts[$statusKey]++;

            $classNames = array_keys($info['class_names']);
            sort($classNames);

            $essayAnswers = [];
            if ($chosenAttempt && in_array($statusKey, ['pending_grading', 'graded'], true)) {
                $essayAnswers = $chosenAttempt->answers
                    ->filter(fn (QuizAnswer $ans) => $ans->question && $ans->question->type === QuizQuestion::TYPE_ESSAY)
                    ->sortBy(fn (QuizAnswer $ans) => $ans->question->position)
                    ->map(fn (QuizAnswer $ans) => [
                        'id' => $ans->id,
                        'question_id' => $ans->question_id,
                        'position' => $ans->question->position,
                        'prompt' => $ans->question->prompt,
                        'max_points' => (float) $ans->question->points,
                        'essay_answer' => $ans->response,
                        'awarded_points' => $ans->score !== null ? (float) $ans->score : null,
                        'feedback' => $ans->reviewer_comment,
                        'graded_at' => $ans->graded_at?->toIso8601String(),
                    ])
                    ->values()
                    ->all();
            }

            $finalScore = null;
            if ($chosenAttempt && in_array($statusKey, ['pending_grading', 'graded'], true) && $chosenAttempt->score !== null) {
                $finalScore = (float) $chosenAttempt->score;
            }

            $records[] = [
                'student_id' => $info['student_id'],
                'student_name' => $info['student_name'],
                'student_email' => $info['student_email'],
                'class_names' => $classNames,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'final_score' => $finalScore,
                'max_score' => $maxScore,
                'attempt_id' => $chosenAttempt?->id,
                'submitted_at' => $chosenAttempt?->submitted_at?->toIso8601String(),
                'essay_answers' => $essayAnswers,
            ];
        }

        usort($records, fn (array $a, array $b) => strcasecmp($a['student_name'], $b['student_name']));

        $summary = [
            'id' => $quiz->id,
            'title' => $quiz->title,
            'summary' => $quiz->summary,
            'quiz_duration_minutes' => $quiz->quiz_duration_minutes,
            'max_score' => $maxScore,
            'has_essay_questions' => $hasEssayQuestions,
            'total_students' => count($records),
            'not_started_count' => $counts['not_started'],
            'in_progress_count' => $counts['in_progress'],
            'pending_grading_count' => $counts['pending_grading'],
            'graded_count' => $counts['graded'],
        ];

        return [$summary, $records];
    }

    private function attemptStatusPriority(string $status): int
    {
        return match ($status) {
            QuizAttempt::STATUS_COMPLETED => 3,
            QuizAttempt::STATUS_AWAITING_REVIEW => 2,
            QuizAttempt::STATUS_IN_PROGRESS => 1,
            default => 0,
        };
    }

    /** @return array{0: string, 1: string} */
    private function resolveStudentQuizStatus(?QuizAttempt $attempt): array
    {
        if (! $attempt) {
            return ['not_started', 'Belum Mengerjakan'];
        }

        if ($attempt->status === QuizAttempt::STATUS_IN_PROGRESS) {
            return ['in_progress', 'Sedang Mengerjakan'];
        }

        $hasUngradedEssay = $attempt->answers->contains(
            fn (QuizAnswer $ans) => $ans->question && $ans->question->type === QuizQuestion::TYPE_ESSAY && $ans->graded_at === null,
        );

        if ($attempt->status === QuizAttempt::STATUS_AWAITING_REVIEW || $hasUngradedEssay) {
            return ['pending_grading', 'Menunggu Penilaian'];
        }

        return ['graded', 'Dinilai'];
    }

    public function grade(GradeEssayRequest $request, QuizAnswer $answer): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $answer, $data): void {
            $answer = QuizAnswer::query()->whereKey($answer->getKey())->firstOrFail();
            $attempt = QuizAttempt::query()->whereKey($answer->attempt_id)->lockForUpdate()->firstOrFail();
            $answer = QuizAnswer::query()->whereKey($answer->getKey())->lockForUpdate()->firstOrFail();
            if ($answer->graded_at !== null) {
                throw ValidationException::withMessages(['score' => 'Jawaban esai ini sudah dinilai.']);
            }
            if ($attempt->status !== QuizAttempt::STATUS_AWAITING_REVIEW) {
                throw ValidationException::withMessages(['score' => 'Kuis ini tidak lagi menunggu penilaian.']);
            }
            $answer->load('question');
            $answer->forceFill([
                'score' => $data['score'],
                'reviewer_comment' => $data['comment'] ?? null,
                'graded_by' => $request->user()->getKey(),
                'graded_at' => now(),
            ])->save();

            $answers = $attempt->answers()->with('question')->get();
            $allEssaysGraded = $answers->every(fn (QuizAnswer $item) => $item->question->type !== QuizQuestion::TYPE_ESSAY || $item->graded_at !== null);

            if ($allEssaysGraded) {
                $attempt->forceFill([
                    'status' => QuizAttempt::STATUS_COMPLETED,
                    'score' => $answers->sum(fn (QuizAnswer $item) => (float) ($item->score ?? 0)),
                ])->save();
            }
        });

        return back()->with('status', 'Jawaban esai berhasil dinilai.');
    }
}
