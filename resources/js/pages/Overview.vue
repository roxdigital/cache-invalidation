<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@statamic/cms/inertia';
import {
    Alert,
    Badge,
    Button,
    Card,
    Header,
    Heading,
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
    result: Object,
});

const search = ref(props.query);

// The overflow tag is "depends on everything"; it is stored as a bare `*`.
const dependsOnEverything = computed(() => props.result?.tags?.includes('*'));

function lookup() {
    router.get(
        window.location.pathname,
        search.value ? { q: search.value } : {},
        { preserveScroll: true },
    );
}

// One string per form, so each can be translated on its own.
function plural(count, one, many) {
    return __(count === 1 ? one : many, { count });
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

    <div class="max-w-5xl mx-auto">
        <Header :title="__('Cache dependencies')" icon="layers-stacks" />

        <Alert v-if="error" variant="error" :heading="__('The dependency graph could not be read.')" class="mb-6">
            {{ error }}
            <br />
            {{ __('Run php artisan cache-invalidation:doctor for a diagnosis.') }}
        </Alert>

        <Panel v-else :heading="__('Overview')" class="mb-6">
            <Card>
                <div class="flex flex-wrap gap-x-10 gap-y-4">
                    <div>
                        <Text variant="subtle" :text="__('Graph driver')" />
                        <Heading size="lg" :text="driver" />
                    </div>
                    <div>
                        <Text variant="subtle" :text="__('Cached pages')" />
                        <Heading size="lg" :text="String(stats.cached)" />
                    </div>
                    <div>
                        <Text variant="subtle" :text="__('With recorded dependencies')" />
                        <Heading size="lg" :text="String(stats.tracked)" />
                    </div>
                    <div>
                        <Text variant="subtle" :text="__('Distinct dependencies')" />
                        <Heading size="lg" :text="String(stats.tags)" />
                    </div>
                    <div>
                        <Text variant="subtle" :text="__('Per page (average)')" />
                        <Heading size="lg" :text="String(stats.perPage)" />
                    </div>
                </div>

                <Alert v-if="stats.untracked > 0" variant="warning" class="mt-4">
                    {{ plural(stats.untracked, ':count cached page has no recorded dependencies. Any save clears it until it is rendered again.', ':count cached pages have no recorded dependencies. Any save clears them until they are rendered again.') }}
                </Alert>
            </Card>
        </Panel>

        <Panel :heading="__('What does this clear, or what does this page depend on?')">
            <Card>
                <form class="flex gap-2" @submit.prevent="lookup">
                    <Input
                        v-model="search"
                        class="flex-1"
                        autocomplete="off"
                        :placeholder="__('An entry id, a page URL, a global handle, a tag like collection:articles…')"
                    />
                    <Button type="submit" variant="primary" :text="__('Look up')" />
                </form>

                <Alert v-if="result?.type === 'unknown'" variant="warning" class="mt-4">
                    {{ __('Could not resolve that to an entry, term, asset, global set, form, tag or page URL.') }}
                </Alert>

                <!-- What would saving this clear? -->
                <div v-if="result?.type === 'item'" class="mt-6 space-y-4">
                    <div>
                        <Heading size="lg" :text="result.label" />
                        <Text variant="subtle" :text="result.tags.join(' ')" />
                    </div>

                    <Heading :text="plural(result.urls.length, 'Saving it clears :count page', 'Saving it clears :count pages')" />

                    <Text v-if="result.urls.length === 0" variant="subtle" :text="__('No cached page records a dependency on this.')" />

                    <Table v-else>
                        <TableColumns>
                            <TableColumn>{{ __('Page') }}</TableColumn>
                        </TableColumns>
                        <TableRows>
                            <TableRow v-for="url in shown(result.urls)" :key="url">
                                <TableCell><Text variant="code" :text="url" /></TableCell>
                            </TableRow>
                        </TableRows>
                    </Table>

                    <Text v-if="hidden(result.urls) > 0" variant="subtle" :text="__('…and :count more', { count: hidden(result.urls) })" />

                    <Alert v-if="result.untracked.length > 0" variant="warning">
                        {{ plural(result.untracked.length, 'Plus :count untracked cached page, which any save clears until it is rendered again.', 'Plus :count untracked cached pages, which any save clears until they are rendered again.') }}
                    </Alert>
                </div>

                <!-- What does this page depend on? -->
                <div v-if="result?.type === 'page'" class="mt-6 space-y-4">
                    <div class="flex items-center gap-2">
                        <Heading size="lg" :text="result.url" />
                        <Badge :color="result.cached ? 'green' : 'gray'" :text="result.cached ? __('Cached') : __('Not cached')" pill />
                    </div>

                    <Alert v-if="result.tags.length === 0" variant="warning">
                        {{ result.cached
                            ? __('Cached but untracked. It will be cleared by the next save of anything, until it is rendered again.')
                            : __('Not in the graph. Render the page once so its dependencies are recorded.') }}
                    </Alert>

                    <Alert v-if="dependsOnEverything" variant="warning">
                        {{ __('This page exceeded the tag cap and is treated as depending on everything.') }}
                    </Alert>

                    <div v-for="(tags, group) in result.groups" :key="group" class="space-y-2">
                        <Heading :text="`${group} (${tags.length})`" />

                        <Table>
                            <TableRows>
                                <TableRow v-for="tag in shown(tags)" :key="tag">
                                    <TableCell><Text variant="code" :text="tag" /></TableCell>
                                </TableRow>
                            </TableRows>
                        </Table>

                        <Text v-if="hidden(tags) > 0" variant="subtle" :text="__('…and :count more', { count: hidden(tags) })" />
                    </div>
                </div>
            </Card>
        </Panel>
    </div>
</template>
