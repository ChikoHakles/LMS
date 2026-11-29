<script setup lang="ts">
import LatexViewer from '@/components/common/LatexViewer.vue';
import RuangBadge from '@/components/ruang/RuangBadge.vue';
import RuangCard from '@/components/ruang/RuangCard.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Check, ChevronRight, ClipboardCheck, Send, X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';

type QuizSummary = {
    id: number;
    title: string;
    summary: string | null;
    quiz_duration_minutes: number | null;
    max_score: number;
    has_essay_questions: boolean;
    total_students: number;
    not_started_count: number;
    in_progress_count: number;
    pending_grading_count: number;
    graded_count: number;
};

type EssayAnswerRecord = {
    id: number;
    question_id: number;
    position: number;
    prompt: string;
    max_points: number;
    essay_answer: string | null;
    awarded_points: number | null;
    feedback: string | null;
    graded_at: string | null;
};

type StudentRecord = {
    student_id: number;
    student_name: string;
    student_email: string;
    class_names: string[];
    status_key: 'not_started' | 'in_progress' | 'pending_grading' | 'graded';
    status_label: 'Belum Mengerjakan' | 'Sedang Mengerjakan' | 'Menunggu Penilaian' | 'Dinilai';
    final_score: number | null;
    max_score: number;
    attempt_id: number | null;
    submitted_at: string | null;
    essay_answers: EssayAnswerRecord[];
};

withDefaults(
    defineProps<{
        quizzes?: QuizSummary[];
        selectedQuiz?: QuizSummary | null;
        studentRecords?: StudentRecord[];
        pendingAnswers?: Array<unknown>;
    }>(),
    {
        quizzes: () => [],
        selectedQuiz: null,
        studentRecords: () => [],
        pendingAnswers: () => [],
    },
);

const page = usePage<SharedData & { flash: { status?: string } }>();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pustaka materi', href: route('tutor.materials.index') },
    { title: 'Penilaian esai', href: route('tutor.essays.index') },
];

const activeStudent = ref<StudentRecord | null>(null);
const gradingState = reactive<Record<number, { score: number; comment: string; processing: boolean; error: string }>>({});

function openQuiz(quizId: number): void {
    router.get(route('tutor.essays.index'), { quiz: quizId }, { preserveScroll: true });
}

function backToQuizzes(): void {
    router.get(route('tutor.essays.index'), {}, { preserveScroll: true });
}

function openStudentModal(record: StudentRecord): void {
    activeStudent.value = record;
    for (const ans of record.essay_answers) {
        gradingState[ans.id] = {
            score: ans.awarded_points ?? 0,
            comment: ans.feedback ?? '',
            processing: false,
            error: '',
        };
    }
}

function closeStudentModal(): void {
    activeStudent.value = null;
}

function submitEssayGrade(answer: EssayAnswerRecord): void {
    const state = gradingState[answer.id];
    if (!state) return;
    state.processing = true;
    state.error = '';

    router.patch(
        route('tutor.essays.grade', answer.id),
        {
            score: state.score,
            comment: state.comment || null,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                state.error = (errors as Record<string, string>).score || (errors as Record<string, string>).comment || 'Gagal menyimpan penilaian.';
            },
            onSuccess: () => {
                // Close modal so refreshed studentRecords reflect updated status & score cleanly
                activeStudent.value = null;
            },
            onFinish: () => {
                state.processing = false;
            },
        },
    );
}

function statusBadgeVariant(statusKey: StudentRecord['status_key']): 'success' | 'primary' | 'muted' {
    if (statusKey === 'graded') return 'success';
    if (statusKey === 'pending_grading' || statusKey === 'in_progress') return 'primary';
    return 'muted';
}

function handleEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape' && activeStudent.value) {
        closeStudentModal();
    }
}

