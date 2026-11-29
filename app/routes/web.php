<?php

use App\Http\Controllers\Admin\MaterialController as AdminMaterialController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Student\DailyRhythmController;
use App\Http\Controllers\Student\MaterialCompletionController;
use App\Http\Controllers\Student\MaterialController as StudentMaterialController;
use App\Http\Controllers\Student\QuizController as StudentQuizController;
use App\Http\Controllers\Student\StudySessionController;
use App\Http\Controllers\Tutor\DailyPlanController;
use App\Http\Controllers\Tutor\EssayReviewController;
use App\Http\Controllers\Tutor\MaterialController as TutorMaterialController;
use App\Http\Controllers\Tutor\QuizMaterialController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::middleware(['auth', 'account.active', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::patch('users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
        Route::put('users/{user}/access', [UserController::class, 'resetAccess'])->name('users.access.reset');

        Route::get('classes', fn () => Inertia::render('WorkspacePlaceholder', ['title' => 'Kelas']))
            ->name('classes.index');
        Route::get('materials', [AdminMaterialController::class, 'index'])->name('materials.index');
    });

    Route::prefix('tutor')->name('tutor.')->middleware('role:tutor')->group(function () {
        Route::get('daily-plans', [DailyPlanController::class, 'index'])->name('daily-plans.index');
        Route::get('daily-plans/rhythm-preview', [DailyPlanController::class, 'previewRhythm'])->name('daily-plans.rhythm-preview');
        Route::post('classes', [DailyPlanController::class, 'storeClass'])->name('classes.store');
        Route::put('classes/{learningClass}/students', [DailyPlanController::class, 'updateStudents'])->name('classes.students.update');
        Route::post('daily-plans', [DailyPlanController::class, 'store'])->name('daily-plans.store');
        Route::get('materials/article/create', [TutorMaterialController::class, 'createArticle'])
            ->name('materials.article.create');
        Route::post('materials', [TutorMaterialController::class, 'store'])->name('materials.store');
        Route::put('materials/{material}', [TutorMaterialController::class, 'update'])->name('materials.update');
        Route::patch('materials/{material}/publish', [TutorMaterialController::class, 'publish'])->name('materials.publish');
        Route::get('materials/{material}/edit', [TutorMaterialController::class, 'edit'])->name('materials.edit');
        Route::get('materials/{material}', [TutorMaterialController::class, 'show'])->name('materials.show');
        Route::get('materials/video/create', [TutorMaterialController::class, 'createVideo'])
            ->name('materials.video.create');
        Route::post('materials/video', [TutorMaterialController::class, 'storeVideo'])->name('materials.video.store');
        Route::get('materials/{material}/video/edit', [TutorMaterialController::class, 'editVideo'])->name('materials.video.edit');
        Route::put('materials/{material}/video', [TutorMaterialController::class, 'updateVideo'])->name('materials.video.update');
        Route::patch('materials/{material}/video/publish', [TutorMaterialController::class, 'publishVideo'])->name('materials.video.publish');
        Route::get('materials/quiz/create', [QuizMaterialController::class, 'create'])->name('materials.quiz.create');
        Route::post('materials/quiz', [QuizMaterialController::class, 'store'])->name('materials.quiz.store');
        Route::get('materials/{material}/quiz/edit', [QuizMaterialController::class, 'edit'])->name('materials.quiz.edit');
        Route::put('materials/{material}/quiz', [QuizMaterialController::class, 'update'])->name('materials.quiz.update');
        Route::patch('materials/{material}/quiz/publish', [QuizMaterialController::class, 'publish'])->name('materials.quiz.publish');
        Route::get('materials', [TutorMaterialController::class, 'index'])->name('materials.index');
        Route::get('essays', [EssayReviewController::class, 'index'])->name('essays.index');
        Route::patch('essays/{answer}', [EssayReviewController::class, 'grade'])->name('essays.grade');
        Route::get('students/progress', [DashboardController::class, 'studentProgress'])
            ->name('students.progress');
    });

    Route::prefix('student')->name('student.')->middleware('role:student')->group(function () {
        Route::get('daily-rhythm', [DailyRhythmController::class, 'show'])->name('daily-rhythm');
        Route::put('prayer-logs', [DailyRhythmController::class, 'updatePrayer'])->name('prayer-logs.update');
        Route::put('daily-plan-materials/{assignment}/complete', [MaterialCompletionController::class, 'store'])->name('daily-plan-materials.complete');
        Route::get('materials', [StudentMaterialController::class, 'index'])->name('materials.index');
        Route::get('materials/{material}', [StudentMaterialController::class, 'show'])->name('materials.show');
        Route::get('quizzes', [StudentQuizController::class, 'index'])->name('quizzes.index');
        Route::get('quizzes/{material}', [StudentQuizController::class, 'show'])->name('quizzes.show');
        Route::post('quizzes/{material}', [StudentQuizController::class, 'submit'])->name('quizzes.submit');
        Route::post('study-sessions', [StudySessionController::class, 'start'])->name('study-sessions.start');
        Route::post('study-sessions/{session}/heartbeat', [StudySessionController::class, 'heartbeat'])->name('study-sessions.heartbeat');
        Route::post('study-sessions/{session}/stop', [StudySessionController::class, 'stop'])->name('study-sessions.stop');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
Route::get('brand/damai-karya/ornaments/{file}', function (string $file) {
    $filename = basename($file);
    if (! preg_match('/^graphic-[0-9]{2}\.png$/', $filename)) {
        abort(404);
    }
    $path = public_path('ornaments/' . $filename);
    if (file_exists($path)) {
        return response()->file($path);
    }
    abort(404);
})->where('file', 'graphic-[0-9]{2}\.png');
