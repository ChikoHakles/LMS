<script setup lang="ts">
import ConfirmBackDialog from '@/components/common/ConfirmBackDialog.vue';
import LatexEditor from '@/components/common/LatexEditor.vue';
import LatexViewer from '@/components/common/LatexViewer.vue';
import QuestionEditor from '@/components/quiz/QuestionEditor.vue';
import RuangBadge from '@/components/ruang/RuangBadge.vue';
import RuangCard from '@/components/ruang/RuangCard.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SharedData } from '@/types';
import type { QuizMaterialDraft, QuizQuestionDraft } from '@/types/quiz';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowLeft, ArrowUp, Clock3, Eye, Plus, Save, Send, Trash2, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{ material: QuizMaterialDraft | null }>();
const page = usePage<SharedData & { flash: { status?: string } }>();
const cloneQuestions = (questions: QuizQuestionDraft[] | undefined): QuizQuestionDraft[] =>
    questions ? (JSON.parse(JSON.stringify(questions)) as QuizQuestionDraft[]) : [];

function formatMinutesToHHMM(minutes: number | null | undefined): string {
    if (!minutes || minutes <= 0) return '00:30';
    const hrs = Math.floor(minutes / 60);
    const mins = minutes % 60;
    return `${String(hrs).padStart(2, '0')}:${String(mins).padStart(2, '0')}`;
}

function parseHHMMToMinutes(value: string): number | null {
    const trimmed = value.trim();
    const match = trimmed.match(/^(\d{1,2}):(\d{2})$/);
    if (!match) return null;
    const hours = Number(match[1]);
    const minutes = Number(match[2]);
    if (minutes > 59 || hours > 24 || (hours === 24 && minutes > 0)) return null;
    const total = hours * 60 + minutes;
    return total >= 1 && total <= 1440 ? total : null;
}

const timerEnabled = ref(Boolean(props.material?.quiz_duration_minutes && props.material.quiz_duration_minutes > 0));
const timerInput = ref(formatMinutesToHHMM(props.material?.quiz_duration_minutes));
const timerError = ref('');

const form = useForm({
    title: props.material?.title ?? '',
    summary: props.material?.summary ?? '',
    timer_enabled: timerEnabled.value,
    quiz_duration_minutes: props.material?.quiz_duration_minutes ?? null as number | null,
    questions: cloneQuestions(props.material?.questions),
});

const errors = computed(() => form.errors as Record<string, string>);
const isPublishing = ref(false);
const showBackConfirm = ref(false);
const showPreviewModal = ref(false);
const previewTotalPoints = computed(() => form.questions.reduce((total, q) => total + (Number(q.points) || 0), 0));
const previewDurationMinutes = computed(() => (timerEnabled.value ? parseHHMMToMinutes(timerInput.value) : null));

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pustaka materi', href: route('tutor.materials.index') },
    { title: props.material ? 'Edit kuis' : 'Buat Materi: Kuis', href: page.url },
];

function syncTimerFields(): boolean {
    timerError.value = '';
    form.timer_enabled = timerEnabled.value;
    if (!timerEnabled.value) {
        form.quiz_duration_minutes = null;
        return true;
    }
    const parsed = parseHHMMToMinutes(timerInput.value);
    if (parsed === null) {
        timerError.value = 'Gunakan format HH:mm yang valid (minimal 00:01, maksimal 24:00).';
        return false;
    }
    form.quiz_duration_minutes = parsed;
    return true;
}

function newQuestion(): QuizQuestionDraft {
    return {
        type: 'choice',
        prompt: '',
        points: 1,
        choices: [
            { label: '', is_correct: true },
            { label: '', is_correct: false },
        ],
    };
}

function addQuestion(): void {
    if (form.questions.length >= 50) return;
    form.questions.push(newQuestion());
    form.clearErrors();
}

function removeQuestion(index: number): void {
    form.questions.splice(index, 1);
    form.clearErrors();
}

function moveQuestion(index: number, offset: -1 | 1): void {
    const nextIndex = index + offset;
    if (nextIndex < 0 || nextIndex >= form.questions.length) return;
    const [question] = form.questions.splice(index, 1);
    form.questions.splice(nextIndex, 0, question);
    form.clearErrors();
}

