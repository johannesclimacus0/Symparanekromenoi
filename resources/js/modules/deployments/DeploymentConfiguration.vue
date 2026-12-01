<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { graphql } from '@/graphql/client';
import {
    DeploymentConfigurationDocument,
    DeploymentComposeDocument,
    type DeploymentConfigurationQuery,
} from '@/graphql/generated/graphql';
import { normalizeApiError } from '@/http/http';

const props = defineProps<{ deploymentId: string }>();
type Snapshot = NonNullable<NonNullable<DeploymentConfigurationQuery['deployment']>['snapshot']>;
const containers = ref<Snapshot['containers']>(null);
const loading = ref(true);
const error = ref('');
const controller = new AbortController();
const compose = ref<string | null>(null);
const composeIsStored = ref(false);
const composeError = ref('');
const composeLoading = ref(false);

async function loadCompose(): Promise<void> {
    if (compose.value !== null) {
        compose.value = null;
        return;
    }
    composeLoading.value = true;
    composeError.value = '';
    try {
        const result = await graphql(
            DeploymentComposeDocument,
            { id: props.deploymentId },
            { signal: controller.signal },
        );
        compose.value = result.deployment?.compose ?? null;
        composeIsStored.value = result.deployment?.composeIsStored ?? false;
        if (compose.value === null) composeError.value = 'deployment unavailable';
    } catch (reason) {
        if (controller.signal.aborted) return;
        const normalized = normalizeApiError(reason);
        composeError.value =
            Object.values(normalized.errors).flat().join(' ') || normalized.message;
    } finally {
        composeLoading.value = false;
    }
}

onMounted(async () => {
    try {
        const result = await graphql(
            DeploymentConfigurationDocument,
            { id: props.deploymentId },
            { signal: controller.signal },
        );
        containers.value = result.deployment?.snapshot?.containers ?? null;
    } catch (reason) {
        if (!controller.signal.aborted) error.value = normalizeApiError(reason).message;
    } finally {
        loading.value = false;
    }
});

onUnmounted(() => controller.abort());
</script>

<template>
    <div class="border-line mt-2 border-t pt-2">
        <p class="text-muted mb-2">configuration at deployment request</p>
        <p v-if="loading" class="text-muted">loading...</p>
        <p v-else-if="error" class="text-danger">{{ error }}</p>
        <p v-else-if="!containers?.length" class="text-muted">
            container configuration unavailable
        </p>
        <dl
            v-for="(container, index) in containers"
            :key="index"
            class="grid grid-cols-[6rem_minmax(0,1fr)] gap-x-2 py-1"
        >
            <dt class="break-words">{{ container.name ?? 'container' }}</dt>
            <dd class="break-all">{{ container.image ?? 'image not configured' }}</dd>
            <dt class="text-muted">ports</dt>
            <dd>{{ container.hostPort ?? '-' }} --> {{ container.containerPort ?? '-' }}</dd>
        </dl>
        <button type="button" class="mt-2" :disabled="composeLoading" @click="loadCompose">
            {{ composeLoading ? 'loading...' : compose === null ? 'show compose' : 'hide compose' }}
        </button>
        <p v-if="composeError" class="text-danger mt-2">{{ composeError }}</p>
        <p v-if="compose" class="text-muted mt-2">
            {{
                composeIsStored
                    ? 'saved deployment configuration'
                    : 'preview regenerated from snapshot'
            }}
        </p>
        <pre v-if="compose" class="bg-panel mt-2 overflow-x-auto p-3 text-xs leading-5">{{
            compose
        }}</pre>
    </div>
</template>
