<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { graphql } from '@/graphql/client';
import {
    CheckServerConnectionDocument,
    ServerConnectionStatusDocument,
} from '@/graphql/generated/graphql';
import { normalizeApiError } from '@/http/http';

const props = defineProps<{
    serverId: string;
    initialStatus: string | null;
    initialMessage: string | null;
    initialCheckedAt: string | null;
}>();
const status = ref(props.initialStatus);
const message = ref(props.initialMessage);
const checkedAt = ref(props.initialCheckedAt);
const error = ref('');
const busy = ref(false);
const controller = new AbortController();
let timer: number | undefined;

async function poll(): Promise<void> {
    try {
        const { server } = await graphql(
            ServerConnectionStatusDocument,
            { id: props.serverId },
            { signal: controller.signal },
        );
        if (controller.signal.aborted) return;
        if (!server) {
            status.value = null;
            error.value = 'Server is no longer available.';
            return;
        }
        status.value = server.connectionCheckStatus;
        message.value = server.connectionCheckMessage;
        checkedAt.value = server.connectionCheckedAt;
        if (status.value === 'queued') timer = window.setTimeout(() => void poll(), 2000);
    } catch (reason) {
        if (!controller.signal.aborted) error.value = normalizeApiError(reason).message;
    }
}

async function check(): Promise<void> {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    window.clearTimeout(timer);
    try {
        const { checkServerConnection } = await graphql(
            CheckServerConnectionDocument,
            { id: props.serverId },
            { csrf: true, signal: controller.signal },
        );
        status.value = checkServerConnection.connectionCheckStatus;
        message.value = checkServerConnection.connectionCheckMessage;
        checkedAt.value = checkServerConnection.connectionCheckedAt;
        if (status.value === 'queued') void poll();
    } catch (reason) {
        if (!controller.signal.aborted) error.value = normalizeApiError(reason).message;
    } finally {
        busy.value = false;
    }
}
onMounted(() => {
    if (status.value === 'queued') void poll();
});
onUnmounted(() => {
    window.clearTimeout(timer);
    controller.abort();
});
</script>

<template>
    <div class="text-sm">
        <button type="button" :disabled="busy || status === 'queued'" @click="check">
            check connection
        </button>
        <span v-if="status === 'queued'" class="text-muted">checking...</span>
        <span
            v-else-if="message"
            :class="status === 'succeeded' ? 'text-success' : 'text-danger'"
            >{{ message }}</span
        >
        <time v-if="checkedAt" class="text-muted">{{ checkedAt }}</time>
        <span v-if="error" class="text-danger">{{ error }}</span>
        <button v-if="error && status === 'queued'" type="button" @click="poll">
            retry status
        </button>
    </div>
</template>
