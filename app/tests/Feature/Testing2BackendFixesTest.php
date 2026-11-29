<?php

namespace Tests\Feature;

use App\Models\DailyPlan;
use App\Models\DailyPlanMaterial;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\StudySession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Testing2BackendFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_t2_01_article_publish_redirects_to_show_and_saves_unsaved_edits(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);
        $article = $tutor->materials()->create([
            'type' => Material::TYPE_ARTICLE,
            'title' => 'Artikel awal',
            'summary' => 'Ringkasan awal',
            'status' => Material::STATUS_DRAFT,
            'blocks' => [['type' => 'paragraph', 'text' => 'Paragraf awal.']],
        ]);

        $this->actingAs($tutor)
            ->patch(route('tutor.materials.publish', $article, absolute: false), [
                'title' => 'Artikel revisi terakhir',
                'summary' => 'Ringkasan revisi',
                'blocks' => [['type' => 'paragraph', 'text' => 'Isi revisi sebelum terbit.']],
            ])
            ->assertRedirect(route('tutor.materials.show', $article, absolute: false))
            ->assertSessionHas('status', 'Artikel berhasil diterbitkan.');

        $article->refresh();
        $this->assertSame(Material::STATUS_PUBLISHED, $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertSame('Artikel revisi terakhir', $article->title);
        $this->assertSame('Isi revisi sebelum terbit.', $article->blocks[0]['text']);
    }

    public function test_t2_03_and_t2_04_video_publish_saves_edited_link_atomically_and_redirects_to_show(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);
        $video = $tutor->materials()->create([
            'type' => Material::TYPE_VIDEO,
            'title' => 'Video awal',
            'summary' => 'Ringkasan awal',
            'youtube_video_id' => 'abcdefghijk',
            'status' => Material::STATUS_DRAFT,
        ]);

        $this->actingAs($tutor);

        // Invalid YouTube URL on publish rejects and stays draft.
        $this->patch(route('tutor.materials.video.publish', $video, absolute: false), [
            'title' => 'Video salah',
            'youtube_url' => 'https://example.com/not-youtube',
        ])->assertSessionHasErrors('youtube_url');
        $this->assertSame(Material::STATUS_DRAFT, $video->fresh()->status);

        // Editing link/title/summary and clicking Terbitkan saves AND publishes atomically.
        $this->patch(route('tutor.materials.video.publish', $video, absolute: false), [
            'title' => 'Video revisi',
            'summary' => 'Ringkasan baru',
            'youtube_url' => 'https://youtu.be/ZYXWVUTSRQ1?si=test',
        ])
            ->assertRedirect(route('tutor.materials.show', $video, absolute: false))
            ->assertSessionHas('status', 'Video berhasil diterbitkan.');

        $video->refresh();
        $this->assertSame(Material::STATUS_PUBLISHED, $video->status);
        $this->assertNotNull($video->published_at);
        $this->assertSame('Video revisi', $video->title);
        $this->assertSame('Ringkasan baru', $video->summary);
        $this->assertSame('ZYXWVUTSRQ1', $video->youtube_video_id);

        // Tutor can view published video via tutor.materials.show cleanly.
        $this->get(route('tutor.materials.show', $video, absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('materials/Show')
                ->where('canEdit', true)
                ->where('material.type', Material::TYPE_VIDEO)
                ->where('material.title', 'Video revisi')
                ->where('material.embedUrl', 'https://www.youtube-nocookie.com/embed/ZYXWVUTSRQ1'));

        // Empty-body publishVideo still works for backward compatibility.
        $video->forceFill(['status' => Material::STATUS_DRAFT, 'published_at' => null])->save();
        $this->patch(route('tutor.materials.video.publish', $video, absolute: false))
            ->assertRedirect(route('tutor.materials.show', $video, absolute: false))
            ->assertSessionHas('status', 'Video berhasil diterbitkan.');
        $this->assertSame(Material::STATUS_PUBLISHED, $video->fresh()->status);
    }

    public function test_t2_07_student_materials_quizzes_and_dashboard_include_class_names_and_enrolled_classes(): void
    {
        $this->travelTo(Carbon::parse('2026-10-10 09:00:00', 'Asia/Jakarta'));
        $tutorA = $this->userWithRole(User::ROLE_TUTOR, name: 'Ustadz Ahmad');
        $tutorB = $this->userWithRole(User::ROLE_TUTOR, name: 'Ustadzah Fatimah');
        $student = $this->userWithRole(User::ROLE_STUDENT);

        $classA = $tutorA->tutorClasses()->create(['name' => 'Kelas Alpha']);
        $classB = $tutorB->tutorClasses()->create(['name' => 'Kelas Beta']);
        $classA->students()->attach($student->id);
        $classB->students()->attach($student->id);

        $article = $tutorA->materials()->create([
            'type' => Material::TYPE_ARTICLE,
            'title' => 'Artikel bersama',
            'status' => Material::STATUS_PUBLISHED,
            'published_at' => now(),
            'blocks' => [['type' => 'paragraph', 'text' => 'Isi']],
        ]);
        $quiz = $this->publishedQuiz($tutorA, 'Kuis bersama');

        $planA = $classA->dailyPlans()->create(['tutor_id' => $tutorA->id, 'plan_date' => '2026-10-10', 'target_minutes' => 30]);
        $planB = $classB->dailyPlans()->create(['tutor_id' => $tutorB->id, 'plan_date' => '2026-10-10', 'target_minutes' => 30]);
        $planA->materials()->create(['material_id' => $article->id, 'tutor_id' => $tutorA->id, 'type' => Material::TYPE_ARTICLE, 'position' => 1]);
        $planA->materials()->create(['material_id' => $quiz->id, 'tutor_id' => $tutorA->id, 'type' => Material::TYPE_QUIZ, 'position' => 2]);
        $planB->materials()->create(['material_id' => $article->id, 'tutor_id' => $tutorB->id, 'type' => Material::TYPE_ARTICLE, 'position' => 1]);

        $this->actingAs($student);

        $this->get(route('student.materials.index', absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('student/Materials/Index')
                ->has('enrolledClasses', 2)
                ->where('enrolledClasses.0.name', 'Kelas Alpha')
                ->where('enrolledClasses.0.tutor_name', 'Ustadz Ahmad')
                ->where('enrolledClasses.1.name', 'Kelas Beta')
                ->where('enrolledClasses.1.tutor_name', 'Ustadzah Fatimah')
                ->where('materials.data', function ($items) use ($article) {
                    $found = collect($items)->firstWhere('id', $article->id);

                    return $found !== null && $found['class_names'] === ['Kelas Alpha', 'Kelas Beta'];
                }));

        $this->get(route('student.quizzes.index', absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('student/Quizzes/Index')
                ->has('enrolledClasses', 2)
                ->where('quizzes.data.0.class_names', ['Kelas Alpha']));

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('enrolledClasses', 2)
                ->where('enrolledClasses.0.name', 'Kelas Alpha')
                ->where('enrolledClasses.1.tutor_name', 'Ustadzah Fatimah'));
    }

    public function test_t2_08_flexible_daily_plan_supports_zero_to_many_materials_per_type_and_safe_sync(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);
        $student = $this->userWithRole(User::ROLE_STUDENT);
        $class = $tutor->tutorClasses()->create(['name' => 'Kelas Fleksibel']);
        $class->students()->attach($student->id);

        $a1 = $this->publishedMaterial($tutor, Material::TYPE_ARTICLE, 'Artikel 1');
        $a2 = $this->publishedMaterial($tutor, Material::TYPE_ARTICLE, 'Artikel 2');
        $a3 = $this->publishedMaterial($tutor, Material::TYPE_ARTICLE, 'Artikel 3');
        $v1 = $this->publishedMaterial($tutor, Material::TYPE_VIDEO, 'Video 1');
        $v2 = $this->publishedMaterial($tutor, Material::TYPE_VIDEO, 'Video 2');
        $q1 = $this->publishedQuiz($tutor, 'Kuis 1');
        $q2 = $this->publishedQuiz($tutor, 'Kuis 2');

        $this->actingAs($tutor);

        // Save 2 articles, 0 videos, 0 quizzes (with duplicate id to verify deduplication).
        $this->post(route('tutor.daily-plans.store', absolute: false), [
            'class_id' => $class->id,
            'date' => '2026-10-15',
            'target_minutes' => 45,
            'article_ids' => [$a1->id, $a2->id, $a1->id],
            'video_ids' => [],
            'quiz_ids' => [],
        ])->assertRedirect();

        $plan = DailyPlan::query()->where('class_id', $class->id)->whereDate('plan_date', '2026-10-15')->firstOrFail();
        $initialSlots = $plan->materials()->orderBy('position')->get();
        $this->assertSame([$a1->id, $a2->id], $initialSlots->pluck('material_id')->all());
        $this->assertSame([1, 2], $initialSlots->pluck('position')->all());
        $originalA1SlotId = $initialSlots[0]->id;

        // Index returns article_ids, video_ids, quiz_ids.
        $this->get(route('tutor.daily-plans.index', ['class_id' => $class->id, 'date' => '2026-10-15'], absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tutor/DailyPlan')
                ->where('plan.article_ids', [$a1->id, $a2->id])
                ->where('plan.video_ids', [])
                ->where('plan.quiz_ids', []));

        // Update same plan to 3 articles + 2 videos + 2 quizzes; existing row for a1 preserves its id!
        $this->post(route('tutor.daily-plans.store', absolute: false), [
            'class_id' => $class->id,
            'date' => '2026-10-15',
            'target_minutes' => 90,
            'article_ids' => [$a3->id, $a1->id, $a2->id],
            'video_ids' => [$v1->id, $v2->id],
            'quiz_ids' => [$q1->id, $q2->id],
        ])->assertRedirect();

        $updatedSlots = $plan->materials()->orderBy('position')->get();
        $this->assertCount(7, $updatedSlots);
        $this->assertSame([$a3->id, $a1->id, $a2->id, $v1->id, $v2->id, $q1->id, $q2->id], $updatedSlots->pluck('material_id')->all());
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $updatedSlots->pluck('position')->all());
        $this->assertSame($originalA1SlotId, $updatedSlots->firstWhere('material_id', $a1->id)->id);

        // Student DailyRhythm renders all 7 materials and dynamic total (5 prayers + 7 materials = 12).
        $this->actingAs($student)
            ->get(route('student.daily-rhythm', ['class_id' => $class->id, 'date' => '2026-10-15'], absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('student/DailyRhythm')
                ->has('plan.materials', 7)
                ->where('summary.total', 12)
                ->where('summary.materialsTotal', 7));
    }

    public function test_t2_11_quiz_timer_persists_duration_and_tracks_in_progress_attempt_with_server_remaining_seconds(): void
    {
        $this->travelTo(Carbon::parse('2026-10-20 10:00:00', 'Asia/Jakarta'));
        $tutor = $this->userWithRole(User::ROLE_TUTOR);
        $student = $this->userWithRole(User::ROLE_STUDENT);

        $this->actingAs($tutor)->post(route('tutor.materials.quiz.store', absolute: false), [
            'title' => 'Kuis Berwaktu',
            'summary' => '15 menit',
            'timer_enabled' => true,
            'quiz_duration_minutes' => 15,
            'questions' => [
                [
                    'type' => 'choice',
                    'prompt' => '1 + 1 = ?',
                    'points' => 5,
                    'choices' => [
                        ['label' => '2', 'is_correct' => true],
                        ['label' => '3', 'is_correct' => false],
                    ],
                ],
            ],
        ])->assertRedirect();

        $quiz = Material::query()->where('title', 'Kuis Berwaktu')->firstOrFail();
        $this->assertSame(15, $quiz->quiz_duration_minutes);

        // Turning timer off stores null.
        $this->put(route('tutor.materials.quiz.update', $quiz, absolute: false), [
            'title' => 'Kuis Berwaktu',
            'summary' => 'Tanpa timer',
            'timer_enabled' => false,
            'quiz_duration_minutes' => 15,
            'questions' => [
                [
                    'type' => 'choice',
                    'prompt' => '1 + 1 = ?',
                    'points' => 5,
                    'choices' => [
                        ['label' => '2', 'is_correct' => true],
                        ['label' => '3', 'is_correct' => false],
                    ],
                ],
            ],
        ])->assertRedirect();
        $this->assertNull($quiz->fresh()->quiz_duration_minutes);

        // Publish with timer_enabled=true and quiz_duration_minutes=15 atomically.
        $this->patch(route('tutor.materials.quiz.publish', $quiz, absolute: false), [
            'title' => 'Kuis Berwaktu',
            'summary' => '15 menit',
            'timer_enabled' => true,
            'quiz_duration_minutes' => 15,
            'questions' => [
                [
                    'type' => 'choice',
                    'prompt' => '1 + 1 = ?',
                    'points' => 5,
                    'choices' => [
                        ['label' => '2', 'is_correct' => true],
                        ['label' => '3', 'is_correct' => false],
                    ],
                ],
            ],
        ])->assertRedirect();
        $quiz->refresh();
        $this->assertSame(15, $quiz->quiz_duration_minutes);
        $this->assertSame(Material::STATUS_PUBLISHED, $quiz->status);

        // Assign to student for today.
        $class = $tutor->tutorClasses()->create(['name' => 'Kelas Timer']);
        $class->students()->attach($student->id);
        $plan = $class->dailyPlans()->create(['tutor_id' => $tutor->id, 'plan_date' => '2026-10-20', 'target_minutes' => 30]);
        $slot = $plan->materials()->create(['material_id' => $quiz->id, 'tutor_id' => $tutor->id, 'type' => Material::TYPE_QUIZ, 'position' => 1]);

        // Student opens quiz -> creates in_progress attempt with started_at and returns remainingSeconds = 900.
        $this->actingAs($student)
            ->get(route('student.quizzes.show', ['material' => $quiz->id, 'assignment' => $slot->id], false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('student/Quiz')
                ->where('quizDurationMinutes', 15)
                ->where('remainingSeconds', 900)
                ->where('attempt', null)
                ->where('dailyRhythmUrl', route('student.daily-rhythm', ['date' => '2026-10-20', 'class_id' => $class->id], false)));

        $attempt = QuizAttempt::query()->sole();
        $this->assertSame(QuizAttempt::STATUS_IN_PROGRESS, $attempt->status);
        $this->assertNotNull($attempt->started_at);
        $this->assertNull($attempt->submitted_at);

        // Travel 5 minutes forward -> remainingSeconds = 600, still only 1 attempt row.
        $this->travel(5)->minutes();
        $this->get(route('student.quizzes.show', ['material' => $quiz->id, 'assignment' => $slot->id], false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('remainingSeconds', 600)
                ->where('attempt', null));
        $this->assertDatabaseCount('quiz_attempts', 1);

        // Submitting reuses the in_progress attempt (no duplicate row) and marks completed.
        $question = $quiz->quizQuestions()->firstOrFail();
        $correctChoice = $question->choices()->where('is_correct', true)->firstOrFail();
        $this->post(route('student.quizzes.submit', $quiz, absolute: false), [
            'daily_plan_material_id' => $slot->id,
            'answers' => [['question_id' => $question->id, 'choice_id' => $correctChoice->id]],
        ])->assertRedirect();

        $this->assertDatabaseCount('quiz_attempts', 1);
        $attempt->refresh();
        $this->assertSame(QuizAttempt::STATUS_COMPLETED, $attempt->status);
        $this->assertNotNull($attempt->submitted_at);
        $this->assertSame('5.00', $attempt->score);

        // After submission, remainingSeconds is null and attempt is populated.
        $this->get(route('student.quizzes.show', ['material' => $quiz->id, 'assignment' => $slot->id], false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('remainingSeconds', null)
                ->where('attempt.status', QuizAttempt::STATUS_COMPLETED)
                ->where('attempt.score', '5.00'));
    }

    public function test_t2_13_tutor_student_progress_filters_by_date_and_includes_prayer_and_material_breakdowns(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);
        $student = $this->userWithRole(User::ROLE_STUDENT, name: 'Budi Santoso');
        $class = $tutor->tutorClasses()->create(['name' => 'Kelas 7A']);
        $class->students()->attach($student->id);

        $artDay1 = $this->publishedMaterial($tutor, Material::TYPE_ARTICLE, 'Artikel Hari 1');
        $vidDay2 = $this->publishedMaterial($tutor, Material::TYPE_VIDEO, 'Video Hari 2');

        $plan1 = $class->dailyPlans()->create(['tutor_id' => $tutor->id, 'plan_date' => '2026-10-01', 'target_minutes' => 45]);
        $slot1 = $plan1->materials()->create(['material_id' => $artDay1->id, 'tutor_id' => $tutor->id, 'type' => Material::TYPE_ARTICLE, 'position' => 1]);

        $plan2 = $class->dailyPlans()->create(['tutor_id' => $tutor->id, 'plan_date' => '2026-10-02', 'target_minutes' => 45]);
        $slot2 = $plan2->materials()->create(['material_id' => $vidDay2->id, 'tutor_id' => $tutor->id, 'type' => Material::TYPE_VIDEO, 'position' => 1]);

        $student->prayerLogs()->create(['prayer_date' => '2026-10-01', 'prayer' => 'subuh', 'completed' => true]);
        $student->prayerLogs()->create(['prayer_date' => '2026-10-01', 'prayer' => 'zuhur', 'completed' => true]);
        $student->materialCompletions()->create(['daily_plan_material_id' => $slot1->id, 'completed_at' => Carbon::parse('2026-10-01 10:00:00', 'Asia/Jakarta')]);

        $session = StudySession::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $student->id,
            'daily_plan_id' => $plan1->id,
            'daily_plan_material_id' => $slot1->id,
            'material_id' => $artDay1->id,
            'started_at' => Carbon::parse('2026-10-01 09:00:00', 'Asia/Jakarta'),
            'last_seen_at' => Carbon::parse('2026-10-01 09:10:00', 'Asia/Jakarta'),
            'ended_at' => Carbon::parse('2026-10-01 09:10:00', 'Asia/Jakarta'),
            'seconds' => 600,
            'last_sequence' => 1,
        ]);
        $session->intervals()->create(['study_date' => '2026-10-01', 'sequence' => 1, 'seconds' => 600]);

        $this->actingAs($tutor);

        $this->get(route('tutor.students.progress', ['date' => '2026-10-01'], false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tutor/StudentProgress')
                ->where('selectedDate', '2026-10-01')
                ->where('students.0.prayersCompleted', 2)
                ->where('students.0.activeMinutes', 10)
                ->has('students.0.prayers', 5)
                ->where('students.0.prayers.0.key', 'subuh')
                ->where('students.0.prayers.0.completed', true)
                ->where('students.0.prayers.2.key', 'asar')
                ->where('students.0.prayers.2.completed', false)
                ->has('students.0.materials', 1)
                ->where('students.0.materials.0.assignment_id', $slot1->id)
                ->where('students.0.materials.0.title', 'Artikel Hari 1')
                ->where('students.0.materials.0.class_name', 'Kelas 7A')
                ->where('students.0.materials.0.completed', true));

        $this->get(route('tutor.students.progress', ['date' => '2026-10-02'], false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedDate', '2026-10-02')
                ->where('students.0.prayersCompleted', 0)
                ->where('students.0.activeMinutes', 0)
                ->where('students.0.materials.0.assignment_id', $slot2->id)
                ->where('students.0.materials.0.title', 'Video Hari 2')
                ->where('students.0.materials.0.completed', false));

        $this->get(route('tutor.students.progress', ['date' => 'invalid-date'], false))
            ->assertSessionHasErrors('date');
    }

    public function test_t2_14_essay_review_lists_quizzes_and_shows_one_record_per_student_with_all_four_statuses(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);
        $otherTutor = $this->userWithRole(User::ROLE_TUTOR);

        $s1 = $this->userWithRole(User::ROLE_STUDENT, name: 'Ani Belum');
        $s2 = $this->userWithRole(User::ROLE_STUDENT, name: 'Budi Sedang');
        $s3 = $this->userWithRole(User::ROLE_STUDENT, name: 'Citra Menunggu');
        $s4 = $this->userWithRole(User::ROLE_STUDENT, name: 'Dodi Dinilai');

        $classA = $tutor->tutorClasses()->create(['name' => 'Kelas A']);
        $classB = $tutor->tutorClasses()->create(['name' => 'Kelas B']);
        // s1 is in BOTH classes to verify deduplication (1 record per student).
        $classA->students()->attach([$s1->id, $s2->id, $s3->id]);
        $classB->students()->attach([$s1->id, $s4->id]);

        $quiz = $this->publishedQuizWithEssay($tutor, 'Kuis Esai Utama');
        $questions = $quiz->quizQuestions()->orderBy('position')->get();
        $choiceQ = $questions[0];
        $essayQ = $questions[1];
        $correctChoice = $choiceQ->choices()->where('is_correct', true)->firstOrFail();

        $planA = $classA->dailyPlans()->create(['tutor_id' => $tutor->id, 'plan_date' => '2026-10-10', 'target_minutes' => 45]);
        $slotA = $planA->materials()->create(['material_id' => $quiz->id, 'tutor_id' => $tutor->id, 'type' => Material::TYPE_QUIZ, 'position' => 1]);
        $planB = $classB->dailyPlans()->create(['tutor_id' => $tutor->id, 'plan_date' => '2026-10-10', 'target_minutes' => 45]);
        $slotB = $planB->materials()->create(['material_id' => $quiz->id, 'tutor_id' => $tutor->id, 'type' => Material::TYPE_QUIZ, 'position' => 1]);

        // s2: in_progress
        $quiz->attempts()->create([
            'student_id' => $s2->id,
            'daily_plan_material_id' => $slotA->id,
            'status' => QuizAttempt::STATUS_IN_PROGRESS,
            'started_at' => now(),
            'submitted_at' => null,
        ]);

        // s3: pending_grading (awaiting_review)
        $attempt3 = $quiz->attempts()->create([
            'student_id' => $s3->id,
            'daily_plan_material_id' => $slotA->id,
            'status' => QuizAttempt::STATUS_AWAITING_REVIEW,
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
        ]);
        $attempt3->answers()->create(['question_id' => $choiceQ->id, 'choice_id' => $correctChoice->id, 'score' => 4]);
        $essayAnswer3 = $attempt3->answers()->create(['question_id' => $essayQ->id, 'response' => 'Jawaban Citra']);

        // s4: graded (completed)
        $attempt4 = $quiz->attempts()->create([
            'student_id' => $s4->id,
            'daily_plan_material_id' => $slotB->id,
            'status' => QuizAttempt::STATUS_COMPLETED,
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(5),
            'score' => 9,
        ]);
        $attempt4->answers()->create(['question_id' => $choiceQ->id, 'choice_id' => $correctChoice->id, 'score' => 4]);
        $attempt4->answers()->create([
            'question_id' => $essayQ->id,
            'response' => 'Jawaban Dodi',
            'score' => 5,
            'reviewer_comment' => 'Sangat bagus',
            'graded_by' => $tutor->id,
            'graded_at' => now(),
        ]);

        // Other tutor cannot inspect this quiz (IDOR check).
        $this->actingAs($otherTutor)
            ->get(route('tutor.essays.index', ['quiz' => $quiz->id], false))
            ->assertForbidden();

        // Tutor listing without ?quiz shows quiz summary counts.
        $this->actingAs($tutor)
            ->get(route('tutor.essays.index', absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tutor/EssayReview')
                ->where('selectedQuiz', null)
                ->has('quizzes', 1)
                ->where('quizzes.0.id', $quiz->id)
                ->where('quizzes.0.total_students', 4)
                ->where('quizzes.0.not_started_count', 1)
                ->where('quizzes.0.in_progress_count', 1)
                ->where('quizzes.0.pending_grading_count', 1)
                ->where('quizzes.0.graded_count', 1));

        // Tutor detail with ?quiz={id} returns 4 unique studentRecords.
        $this->get(route('tutor.essays.index', ['quiz' => $quiz->id], false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedQuiz.id', $quiz->id)
                ->has('studentRecords', 4)
                ->where('studentRecords.0.student_id', $s1->id)
                ->where('studentRecords.0.class_names', ['Kelas A', 'Kelas B'])
                ->where('studentRecords.0.status_key', 'not_started')
                ->where('studentRecords.0.status_label', 'Belum Mengerjakan')
                ->where('studentRecords.1.student_id', $s2->id)
                ->where('studentRecords.1.status_key', 'in_progress')
                ->where('studentRecords.1.status_label', 'Sedang Mengerjakan')
                ->where('studentRecords.1.final_score', null)
                ->where('studentRecords.2.student_id', $s3->id)
                ->where('studentRecords.2.status_key', 'pending_grading')
                ->where('studentRecords.2.status_label', 'Menunggu Penilaian')
                ->where('studentRecords.2.essay_answers.0.id', $essayAnswer3->id)
                ->where('studentRecords.2.essay_answers.0.essay_answer', 'Jawaban Citra')
                ->where('studentRecords.3.student_id', $s4->id)
                ->where('studentRecords.3.status_key', 'graded')
                ->where('studentRecords.3.status_label', 'Dinilai')
                ->where('studentRecords.3.final_score', 9));

        // Grading s3's essay updates status to graded.
        $this->from(route('tutor.essays.index', ['quiz' => $quiz->id], false))
            ->patch(route('tutor.essays.grade', $essayAnswer3, absolute: false), ['score' => 6, 'comment' => 'Mantap'])
            ->assertRedirect(route('tutor.essays.index', ['quiz' => $quiz->id], false));

        $this->get(route('tutor.essays.index', ['quiz' => $quiz->id], false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedQuiz.pending_grading_count', 0)
                ->where('selectedQuiz.graded_count', 2)
                ->where('studentRecords.2.status_key', 'graded')
                ->where('studentRecords.2.final_score', 10));
    }

    private function publishedMaterial(User $owner, string $type, string $title): Material
    {
        return $owner->materials()->create([
            'type' => $type,
            'title' => $title,
            'status' => Material::STATUS_PUBLISHED,
            'published_at' => now(),
            'youtube_video_id' => $type === Material::TYPE_VIDEO ? 'dQw4w9WgXcQ' : null,
            'blocks' => $type === Material::TYPE_ARTICLE ? [['type' => 'paragraph', 'text' => 'Konten']] : null,
        ]);
    }

    private function publishedQuiz(User $owner, string $title): Material
    {
        $quiz = $owner->materials()->create([
            'type' => Material::TYPE_QUIZ,
            'title' => $title,
            'status' => Material::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $q = $quiz->quizQuestions()->create([
            'type' => QuizQuestion::TYPE_CHOICE,
            'prompt' => 'Pilih benar',
            'points' => 5,
            'position' => 0,
        ]);
        $q->choices()->createMany([
            ['label' => 'Benar', 'is_correct' => true, 'position' => 0],
            ['label' => 'Salah', 'is_correct' => false, 'position' => 1],
        ]);

        return $quiz;
    }

    private function publishedQuizWithEssay(User $owner, string $title): Material
    {
        $quiz = $owner->materials()->create([
            'type' => Material::TYPE_QUIZ,
            'title' => $title,
            'status' => Material::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $choiceQ = $quiz->quizQuestions()->create([
            'type' => QuizQuestion::TYPE_CHOICE,
            'prompt' => 'Pilihan ganda',
            'points' => 4,
            'position' => 0,
        ]);
        $choiceQ->choices()->createMany([
            ['label' => 'Benar', 'is_correct' => true, 'position' => 0],
            ['label' => 'Salah', 'is_correct' => false, 'position' => 1],
        ]);
        $quiz->quizQuestions()->create([
            'type' => QuizQuestion::TYPE_ESSAY,
            'prompt' => 'Uraikan pendapatmu',
            'points' => 6,
            'position' => 1,
        ]);

        return $quiz;
    }

    private function userWithRole(string $role, ?string $name = null): User
    {
        $user = User::factory()->create($name ? ['name' => $name] : []);
        $user->forceFill(['role' => $role, 'status' => User::STATUS_ACTIVE])->save();

        return $user;
    }
}
