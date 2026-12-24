<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import OwnRules from '@/components/automations/OwnRules.vue';
import RuleRow from '@/components/automations/RuleRow.vue';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const groups = computed(() => Object.entries(Object.groupBy(props.desk.rules, (rule) => rule.group)));
const on = computed(() => props.desk.rules.filter((rule) => rule.enabled && rule.in_plan).length);
</script>

<template>
    <p class="sub mb-3">
        Everything TravelSetu does by itself. {{ on }} of {{ desk.rules.length }} are on. Switch off what you would rather do yourself. You
        can also pause them for one lead, on the lead's page.
    </p>
    <OwnRules :own="desk.own" class="mb-3" />
    <div class="gap-3 lg:columns-2">
        <section v-for="[name, rules] in groups" :key="name" class="card mb-3 break-inside-avoid">
            <h2 class="h3 mb-1">{{ name }}</h2>
            <p v-if="rules.some((rule) => !rule.in_plan)" class="hint mb-1">
                Some of these are not part of your plan. <Link :href="route('settings.show', 'plan')" class="link">See plans</Link>
            </p>
            <ul>
                <RuleRow v-for="rule in rules" :key="rule.id" :rule="rule" url="settings.automation" :disabled="!checks" />
            </ul>
        </section>
    </div>
</template>
