<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import AppButton from '@/components/workspace/AppButton.vue';
import SettingsLine from '@/components/workspace/SettingsLine.vue';
import SubmitButton from '@/components/workspace/SubmitButton.vue';
import TickBox from '@/components/workspace/TickBox.vue';
import Tile from '@/components/workspace/Tile.vue';
import ToggleSwitch from '@/components/workspace/ToggleSwitch.vue';
import { onWorkspace, workspacePath } from '@/lib/workspaceRoute';
import settingsRoutes from '@/routes/workspace/settings';
import type { Workspace } from '@/types';

const props = defineProps<{
    workspace: Workspace;
    canManage: boolean;
    page: {
        enabled: boolean;
        title: string;
        description: string | null;
        slug: string;
        selected: number[];
        url: string | null;
    };
    sources: { id: number; title: string; machine: string }[];
    domain: {
        hostname: string | null;
        active: boolean;
        records: { type: 'CNAME' | 'TXT'; name: string; value: string }[];
    } | null;
}>();

const form = useForm({
    enabled: props.page.enabled,
    title: props.page.title,
    description: props.page.description ?? '',
    slug: props.page.slug,
    selected: props.page.selected.filter((id) =>
        props.sources.some((source) => source.id === id),
    ),
});
const domainForm = useForm({ hostname: '' });
const domainRoutes = settingsRoutes.communityStatus.host;
const domainUrl = computed(() =>
    props.domain?.hostname ? `https://${props.domain.hostname}` : null,
);
const max = 40;

function save(): void {
    form.put(
        onWorkspace(settingsRoutes.communityStatus.update(props.workspace.slug))
            .url,
        {
            preserveScroll: true,
        },
    );
}

function toggle(id: number, on: boolean): void {
    form.selected = on
        ? [...form.selected, id]
        : form.selected.filter((selected) => selected !== id);
}

function connect(): void {
    domainForm.put(onWorkspace(domainRoutes.store(props.workspace.slug)).url, {
        preserveScroll: true,
        onSuccess: () => domainForm.reset(),
    });
}

function check(): void {
    domainForm.post(onWorkspace(domainRoutes.check(props.workspace.slug)).url, {
        preserveScroll: true,
    });
}

function disconnect(): void {
    domainForm.delete(
        onWorkspace(domainRoutes.destroy(props.workspace.slug)).url,
        {
            preserveScroll: true,
        },
    );
}
</script>

