<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@statamic/cms/inertia';
import {
    Alert,
    Badge,
    Button,
    Card,
    Header,
    Input,
    Panel,
    Table,
    TableCell,
    TableColumn,
    TableColumns,
    TableRow,
    TableRows,
    Text,
} from '@statamic/cms/ui';

const props = defineProps({
    driver: String,
    query: String,
    limit: Number,
    error: String,
    stats: Object,
    examples: Array,
    result: Object,
});

const search = ref(props.query);
const processing = ref(false);

// What a tag's prefix means to an editor, so a group reads as "Globals" rather
// than "global". Anything unlisted falls back to its own name.
const kinds = {
    entry: 'Entries',
    collection: 'Collections',
    term: 'Terms',
    taxonomy: 'Taxonomies',
    global: 'Globals',
    nav: 'Navigation',
    form: 'Forms',
    asset: 'Assets',
    'asset-container': 'Asset containers',
    origin: 'Localizations',
    other: 'Other',
};

const dependsOnEverything = computed(() => props.result?.tags?.includes('*'));

function lookup(value = search.value) {
    search.value = value;

    router.get(
        window.location.pathname,
        value ? { q: value } : {},
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
        },
    );
}

// One string per form, so each can be translated on its own.
function plural(count, one, many) {
    return __(count === 1 ? one : many, { count });
}

function kind(group) {
    return kinds[group] ? __(kinds[group]) : group;
}

// `entry:9f2c…` reads better with the prefix dimmed and the value in front.
function splitTag(tag) {
    const at = tag.indexOf(':');

    return at === -1 ? { prefix: '', value: tag } : { prefix: tag.slice(0, at + 1), value: tag.slice(at + 1) };
}

function splitUrl(url) {
    try {
        const parsed = new URL(url);

        return { path: parsed.pathname + parsed.search || '/', host: parsed.host };
    } catch {
        return { path: url, host: '' };
    }
}

function shown(items) {
    return items.slice(0, props.limit);
}

function hidden(items) {
    return Math.max(0, items.length - props.limit);
}
</script>

