<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { graphql } from '@/graphql/client';
import * as api from '@/graphql/generated/graphql';
import { useWorkspaceRequest } from './useWorkspaceRequest';

const props = defineProps<{
    section: 'projects' | 'servers' | 'environments';
    workspaceId: string;
    ownerId: string;
    record?: {
        id: string;
        name: string;
        address?: string;
        sshPort?: number;
        sshUser?: string | null;
        sshHostKeyFingerprint?: string | null;
        description?: string | null;
        serverId?: string | null;
        containers?: {
            id: string;
            name: string;
            image: string | null;
            containerPort: number | null;
            hostPort: number | null;
        }[];
    };
}>();
const emit = defineEmits<{ saved: []; cancel: [] }>();
const name = ref(props.record?.name ?? '');
const description = ref(props.record?.description ?? '');
const address = ref(props.record?.address ?? '');
const sshPort = ref(String(props.record?.sshPort ?? 22));
const sshUser = ref(props.record?.sshUser ?? '');
const sshHostKeyFingerprint = ref(props.record?.sshHostKeyFingerprint ?? '');
const serverId = ref(props.record?.serverId ?? '');
const containers = ref(
    (props.record?.containers ?? []).map((container) => ({
        id: container.id,
        name: container.name,
        image: container.image ?? '',
        containerPort: container.containerPort?.toString() ?? '',
        hostPort: container.hostPort?.toString() ?? '',
    })),
);
function addContainer() {
    containers.value.push({ id: '', name: '', image: '', containerPort: '', hostPort: '' });
}
const targets = ref<{ id: string; name: string }[]>([]);
const after = ref<string | null>(null);
const { processing, failure, run } = useWorkspaceRequest();
const lookup = useWorkspaceRequest();

function loadTargets() {
    return lookup.run(async (signal) => {
        const { items } = await graphql(
            api.BrowseServersDocument,
            { id: props.workspaceId, after: after.value },
            { signal, csrf: true },
        );
        targets.value.push(...items.edges.map((edge) => edge.node));
        after.value = items.pageInfo.hasNextPage ? items.pageInfo.endCursor : null;
    });
}
onMounted(() => {
    if (props.section === 'environments') void loadTargets();
});

function save() {
    return run(async (signal) => {
        const options = { signal, csrf: true };
        const fields = { name: name.value.trim(), description: description.value.trim() || null };
        const id = props.record?.id;
        const workspaceId = props.workspaceId;
        if (props.section === 'projects') {
            if (id) await graphql(api.UpdateProjectDocument, { input: { ...fields, id } }, options);
            else
                await graphql(
                    api.CreateProjectDocument,
                    { input: { ...fields, workspaceId } },
                    options,
                );
        } else if (props.section === 'servers') {
            const server = {
                ...fields,
                address: address.value.trim(),
                sshPort: Number(sshPort.value),
                sshUser: sshUser.value.trim() || null,
                sshHostKeyFingerprint: sshHostKeyFingerprint.value.trim() || null,
            };
            if (id) await graphql(api.UpdateServerDocument, { input: { ...server, id } }, options);
            else
                await graphql(
                    api.CreateServerDocument,
                    { input: { ...server, workspaceId } },
                    options,
                );
        } else {
            const environment = {
                ...fields,
                serverId: serverId.value || null,
                containers: containers.value.map((container) => ({
                    id: container.id || null,
                    name: container.name.trim(),
                    image: container.image.trim() || null,
                    containerPort:
                        container.containerPort === '' ? null : Number(container.containerPort),
                    hostPort: container.hostPort === '' ? null : Number(container.hostPort),
                })),
            };
            if (id)
                await graphql(
                    api.UpdateEnvironmentDocument,
                    { input: { ...environment, id } },
                    options,
                );
            else
                await graphql(
                    api.CreateEnvironmentDocument,
                    { input: { ...environment, projectId: props.ownerId } },
                    options,
                );
        }
        emit('saved');
    });
}
</script>
<template>
    <form class="border-line max-w-xl space-y-3 border-l pl-4" @submit.prevent="save">
        <fieldset class="space-y-3" :disabled="processing">
            <legend>{{ record ? 'edit' : 'new' }} {{ section.slice(0, -1) }}</legend>
            <label class="block">name<input required v-model.trim="name" /></label>
            <label v-if="section === 'servers'" class="block"
                >address<input required v-model.trim="address"
            /></label>
            <template v-if="section === 'servers'">
                <label class="block"
                    >ssh port<input
                        v-model="sshPort"
                        type="number"
                        required
                        min="1"
                        max="65535"
                        step="1"
                /></label>
                <label class="block"
                    >ssh user<input v-model.trim="sshUser" maxlength="255"
                /></label>
                <label class="block"
                    >ssh host key fingerprint<input
                        v-model.trim="sshHostKeyFingerprint"
                        placeholder="SHA256:..."
                /></label>
            </template>
            <label class="block">description<input v-model="description" /></label>
            <template v-if="section === 'environments'">
                <div class="space-y-3">
                    <h3>containers</h3>
                    <fieldset
                        v-for="(container, index) in containers"
                        :key="index"
                        class="border-line space-y-2 border-l pl-3"
                    >
                        <legend>container {{ index + 1 }}</legend>
                        <label class="block"
                            >name<input v-model.trim="container.name" required maxlength="100"
                        /></label>
                        <label class="block"
                            >image<input v-model.trim="container.image" maxlength="255"
                        /></label>
                        <label class="block"
                            >container port<input
                                v-model="container.containerPort"
                                type="number"
                                min="1"
                                max="65535"
                                step="1"
                        /></label>
                        <label class="block"
                            >host port<input
                                v-model="container.hostPort"
                                type="number"
                                min="1"
                                max="65535"
                                step="1"
                        /></label>
                        <button type="button" @click="containers.splice(index, 1)">
                            remove container
                        </button>
                    </fieldset>
                    <button type="button" @click="addContainer">add container</button>
                </div>
                <label class="block"
                    >target server<select v-model="serverId">
                        <option value="">no target</option>
                        <option
                            v-if="serverId && !targets.some((t) => t.id === serverId)"
                            :value="serverId"
                        >
                            {{ serverId }}
                        </option>
                        <option v-for="target in targets" :key="target.id" :value="target.id">
                            {{ target.name }}
                        </option>
                    </select></label
                >
                <p v-if="lookup.failure.value" role="alert">{{ lookup.failure.value }}</p>
                <button
                    v-if="after || lookup.failure.value"
                    type="button"
                    :disabled="lookup.processing.value"
                    @click="loadTargets"
                >
                    load servers
                </button>
            </template>
            <p v-if="failure" role="alert" class="text-danger">{{ failure }}</p>
            <button type="submit">{{ processing ? 'saving...' : 'save' }}</button>
            <button type="button" @click="emit('cancel')">cancel</button>
        </fieldset>
    </form>
</template>
