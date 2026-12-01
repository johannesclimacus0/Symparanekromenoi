<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { graphql } from '@/graphql/client';
import { ComposePreviewDocument } from '@/graphql/generated/graphql';
import { normalizeApiError } from '@/http/http';

const props = defineProps<{ environmentId: string }>();
const controller = new AbortController();
const preview = ref<string | null>(null);
const errors = ref<string[]>([]);
const loading = ref(true);

onMounted(async () => {
    try {
        const result = await graphql(
            ComposePreviewDocument,
            { id: props.environmentId },
            { signal: controller.signal },
        );
        preview.value = result.composePreview ?? null;
        if (preview.value === null) errors.value = ['environment unavailable'];
    } catch (reason) {
        if (controller.signal.aborted) return;
        const error = normalizeApiError(reason);
        errors.value = Object.values(error.errors).flat();
        if (!errors.value.length) errors.value = [error.message];
    } finally {
        loading.value = false;
    }
});

onUnmounted(() => controller.abort());
</script>

<template>
    <div class="border-line mx-3 mb-3 min-w-0 border-t pt-3 text-sm">
        <p class="text-muted mb-2">compose.yaml preview</p>
        <p v-if="loading" class="text-muted">loading...</p>
        <p v-for="error in errors" :key="error" class="text-danger break-words">{{ error }}</p>
        <pre v-if="preview" class="bg-panel overflow-x-auto p-3 text-xs leading-5">{{
            preview
        }}</pre>
    </div>
</template>
