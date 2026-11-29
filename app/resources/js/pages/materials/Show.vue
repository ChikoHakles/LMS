<script setup lang="ts">
import LatexViewer from '@/components/common/LatexViewer.vue';
import ArticleRenderer, { type ArticleBlock } from '@/components/materials/ArticleRenderer.vue';
import StudyTimer from '@/components/rhythm/StudyTimer.vue';
import RuangBadge from '@/components/ruang/RuangBadge.vue';
import RuangCard from '@/components/ruang/RuangCard.vue';
import type { StudyTimerContext } from '@/composables/useStudyTimer';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Check, ClipboardList, PencilLine, Play } from 'lucide-vue-next';
import { computed } from 'vue';

type QuizChoice = {
    id: number;
    label: string;
    is_correct: boolean;
};

type QuizQuestion = {
    id: number;
    type: 'choice' | 'essay';
    prompt: string;
    points: number;
    position: number;
    choices: QuizChoice[];
};

const props = defineProps<{
    material: {
        id: number;
        type: 'article' | 'video' | 'quiz';
        title: string;
        summary: string | null;
        status?: 'draft' | 'published';
        published_at: string | null;
        blocks?: ArticleBlock[] | null;
        youtube_video_id?: string | null;
        embedUrl?: string | null;
        quiz_duration_minutes?: number | null;
        questions?: QuizQuestion[];
    };
    canEdit: boolean;
    assignmentId?: number | null;
    completed?: boolean;
    timerContext?: StudyTimerContext | null;
}>();
const page = usePage<SharedData & { flash: { status?: string } }>();
const completion = useForm({});

const questions = computed(() => props.material.questions ?? []);
const totalPoints = computed(() => questions.value.reduce((sum, question) => sum + Number(question.points ?? 0), 0));

function choiceLetter(index: number): string {
    let n = index;
    let label = '';
    do {
        label = String.fromCharCode(65 + (n % 26)) + label;
        n = Math.floor(n / 26) - 1;
    } while (n >= 0);
    return label;
}

function markComplete(): void {
    if (!props.assignmentId || props.completed) return;
    completion.put(route('student.daily-plan-materials.complete', props.assignmentId), { preserveScroll: true });
}

const editHref = computed(() =>
    props.material.type === 'video'
        ? route('tutor.materials.video.edit', props.material.id)
        : props.material.type === 'quiz'
          ? route('tutor.materials.quiz.edit', props.material.id)
          : route('tutor.materials.edit', props.material.id),
);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Pustaka materi', href: props.canEdit ? route('tutor.materials.index') : route('student.materials.index') },
    {
        title: props.material.type === 'quiz' ? 'Pratinjau kuis' : props.material.type === 'video' ? 'Tonton video' : 'Baca artikel',
        href: route(props.canEdit ? 'tutor.materials.show' : 'student.materials.show', props.material.id),
    },
]);
</script>

