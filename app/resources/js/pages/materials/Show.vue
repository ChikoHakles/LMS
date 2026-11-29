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
import { ArrowLeft, Check, PencilLine, Play } from 'lucide-vue-next';

const props = defineProps<{
    material: {
        id: number;
        type: 'article' | 'video';
        title: string;
        summary: string | null;
        status?: 'draft' | 'published';
        published_at: string | null;
        blocks?: ArticleBlock[] | null;
        youtube_video_id?: string | null;
        embedUrl?: string | null;
    };
    canEdit: boolean;
    assignmentId?: number | null;
    completed?: boolean;
    timerContext?: StudyTimerContext | null;
}>();
const page = usePage<SharedData & { flash: { status?: string } }>();
const completion = useForm({});

function markComplete(): void {
    if (!props.assignmentId || props.completed) return;
    completion.put(route('student.daily-plan-materials.complete', props.assignmentId), { preserveScroll: true });
}

const editHref = props.material.type === 'video'
    ? route('tutor.materials.video.edit', props.material.id)
    : route('tutor.materials.edit', props.material.id);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pustaka materi', href: props.canEdit ? route('tutor.materials.index') : route('student.materials.index') },
    {
        title: props.material.type === 'video' ? 'Tonton video' : 'Baca artikel',
        href: route(props.canEdit ? 'tutor.materials.show' : 'student.materials.show', props.material.id),
    },
];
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
                        {{ material.type === 'video' ? 'Video' : 'Artikel' }}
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
