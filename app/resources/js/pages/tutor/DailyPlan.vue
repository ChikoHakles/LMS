<script setup lang="ts">
import RuangBadge from '@/components/ruang/RuangBadge.vue';
import RuangCard from '@/components/ruang/RuangCard.vue';
import SearchableSelect from '@/components/ui/SearchableSelect.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CalendarDays, Check, Plus, Save, Search, Users, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

type ClassOption = { id: number; name: string; students_count: number };
type MaterialOption = { id: number; type: 'article' | 'video' | 'quiz'; title: string };
type Slot = { id: number; type: 'article' | 'video' | 'quiz'; material_id: number; title: string; position: number };

const props = defineProps<{
    classes: ClassOption[];
    students: Array<{ id: number; name: string; email: string }>;
    selectedClass: { id: number; name: string; studentIds: number[] } | null;
    plan: {
        id: number;
        date: string;
        target_minutes: number;
        locked: boolean;
        article_ids?: number[];
        video_ids?: number[];
        quiz_ids?: number[];
        materials: Slot[];
    } | null;
    date: string;
    materials: MaterialOption[];
    prayers: string[];
}>();

const page = usePage<SharedData & { flash: { status?: string } }>();
const classForm = useForm({ name: '' });
const memberForm = useForm({ student_ids: [...(props.selectedClass?.studentIds ?? [])] as number[] });

function initialIdsFor(type: Slot['type']): number[] {
    if (!props.plan) return [];
    if (type === 'article' && Array.isArray(props.plan.article_ids)) return [...props.plan.article_ids];
    if (type === 'video' && Array.isArray(props.plan.video_ids)) return [...props.plan.video_ids];
    if (type === 'quiz' && Array.isArray(props.plan.quiz_ids)) return [...props.plan.quiz_ids];
    return props.plan.materials.filter((slot) => slot.type === type).map((slot) => slot.material_id);
}

const planForm = useForm({
    class_id: props.selectedClass?.id ?? null,
    date: props.date,
    target_minutes: props.plan?.target_minutes ?? 45,
    article_ids: initialIdsFor('article'),
    video_ids: initialIdsFor('video'),
    quiz_ids: initialIdsFor('quiz'),
});

const groupedMaterials = computed(() => ({
    article: props.materials.filter((material) => material.type === 'article'),
    video: props.materials.filter((material) => material.type === 'video'),
    quiz: props.materials.filter((material) => material.type === 'quiz'),
}));

const materialLookup = computed(() => {
    const map = new Map<number, MaterialOption>();
    for (const m of props.materials) {
        map.set(m.id, m);
    }
    return map;
});

const selectedPreviewItems = computed(() => {
    const orderedIds = [...planForm.article_ids, ...planForm.video_ids, ...planForm.quiz_ids];
    return orderedIds
        .map((id) => materialLookup.value.get(id))
        .filter((item): item is MaterialOption => Boolean(item));
});

const typeLabels = { article: 'Artikel', video: 'Video', quiz: 'Kuis' };
const prayerLabels = { subuh: 'Subuh', zuhur: 'Zuhur', asar: 'Asar', magrib: 'Magrib', isya: 'Isya' };

// T2-08: Separate student search box from selected student list
const studentQuery = ref('');
const studentDropdownOpen = ref(false);

const selectedStudents = computed(() =>
    props.students.filter((student) => memberForm.student_ids.includes(student.id)),
);

const availableStudents = computed(() => {
    const q = studentQuery.value.trim().toLowerCase();
    return props.students.filter((student) => {
        if (memberForm.student_ids.includes(student.id)) return false;
        if (!q) return true;
        return student.name.toLowerCase().includes(q) || student.email.toLowerCase().includes(q);
    });
});

function addStudent(studentId: number): void {
    if (!memberForm.student_ids.includes(studentId)) {
        memberForm.student_ids = [...memberForm.student_ids, studentId];
    }
    studentQuery.value = '';
    studentDropdownOpen.value = false;
}

function removeStudent(studentId: number): void {
    memberForm.student_ids = memberForm.student_ids.filter((id) => id !== studentId);
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Beranda', href: route('dashboard') },
    { title: 'Tasklist harian', href: route('tutor.daily-plans.index') },
];

function createClass(): void {
    classForm.post(route('tutor.classes.store'), { preserveScroll: true, onSuccess: () => classForm.reset() });
}

function saveMembers(): void {
    if (!props.selectedClass) return;
    memberForm.put(route('tutor.classes.students.update', props.selectedClass.id), { preserveScroll: true });
}

function changeSelection(field: 'class_id' | 'date', value: string): void {
    const params = {
        class_id: field === 'class_id' ? value || undefined : props.selectedClass?.id,
        date: field === 'date' ? value : props.date,
    };
    router.get(route('tutor.daily-plans.index'), params, { preserveState: false, preserveScroll: true });
}

