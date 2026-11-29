<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title?: string;
        message?: string;
        confirmLabel?: string;
        cancelLabel?: string;
    }>(),
    {
        title: 'Kembali ke pustaka?',
        message: 'Yakin mau kembali? Perubahan akan terbuang.',
        confirmLabel: 'Ya, kembali',
        cancelLabel: 'Batal',
    },
);

const emit = defineEmits<{
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        emit('cancel');
    }
}

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
            @click.self="emit('cancel')"
        >
            <div
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="confirm-back-title"
                aria-describedby="confirm-back-desc"
                class="w-full max-w-md rounded-2xl border border-border bg-card p-6 text-card-foreground shadow-xl"
            >
                <h2 id="confirm-back-title" class="text-lg font-bold text-foreground">{{ title }}</h2>
                <p id="confirm-back-desc" class="mt-2 text-sm leading-6 text-muted-foreground">{{ message }}</p>
                <div class="mt-6 flex flex-wrap items-center justify-end gap-3">
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-lg border border-border bg-background px-4 py-2 text-sm font-medium text-foreground hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        @click="emit('cancel')"
                    >
                        {{ cancelLabel }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-lg bg-destructive px-4 py-2 text-sm font-semibold text-destructive-foreground hover:bg-destructive/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        @click="emit('confirm')"
                    >
                        {{ confirmLabel }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