function saveDraft(): void {
    if (!syncTimerFields()) return;
    const options = {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
    };
    if (props.material) {
        form.put(route('tutor.materials.quiz.update', props.material.id), options);
    } else {
        form.post(route('tutor.materials.quiz.store'), options);
    }
}

function publishQuiz(): void {
    if (!syncTimerFields()) return;
    if (!props.material) {
        saveDraft();
        return;
    }

    isPublishing.value = true;
    router.patch(
        route('tutor.materials.quiz.publish', props.material.id),
        {
            title: form.title,
            summary: form.summary,
            timer_enabled: form.timer_enabled,
            quiz_duration_minutes: form.quiz_duration_minutes,
            questions: form.questions,
        },
        {
            preserveScroll: true,
            onError: (serverErrors) => Object.assign(form.errors, serverErrors),
            onFinish: () => {
                isPublishing.value = false;
            },
        },
    );
}

function confirmBackToLibrary(): void {
    showBackConfirm.value = false;
    router.visit(route('tutor.materials.index'));
}

function handlePreviewEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape' && showPreviewModal.value) {
        showPreviewModal.value = false;
    }
}

onMounted(() => window.addEventListener('keydown', handlePreviewEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', handlePreviewEscape));
</script>

<template>
    <Head :title="material ? 'Edit kuis' : 'Buat Materi: Kuis'" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <button
                        type="button"
                        class="mb-4 inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                        @click="showBackConfirm = true"
                    >
                        <ArrowLeft class="size-4" aria-hidden="true" /> Kembali ke pustaka
                    </button>
                    <p class="text-sm font-semibold uppercase tracking-[0.16em] text-primary">Penyusun kuis</p>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">{{ material ? 'Edit kuis' : 'Buat Materi: Kuis' }}</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground">
                        Campur soal pilihan ganda dan esai. Kunci hanya terlihat oleh tutor dan digunakan server saat menilai.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-4 py-2.5 text-sm font-semibold text-foreground hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        @click="showPreviewModal = true"
                    >
                        <Eye class="size-4" aria-hidden="true" /> Pratinjau Soal
                    </button>
                    <button
                        type="button"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-2 rounded-lg bg-secondary px-4 py-2.5 text-sm font-semibold text-secondary-foreground disabled:opacity-50"
                        @click="saveDraft"
                    >
                        <Save class="size-4" aria-hidden="true" /> Simpan draf
                    </button>
                    <button
                        v-if="material"
                        type="button"
                        :disabled="isPublishing || form.processing"
                        class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                        @click="publishQuiz"
                    >
                        <Send class="size-4" aria-hidden="true" /> Terbitkan
                    </button>
                </div>
            </header>

            <div
                v-if="page.props.flash?.status"
                role="status"
                aria-live="polite"
                class="rounded-lg border border-success/30 bg-success-soft px-4 py-3 text-sm text-success"
            >
                {{ page.props.flash.status }}
            </div>
            <div v-if="material" class="flex flex-wrap items-center gap-3">
                <RuangBadge :variant="material.status === 'published' ? 'success' : 'muted'">
                    {{ material.status === 'published' ? 'Terbit' : 'Draf' }}
                </RuangBadge>
                <span v-if="material.status === 'published'" class="text-sm text-muted-foreground">
                    Simpan perubahan untuk mengembalikan kuis ke status draf.
                </span>
            </div>

            <RuangCard class="space-y-5 p-5 sm:p-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="quiz-title" class="text-sm font-semibold">Judul kuis</label>
                        <input
                            id="quiz-title"
                            v-model="form.title"
                            maxlength="255"
                            required
                            :aria-invalid="Boolean(errors.title)"
                            class="mt-2 w-full rounded-lg border-input bg-background text-base focus:ring-ring"
                            placeholder="Contoh: Latihan pecahan"
                        />
                        <p v-if="errors.title" class="mt-1 text-sm text-destructive">{{ errors.title }}</p>
                    </div>
                    <div>
                        <label for="quiz-summary" class="mb-2 block text-sm font-semibold">Ringkasan</label>
                        <LatexEditor
                            id="quiz-summary"
                            v-model="form.summary"
                            mode="full"
                            :min-rows="2"
                            placeholder="Petunjuk singkat untuk siswa"
                            :error="errors.summary"
                        />
                    </div>
                </div>

                <!-- Quiz Timer Setting (T2-11) -->
                <div class="border-t border-border pt-4">
                    <div class="flex flex-wrap items-center gap-4">
                        <label for="quiz-timer-enabled" class="inline-flex cursor-pointer items-center gap-2.5 text-sm font-semibold text-foreground">
                            <input
                                id="quiz-timer-enabled"
                                v-model="timerEnabled"
                                type="checkbox"
                                class="size-4 rounded border-input text-primary focus:ring-ring"
                                @change="timerError = ''"
                            />
                            <span>Tetapkan Timer</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <label for="quiz-timer-duration" class="sr-only">Durasi kuis (HH:mm)</label>
                            <input
                                id="quiz-timer-duration"
                                v-model="timerInput"
                                type="text"
                                inputmode="numeric"
                                placeholder="00:30"
                                :disabled="!timerEnabled"
                                :aria-invalid="Boolean(timerError || errors.quiz_duration_minutes)"
                                class="w-28 rounded-lg border-input bg-background px-3 py-1.5 font-mono text-sm focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50"
                            />
                            <span class="text-xs text-muted-foreground">Format HH:mm (contoh: 00:30 untuk 30 menit)</span>
                        </div>
                    </div>
                    <p v-if="timerError || errors.quiz_duration_minutes" role="alert" class="mt-2 text-sm text-destructive">
                        {{ timerError || errors.quiz_duration_minutes }}
                    </p>
                </div>

                <p v-if="errors.questions" role="alert" class="rounded-lg bg-destructive/10 px-4 py-3 text-sm text-destructive">
                    {{ errors.questions }}
                </p>
            </RuangCard>

            <section aria-labelledby="questions-heading" class="space-y-4">
                <div>
                    <h2 id="questions-heading" class="text-lg font-semibold">Susunan soal</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Urutan di sini menjadi urutan pengerjaan siswa.</p>
                </div>

                <div v-if="!form.questions.length" class="rounded-xl border border-dashed border-border bg-card px-5 py-10 text-center">
                    <p class="font-medium">Belum ada soal</p>
                    <p class="mt-1 text-sm text-muted-foreground">Tambahkan soal pilihan atau esai untuk mulai menyusun kuis.</p>
                </div>

                <RuangCard v-for="(question, index) in form.questions" :key="question.id ?? index" class="p-5 sm:p-6">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <RuangBadge variant="primary">Soal {{ index + 1 }} · {{ question.type === 'choice' ? 'Pilihan ganda' : 'Esai' }}</RuangBadge>
                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                :disabled="index === 0"
                                :aria-label="`Pindahkan soal ${index + 1} ke atas`"
                                class="rounded-md p-2 text-muted-foreground hover:bg-muted disabled:opacity-40"
                                @click="moveQuestion(index, -1)"
                            >
                                <ArrowUp class="size-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                :disabled="index === form.questions.length - 1"
                                :aria-label="`Pindahkan soal ${index + 1} ke bawah`"
                                class="rounded-md p-2 text-muted-foreground hover:bg-muted disabled:opacity-40"
                                @click="moveQuestion(index, 1)"
                            >
                                <ArrowDown class="size-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                :aria-label="`Hapus soal ${index + 1}`"
                                class="rounded-md p-2 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                @click="removeQuestion(index)"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                    <QuestionEditor v-model:question="form.questions[index]" :position="index" :errors="errors" />
                </RuangCard>

                <!-- T2-06: "+ Tambah soal" directly below the last question card -->
                <div class="flex justify-start pt-1">
                    <button
                        type="button"
                        :disabled="form.questions.length >= 50"
                        class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-4 py-2.5 text-sm font-semibold text-foreground hover:bg-muted disabled:opacity-50"
                        @click="addQuestion"
                    >
                        <Plus class="size-4" aria-hidden="true" /> Tambah soal
                    </button>
                </div>
            </section>
        </div>

        <!-- T2-05: Student Quiz Preview Modal -->
        <Teleport to="body">
            <div
                v-if="showPreviewModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
                @click.self="showPreviewModal = false"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="quiz-preview-title"
                    class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-xl"
                >
                    <header class="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <RuangBadge variant="primary">Pratinjau Siswa</RuangBadge>
                                <RuangBadge v-if="previewDurationMinutes" variant="muted">
                                    <Clock3 class="mr-1 inline size-3.5" aria-hidden="true" />
                                    {{ previewDurationMinutes }} menit ({{ timerInput }})
                                </RuangBadge>
                                <span class="text-xs text-muted-foreground">{{ form.questions.length }} soal · {{ previewTotalPoints }} poin</span>
                            </div>
                            <h2 id="quiz-preview-title" class="mt-2 text-xl font-bold text-foreground">
                                {{ form.title || 'Judul kuis belum diisi' }}
                            </h2>
                            <div v-if="form.summary" class="mt-1 text-sm text-muted-foreground">
                                <LatexViewer :content="form.summary" />
                            </div>
                        </div>
                        <button
                            type="button"
                            aria-label="Tutup pratinjau"
                            class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                            @click="showPreviewModal = false"
                        >
                            <X class="size-5" aria-hidden="true" />
                        </button>
                    </header>

                    <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        <div
                            v-if="!form.questions.length"
                            class="rounded-xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground"
                        >
                            Belum ada soal untuk dipratinjau.
                        </div>

                        <div
                            v-for="(question, qIndex) in form.questions"
                            :key="question.id ?? qIndex"
                            class="space-y-3 rounded-xl border border-border bg-background p-4 sm:p-5"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="font-semibold text-foreground">Soal {{ qIndex + 1 }}</h3>
                                <RuangBadge variant="muted">
                                    {{ question.points }} poin · {{ question.type === 'choice' ? 'Pilihan ganda' : 'Esai' }}
                                </RuangBadge>
                            </div>
                            <div class="leading-7 text-foreground">
                                <LatexViewer v-if="question.prompt?.trim()" :content="question.prompt" />
                                <p v-else class="text-sm italic text-muted-foreground">Pertanyaan belum diisi.</p>
                            </div>

                            <fieldset v-if="question.type === 'choice'" class="space-y-2">
                                <legend class="sr-only">Pilihan jawaban soal {{ qIndex + 1 }}</legend>
                                <label
                                    v-for="(choice, cIndex) in question.choices"
                                    :key="cIndex"
                                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-border px-4 py-2.5 text-sm text-foreground hover:bg-muted/60"
                                >
                                    <input
                                        type="radio"
                                        :name="`preview-question-${qIndex}`"
                                        class="mt-0.5 border-input text-primary focus:ring-ring"
                                    />
                                    <span class="leading-6">
                                        <LatexViewer v-if="choice.label?.trim()" :content="choice.label" inline />
                                        <span v-else class="italic text-muted-foreground">Pilihan {{ cIndex + 1 }}</span>
                                    </span>
                                </label>
                            </fieldset>
                            <div v-else>
                                <textarea
                                    rows="3"
                                    disabled
                                    placeholder="Area jawaban esai siswa..."
                                    class="w-full rounded-lg border border-input bg-muted/30 p-3 text-sm text-muted-foreground"
                                />
                            </div>
                        </div>
                    </div>

                    <footer class="flex items-center justify-between border-t border-border px-6 py-4">
                        <p class="text-xs text-muted-foreground">Kunci jawaban disembunyikan seperti tampilan siswa.</p>
                        <button
                            type="button"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                            @click="showPreviewModal = false"
                        >
                            Tutup Pratinjau
                        </button>
                    </footer>
                </div>
            </div>
        </Teleport>

        <ConfirmBackDialog :open="showBackConfirm" @confirm="confirmBackToLibrary" @cancel="showBackConfirm = false" />
    </AppLayout>
</template>