function savePlan(): void {
    planForm.post(route('tutor.daily-plans.store'), { preserveScroll: true });
}
</script>

<template>
    <Head title="Tasklist harian" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.16em] text-primary">Ritme murid</p>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">Tasklist harian</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground">
                        Atur kelas, murid, materi, dan target belajar. Lima waktu sholat selalu menjadi bagian tetap dari checklist.
                    </p>
                </div>
                <Link :href="route('tutor.materials.index')" class="rounded-lg border border-border px-4 py-2.5 text-sm font-medium hover:bg-muted">
                    Buka pustaka materi
                </Link>
            </header>

            <div
                v-if="page.props.flash?.status"
                role="status"
                aria-live="polite"
                class="rounded-lg border border-success/30 bg-success-soft px-4 py-3 text-sm text-success"
            >
                {{ page.props.flash.status }}
            </div>

            <RuangCard class="grid gap-5 p-5 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
                <div>
                    <p class="text-sm font-semibold">Buat kelas</p>
                    <p class="mt-1 text-sm text-muted-foreground">Kelas milik Anda menjadi ruang penugasan bagi murid.</p>
                </div>
                <form class="flex flex-wrap gap-2" @submit.prevent="createClass">
                    <input
                        v-model="classForm.name"
                        aria-label="Nama kelas baru"
                        maxlength="120"
                        required
                        placeholder="Contoh: Matematika A"
                        class="min-w-56 flex-1 rounded-lg border-input bg-background text-sm"
                    />
                    <button
                        :disabled="classForm.processing"
                        class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                    >
                        <Plus class="size-4" aria-hidden="true" /> Buat kelas
                    </button>
                    <p v-if="classForm.errors.name" class="basis-full text-sm text-destructive">{{ classForm.errors.name }}</p>
                </form>
            </RuangCard>

            <div v-if="!classes.length" class="rounded-xl border border-dashed border-border bg-card px-5 py-12 text-center">
                <Users class="mx-auto size-8 text-muted-foreground" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">Belum ada kelas</h2>
                <p class="mt-1 text-sm text-muted-foreground">Buat kelas untuk mengatur murid dan tasklist harian.</p>
            </div>

            <template v-else>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2 text-sm font-medium">
                        <label for="select-daily-class">Kelas</label>
                        <SearchableSelect
                            id="select-daily-class"
                            :model-value="selectedClass?.id ?? ''"
                            :options="classes"
                            value-key="id"
                            :label-key="(item) => `${item.name} · ${item.students_count} murid`"
                            placeholder="Pilih kelas"
                            aria-label="Kelas"
                            @update:model-value="changeSelection('class_id', String($event))"
                        />
                    </div>
                    <label class="space-y-2 text-sm font-medium">
                        <span>Tanggal tasklist</span>
                        <span class="relative block">
                            <CalendarDays
                                class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <input
                                :value="date"
                                type="date"
                                class="w-full rounded-lg border-input bg-background pl-10"
                                @change="changeSelection('date', ($event.target as HTMLInputElement).value)"
                            />
                        </span>
                    </label>
                </div>

                <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(18rem,0.9fr)]">
                    <RuangCard class="p-5 sm:p-6">
                        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold">Atur ritme murid</h2>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Pilih 0 atau lebih materi terbit untuk setiap jenis sesuai kebutuhan kelas.
                                </p>
                            </div>
                            <RuangBadge variant="primary">{{ selectedClass?.name }}</RuangBadge>
                        </div>
                        <div v-if="plan?.locked" role="status" class="border-warning/30 bg-warning-soft mb-5 rounded-lg border px-4 py-3 text-sm">
                            Tasklist ini sudah memiliki penyelesaian. Isinya dikunci agar riwayat tanggal tersebut tetap utuh.
                        </div>
                        <form class="space-y-5" @submit.prevent="savePlan">
                            <div>
                                <label for="slot-article" class="mb-2 block text-sm font-semibold">Artikel hari ini</label>
                                <SearchableSelect
                                    id="slot-article"
                                    v-model="planForm.article_ids"
                                    :options="groupedMaterials.article"
                                    value-key="id"
                                    label-key="title"
                                    multiple
                                    :disabled="plan?.locked"
                                    placeholder="Pilih satu atau lebih artikel..."
                                    search-placeholder="Tambah artikel..."
                                    aria-label="Artikel hari ini"
                                />
                                <p v-if="!groupedMaterials.article.length" class="mt-1 text-xs text-muted-foreground">
                                    Belum ada artikel terbit di pustaka.
                                </p>
                            </div>

                            <div>
                                <label for="slot-video" class="mb-2 block text-sm font-semibold">Video hari ini</label>
                                <SearchableSelect
                                    id="slot-video"
                                    v-model="planForm.video_ids"
                                    :options="groupedMaterials.video"
                                    value-key="id"
                                    label-key="title"
                                    multiple
                                    :disabled="plan?.locked"
                                    placeholder="Pilih satu atau lebih video..."
                                    search-placeholder="Tambah video..."
                                    aria-label="Video hari ini"
                                />
                                <p v-if="!groupedMaterials.video.length" class="mt-1 text-xs text-muted-foreground">
                                    Belum ada video terbit di pustaka.
                                </p>
                            </div>

                            <div>
                                <label for="slot-quiz" class="mb-2 block text-sm font-semibold">Kuis hari ini</label>
                                <SearchableSelect
                                    id="slot-quiz"
                                    v-model="planForm.quiz_ids"
                                    :options="groupedMaterials.quiz"
                                    value-key="id"
                                    label-key="title"
                                    multiple
                                    :disabled="plan?.locked"
                                    placeholder="Pilih satu atau lebih kuis..."
                                    search-placeholder="Tambah kuis..."
                                    aria-label="Kuis hari ini"
                                />
                                <p v-if="!groupedMaterials.quiz.length" class="mt-1 text-xs text-muted-foreground">
                                    Belum ada kuis terbit di pustaka.
                                </p>
                            </div>

                            <div>
                                <label for="target-minutes" class="text-sm font-semibold">Target belajar aktif</label>
                                <div class="mt-2 flex max-w-xs items-center gap-2">
                                    <input
                                        id="target-minutes"
                                        v-model.number="planForm.target_minutes"
                                        type="number"
                                        min="1"
                                        max="600"
                                        required
                                        :disabled="plan?.locked"
                                        class="w-full rounded-lg border-input bg-background disabled:opacity-60"
                                    />
                                    <span class="text-sm text-muted-foreground">menit</span>
                                </div>
                            </div>
                            <div
                                v-if="planForm.errors.plan || planForm.errors.materials || planForm.errors.article_ids || planForm.errors.video_ids || planForm.errors.quiz_ids"
                                role="alert"
                                class="rounded-lg bg-destructive/10 px-4 py-3 text-sm text-destructive"
                            >
                                {{ planForm.errors.plan || planForm.errors.materials || planForm.errors.article_ids || planForm.errors.video_ids || planForm.errors.quiz_ids }}
                            </div>
                            <button
                                :disabled="planForm.processing || !selectedClass || plan?.locked"
                                class="inline-flex items-center gap-2 rounded-lg bg-primary px-5 py-3 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                            >
                                <Save class="size-4" aria-hidden="true" /> {{ planForm.processing ? 'Menyimpan…' : 'Simpan tasklist' }}
                            </button>
                        </form>
                    </RuangCard>

                    <div class="space-y-5">
                        <!-- T2-08: Separated Student Search Box and Selected Student Listing -->
                        <RuangCard class="p-5">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="font-semibold">Murid di kelas</h2>
                                    <p class="mt-1 text-sm text-muted-foreground">Cari untuk menambahkan murid ke daftar kelas.</p>
                                </div>
                                <Users class="size-5 text-muted-foreground" aria-hidden="true" />
                            </div>
                            <form class="mt-4 space-y-4" @submit.prevent="saveMembers">
                                <div v-if="!students.length" class="rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">
                                    Belum ada akun murid aktif.
                                </div>
                                <template v-else>
                                    <!-- Dedicated Search Box -->
                                    <div class="relative">
                                        <label for="search-student-input" class="sr-only">Cari murid untuk ditambahkan</label>
                                        <Search
                                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                        <input
                                            id="search-student-input"
                                            v-model="studentQuery"
                                            type="text"
                                            autocomplete="off"
                                            placeholder="Cari nama atau email murid..."
                                            class="w-full rounded-lg border-input bg-background pl-9 pr-3 text-sm focus:ring-ring"
                                            @focus="studentDropdownOpen = true"
                                            @input="studentDropdownOpen = true"
                                            @keydown.escape="studentDropdownOpen = false"
                                        />
                                        <div
                                            v-if="studentDropdownOpen"
                                            class="absolute z-40 mt-1 max-h-52 w-full overflow-y-auto rounded-lg border border-border bg-popover py-1 text-sm text-popover-foreground shadow-lg"
                                            role="listbox"
                                            aria-label="Hasil pencarian murid"
                                        >
                                            <button
                                                v-for="student in availableStudents"
                                                :key="student.id"
                                                type="button"
                                                role="option"
                                                class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left hover:bg-muted focus:bg-muted focus:outline-none"
                                                @click="addStudent(student.id)"
                                            >
                                                <div class="min-w-0">
                                                    <p class="truncate font-medium text-foreground">{{ student.name }}</p>
                                                    <p class="truncate text-xs text-muted-foreground">{{ student.email }}</p>
                                                </div>
                                                <Plus class="size-4 shrink-0 text-primary" aria-hidden="true" />
                                            </button>
                                            <p v-if="!availableStudents.length" class="px-3 py-2.5 text-center text-xs text-muted-foreground">
                                                {{ studentQuery.trim() ? 'Murid tidak ditemukan.' : 'Semua murid aktif sudah ditambahkan.' }}
                                            </p>
                                            <div class="border-t border-border px-3 py-1.5 text-right">
                                                <button
                                                    type="button"
                                                    class="text-xs font-medium text-muted-foreground hover:text-foreground"
                                                    @click="studentDropdownOpen = false"
                                                >
                                                    Tutup
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Separate Selected Students Listing -->
                                    <div class="space-y-2" aria-label="Daftar murid terpilih">
                                        <div class="flex items-center justify-between text-xs text-muted-foreground">
                                            <span class="font-semibold text-foreground">Daftar murid terpilih</span>
                                            <span>{{ selectedStudents.length }} dari {{ students.length }} murid</span>
                                        </div>
                                        <ul
                                            v-if="selectedStudents.length"
                                            class="max-h-56 divide-y divide-border overflow-y-auto rounded-lg border border-border bg-background"
                                        >
                                            <li
                                                v-for="student in selectedStudents"
                                                :key="student.id"
                                                class="flex items-center justify-between gap-2 px-3 py-2.5 text-sm"
                                            >
                                                <div class="min-w-0">
                                                    <p class="truncate font-medium text-foreground">{{ student.name }}</p>
                                                    <p class="truncate text-xs text-muted-foreground">{{ student.email }}</p>
                                                </div>
                                                <button
                                                    type="button"
                                                    :aria-label="`Hapus ${student.name}`"
                                                    class="rounded-md p-1.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                    @click="removeStudent(student.id)"
                                                >
                                                    <X class="size-4" aria-hidden="true" />
                                                </button>
                                            </li>
                                        </ul>
                                        <p
                                            v-else
                                            class="rounded-lg border border-dashed border-border px-3 py-4 text-center text-xs text-muted-foreground"
                                        >
                                            Belum ada murid yang dipilih.
                                        </p>
                                    </div>
                                </template>
                                <p v-if="memberForm.errors.student_ids" role="alert" class="text-sm text-destructive">
                                    {{ memberForm.errors.student_ids }}
                                </p>
                                <button
                                    :disabled="memberForm.processing"
                                    class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2.5 text-sm font-semibold hover:bg-muted disabled:opacity-50"
                                >
                                    <Check class="size-4" aria-hidden="true" /> Simpan murid
                                </button>
                            </form>
                        </RuangCard>

                        <RuangCard class="p-5">
                            <h2 class="font-semibold">Lima sholat tetap</h2>
                            <p class="mt-1 text-sm text-muted-foreground">Slot ini selalu tersedia dan tidak dapat dihapus.</p>
                            <ul class="mt-4 space-y-2">
                                <li
                                    v-for="prayer in prayers"
                                    :key="prayer"
                                    class="flex items-center gap-3 rounded-lg bg-muted/50 px-3 py-2.5 text-sm"
                                >
                                    <span class="grid size-7 place-items-center rounded-full bg-primary/10 text-primary"
                                        ><Check class="size-4" aria-hidden="true"
                                    /></span>
                                    {{ prayerLabels[prayer as keyof typeof prayerLabels] }}
                                </li>
                            </ul>
                        </RuangCard>

                        <RuangCard class="p-5">
                            <h2 class="font-semibold">Pratinjau materi</h2>
                            <p v-if="!selectedPreviewItems.length" class="mt-2 text-sm text-muted-foreground">
                                Pilih artikel, video, atau kuis untuk melihat urutan belajar.
                            </p>
                            <ol v-else class="mt-3 space-y-2">
                                <li
                                    v-for="(item, index) in selectedPreviewItems"
                                    :key="item.id"
                                    class="flex items-center justify-between gap-2 text-sm"
                                >
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <span class="grid size-6 shrink-0 place-items-center rounded-full bg-secondary text-xs font-semibold">
                                            {{ index + 1 }}
                                        </span>
                                        <span class="truncate">{{ item.title }}</span>
                                    </div>
                                    <RuangBadge variant="muted" class="shrink-0">{{ typeLabels[item.type] }}</RuangBadge>
                                </li>
                            </ol>
                            <Link
                                :href="route('tutor.daily-plans.rhythm-preview', { class_id: selectedClass?.id, date })"
                                class="mt-4 inline-flex text-sm font-medium text-primary hover:underline"
                                >Lihat Ritme hari ini →</Link
                            >
                        </RuangCard>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
