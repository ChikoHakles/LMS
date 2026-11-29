<script setup lang="ts">
import RuangBadge from '@/components/ruang/RuangBadge.vue';
import RuangCard from '@/components/ruang/RuangCard.vue';
import RuangProgress from '@/components/ruang/RuangProgress.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, Check, ChevronDown, ChevronRight, Circle, ListChecks } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

type PrayerDetail = {
    key: 'subuh' | 'zuhur' | 'asar' | 'magrib' | 'isya';
    label: string;
    completed: boolean;
    completed_at: string | null;
};

type MaterialDetail = {
    assignment_id: number;
    material_id: number;
    title: string;
    type: 'article' | 'video' | 'quiz';
    class_name: string;
    completed: boolean;
    completed_at: string | null;
};

interface Props {
    date: string;
    selectedDate?: string;
    classes: Array<{ id: number; name: string }>;
    students: Array<{
        id: number;
        name: string;
        classes: string[];
        prayersCompleted: number;
        prayersTotal: number;
        materialsCompleted: number;
        materialsTotal: number;
        activeMinutes: number;
        prayers?: PrayerDetail[];
        materials?: MaterialDetail[];
    }>;
}

const props = defineProps<Props>();

const activeDate = computed(() => props.selectedDate ?? props.date);
const expandedStudentId = ref<number | null>(null);
const loading = ref(false);

const removeStartListener = router.on('start', () => {
    loading.value = true;
});
const removeFinishListener = router.on('finish', () => {
    loading.value = false;
});
onBeforeUnmount(() => {
    removeStartListener();
    removeFinishListener();
});

const materialTypeLabel: Record<'article' | 'video' | 'quiz', string> = {
    article: 'Artikel',
    video: 'Video',
    quiz: 'Kuis',
};

function onDateChange(newDate: string): void {
    if (!newDate) return;
    router.get(route('tutor.students.progress'), { date: newDate }, { preserveState: true, preserveScroll: true });
}

function toggleStudentRow(studentId: number): void {
    expandedStudentId.value = expandedStudentId.value === studentId ? null : studentId;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Beranda', href: route('dashboard') },
    { title: 'Progres murid', href: route('tutor.students.progress') },
];
</script>

