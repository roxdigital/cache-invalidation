import Overview from './pages/Overview.vue';

Statamic.booting(() => {
    Statamic.$inertia.register('cache-invalidation::Overview', Overview);
});
