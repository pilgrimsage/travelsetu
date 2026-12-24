<script setup>
import { computed } from 'vue';
import Field from '@/components/ui/Field.vue';

const draft = defineModel({ type: Object, required: true });
const vehicles = ['Sedan or Innova', 'Innova Crysta', 'Tempo Traveller, 12 seater', 'Coach', 'Self drive'];
const hotels = ['3 Star', '3 Star Premium', '4 Star', '5 Star'];
const trip = computed(() => draft.value.content.trip);
const isOther = (list, value) => value && !list.includes(value);
</script>

<template>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <Field v-slot="{ id }" class="col-span-2" label="Name on the plan"
            ><input :id="id" v-model="trip.name" class="input input-sm" maxlength="120"
        /></Field>
        <Field v-slot="{ id }" class="col-span-2" label="Travel date"
            ><input :id="id" v-model="trip.travel_date" type="date" class="input input-sm"
        /></Field>
        <Field v-slot="{ id }" label="Pickup"
            ><input :id="id" v-model="trip.pickup" class="input input-sm" maxlength="120" placeholder="Bagdogra airport"
        /></Field>
        <Field v-slot="{ id }" label="Drop"
            ><input :id="id" v-model="trip.drop" class="input input-sm" maxlength="120" placeholder="Same as pickup"
        /></Field>
        <Field v-slot="{ id }" label="Adults"
            ><input :id="id" v-model.number="draft.adults" type="number" min="1" max="500" class="input input-sm"
        /></Field>
        <Field v-slot="{ id }" label="Children"
            ><input :id="id" v-model.number="draft.children" type="number" min="0" max="200" class="input input-sm"
        /></Field>
        <Field v-slot="{ id }" class="col-span-2" label="Hotel category"
            ><input :id="id" v-model="trip.hotel" class="input input-sm" list="hotel-kinds" maxlength="40" /><datalist id="hotel-kinds">
                <option v-for="h in hotels" :key="h" :value="h" /></datalist
            ><span v-if="isOther(hotels, trip.hotel)" class="hint">Your own category</span></Field
        >
        <Field v-slot="{ id }" class="col-span-2" label="Vehicle"
            ><input :id="id" v-model="trip.vehicle" class="input input-sm" list="vehicles" maxlength="120" /><datalist id="vehicles">
                <option v-for="v in vehicles" :key="v" :value="v" /></datalist
        ></Field>
    </div>
</template>
