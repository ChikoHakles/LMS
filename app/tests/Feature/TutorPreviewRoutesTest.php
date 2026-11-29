<?php

namespace Tests\Feature;

use App\Models\DailyPlan;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TutorPreviewRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_tutor_can_preview_own_draft_and_published_quiz_via_materials_show(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);

        $draftQuiz = $this->createQuizWithQuestions($tutor, Material::STATUS_DRAFT, 'Kuis Draf', 15);
        $publishedQuiz = $this->createQuizWithQuestions($tutor, Material::STATUS_PUBLISHED, 'Kuis Terbit', 30);

        $this->actingAs($tutor)
            ->get(route('tutor.materials.show', $draftQuiz, absolute: false))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('materials/Show', false)
                ->where('canEdit', true)
                ->where('material.id', $draftQuiz->id)
                ->where('material.type', Material::TYPE_QUIZ)
                ->where('material.title', 'Kuis Draf')
                ->where('material.status', Material::STATUS_DRAFT)
                ->where('material.quiz_duration_minutes', 15)
                ->has('material.questions', 2)
                ->where('material.questions.0.position', 0)
                ->where('material.questions.0.type', QuizQuestion::TYPE_CHOICE)
                ->where('material.questions.0.prompt', 'Soal pilihan pertama')
                ->where('material.questions.0.points', 2.5)
                ->has('material.questions.0.choices', 2)
                ->where('material.questions.0.choices.0.label', 'Pilihan A')
                ->where('material.questions.0.choices.0.is_correct', false)
                ->where('material.questions.0.choices.1.label', 'Pilihan B')
                ->where('material.questions.0.choices.1.is_correct', true)
                ->where('material.questions.1.position', 1)
                ->where('material.questions.1.type', QuizQuestion::TYPE_ESSAY)
                ->where('material.questions.1.prompt', 'Soal esai kedua')
                ->has('material.questions.1.choices', 0));

        $this->actingAs($tutor)
            ->get(route('tutor.materials.show', $publishedQuiz, absolute: false))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('materials/Show', false)
                ->where('canEdit', true)
                ->where('material.id', $publishedQuiz->id)
                ->where('material.type', Material::TYPE_QUIZ)
                ->where('material.status', Material::STATUS_PUBLISHED)
                ->where('material.quiz_duration_minutes', 30)
                ->has('material.questions', 2));
    }

    public function test_other_tutor_and_student_cannot_preview_quiz_via_tutor_materials_show(): void
    {
        $owner = $this->userWithRole(User::ROLE_TUTOR);
        $otherTutor = $this->userWithRole(User::ROLE_TUTOR);
        $student = $this->userWithRole(User::ROLE_STUDENT);

        $quiz = $this->createQuizWithQuestions($owner, Material::STATUS_PUBLISHED, 'Kuis Milik Owner', 20);

        $this->actingAs($otherTutor)
            ->get(route('tutor.materials.show', $quiz, absolute: false))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('tutor.materials.show', $quiz, absolute: false))
            ->assertForbidden();
    }

    public function test_tutor_can_open_daily_rhythm_preview_with_and_without_filters(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);
        $classA = $this->createClass($tutor, 'Kelas Alpha');
        $classB = $this->createClass($tutor, 'Kelas Beta');

        $article = $this->createPublishedMaterial($tutor, Material::TYPE_ARTICLE, 'Artikel Pagi');
        $video = $this->createPublishedMaterial($tutor, Material::TYPE_VIDEO, 'Video Siang');
        $quiz = $this->createQuizWithQuestions($tutor, Material::STATUS_PUBLISHED, 'Kuis Sore', 25);

        $date = '2026-10-15';
        $plan = new DailyPlan([
            'tutor_id' => $tutor->id,
            'plan_date' => $date,
            'target_minutes' => 60,
        ]);
        $plan->learningClass()->associate($classB);
        $plan->save();

        $slot1 = $plan->materials()->create([
            'material_id' => $article->id,
            'tutor_id' => $tutor->id,
            'type' => Material::TYPE_ARTICLE,
            'position' => 1,
        ]);
        $slot2 = $plan->materials()->create([
            'material_id' => $video->id,
            'tutor_id' => $tutor->id,
            'type' => Material::TYPE_VIDEO,
            'position' => 2,
        ]);
        $slot3 = $plan->materials()->create([
            'material_id' => $quiz->id,
            'tutor_id' => $tutor->id,
            'type' => Material::TYPE_QUIZ,
            'position' => 3,
        ]);

        // Without params: defaults to first class alphabetically (Kelas Alpha) and today in Asia/Jakarta.
        $this->actingAs($tutor)
            ->get(route('tutor.daily-plans.rhythm-preview', absolute: false))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('student/DailyRhythm', false)
                ->where('previewMode', true)
                ->where('selectedClassId', $classA->id)
                ->has('classes', 2)
                ->has('prayers', 5)
                ->where('prayers.0.id', 'subuh')
                ->where('prayers.0.label', 'Subuh')
                ->where('prayers.0.completed', false)
                ->where('prayers.4.id', 'isya')
                ->where('prayers.4.label', 'Isya')
                ->where('prayers.4.completed', false)
                ->where('summary.completed', 0)
                ->where('summary.total', 5)
                ->where('summary.prayersCompleted', 0)
                ->where('summary.materialsCompleted', 0)
                ->where('summary.materialsTotal', 0)
                ->where('plan', null));

        // With class_id and date params: loads Kelas Beta plan with tutor material preview links.
        $this->actingAs($tutor)
            ->get(route('tutor.daily-plans.rhythm-preview', ['class_id' => $classB->id, 'date' => $date], absolute: false))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('student/DailyRhythm', false)
                ->where('previewMode', true)
                ->where('date', $date)
                ->where('selectedClassId', $classB->id)
                ->where('summary.completed', 0)
                ->where('summary.total', 8)
                ->where('summary.prayersCompleted', 0)
                ->where('summary.materialsCompleted', 0)
                ->where('summary.materialsTotal', 3)
                ->where('plan.id', $plan->id)
                ->where('plan.className', 'Kelas Beta')
                ->where('plan.targetMinutes', 60)
                ->where('plan.activeMinutes', 0)
                ->has('plan.materials', 3)
                ->where('plan.materials.0.id', $slot1->id)
                ->where('plan.materials.0.materialId', $article->id)
                ->where('plan.materials.0.completed', false)
                ->where('plan.materials.0.href', route('tutor.materials.show', ['material' => $article->id], false))
                ->where('plan.materials.1.id', $slot2->id)
                ->where('plan.materials.1.materialId', $video->id)
                ->where('plan.materials.1.href', route('tutor.materials.show', ['material' => $video->id], false))
                ->where('plan.materials.2.id', $slot3->id)
                ->where('plan.materials.2.materialId', $quiz->id)
                ->where('plan.materials.2.href', route('tutor.materials.show', ['material' => $quiz->id], false)));
    }

    public function test_tutor_gets_404_when_previewing_another_tutors_class_rhythm(): void
    {
        $owner = $this->userWithRole(User::ROLE_TUTOR);
        $otherTutor = $this->userWithRole(User::ROLE_TUTOR);
        $ownersClass = $this->createClass($owner, 'Kelas Owner');

        $this->actingAs($otherTutor)
            ->get(route('tutor.daily-plans.rhythm-preview', ['class_id' => $ownersClass->id], absolute: false))
            ->assertNotFound();
    }

    public function test_student_gets_403_on_tutor_daily_rhythm_preview(): void
    {
        $student = $this->userWithRole(User::ROLE_STUDENT);

        $this->actingAs($student)
            ->get(route('tutor.daily-plans.rhythm-preview', absolute: false))
            ->assertForbidden();
    }

    public function test_tutor_still_gets_403_on_student_daily_rhythm(): void
    {
        $tutor = $this->userWithRole(User::ROLE_TUTOR);

        $this->actingAs($tutor)
            ->get(route('student.daily-rhythm', absolute: false))
            ->assertForbidden();
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function createClass(User $tutor, string $name): LearningClass
    {
        $class = new LearningClass(['name' => $name]);
        $class->tutor()->associate($tutor);
        $class->save();

        return $class;
    }

    private function createPublishedMaterial(User $tutor, string $type, string $title): Material
    {
        return $tutor->materials()->create([
            'type' => $type,
            'title' => $title,
            'summary' => 'Ringkasan '.$title,
            'status' => Material::STATUS_PUBLISHED,
            'published_at' => now(),
            'blocks' => $type === Material::TYPE_ARTICLE ? [['type' => 'paragraph', 'text' => 'Isi artikel']] : null,
            'youtube_video_id' => $type === Material::TYPE_VIDEO ? 'dQw4w9WgXcQ' : null,
        ]);
    }

    private function createQuizWithQuestions(User $tutor, string $status, string $title, int $durationMinutes): Material
    {
        $quiz = $tutor->materials()->create([
            'type' => Material::TYPE_QUIZ,
            'title' => $title,
            'summary' => 'Ringkasan '.$title,
            'status' => $status,
            'published_at' => $status === Material::STATUS_PUBLISHED ? now() : null,
            'quiz_duration_minutes' => $durationMinutes,
        ]);

        // Create in reverse position order to verify ordering by position.
        $quiz->quizQuestions()->create([
            'type' => QuizQuestion::TYPE_ESSAY,
            'prompt' => 'Soal esai kedua',
            'points' => 5,
            'position' => 1,
        ]);

        $choiceQuestion = $quiz->quizQuestions()->create([
            'type' => QuizQuestion::TYPE_CHOICE,
            'prompt' => 'Soal pilihan pertama',
            'points' => 2.5,
            'position' => 0,
        ]);

        $choiceQuestion->choices()->create([
            'label' => 'Pilihan B',
            'is_correct' => true,
            'position' => 1,
        ]);
        $choiceQuestion->choices()->create([
            'label' => 'Pilihan A',
            'is_correct' => false,
            'position' => 0,
        ]);

        return $quiz;
    }
}