onMounted(() => window.addEventListener('keydown', handleEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', handleEscape));
</script>

<template>
    <Head title="Penilaian esai" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
            <header>
                <button
                    v-if="selectedQuiz"
                    type="button"
                    class="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                    @click="backToQuizzes"
                >
                    <ArrowLeft class="size-4" aria-hidden="true" /> Semua kuis
                </button>
                <Link
                    v-else
                    :href="route('tutor.materials.index')"
                    class="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="size-4" aria-hidden="true" /> Kembali ke pustaka
                </Link>
                <p class="mt-5 text-sm font-semibold uppercase tracking-[0.16em] text-primary">Penilaian kuis</p>
                <h1 class="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">
                    {{ selectedQuiz ? selectedQuiz.title : 'Daftar kuis & penilaian' }}
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    {{
                        selectedQuiz
                            ? 'Pantau status pengerjaan setiap murid dan nilai jawaban esai secara langsung.'
                            : 'Pilih kuis untuk melihat progres pengerjaan dan nilai setiap murid.'
                    }}
                </p>
            </header>

            <div
                v-if="page.props.flash?.status"
                role="status"
                aria-live="polite"
                class="rounded-lg border border-success/30 bg-success-soft px-4 py-3 text-sm text-success"
            >
                {{ page.props.flash.status }}
            </div>

            <!-- View 2: Selected Quiz -> Per-Student Progress Table -->
            <template v-if="selectedQuiz">
                <RuangCard class="flex flex-wrap items-center justify-between gap-4 p-5">
                    <div class="space-y-1">
                        <p class="text-sm font-semibold text-foreground">Ringkasan kuis · Skor maksimal {{ selectedQuiz.max_score }}</p>
                        <div v-if="selectedQuiz.summary" class="text-xs text-muted-foreground">
                            <LatexViewer :content="selectedQuiz.summary" inline />
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <RuangBadge variant="muted">Belum: {{ selectedQuiz.not_started_count }}</RuangBadge>
                        <RuangBadge variant="primary">Mengerjakan: {{ selectedQuiz.in_progress_count }}</RuangBadge>
                        <RuangBadge variant="primary">Menunggu nilai: {{ selectedQuiz.pending_grading_count }}</RuangBadge>
                        <RuangBadge variant="success">Dinilai: {{ selectedQuiz.graded_count }}</RuangBadge>
                    </div>
                </RuangCard>

                <RuangCard v-if="!studentRecords.length" class="px-5 py-12 text-center">
                    <ClipboardCheck class="mx-auto size-9 text-muted-foreground" aria-hidden="true" />
                    <h2 class="mt-3 font-semibold">Belum ada murid terdaftar pada kuis ini</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Tugaskan kuis ini ke kelas melalui Tasklist harian agar murid muncul di sini.</p>
                </RuangCard>

                <RuangCard v-else class="overflow-hidden p-0">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[44rem] text-left text-sm">
                            <thead class="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th class="px-5 py-3 font-medium">Murid</th>
                                    <th class="px-5 py-3 font-medium">Kelas</th>
                                    <th class="px-5 py-3 font-medium">Status</th>
                                    <th class="px-5 py-3 font-medium">Nilai</th>
                                    <th class="px-5 py-3 text-right font-medium">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr v-for="record in studentRecords" :key="record.student_id" class="hover:bg-muted/30">
                                    <td class="px-5 py-4">
                                        <p class="font-medium text-foreground">{{ record.student_name }}</p>
                                        <p class="text-xs text-muted-foreground">{{ record.student_email }}</p>
                                    </td>
                                    <td class="px-5 py-4 text-muted-foreground">
                                        {{ record.class_names.length ? record.class_names.join(', ') : '—' }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <RuangBadge :variant="statusBadgeVariant(record.status_key)">
                                            {{ record.status_label }}
                                        </RuangBadge>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 font-semibold text-foreground">
                                        <template v-if="record.final_score !== null">
                                            {{ record.final_score }} / {{ record.max_score }}
                                        </template>
                                        <span v-else class="text-muted-foreground">—</span>
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        <button
                                            v-if="record.essay_answers.length > 0"
                                            type="button"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted"
                                            @click="openStudentModal(record)"
                                        >
                                            {{ record.status_key === 'pending_grading' ? 'Nilai Esai' : 'Lihat Jawaban' }}
                                        </button>
                                        <span v-else class="text-xs text-muted-foreground">—</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </RuangCard>
            </template>

            <!-- View 1: All Published Quizzes Listing -->
            <template v-else>
                <div v-if="quizzes.length" class="grid gap-4 md:grid-cols-2">
                    <button
                        v-for="quiz in quizzes"
                        :key="quiz.id"
                        type="button"
                        class="group text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        @click="openQuiz(quiz.id)"
                    >
                        <RuangCard class="flex h-full flex-col justify-between gap-4 p-5 transition-colors group-hover:border-primary/60">
                            <div>
                                <div class="flex items-start justify-between gap-3">
                                    <h2 class="text-lg font-semibold text-foreground group-hover:text-primary">{{ quiz.title }}</h2>
                                    <ChevronRight class="size-5 shrink-0 text-muted-foreground group-hover:text-primary" aria-hidden="true" />
                                </div>
                                <p v-if="quiz.summary" class="mt-1.5 line-clamp-2 text-sm text-muted-foreground">{{ quiz.summary }}</p>
                                <p class="mt-2 text-xs text-muted-foreground">
                                    Total {{ quiz.total_students }} murid · Skor maks {{ quiz.max_score }}
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-1.5 pt-2">
                                <RuangBadge variant="muted">Belum: {{ quiz.not_started_count }}</RuangBadge>
                                <RuangBadge v-if="quiz.in_progress_count > 0" variant="primary">
                                    Mengerjakan: {{ quiz.in_progress_count }}
                                </RuangBadge>
                                <RuangBadge :variant="quiz.pending_grading_count > 0 ? 'primary' : 'muted'">
                                    Menunggu: {{ quiz.pending_grading_count }}
                                </RuangBadge>
                                <RuangBadge variant="success">Dinilai: {{ quiz.graded_count }}</RuangBadge>
                            </div>
                        </RuangCard>
                    </button>
                </div>
                <RuangCard v-else class="px-5 py-12 text-center">
                    <ClipboardCheck class="mx-auto size-9 text-success" aria-hidden="true" />
                    <h2 class="mt-3 font-semibold">Belum ada kuis terbit</h2>
                    <p class="mt-1 text-sm leading-6 text-muted-foreground">Terbitkan kuis di pustaka materi untuk memantau progres dan penilaian murid.</p>
                </RuangCard>
            </template>
        </div>

        <!-- Inline Grading Modal for Student's Essay Answers -->
        <Teleport to="body">
            <div
                v-if="activeStudent"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
                @click.self="closeStudentModal"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="student-essay-modal-title"
                    class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-xl"
                >
                    <header class="flex items-start justify-between gap-3 border-b border-border px-6 py-4">
                        <div>
                            <h2 id="student-essay-modal-title" class="text-lg font-bold text-foreground">
                                Jawaban Esai · {{ activeStudent.student_name }}
                            </h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ activeStudent.student_email }} · {{ activeStudent.status_label }}
                            </p>
                        </div>
                        <button
                            type="button"
                            aria-label="Tutup panel penilaian"
                            class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                            @click="closeStudentModal"
                        >
                            <X class="size-5" aria-hidden="true" />
                        </button>
                    </header>

                    <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                        <div
                            v-for="ans in activeStudent.essay_answers"
                            :key="ans.id"
                            class="space-y-4 rounded-xl border border-border bg-background p-4"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                    Soal {{ ans.position }} · Maks {{ ans.max_points }} poin
                                </span>
                                <RuangBadge :variant="ans.graded_at ? 'success' : 'primary'">
                                    {{ ans.graded_at ? `Dinilai (${ans.awarded_points} poin)` : 'Menunggu penilaian' }}
                                </RuangBadge>
                            </div>
                            <div class="text-sm font-semibold text-foreground">
                                <LatexViewer :content="ans.prompt" />
                            </div>
                            <div class="rounded-lg border border-border bg-card p-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Jawaban siswa</p>
                                <div class="mt-1.5 text-sm leading-6 text-foreground">
                                    <LatexViewer :content="ans.essay_answer || '—'" />
                                </div>
                            </div>

                            <form
                                v-if="gradingState[ans.id]"
                                class="grid gap-3 sm:grid-cols-[8rem_minmax(0,1fr)]"
                                @submit.prevent="submitEssayGrade(ans)"
                            >
                                <div>
                                    <label :for="`grade-score-${ans.id}`" class="text-xs font-semibold text-foreground">Nilai</label>
                                    <input
                                        :id="`grade-score-${ans.id}`"
                                        v-model.number="gradingState[ans.id].score"
                                        type="number"
                                        min="0"
                                        :max="ans.max_points"
                                        step="0.01"
                                        required
                                        class="mt-1 w-full rounded-lg border-input bg-background text-sm focus:ring-ring"
                                    />
                                </div>
                                <div>
                                    <label :for="`grade-comment-${ans.id}`" class="text-xs font-semibold text-foreground">Komentar (opsional)</label>
                                    <input
                                        :id="`grade-comment-${ans.id}`"
                                        v-model="gradingState[ans.id].comment"
                                        type="text"
                                        placeholder="Catatan untuk siswa..."
                                        class="mt-1 w-full rounded-lg border-input bg-background text-sm focus:ring-ring"
                                    />
                                </div>
                                <p v-if="gradingState[ans.id].error" role="alert" class="text-xs text-destructive sm:col-span-2">
                                    {{ gradingState[ans.id].error }}
                                </p>
                                <div class="sm:col-span-2">
                                    <button
                                        type="submit"
                                        :disabled="gradingState[ans.id].processing"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                                    >
                                        <Check v-if="!gradingState[ans.id].processing" class="size-3.5" aria-hidden="true" />
                                        <Send v-else class="size-3.5" aria-hidden="true" />
                                        {{ gradingState[ans.id].processing ? 'Menyimpan…' : 'Simpan penilaian' }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
