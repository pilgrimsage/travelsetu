<script setup>
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Bar from '@/components/ui/Bar.vue';
import Menu from '@/components/ui/Menu.vue';
import { allows, can, MAKE } from '@/lib/access';

/** The list of papers this trip asks for. The destination sets it, the agent has the last word. */
const props = defineProps({
    trip: { type: Object, required: true },
    needs: { type: Array, required: true },
    types: { type: Array, required: true },
});
const kinds = {
    domestic: 'A trip in India',
    permit: 'A permit country, such as Bhutan or Nepal',
    international: 'Abroad, with a visa on or before entry',
};
const maker = can('documents', MAKE) && allows('documents');
const save = (data) => router.patch(route('documents.update', props.trip.id), data, { preserveScroll: true });
const free = computed(() => props.types.filter((t) => !props.needs.some((n) => n.type === t.key)));
const rules = computed(() => props.trip.rules);
const add = (type, list) => save({ rules: { ...rules.value, [list]: [...rules.value[list], type] } });
const drop = (type) =>
    save({ rules: { required: rules.value.required.filter((t) => t !== type), optional: rules.value.optional.filter((t) => t !== type) } });
const move = (need) =>
    save({
        rules: need.required
            ? { required: rules.value.required.filter((t) => t !== need.type), optional: [...rules.value.optional, need.type] }
            : { required: [...rules.value.required, need.type], optional: rules.value.optional.filter((t) => t !== need.type) },
    });
const waiting = (need) =>
    need.by_hand
        ? 'marked done by hand'
        : need.done
          ? 'everyone handed it in'
          : need.have === 0
            ? 'nobody handed it in yet'
            : `waiting for ${need.owing.join(', ')}`;
</script>

<template>
    <section class="card">
        <header class="flex items-center justify-between">
            <h2 class="h3">What this trip needs</h2>
            <Menu v-if="maker && free.length" width="230px"
                ><template #trigger="{ toggle, open }"
                    ><button type="button" class="btn btn-soft btn-sm" :aria-expanded="open" @click="toggle">
                        <Icon name="plus" :size="14" />Add
                    </button></template
                ><template #default="{ close }"
                    ><template v-for="t in free" :key="t.key"
                        ><button type="button" class="item" @click="(add(t.key, 'required'), close())">
                            {{ t.label }}<span class="hint ml-auto">needed</span></button
                        ><button type="button" class="item" @click="(add(t.key, 'optional'), close())">
                            {{ t.label }}<span class="hint ml-auto">optional</span>
                        </button></template
                    ></template
                ></Menu
            >
        </header>
        <p class="hint mb-2">{{ kinds[trip.type] }}</p>
        <ul class="rows">
            <li v-for="need in needs" :key="need.type" class="!items-start">
                <input
                    type="checkbox"
                    class="check mt-0.5"
                    :checked="need.done || need.by_hand"
                    :disabled="!maker || (need.done && !need.by_hand)"
                    :aria-label="`${need.label} is done`"
                    :title="need.done && !need.by_hand ? 'Everyone handed it in' : 'Tick it when you have seen it yourself'"
                    @change="save({ manual: { type: need.type, done: $event.target.checked } })"
                />
                <div class="min-w-0 flex-1">
                    <p class="text-[13px]">
                        <b>{{ need.label }}</b><span v-if="!need.required" class="hint"> optional</span>
                    </p>
                    <p class="hint mb-1.5">{{ need.have }} of {{ need.total }}, {{ waiting(need) }}</p>
                    <Bar :value="need.total ? (need.have / need.total) * 100 : 0" :label="need.label" :height="4" />
                </div>
                <Menu v-if="maker" width="190px" :label="`Change ${need.label}`"
                    ><template #default="{ close }"
                        ><button type="button" class="item" @click="(move(need), close())">
                            {{ need.required ? 'Make it optional' : 'Make it needed' }}</button
                        ><button type="button" class="item danger" @click="(drop(need.type), close())">
                            Take it off the list
                        </button></template
                    ></Menu
                >
            </li>
        </ul>
    </section>
</template>