<template>
    <Head :title="__('Cache dependencies')" />

    <div class="max-w-5xl mx-auto pb-12">
        <Header :title="__('Cache dependencies')" icon="layers-stacks">
            <Badge v-if="!error" :text="driver" color="default" pill />
        </Header>

        <p class="-mt-2 mb-8 max-w-2xl text-sm text-gray-600 dark:text-gray-400">
            {{ __('Pages record what they read while they render. Saving content clears exactly the pages that read it. Look up a page to see what it depends on, or a piece of content to see what saving it would clear.') }}
        </p>

        <Alert v-if="error" variant="error" :heading="__('The dependency graph could not be read.')" class="mb-8">
            {{ error }}
            <br />
            {{ __('Run php artisan cache-invalidation:doctor for a diagnosis.') }}
        </Alert>

        <template v-else>
            <!-- At a glance -->
            <div class="mb-3 grid grid-cols-1 gap-4 lg:grid-cols-3">
                <Card class="space-y-1">
                    <div class="text-sm text-gray-600 dark:text-gray-400">{{ __('Cached pages') }}</div>
                    <div class="text-3xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ stats.cached.toLocaleString() }}</div>
                    <div class="text-xs text-gray-500">{{ __('in the static cache') }}</div>
                </Card>

                <Card class="space-y-1">
                    <div class="text-sm text-gray-600 dark:text-gray-400">{{ __('Distinct dependencies') }}</div>
                    <div class="text-3xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ stats.tags.toLocaleString() }}</div>
                    <div class="text-xs text-gray-500">{{ __('different things pages read') }}</div>
                </Card>

                <Card class="space-y-1">
                    <div class="text-sm text-gray-600 dark:text-gray-400">{{ __('Per page') }}</div>
                    <div class="text-3xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ stats.perPage.toLocaleString() }}</div>
                    <div class="text-xs text-gray-500">{{ __('dependencies on average') }}</div>
                </Card>
            </div>

            <Alert v-if="stats.cached === 0" class="mt-4">
                {{ __('Nothing is in the static cache yet. Once pages are cached, their dependencies show up here.') }}
            </Alert>

            <Alert v-else-if="stats.untracked > 0" variant="warning" class="mt-4">
                {{ plural(stats.untracked, ':count cached page has no recorded dependencies. Any save clears it until it is rendered again.', ':count cached pages have no recorded dependencies. Any save clears them until they are rendered again.') }}
            </Alert>
        </template>

        <!-- Look up -->
        <Panel :heading="__('Look up')" :subheading="__('A page, or a piece of content')" class="mt-8">
            <Card class="space-y-4">
                <form class="flex items-center gap-2" @submit.prevent="lookup()">
                    <Input
                        v-model="search"
                        class="flex-1"
                        icon="magnifying-glass"
                        autocomplete="off"
                        clearable
                        :placeholder="__('/over-ons, https://site.nl/nieuws, an entry id, global:footer…')"
                    />
                    <Button type="submit" variant="primary" :text="__('Look up')" :loading="processing" />
                </form>

                <div v-if="examples.length" class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-gray-500">{{ __('Try') }}</span>
                    <Button
                        v-for="example in examples"
                        :key="example"
                        size="xs"
                        variant="subtle"
                        :text="example"
                        @click="lookup(example)"
                    />
                </div>

                <p v-else-if="!result" class="text-sm text-gray-500">
                    {{ __('Accepts a page path or URL, an entry, term or asset id, a global or form handle, or a tag such as collection:articles.') }}
                </p>

                <Alert v-if="result?.type === 'unknown'" variant="warning">
                    {{ __('Could not resolve that to an entry, term, asset, global set, form, tag or page.') }}
                </Alert>
            </Card>
        </Panel>

        <!-- What would saving this clear? -->
        <Panel v-if="result?.type === 'item'" :heading="result.label" class="mt-6">
            <Card class="space-y-5">
                <div class="flex flex-wrap gap-1.5">
                    <Badge v-for="tag in result.tags" :key="tag" :text="tag" size="sm" pill />
                </div>

                <div class="flex items-baseline gap-2">
                    <span class="text-3xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ result.urls.length }}</span>
                    <span class="text-gray-600 dark:text-gray-400">
                        {{ result.urls.length === 1 ? __('page is cleared when this is saved') : __('pages are cleared when this is saved') }}
                    </span>
                </div>

                <Text v-if="result.urls.length === 0" variant="subtle" :text="__('No cached page records a dependency on this.')" />

                <Table v-else>
                    <TableColumns>
                        <TableColumn>{{ __('Page') }}</TableColumn>
                        <TableColumn class="w-12" />
                    </TableColumns>
                    <TableRows>
                        <TableRow v-for="url in shown(result.urls)" :key="url">
                            <TableCell>
                                <span class="font-medium text-gray-950 dark:text-white">{{ splitUrl(url).path }}</span>
                                <span class="ml-2 text-xs text-gray-500">{{ splitUrl(url).host }}</span>
                            </TableCell>
                            <TableCell class="text-right">
                                <Button :href="url" target="_blank" icon="arrow-up-right" icon-only size="xs" variant="ghost" :aria-label="__('Open page')" />
                            </TableCell>
                        </TableRow>
                    </TableRows>
                </Table>

                <Text v-if="hidden(result.urls) > 0" variant="subtle" :text="__('…and :count more', { count: hidden(result.urls) })" />

                <Alert v-if="result.untracked.length > 0" variant="warning">
                    {{ plural(result.untracked.length, 'Plus :count untracked cached page, which any save clears until it is rendered again.', 'Plus :count untracked cached pages, which any save clears until they are rendered again.') }}
                </Alert>
            </Card>
        </Panel>

        <!-- What does this page depend on? -->
        <template v-if="result?.type === 'page'">
            <Panel :heading="splitUrl(result.url).path" :subheading="splitUrl(result.url).host" class="mt-6">
                <template #header-actions>
                    <Badge :color="result.cached ? 'green' : 'default'" :text="result.cached ? __('Cached') : __('Not cached')" pill />
                </template>

                <Card class="space-y-4">
                    <Alert v-if="result.tags.length === 0" variant="warning">
                        {{ result.cached
                            ? __('Cached but untracked. It will be cleared by the next save of anything, until it is rendered again.')
                            : __('Not in the graph. Render the page once so its dependencies are recorded.') }}
                    </Alert>

                    <Alert v-if="dependsOnEverything" variant="warning">
                        {{ __('This page exceeded the tag cap and is treated as depending on everything.') }}
                    </Alert>

                    <div v-if="result.tags.length" class="text-gray-600 dark:text-gray-400">
                        {{ plural(result.tags.length, 'Reads :count thing. Saving any of it clears this page.', 'Reads :count things. Saving any of them clears this page.') }}
                    </div>
                </Card>
            </Panel>

            <Panel v-for="(group, kindName) in result.groups" :key="kindName" :heading="kind(kindName)" class="mt-6">
                <template #header-actions>
                    <Badge :text="String(group.count)" size="sm" pill />
                </template>

                <Card>
                    <Table>
                        <TableRows>
                            <TableRow v-for="item in group.items" :key="item.tag">
                                <TableCell>
                                    <div class="flex items-center justify-between gap-4">
                                        <div class="min-w-0">
                                            <template v-if="item.label">
                                                <Link
                                                    v-if="item.url"
                                                    :href="item.url"
                                                    class="font-medium text-gray-950 hover:text-primary dark:text-white"
                                                >{{ item.label }}</Link>
                                                <span v-else class="font-medium text-gray-950 dark:text-white">{{ item.label }}</span>
                                                <span v-if="item.hint" class="ml-2 text-xs text-gray-500">{{ item.hint }}</span>
                                            </template>
                                            <span v-else class="font-mono text-sm break-all">
                                                <span class="text-gray-500">{{ splitTag(item.tag).prefix }}</span>{{ splitTag(item.tag).value }}
                                            </span>
                                        </div>
                                        <span v-if="item.label" class="hidden shrink-0 font-mono text-xs text-gray-400 lg:block">{{ item.tag }}</span>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableRows>
                    </Table>

                    <Text v-if="group.hidden > 0" class="mt-3" variant="subtle" :text="__('…and :count more', { count: group.hidden })" />
                </Card>
            </Panel>
        </template>
    </div>
</template>