<template>
    <Head title="Progres murid" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <main class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8" :aria-busy="loading">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.16em] text-primary">Progres harian · {{ activeDate }}</p>
                    <h1 class="mt-2 text-3xl font-bold tracking-tight text-foreground">Progres murid</h1>
                    <p class="mt-2 text-muted-foreground">Checklist sholat, materi tasklist, dan durasi aktif di kelas yang Anda ajar.</p>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="space-y-1.5 text-sm font-medium">
                        <span class="block text-xs text-muted-foreground">Pilih tanggal</span>
                        <span class="relative block">
                            <CalendarDays
                                class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <input
                                id="progress-date-filter"
                                :value="activeDate"
                                type="date"
                                aria-label="Pilih tanggal progres murid"
                                class="rounded-lg border-input bg-background pl-10 pr-3 text-sm focus:ring-ring"
                                @change="onDateChange(($event.target as HTMLInputElement).value)"
                            />
                        </span>
                    </label>
                    <Link
                        :href="route('tutor.daily-plans.index')"
                        class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2.5 text-sm font-semibold hover:bg-muted"
                    >
                        <ListChecks class="size-4" aria-hidden="true" /> Buka tasklist
                    </Link>
                </div>
            </header>

            <section v-if="classes.length" class="flex flex-wrap gap-2" aria-label="Kelas yang diajar">
                <Link
                    v-for="learningClass in classes"
                    :key="learningClass.id"
                    :href="route('tutor.daily-plans.index', { class_id: learningClass.id })"
                    class="rounded-full border border-border bg-card px-3 py-1.5 text-xs font-medium hover:border-primary/50 hover:text-primary"
                >
                    {{ learningClass.name }}
                </Link>
            </section>

            <p
                v-if="loading"
                role="status"
                aria-live="polite"
                class="rounded-xl border border-border bg-card px-5 py-4 text-sm text-muted-foreground"
            >
                Memuat progres murid…
            </p>
            <RuangCard v-else-if="students.length === 0" class="p-8 text-center">
                <ArrowLeft class="mx-auto size-7 text-muted-foreground" aria-hidden="true" />
                <p class="mt-3 text-base font-semibold">Belum ada murid di kelas Anda.</p>
                <p class="mt-1 text-sm text-muted-foreground">Saat murid ditambahkan ke kelas, progres hariannya akan muncul di sini.</p>
                <Link
                    :href="route('tutor.daily-plans.index')"
                    class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-primary hover:underline"
                >
                    Kelola kelas <ArrowLeft class="size-4 rotate-180" aria-hidden="true" />
                </Link>
            </RuangCard>
            <RuangCard v-else class="overflow-hidden p-0">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-4">
                    <div>
                        <h2 class="font-semibold">Checklist dan waktu aktif</h2>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Data tanggal {{ activeDate }} · {{ students.length }} murid · Klik baris murid untuk melihat detail materi &amp; sholat
                        </p>
                    </div>
                    <span class="text-xs text-muted-foreground">5 sholat · materi yang ditugaskan · menit server</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[42rem] text-left text-sm">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th class="px-5 py-3 font-medium">Murid</th>
                                <th class="px-5 py-3 font-medium">Kelas</th>
                                <th class="min-w-36 px-5 py-3 font-medium">Sholat</th>
                                <th class="min-w-36 px-5 py-3 font-medium">Materi</th>
                                <th class="px-5 py-3 font-medium">Waktu aktif</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <template v-for="student in students" :key="student.id">
                                <tr
                                    class="cursor-pointer transition-colors hover:bg-muted/40"
                                    :class="expandedStudentId === student.id ? 'bg-muted/30' : ''"
                                    @click="toggleStudentRow(student.id)"
                                >
                                    <td class="px-5 py-4 font-medium">
                                        <button
                                            type="button"
                                            :aria-expanded="expandedStudentId === student.id"
                                            class="inline-flex items-center gap-2 text-left font-medium text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            @click.stop="toggleStudentRow(student.id)"
                                        >
                                            <ChevronDown v-if="expandedStudentId === student.id" class="size-4 shrink-0 text-primary" aria-hidden="true" />
                                            <ChevronRight v-else class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                            <span>{{ student.name }}</span>
                                        </button>
                                    </td>
                                    <td class="px-5 py-4 text-muted-foreground">{{ student.classes.join(', ') }}</td>
                                    <td class="px-5 py-4">
                                        <p class="mb-1.5 text-xs">{{ student.prayersCompleted }}/{{ student.prayersTotal }}</p>
                                        <RuangProgress
                                            :value="student.prayersTotal ? (student.prayersCompleted / student.prayersTotal) * 100 : 0"
                                            :label="`Progres sholat ${student.name}`"
                                        />
                                    </td>
                                    <td class="px-5 py-4">
                                        <p class="mb-1.5 text-xs">{{ student.materialsCompleted }}/{{ student.materialsTotal }}</p>
                                        <RuangProgress
                                            :value="student.materialsTotal ? (student.materialsCompleted / student.materialsTotal) * 100 : 0"
                                            :label="`Progres materi ${student.name}`"
                                        />
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 font-semibold">{{ student.activeMinutes }} menit</td>
                                </tr>
                                <tr v-if="expandedStudentId === student.id" class="bg-muted/20">
                                    <td colspan="5" class="px-5 py-5">
                                        <div class="grid gap-5 lg:grid-cols-2">
                                            <!-- Material Progress Breakdown -->
                                            <div class="rounded-xl border border-border bg-card p-4">
                                                <h3 class="text-sm font-semibold text-foreground">Progres Materi ({{ activeDate }})</h3>
                                                <ul v-if="student.materials?.length" class="mt-3 divide-y divide-border">
                                                    <li
                                                        v-for="mat in student.materials"
                                                        :key="mat.assignment_id"
                                                        class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
                                                    >
                                                        <div class="min-w-0">
                                                            <p class="font-medium text-foreground">{{ mat.title }}</p>
                                                            <p class="mt-0.5 text-xs text-muted-foreground">
                                                                {{ materialTypeLabel[mat.type] }} · {{ mat.class_name }}
                                                            </p>
                                                        </div>
                                                        <RuangBadge :variant="mat.completed ? 'success' : 'muted'">
                                                            <Check v-if="mat.completed" class="mr-1 inline size-3" aria-hidden="true" />
                                                            <Circle v-else class="mr-1 inline size-3" aria-hidden="true" />
                                                            {{ mat.completed ? 'Selesai' : 'Belum' }}
                                                        </RuangBadge>
                                                    </li>
                                                </ul>
                                                <p v-else class="mt-3 text-xs text-muted-foreground">
                                                    Tidak ada materi ditugaskan pada tanggal ini.
                                                </p>
                                            </div>

                                            <!-- Prayer Progress Breakdown -->
                                            <div class="rounded-xl border border-border bg-card p-4">
                                                <h3 class="text-sm font-semibold text-foreground">Progres Sholat ({{ activeDate }})</h3>
                                                <ul v-if="student.prayers?.length" class="mt-3 divide-y divide-border">
                                                    <li
                                                        v-for="prayer in student.prayers"
                                                        :key="prayer.key"
                                                        class="flex items-center justify-between gap-2 py-2 text-sm"
                                                    >
                                                        <span class="font-medium text-foreground">{{ prayer.label }}</span>
                                                        <RuangBadge :variant="prayer.completed ? 'success' : 'muted'">
                                                            <Check v-if="prayer.completed" class="mr-1 inline size-3" aria-hidden="true" />
                                                            <Circle v-else class="mr-1 inline size-3" aria-hidden="true" />
                                                            {{ prayer.completed ? 'Selesai' : 'Belum' }}
                                                        </RuangBadge>
                                                    </li>
                                                </ul>
                                                <p v-else class="mt-3 text-xs text-muted-foreground">Data sholat tidak tersedia.</p>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </RuangCard>
        </main>
    </AppLayout>
</template>
