<script setup lang="ts">
import { ref } from 'vue';
import { graphql } from '@/graphql/client';
import { SaveServerCredentialDocument } from '@/graphql/generated/graphql';
import { useWorkspaceRequest } from './useWorkspaceRequest';

const props = defineProps<{ serverId: string; serverName: string }>();
const emit = defineEmits<{ close: [] }>();
const privateKey = ref('');
const saved = ref(false);
const { processing, failure, run } = useWorkspaceRequest();

function save() {
    return run(async (signal) => {
        await graphql(
            SaveServerCredentialDocument,
            {
                input: { serverId: props.serverId, privateKey: privateKey.value },
            },
            { csrf: true, signal },
        );
        privateKey.value = '';
        saved.value = true;
    });
}
</script>

<template>
    <form class="border-line space-y-3 border-l pl-4" @submit.prevent="save">
        <h3>ssh key / {{ serverName }}</h3>
        <label class="block"
            >private key
            <textarea
                v-model="privateKey"
                required
                maxlength="16384"
                autocomplete="off"
                spellcheck="false"
                rows="8"
                class="border-line bg-canvas text-ink w-full border p-2 text-sm"
            ></textarea>
        </label>
        <p v-if="failure" class="text-danger">{{ failure }}</p>
        <p v-if="saved" class="text-success">key saved</p>
        <button :disabled="processing || !privateKey">save key</button>
        <button type="button" :disabled="processing" @click="emit('close')">close</button>
    </form>
</template>
