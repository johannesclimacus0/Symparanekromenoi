<script setup lang="ts">
import { ref } from 'vue';
import { graphql } from '@/graphql/client';
import {
    PrepareServerSshKeyDocument,
    SaveServerCredentialDocument,
} from '@/graphql/generated/graphql';
import { useWorkspaceRequest } from './useWorkspaceRequest';

const props = defineProps<{ serverId: string; serverName: string }>();
const emit = defineEmits<{ close: [] }>();
const privateKey = ref('');
const publicKey = ref('');
const copied = ref(false);
const importKey = ref(false);
const saved = ref(false);
const { processing, failure, run } = useWorkspaceRequest();

function prepare() {
    return run(async (signal) => {
        const data = await graphql(
            PrepareServerSshKeyDocument,
            { id: props.serverId },
            { csrf: true, signal },
        );
        publicKey.value = data.prepareServerSshKey;
        copied.value = false;
    });
}

async function copy() {
    try {
        await navigator.clipboard.writeText(publicKey.value);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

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
        publicKey.value = '';
        importKey.value = false;
    });
}
</script>

<template>
    <form class="border-line space-y-3 border-l pl-4" @submit.prevent="save">
        <h3>ssh key / {{ serverName }}</h3>
        <button v-if="!publicKey" type="button" :disabled="processing" @click="prepare">
            prepare public key
        </button>
        <div v-else class="space-y-2">
            <label class="block">
                public key
                <textarea
                    :value="publicKey"
                    readonly
                    rows="3"
                    class="border-line bg-canvas text-ink w-full border p-2 text-sm"
                ></textarea>
            </label>
            <button type="button" @click="copy">{{ copied ? 'copied' : 'copy public key' }}</button>
            <p class="text-muted">
                Add this key to ~/.ssh/authorized_keys for the configured SSH user, then run check
                connection.
            </p>
        </div>
        <button type="button" :disabled="processing" @click="importKey = !importKey">
            {{ importKey ? 'hide import' : 'import private key' }}
        </button>
        <label v-if="importKey" class="block"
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
        <button v-if="importKey" :disabled="processing || !privateKey">replace key</button>
        <button type="button" :disabled="processing" @click="emit('close')">close</button>
    </form>
</template>