<template>
    <Head :title="$t('Status page')" />

    <div class="flex flex-col gap-5">
        <form @submit.prevent="save">
            <Tile icon="monitors-fill" :title="$t('Workspace status page')">
                <fieldset
                    :disabled="!canManage"
                    class="flex flex-col divide-y divide-(--ds-divider)"
                >
                    <SettingsLine
                        :label="$t('Published')"
                        :hint="$t('Anyone with the link can see this page.')"
                    >
                        <div class="flex flex-wrap items-center gap-3">
                            <ToggleSwitch
                                v-model="form.enabled"
                                :label="$t('Published')"
                                :disabled="!canManage"
                            />
                            <a
                                v-if="page.url"
                                :href="page.url"
                                target="_blank"
                                rel="noopener"
                                class="text-[13px] underline underline-offset-2"
                                >{{ $t('Open status page') }}</a
                            >
                        </div>
                    </SettingsLine>

                    <SettingsLine
                        :label="$t('Title')"
                        input-id="community-status-title"
                    >
                        <Input
                            id="community-status-title"
                            v-model="form.title"
                            required
                            maxlength="80"
                            class="max-w-md"
                        />
                        <InputError :message="form.errors.title" />
                    </SettingsLine>
                    <SettingsLine
                        :label="$t('Description')"
                        input-id="community-status-description"
                    >
                        <Input
                            id="community-status-description"
                            v-model="form.description"
                            maxlength="280"
                            class="max-w-md"
                        />
                        <InputError :message="form.errors.description" />
                    </SettingsLine>
                    <SettingsLine
                        :label="$t('Address')"
                        input-id="community-status-slug"
                    >
                        <div class="flex max-w-md items-center gap-2">
                            <span class="text-xs text-(--ds-text-muted)"
                                >/public/status/</span
                            >
                            <Input
                                id="community-status-slug"
                                v-model.trim="form.slug"
                                required
                                minlength="3"
                                maxlength="60"
                                pattern="[a-z0-9]+(?:-[a-z0-9]+)*"
                                spellcheck="false"
                                class="min-w-0"
                            />
                        </div>
                        <InputError :message="form.errors.slug" />
                    </SettingsLine>
                    <SettingsLine
                        :label="$t('Machines')"
                        :hint="
                            $t(
                                'Choose which public machine pages to include. Private and disabled pages never appear here.',
                            )
                        "
                    >
                        <div
                            v-if="canManage && sources.length > 1"
                            class="flex flex-wrap gap-2"
                        >
                            <AppButton
                                v-if="sources.length <= max"
                                size="sm"
                                :disabled="
                                    form.selected.length === sources.length
                                "
                                @click="
                                    form.selected = sources.map(
                                        (source) => source.id,
                                    )
                                "
                                >{{ $t('Select all') }}</AppButton
                            >
                            <AppButton
                                size="sm"
                                :disabled="form.selected.length === 0"
                                @click="form.selected = []"
                                >{{ $t('Clear selection') }}</AppButton
                            >
                        </div>
                        <ul
                            v-if="sources.length"
                            class="max-w-xl divide-y divide-(--ds-divider) overflow-hidden rounded-[10px] border border-(--ds-border)"
                        >
                            <li v-for="source in sources" :key="source.id">
                                <label
                                    class="flex cursor-pointer items-center gap-3 px-3.5 py-2 text-[13px]/5 hover:bg-(--ds-row-hover)"
                                >
                                    <TickBox
                                        :model-value="
                                            form.selected.includes(source.id)
                                        "
                                        :disabled="
                                            !form.selected.includes(
                                                source.id,
                                            ) && form.selected.length >= max
                                        "
                                        @update:model-value="
                                            (on: boolean) =>
                                                toggle(source.id, on)
                                        "
                                    />
                                    <span class="grow truncate font-medium">{{
                                        source.title
                                    }}</span>
                                    <span
                                        v-if="source.machine !== source.title"
                                        class="truncate text-xs text-(--ds-text-muted)"
                                        >{{ source.machine }}</span
                                    >
                                </label>
                            </li>
                        </ul>
                        <p v-else class="text-[13px]/5 text-(--ds-text-muted)">
                            {{
                                canManage
                                    ? $t(
                                          'Turn on a public status page in a machine’s settings first.',
                                      )
                                    : $t(
                                          'Ask a workspace admin to choose which machines to show.',
                                      )
                            }}
                            <Link
                                v-if="canManage"
                                :href="workspacePath('/machines')"
                                class="underline underline-offset-2"
                                >{{ $t('Machines') }}</Link
                            >
                        </p>
                        <InputError :message="form.errors.selected" />
                    </SettingsLine>
                </fieldset>

                <template v-if="canManage" #footer>
                    <SubmitButton
                        :label="$t('Save')"
                        :processing="form.processing"
                        :disabled="
                            !form.isDirty ||
                            (form.enabled && !form.selected.length)
                        "
                    />
                </template>
            </Tile>
        </form>

        <Tile
            v-if="domain && canManage"
            icon="globe-fill"
            :title="$t('Custom domain')"
        >
            <div class="flex flex-col divide-y divide-(--ds-divider)">
                <SettingsLine
                    v-if="!domain.hostname && page.url"
                    :label="$t('Hostname')"
                    :hint="
                        $t(
                            'Use a subdomain you control, like status.example.com.',
                        )
                    "
                    input-id="community-status-host"
                >
                    <form
                        class="flex max-w-md flex-wrap gap-2"
                        @submit.prevent="connect"
                    >
                        <Input
                            id="community-status-host"
                            v-model.trim="domainForm.hostname"
                            required
                            maxlength="236"
                            spellcheck="false"
                            placeholder="status.example.com"
                            class="min-w-0 flex-1"
                        />
                        <AppButton
                            type="submit"
                            :disabled="domainForm.processing"
                            >{{ $t('Connect') }}</AppButton
                        >
                    </form>
                    <InputError :message="domainForm.errors.hostname" />
                </SettingsLine>
                <SettingsLine
                    v-else-if="domain.hostname"
                    :label="$t('Hostname')"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="font-mono text-[13px] break-all">{{
                            domain.hostname
                        }}</span>
                        <span
                            class="text-xs text-(--ds-text-muted)"
                            role="status"
                            >{{
                                !page.url
                                    ? $t('Not published')
                                    : domain.active
                                      ? $t('Connected')
                                      : $t('Waiting for DNS')
                            }}</span
                        >
                        <a
                            v-if="domain.active && domainUrl"
                            :href="domainUrl"
                            target="_blank"
                            rel="noopener"
                            class="text-[13px] underline underline-offset-2"
                            >{{ $t('Open status page') }}</a
                        >
                        <AppButton
                            :disabled="domainForm.processing"
                            @click="check"
                            >{{ $t('Check DNS') }}</AppButton
                        >
                        <AppButton
                            :disabled="domainForm.processing"
                            @click="disconnect"
                            >{{ $t('Disconnect') }}</AppButton
                        >
                    </div>
                </SettingsLine>
                <p v-else class="py-2 text-[13px]/5 text-(--ds-text-muted)">
                    {{ $t('Publish your status page first.') }}
                </p>
                <SettingsLine
                    v-if="domain.records.length"
                    :label="$t('DNS records')"
                    :hint="
                        $t(
                            'Add both records, leave the CNAME unproxied, then check DNS. Keep the TXT record in place.',
                        )
                    "
                >
                    <dl
                        class="max-w-xl divide-y divide-(--ds-divider) rounded-[10px] border border-(--ds-border) text-[13px]/5"
                    >
                        <div
                            v-for="record in domain.records"
                            :key="record.type"
                            class="flex items-start gap-3 px-3 py-2"
                        >
                            <dt class="w-12 shrink-0 font-medium">
                                {{ record.type }}
                            </dt>
                            <dd class="min-w-0">
                                <code class="block break-all">{{
                                    record.name
                                }}</code>
                                <code
                                    class="block break-all text-(--ds-text-muted)"
                                    >{{ record.value }}</code
                                >
                            </dd>
                        </div>
                    </dl>
                </SettingsLine>
            </div>
        </Tile>
    </div>
</template>