<template>
    <Head :title="material.title" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <Link
                    :href="route(canEdit ? 'tutor.materials.index' : 'student.materials.index')"
                    class="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                    ><ArrowLeft class="size-4" aria-hidden="true" /> {{ canEdit ? 'Kembali ke pustaka' : 'Kembali ke materi' }}</Link
                >
                <div class="flex items-center gap-3">
                    <RuangBadge v-if="canEdit" :variant="material.status === 'published' ? 'success' : 'muted'">{{
                        material.status === 'published' ? 'Terbit' : 'Draf'
                    }}</RuangBadge>
                    <Link
                        v-if="canEdit"
                        :href="editHref"
                        class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm font-medium hover:bg-muted"
                        ><PencilLine class="size-4" aria-hidden="true" /> Edit</Link
                    >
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
            <StudyTimer v-if="!canEdit && timerContext" :key="timerContext.assignmentId" :context="timerContext" />
            <RuangCard class="p-6 sm:p-10">
                <header class="mx-auto mb-8 max-w-3xl border-b border-border pb-6">
                    <p class="text-sm font-semibold uppercase tracking-[0.16em] text-primary">
                        {{ material.type === 'quiz' ? 'Kuis' : material.type === 'video' ? 'Video' : 'Artikel' }}
                    </p>
                    <h1 class="mt-3 text-3xl font-bold leading-tight tracking-tight sm:text-4xl">{{ material.title }}</h1>
                    <div v-if="material.summary" class="mt-4 text-lg leading-7 text-muted-foreground">
                        <LatexViewer :content="material.summary" />
                    </div>
                </header>
                <div v-if="material.type === 'video'" class="mx-auto max-w-3xl">
                    <div v-if="material.embedUrl" class="overflow-hidden rounded-xl border border-border bg-black shadow-sm">
                        <iframe
                            :src="material.embedUrl"
                            :title="material.title"
                            class="aspect-video w-full"
                            loading="lazy"
                            referrerpolicy="strict-origin-when-cross-origin"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                            allowfullscreen
                        />
                    </div>
                    <div
                        v-else
                        class="flex aspect-video flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/40 px-6 text-center"
                    >
                        <Play class="size-8 text-muted-foreground" aria-hidden="true" />
                        <p class="mt-3 font-medium">Video belum tersedia</p>
                    </div>
                </div>
                <section v-else-if="material.type === 'quiz'" aria-label="Pratinjau soal kuis" class="mx-auto max-w-3xl space-y-6">
                    <div class="flex flex-wrap items-center gap-2">
                        <RuangBadge variant="muted">{{ questions.length }} soal</RuangBadge>
                        <RuangBadge variant="primary">Total {{ totalPoints }} poin</RuangBadge>
                        <RuangBadge variant="muted">
                            {{ material.quiz_duration_minutes ? `${material.quiz_duration_minutes} menit` : 'Tanpa batas waktu' }}
                        </RuangBadge>
                    </div>

                    <div
                        v-if="!questions.length"
                        class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/40 px-6 py-12 text-center"
                    >
                        <ClipboardList class="size-8 text-muted-foreground" aria-hidden="true" />
                        <p class="mt-3 font-medium text-foreground">Belum ada soal pada kuis ini.</p>
                    </div>

                    <ol v-else class="space-y-4">
                        <li
                            v-for="(question, index) in questions"
                            :key="question.id"
                            class="rounded-xl border border-border bg-background/60 p-5"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-foreground">Soal {{ index + 1 }}</span>
                                    <RuangBadge variant="muted">
                                        {{ question.type === 'choice' ? 'Pilihan ganda' : 'Esai' }}
                                    </RuangBadge>
                                </div>
                                <RuangBadge variant="primary">{{ question.points }} poin</RuangBadge>
                            </div>

                            <div class="mt-3 text-base text-foreground">
                                <LatexViewer :content="question.prompt" />
                            </div>

                            <ol v-if="question.type === 'choice'" class="mt-4 space-y-2">
                                <li
                                    v-for="(choice, choiceIndex) in question.choices"
                                    :key="choice.id"
                                    class="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-3.5 py-2.5 text-sm"
                                    :class="
                                        choice.is_correct
                                            ? 'border-success/50 bg-success-soft/60 text-foreground'
                                            : 'border-border bg-card text-foreground'
                                    "
                                >
                                    <div class="flex min-w-0 flex-1 items-baseline gap-2.5">
                                        <span class="shrink-0 font-semibold text-muted-foreground">{{ choiceLetter(choiceIndex) }}.</span>
                                        <LatexViewer :content="choice.label" inline />
                                    </div>
                                    <RuangBadge v-if="choice.is_correct" variant="success">Kunci jawaban</RuangBadge>
                                </li>
                            </ol>

                            <div
                                v-else
                                class="mt-4 rounded-lg border border-dashed border-border bg-muted/30 px-4 py-3 text-sm text-muted-foreground"
                            >
                                Area jawaban esai murid (dinilai manual oleh tutor).
                            </div>
                        </li>
                    </ol>
                </section>
                <ArticleRenderer v-else :blocks="material.blocks ?? null" />
            </RuangCard>
            <div v-if="!canEdit && assignmentId" class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    :disabled="completed || completion.processing"
                    class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                    @click="markComplete"
                >
                    <Check class="size-4" aria-hidden="true" /> {{ completed ? 'Sudah selesai' : 'Tandai selesai membaca' }}
                </button>
                <span v-if="completion.errors.assignment" role="alert" class="text-sm text-destructive">{{ completion.errors.assignment }}</span>
            </div>
        </div>
    </AppLayout>
</template>
