<script setup lang="ts">
import LatexViewer from '@/components/common/LatexViewer.vue';
import ChoiceAnswer from '@/components/quiz/ChoiceAnswer.vue';
import EssayAnswer from '@/components/quiz/EssayAnswer.vue';
import StudyTimer from '@/components/rhythm/StudyTimer.vue';
import RuangBadge from '@/components/ruang/RuangBadge.vue';
import RuangCard from '@/components/ruang/RuangCard.vue';
import type { StudyTimerContext } from '@/composables/useStudyTimer';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Check, Clock3, Send } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type Question = {
    id: number;
    type: 'choice' | 'essay';
    prompt: string;
    points: number;
    choices: Array<{ id: number; label: string }>;
};
type Attempt = {
    id: number;
    status: 'awaiting_review' | 'completed';
    score: string | null;
    submitted_at: string;
    answers: Array<{ question_id: number; choice_id: number | null; response: string | null; score: string | null; comment: string | null }>;
};

const props = defineProps<{
    material: {
        id: number;
        type: 'quiz';
        title: string;
        summary: string | null;
        published_at: string | null;
        quiz_duration_minutes?: number | null;
    };
    questions: Question[];
    attempt: Attempt | null;
    canSubmit: boolean;
    assignmentId?: number | null;
    planContext?: { classId: number; date: string } | null;
    timerContext?: StudyTimerContext | null;
    quizDurationMinutes?: number | null;
    attemptStartedAt?: string | null;
    remainingSeconds?: number | null;
    dailyRhythmUrl?: string;
}>();
const page = usePage<SharedData & { flash: { status?: string } }>();
const form = useForm({
    daily_plan_material_id: props.assignmentId ?? null,
    answers: props.questions.map((question) => ({
        question_id: question.id,
        choice_id: null as number | null,
        response: '',
    })),
});
const errors = computed(() => form.errors as Record<string, string>);
const totalPoints = computed(() => props.questions.reduce((total, question) => total + question.points, 0));
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Kuis & latihan', href: route('student.quizzes.index') },
    {
        title: props.material.title,
        href: props.assignmentId
            ? route('student.quizzes.show', { material: props.material.id, assignment: props.assignmentId })
            : route('student.quizzes.show', { material: props.material.id }),
    },
];

const confirmingSubmit = ref(false);
const activeQuestionIndex = ref<number | null>(null);

// T2-11: Live server-backed countdown timer
const hasQuizTimer = computed(
    () =>
        !props.attempt &&
        props.canSubmit &&
        Boolean(props.quizDurationMinutes) &&
        props.remainingSeconds !== null &&
        props.remainingSeconds !== undefined,
);
const secondsLeft = ref<number>(Math.max(0, props.remainingSeconds ?? 0));
const isTimerWarning = computed(() => hasQuizTimer.value && secondsLeft.value <= 60);
let countdownInterval: ReturnType<typeof setInterval> | null = null;
let hasAutoSubmitted = false;

