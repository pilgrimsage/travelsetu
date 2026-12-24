import '../css/app.css';
import '@fontsource-variable/inter';
import '@fontsource/instrument-serif';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { ZiggyVue } from 'ziggy-js';
import AppLayout from '@/layouts/AppLayout.vue';
import Icon from '@/components/ui/Icon.vue';
import { showFirstError } from '@/lib/errors';

const pages = import.meta.glob('./pages/**/*.vue');
// Pages of an agency carry the name of the agency, not ours.
let isForTravellers = false;

createInertiaApp({
    title: (title) => (isForTravellers ? title : title ? `${title} · TravelSetu` : 'TravelSetu'),
    resolve: async (name) => {
        const load = pages[`./pages/${name}.vue`];
        if (!load) {
            throw new Error(`Page not found: ${name}`);
        }
        const page = (await load()).default;
        isForTravellers = name.startsWith('public/') && name !== 'public/Landing';
        // Pages outside the agency app choose their own layout.
        if (page.layout === undefined && !/^(auth|public|platform)\//.test(name) && name !== 'Error') {
            page.layout = AppLayout;
        }

        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .component('Icon', Icon)
            .mount(el);
    },
    progress: { color: '#ff6b4a', delay: 200 },
});

router.on('error', showFirstError);