function formatCountdown(totalSeconds: number): string {
    const safe = Math.max(0, Math.floor(totalSeconds));
    const hrs = Math.floor(safe / 3600);
    const mins = Math.floor((safe % 3600) / 60);
    const secs = safe % 60;
    if (hrs > 0) {
        return `${String(hrs).padStart(2, '0')}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

const formattedCountdown = computed(() => formatCountdown(secondsLeft.value));

function triggerAutoSubmit(): void {
    if (hasAutoSubmitted || props.attempt || !props.canSubmit || form.processing) return;
    hasAutoSubmitted = true;
    confirmSubmitQuiz();
}

onMounted(() => {
    if (!hasQuizTimer.value) return;
    if (secondsLeft.value <= 0) {
        triggerAutoSubmit();
        return;
    }
    countdownInterval = setInterval(() => {
        if (secondsLeft.value > 0) {
            secondsLeft.value -= 1;
        }
        if (secondsLeft.value <= 0) {
            if (countdownInterval) {
                clearInterval(countdownInterval);
                countdownInterval = null;
            }
            triggerAutoSubmit();
        }
    }, 1000);
});

onBeforeUnmount(() => {
    if (countdownInterval) {
        clearInterval(countdownInterval);
        countdownInterval = null;
    }
});

// T2-12: Daily Rhythm fallback URL
const resolvedDailyRhythmUrl = computed(
    () =>
        props.dailyRhythmUrl ||
        route('student.daily-rhythm', props.planContext ? { class_id: props.planContext.classId, date: props.planContext.date } : {}),
);

function isQuestionAnswered(index: number): boolean {
    const question = props.questions[index];
    const answer = form.answers[index];
    if (!question || !answer) return false;
    return question.type === 'choice' ? answer.choice_id !== null : answer.response.trim().length > 0;
}

const answeredCount = computed(() => props.questions.filter((_, index) => isQuestionAnswered(index)).length);

function jumpToQuestion(index: number): void {
    activeQuestionIndex.value = index;
    const element = document.getElementById(`soal-${index + 1}`);
    if (!element) return;
    element.scrollIntoView({ behavior: 'smooth', block: 'start' });
    element.focus({ preventScroll: true });
}

function requestSubmitQuiz(): void {
    confirmingSubmit.value = true;
}

function cancelSubmitQuiz(): void {
    confirmingSubmit.value = false;
}

function confirmSubmitQuiz(): void {
    form.post(route('student.quizzes.submit', { material: props.material.id }), {
        preserveScroll: true,
        onError: () => {
            confirmingSubmit.value = false;
        },
        onFinish: () => {
            confirmingSubmit.value = false;
        },
    });
}

function answerFor(questionId: number) {
    return props.attempt?.answers.find((answer) => answer.question_id === questionId);
}
</script>

<template>
    <Head :title="material.title" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8">
            <header>
                <Link
                    :href="route('student.quizzes.index')"
                    class="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="size-4" aria-hidden="true" /> Kembali ke daftar kuis
                </Link>
                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <RuangBadge variant="primary">Kuis</RuangBadge>
                    <span class="text-sm text-muted-foreground">{{ questions.length }} soal · {{ totalPoints }} poin</span>
                </div>
                <h1 class="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">{{ material.title }}</h1>
                <div v-if="material.summary" class="mt-2 max-w-3xl text-sm leading-6 text-muted-foreground">
                    <LatexViewer :content="material.summary" />
                </div>
            </header>

            <div
                v-if="hasQuizTimer"
                role="timer"
                :aria-label="`Sisa waktu pengerjaan kuis ${formattedCountdown}`"
                :class="[
                    'sticky top-3 z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 shadow-sm transition-colors',
                    isTimerWarning
                        ? 'border-destructive/60 bg-destructive/10 text-destructive'
                        : 'border-primary/30 bg-card text-foreground',
                ]"
            >
                <div class="flex items-center gap-2.5">
                    <Clock3 class="size-5 shrink-0" aria-hidden="true" />
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide">Sisa waktu pengerjaan</p>
                        <p v-if="isTimerWarning" role="alert" class="text-xs font-medium">
                            Waktu hampir habis! Kuis akan terkirim otomatis saat waktu habis.
                        </p>
                    </div>
                </div>
                <span data-testid="quiz-countdown" class="font-mono text-xl font-bold tabular-nums">
                    {{ formattedCountdown }}
                </span>
            </div>

            <StudyTimer v-if="timerContext" :key="timerContext.assignmentId" :context="timerContext" />

            <div
                v-if="page.props.flash?.status"
                role="status"
                aria-live="polite"
                class="rounded-lg border border-success/30 bg-success-soft px-4 py-3 text-sm text-success"
            >
                {{ page.props.flash.status }}
            </div>

            <RuangCard v-if="attempt" class="space-y-5 border border-[#24EA9B]/40 p-5 sm:p-6">
                <div
                    class="flex flex-col items-center gap-4 rounded-2xl border border-[#24EA9B]/40 bg-[#E6FBF2]/80 p-4 text-center dark:bg-[#064E3B]/30 sm:flex-row sm:text-left"
                >
                    <img
                        src="/brand/damai-karya/graphic-07.png"
                        width="96"
                        height="96"
                        alt="Kuis selesai"
                        aria-hidden="true"
                        class="size-20 shrink-0 select-none drop-shadow-sm"
                    />
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                            <h2 class="text-xl font-bold text-[#0D7A4D] dark:text-[#6EE7B7]">Hebat! Kuis Selesai Dikerjakan!</h2>
                            <RuangBadge :variant="attempt.status === 'completed' ? 'success' : 'muted'">
                                {{ attempt.status === 'completed' ? 'Selesai dinilai' : 'Menunggu penilaian esai' }}
                            </RuangBadge>
                        </div>
                        <p v-if="attempt.status === 'completed'" class="mt-1 font-semibold text-foreground">
                            Nilai kamu: {{ attempt.score }} / {{ totalPoints }} poin
                        </p>
                        <p v-else class="mt-1 text-sm text-muted-foreground">
                            Jawaban tersimpan. Nilai akhir akan tersedia setelah tutor selesai menilai semua esai.
                        </p>
                    </div>
                </div>
                <div v-for="question in questions" :key="question.id" class="rounded-xl border border-border p-4">
                    <div class="font-medium leading-6">
                        <LatexViewer :content="question.prompt" />
                    </div>
                    <div v-if="answerFor(question.id)?.response" class="mt-2 text-sm leading-6 text-muted-foreground">
                        <LatexViewer :content="answerFor(question.id)?.response ?? ''" />
                    </div>
                    <div v-else-if="answerFor(question.id)?.choice_id" class="mt-2 text-sm text-muted-foreground">
                        Jawaban:
                        <LatexViewer
                            :content="question.choices.find((choice) => choice.id === answerFor(question.id)?.choice_id)?.label ?? 'Pilihan tersimpan'"
                            inline
                        />
                    </div>
                    <div v-if="attempt.status === 'completed' && answerFor(question.id)?.score !== null" class="mt-3 text-sm">
                        <span class="font-semibold">{{ answerFor(question.id)?.score }} / {{ question.points }} poin</span>
                        <p v-if="answerFor(question.id)?.comment" class="mt-1 text-muted-foreground">{{ answerFor(question.id)?.comment }}</p>
                    </div>
                </div>
                <Link
                    :href="resolvedDailyRhythmUrl"
                    class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2.5 text-sm font-medium hover:bg-muted"
                >
                    <Check class="size-4" aria-hidden="true" /> Kembali ke Ritme hari ini
                </Link>
            </RuangCard>

            <template v-else>
                <div v-if="errors.attempt" role="alert" class="rounded-lg bg-destructive/10 px-4 py-3 text-sm text-destructive">
                    {{ errors.attempt }}
                </div>
                <div v-if="errors.answers" role="alert" class="rounded-lg bg-destructive/10 px-4 py-3 text-sm text-destructive">
                    {{ errors.answers }}
                </div>
                <RuangCard v-if="questions.length > 0" class="p-4 sm:p-5">
                    <nav aria-label="Navigasi nomor soal" class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-foreground">Navigasi nomor soal</p>
                            <p class="text-xs text-muted-foreground">{{ answeredCount }} dari {{ questions.length }} soal terjawab</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="(question, index) in questions"
                                :key="question.id"
                                type="button"
                                :aria-label="`Soal ${index + 1}, ${isQuestionAnswered(index) ? 'sudah dijawab' : 'belum dijawab'}`"
                                :aria-current="activeQuestionIndex === index ? 'location' : undefined"
                                :class="
                                    isQuestionAnswered(index)
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-foreground hover:bg-muted'
                                "
                                class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                @click="jumpToQuestion(index)"
                            >
                                {{ index + 1 }}
                            </button>
                        </div>
                    </nav>
                </RuangCard>
                <RuangCard
                    v-for="(question, index) in questions"
                    :id="`soal-${index + 1}`"
                    :key="question.id"
                    tabindex="-1"
                    class="scroll-mt-24 space-y-4 p-5 focus:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:p-6"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-semibold">Soal {{ index + 1 }}</h2>
                        <RuangBadge variant="muted"
                            >{{ question.points }} poin · {{ question.type === 'choice' ? 'Pilihan ganda' : 'Esai' }}</RuangBadge
                        >
                    </div>
                    <div class="leading-7">
                        <LatexViewer :content="question.prompt" />
                    </div>
                    <ChoiceAnswer
                        v-if="question.type === 'choice'"
                        v-model="form.answers[index].choice_id"
                        :question-id="question.id"
                        :choices="question.choices"
                        :error="errors[`answers.${index}.choice_id`]"
                    />
                    <EssayAnswer
                        v-else
                        v-model="form.answers[index].response"
                        :question-id="question.id"
                        :error="errors[`answers.${index}.response`]"
                    />
                </RuangCard>
                <RuangCard
                    v-if="canSubmit && confirmingSubmit"
                    role="alertdialog"
                    aria-labelledby="quiz-submit-confirm-title"
                    aria-describedby="quiz-submit-confirm-desc"
                    class="space-y-4 border-primary/40 bg-primary/5 p-5"
                >
                    <div class="space-y-1">
                        <h2 id="quiz-submit-confirm-title" class="text-base font-semibold text-foreground">Konfirmasi pengiriman kuis</h2>
                        <p id="quiz-submit-confirm-desc" class="text-sm leading-6 text-muted-foreground">
                            Kuis hanya dapat dikirim satu kali dan jawaban tidak dapat diubah setelah dikirim. Pastikan seluruh jawaban sudah kamu
                            periksa.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="inline-flex items-center justify-center rounded-lg border border-border bg-background px-4 py-2.5 text-sm font-medium text-foreground hover:bg-muted disabled:opacity-50"
                            @click="cancelSubmitQuiz"
                        >
                            Periksa lagi
                        </button>
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-2 rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                            @click="confirmSubmitQuiz"
                        >
                            <Send class="size-4" aria-hidden="true" /> {{ form.processing ? 'Mengirim…' : 'Ya, kirim sekarang' }}
                        </button>
                    </div>
                </RuangCard>
                <div v-else class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-muted-foreground">Periksa semua jawaban sebelum mengirim. Pengiriman hanya tersedia satu kali.</p>
                    <button
                        v-if="canSubmit"
                        type="button"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-2 rounded-lg bg-primary px-5 py-3 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                        @click="requestSubmitQuiz"
                    >
                        <Send class="size-4" aria-hidden="true" /> {{ form.processing ? 'Mengirim…' : 'Kirim kuis' }}
                    </button>
                    <p v-else role="status" class="text-sm font-medium text-muted-foreground">
                        Kuis ini belum dapat dikirim sebelum tanggal penugasan.
                    </p>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
